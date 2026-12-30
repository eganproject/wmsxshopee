<?php

namespace App\Support\Sales;

use App\Models\Bundle;
use App\Models\Courier;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Services\SalesOrderService;
use App\Support\Activity;
use App\Support\Barcodes;
use App\Support\DocumentNumber;
use App\Support\Frontend;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Form Pesanan Baru / Edit Pesanan (penjualan manual & Barang Keluar Manual), dipakai
 * halaman Blade (SalesOrderController) dan API Next.js (Api\Sales\OrderController).
 */
class Orders
{
    /** Saluran bawaan yang selalu ditawarkan di form, selain yang pernah dipakai. */
    public const DEFAULT_CHANNELS = ['WhatsApp', 'Instagram', 'TikTok', 'Toko Offline', 'Reseller'];

    /** Pesanan kosong untuk form buat: tanggal hari ini, kirim kurir, belum lunas. */
    public static function blank(bool $outbound): SalesOrder
    {
        return new SalesOrder($outbound
            ? ['order_date' => now(), 'delivery_type' => 'courier', 'kind' => 'outbound']
            : ['order_date' => now(), 'delivery_type' => 'courier', 'payment_status' => 'unpaid', 'kind' => 'sale']);
    }

    /** @return Collection<int, string> */
    public static function channels(): Collection
    {
        return SalesOrder::query()->whereNotNull('channel_name')->distinct()->orderBy('channel_name')->pluck('channel_name');
    }

    /**
     * Pilihan form: gudang & kurir aktif (plus yang sedang dipakai pesanan), saluran, barang & paket.
     *
     * @return array<string, mixed>
     */
    public static function formData(?SalesOrder $order = null): array
    {
        return [
            'warehouses' => Warehouse::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($order, fn ($q) => $q->orWhere('id', $order->warehouse_id)))
                ->orderBy('code')
                ->get(),
            'couriers' => Courier::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($order?->courier_id, fn ($q) => $q->orWhere('id', $order->courier_id)))
                ->orderBy('name')
                ->get(),
            'channels' => self::channels(),
            'variants' => ProductVariant::query()
                ->with('product:id,name')
                ->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->orderBy('sku')
                ->get()
                ->map(fn ($variant) => ['ref' => "v:{$variant->id}", 'sku' => $variant->sku, 'barcode' => $variant->barcode, 'aliases' => Barcodes::aliasesOf($variant->id), 'label' => $variant->displayName(), 'price' => null])
                ->concat(Bundle::query()
                    ->where(fn ($q) => $q->where('is_active', true)->when($order, fn ($q) => $q->orWhereIn('id', $order->bundles()->select('bundle_id'))))
                    ->whereHas('items')
                    ->orderBy('sku')
                    ->get()
                    ->map(fn ($bundle) => ['ref' => "b:{$bundle->id}", 'sku' => $bundle->sku, 'barcode' => $bundle->barcode, 'aliases' => [], 'label' => '[Paket] '.$bundle->displayName(), 'price' => (float) $bundle->price]))
                ->values(),
        ];
    }

    /**
     * Pilihan saluran seperti di form Blade: yang pernah dipakai + bawaan + yang sedang dipakai, "Lainnya" paling akhir.
     *
     * @param  Collection<int, string>  $channels
     * @return array<int, string>
     */
    public static function channelOptions(Collection $channels, ?string $current): array
    {
        return $channels->concat(self::DEFAULT_CHANNELS)->push($current)->filter()->reject(fn ($name) => $name === 'Lainnya')->unique()->sort()->push('Lainnya')->values()->all();
    }

    /**
     * Data form untuk halaman Next.js: nilai pesanan, pilihan, dan tautan.
     *
     * @return array<string, mixed>
     */
    public static function formApi(?SalesOrder $order, bool $outbound, User $user, string $saveUrl): array
    {
        $record = $order ?? self::blank($outbound);
        $data = self::formData($order);
        $outbound = $record->isOutbound();
        $warehouses = $data['warehouses'];

        $items = $order
            ? $order->looseItems->map(fn ($item) => [
                'ref' => "v:{$item->product_variant_id}",
                'qty' => $item->qty,
                'price' => (float) $item->price ?: '',
                'notes' => $item->notes ?? '',
            ])->concat($order->bundles->map(fn ($line) => [
                'ref' => "b:{$line->bundle_id}",
                'qty' => $line->qty,
                'price' => (float) $line->price ?: '',
                'notes' => $line->notes ?? '',
            ]))->values()
            : collect();

        return [
            'locked' => false,
            'record' => [
                'id' => $order?->id,
                'number' => $order?->number,
                'kind' => $outbound ? 'outbound' : 'sale',
                'outbound_purpose' => $record->outbound_purpose,
                'warehouse_id' => $record->warehouse_id ?? ($warehouses->count() === 1 ? $warehouses->first()->id : null),
                'order_date' => $record->order_date?->toDateString(),
                'channel_name' => $record->channel_name,
                'external_number' => $record->external_number,
                'customer_name' => $record->customer_name,
                'customer_phone' => $record->customer_phone,
                'delivery_type' => $record->delivery_type ?? 'courier',
                'shipping_address' => $record->shipping_address,
                'courier_id' => $record->courier_id,
                'courier_service' => $record->courier_service,
                'shipping_fee' => (float) $record->shipping_fee ?: '',
                'discount' => (float) $record->discount ?: '',
                'payment_method' => $record->payment_method,
                'payment_status' => $record->payment_status,
                'notes' => $record->notes,
                'items' => $items,
            ],
            'number_example' => DocumentNumber::example($outbound ? SalesOrder::OUTBOUND_PREFIX : SalesOrder::PREFIX),
            'today' => now()->toDateString(),
            'can_confirm' => $user->can('sales.confirm'),
            'options' => [
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"])->values(),
                'couriers' => $data['couriers']->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                'channels' => self::channelOptions($data['channels'], $record->channel_name),
                'variants' => $data['variants'],
                'outbound_purposes' => collect(SalesOrder::OUTBOUND_PURPOSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'delivery_types' => collect(SalesOrder::DELIVERY_TYPES)->map(fn ($type, $value) => ['value' => $value, 'label' => $type['label'], 'description' => $type['description'], 'icon' => $type['icon']])->values(),
                'payment_methods' => collect(SalesOrder::PAYMENT_METHODS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'payment_statuses' => collect(SalesOrder::PAYMENT_STATUSES)->map(fn ($status, $value) => ['value' => $value, 'label' => $status['label']])->values(),
            ],
            'urls' => [
                'save' => $saveUrl,
                'back' => $order ? Frontend::url('sales.orders.show', $order) : Frontend::url('sales.orders.index', $outbound ? ['kind' => 'outbound'] : []),
                'list' => Frontend::url('sales.orders.index', $outbound ? ['kind' => 'outbound'] : []),
                'create_sale' => Frontend::url('sales.orders.create'),
                'create_outbound' => Frontend::url('sales.orders.create', ['kind' => 'outbound']),
            ],
        ];
    }

    /** Simpan pesanan baru sebagai draft. */
    public static function store(Request $request, SalesOrderService $service): SalesOrder
    {
        $data = self::validated($request);

        return DB::transaction(function () use ($request, $data, $service) {
            $order = SalesOrder::create([
                ...$data['header'],
                'number' => SalesOrder::nextNumber($data['header']['kind']),
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $service->fillLines($order, $data['items'], $data['bundles']);

            return $order;
        });
    }

    /** Ubah draft: kepala + baris ditulis ulang. */
    public static function update(Request $request, SalesOrder $order, SalesOrderService $service): void
    {
        abort_unless($order->isEditable(), 403, 'Hanya pesanan draft yang bisa diubah.');

        $data = self::validated($request, $order);

        Activity::track($order, fn () => DB::transaction(function () use ($order, $data, $service) {
            // Diisi manual: tidak lagi dihubungkan ulang otomatis dari item marketplace.
            $order->update([...$data['header'], 'unmapped_skus' => null]);
            $service->fillLines($order, $data['items'], $data['bundles']);
        }));
    }

    /**
     * Setelah simpan: tombol "Simpan & Konfirmasi" langsung mencadangkan stok. Gagal konfirmasi
     * (SKU/stok) → draft tetap tersimpan, type warning + errors untuk ditampilkan di detail.
     *
     * @return array{type: string, message: string, errors: array<string, array<int, string>>}
     */
    public static function afterSave(Request $request, SalesOrder $order, SalesOrderService $service, string $verb): array
    {
        if ($request->input('action') === 'confirm') {
            abort_unless($request->user()->can('sales.confirm'), 403);

            try {
                $service->confirm($order);
            } catch (ValidationException $e) {
                return ['type' => 'warning', 'message' => "Pesanan {$order->number} tersimpan sebagai draft, tapi belum bisa dikonfirmasi.", 'errors' => $e->errors()];
            }

            return ['type' => 'success', 'message' => "Pesanan {$order->number} disimpan dan dikonfirmasi. Stok sudah dicadangkan.", 'errors' => []];
        }

        return ['type' => 'success', 'message' => "Pesanan {$order->number} berhasil {$verb}.", 'errors' => []];
    }

    /**
     * Baris berisi product_variant_id (barang biasa) atau bundle_id (produk paket).
     *
     * @return array{header: array<string, mixed>, items: array<int, array<string, mixed>>, bundles: array<int, array<string, mixed>>}
     */
    public static function validated(Request $request, ?SalesOrder $order = null): array
    {
        $active = fn (string $table, ?int $current) => Rule::exists($table, 'id')
            ->where(fn ($q) => $q->where('is_active', true)->when($current, fn ($q) => $q->orWhere('id', $current)));

        // Jenis dokumen ditentukan saat dibuat dan tidak berubah saat diedit.
        $kind = $order ? ($order->kind ?: 'sale') : ($request->input('kind') === 'outbound' ? 'outbound' : 'sale');
        $outbound = $kind === 'outbound';

        $data = $request->validate([
            'outbound_purpose' => [Rule::requiredIf($outbound), 'nullable', Rule::in(array_keys(SalesOrder::OUTBOUND_PURPOSES))],
            'warehouse_id' => ['required', 'integer', $active('warehouses', $order?->warehouse_id), new AccessibleRecord(Warehouse::class)],
            'order_date' => ['required', 'date', 'before_or_equal:today'],
            'channel_name' => ['nullable', 'string', 'max:100'],
            'external_number' => ['nullable', 'string', 'max:100'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'delivery_type' => ['nullable', Rule::in(array_keys(SalesOrder::DELIVERY_TYPES))],
            'shipping_address' => ['nullable', 'string', 'max:1000'],
            'courier_id' => ['nullable', 'integer', $active('couriers', $order?->courier_id)],
            'courier_service' => ['nullable', 'string', 'max:50'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'payment_method' => ['nullable', Rule::in(array_keys(SalesOrder::PAYMENT_METHODS))],
            'payment_status' => ['nullable', Rule::in(array_keys(SalesOrder::PAYMENT_STATUSES))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['nullable', 'required_without:items.*.bundle_id', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.bundle_id' => ['nullable', 'integer', Rule::exists('bundles', 'id')->where(fn ($q) => $q
                ->where('is_active', true)
                ->when($order, fn ($q) => $q->orWhereIn('id', $order->bundles()->select('bundle_id'))))],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_variant_id.required_without' => 'Pilih barang atau paket.',
            'order_date.before_or_equal' => 'Tanggal pesanan tidak boleh di masa depan.',
        ], [
            'outbound_purpose' => 'tujuan barang keluar',
            'warehouse_id' => 'gudang',
            'order_date' => 'tanggal pesanan',
            'channel_name' => 'saluran / toko',
            'external_number' => 'no. referensi',
            'delivery_type' => 'pengiriman',
            'discount' => 'diskon',
            'payment_method' => 'metode bayar',
            'payment_status' => 'status bayar',
            'customer_name' => 'nama pembeli',
            'customer_phone' => 'telepon',
            'shipping_address' => 'alamat kirim',
            'courier_id' => 'kurir',
            'courier_service' => 'layanan',
            'shipping_fee' => 'ongkir',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.bundle_id' => 'paket',
            'items.*.qty' => 'jumlah',
            'items.*.price' => 'harga',
            'items.*.notes' => 'keterangan',
        ]);

        // Barang keluar manual bukan penjualan: tanpa harga, diskon, pembayaran, maupun saluran.
        if ($outbound) {
            $data = [...$data, 'channel_name' => null, 'discount' => 0, 'payment_method' => null, 'payment_status' => null];
            $data['items'] = collect($data['items'])->map(fn ($row) => [...$row, 'price' => 0])->all();
        }

        self::ensureUniqueExternal($data['channel_name'] ?? null, $data['external_number'] ?? null, $order?->id);

        // Diambil pembeli: tidak ada kurir maupun ongkir.
        $delivery = $data['delivery_type'] ?? 'courier';
        $pickup = $delivery === 'self_pickup';

        return [
            'header' => [
                'kind' => $kind,
                'outbound_purpose' => $outbound ? $data['outbound_purpose'] : null,
                'warehouse_id' => (int) $data['warehouse_id'],
                'order_date' => $data['order_date'],
                'channel_name' => filled($data['channel_name'] ?? null) ? trim($data['channel_name']) : null,
                'external_number' => filled($data['external_number'] ?? null) ? trim($data['external_number']) : null,
                'customer_name' => trim($data['customer_name']),
                'customer_phone' => $data['customer_phone'] ?? null,
                'delivery_type' => $delivery,
                'shipping_address' => $data['shipping_address'] ?? null,
                'courier_id' => ! $pickup && isset($data['courier_id']) ? (int) $data['courier_id'] : null,
                'courier_service' => $pickup ? null : ($data['courier_service'] ?? null),
                'shipping_fee' => $pickup ? 0 : ($data['shipping_fee'] ?? 0),
                'discount' => $data['discount'] ?? 0,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_status' => $data['payment_status'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => collect($data['items'])->filter(fn ($row) => blank($row['bundle_id'] ?? null))->map(fn ($row) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                'qty' => (int) $row['qty'],
                'price' => $row['price'] ?? 0,
                'notes' => $row['notes'] ?? null,
            ])->values()->all(),
            'bundles' => collect($data['items'])->filter(fn ($row) => filled($row['bundle_id'] ?? null))->map(fn ($row) => [
                'bundle_id' => (int) $row['bundle_id'],
                'qty' => (int) $row['qty'],
                'price' => $row['price'] ?? 0,
                'notes' => $row['notes'] ?? null,
            ])->values()->all(),
        ];
    }

    /**
     * @throws ValidationException
     */
    public static function ensureUniqueExternal(?string $channel, ?string $external, ?int $exceptId): void
    {
        if (blank($external)) {
            return;
        }

        $duplicate = SalesOrder::duplicateOf($channel, $external, $exceptId);

        if ($duplicate) {
            throw ValidationException::withMessages(['external_number' => "No. pesanan ini sudah dipakai di {$duplicate}."]);
        }
    }
}
