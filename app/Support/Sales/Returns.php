<?php

namespace App\Support\Sales;

use App\Models\LostItem;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesReturn;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Rules\AccessibleRecord;
use App\Services\DamagedStockService;
use App\Services\FixedBins;
use App\Services\StockService;
use App\Support\Activity;
use App\Support\Barcodes;
use App\Support\Frontend;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Logika Retur Penjualan yang dipakai bersama halaman Blade, aplikasi Android (Mobile\ReturnController)
 * dan API Next.js: daftar, pencarian pesanan, validasi form, simpan draft, terima (posting stok), hapus.
 */
class Returns
{
    public const PER_PAGE = 20;

    public static function query(Request $request): Builder
    {
        return SalesReturn::query()
            ->with(['order', 'warehouse'])
            ->withSum('items', 'qty_received')
            ->withSum('items', 'qty_good')
            ->withSum('items', 'qty_packaging_damaged')
            ->withSum('items', 'qty_damaged')
            ->withSum('items', 'qty_missing')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('source'), fn ($query) => $query->where('source', $request->input('source')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->boolean('damaged'), fn ($query) => $query->whereHas('items', fn ($q) => $q->where('qty_damaged', '>', 0)->orWhere('qty_packaging_damaged', '>', 0)))
            ->when($request->boolean('missing'), fn ($query) => $query->whereHas('items', fn ($q) => $q->where('qty_missing', '>', 0)))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('return_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('return_date', '<=', $request->date('to')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q
                    ->where('number', 'like', "%{$search}%")
                    ->orWhere('tracking_number', 'like', "%{$search}%")
                    ->orWhere('sender_name', 'like', "%{$search}%")
                    ->orWhere('external_number', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($o) => $o->where('number', 'like', "%{$search}%")->orWhere('tracking_number', 'like', "%{$search}%")));
            })
            ->latest('return_date')
            ->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'source', 'warehouse', 'from', 'to', 'damaged', 'missing']);
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('retur-'.now()->format('Ymd-His').'.xlsx',
            ['No. Retur', 'Tanggal', 'Status', 'Sumber', 'No. SO', 'No. Resi', 'Pengirim', 'Saluran / Toko', 'No. Pesanan Marketplace', 'Gudang', 'Qty Datang', 'Qty Layak Jual', 'Qty Kemasan Rusak', 'Qty Rusak', 'Qty Hilang', 'Catatan'],
            $query->lazy(500)->map(fn ($r) => [
                $r->number, $r->return_date->format('d/m/Y'), $r->statusLabel(), $r->sourceLabel(), $r->order?->number, $r->tracking_number, $r->sender_name,
                $r->channel_name, $r->external_number, $r->warehouse?->code,
                (int) $r->items_sum_qty_received, (int) $r->items_sum_qty_good, (int) $r->items_sum_qty_packaging_damaged, (int) $r->items_sum_qty_damaged, (int) $r->items_sum_qty_missing, $r->notes,
            ]));
    }

    /** Pesanan terkirim yang dipilih lewat ?order= (tombol "Buat Retur") atau isian lama. */
    public static function orderFor(mixed $orderId): ?SalesOrder
    {
        return filled($orderId) ? SalesOrder::where('status', 'shipped')->find((int) $orderId) : null;
    }

    /**
     * Cari pesanan dari scan resi, no. SO atau no. pesanan channel. Hanya pesanan yang sudah
     * dikirim yang bisa diretur.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public static function lookup(string $code, ?int $except): array
    {
        $code = trim($code);

        if ($code === '') {
            return ['status' => 422, 'body' => ['message' => 'Scan atau ketik no. resi, no. SO atau no. pesanan dulu.']];
        }

        $matches = SalesOrder::query()
            ->where(fn ($q) => $q->where('tracking_number', $code)->orWhere('number', strtoupper($code))->orWhere('external_number', $code))
            ->latest('id')
            ->limit(10)
            ->get();

        if ($matches->isEmpty()) {
            return ['status' => 404, 'body' => ['message' => "Tidak ada pesanan dengan resi / no. SO / no. pesanan {$code}. Untuk paket tanpa pesanan, pilih Retur tanpa pesanan."]];
        }

        $shipped = $matches->where('status', 'shipped')->values();

        if ($shipped->isEmpty()) {
            $order = $matches->first();

            return ['status' => 422, 'body' => ['message' => "Pesanan {$order->number} masih berstatus {$order->statusLabel()}. Hanya pesanan yang sudah dikirim yang bisa diretur."]];
        }

        return ['status' => 200, 'body' => [
            'matched_tracking' => $shipped->contains(fn ($order) => $order->tracking_number === $code),
            'orders' => $shipped->map(fn ($order) => (new self)->orderPayload($order, $except ?: null))->all(),
        ]];
    }

    /**
     * Simpan draft baru; `action=receive` langsung memposting stok.
     *
     * @return array{return: SalesReturn, type: string, message: string, errors: array<string, array<int, string>>}
     */
    public function store(Request $request, StockService $stock): array
    {
        $data = $this->validated($request);

        $return = DB::transaction(function () use ($request, $data) {
            $return = SalesReturn::create([
                ...$data['header'],
                'number' => SalesReturn::nextNumber(),
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            $this->fillItems($request, $return, $data['items']);

            return $return;
        });

        return $this->afterSave($request, $return, $stock, self::stage($request) === 'arrival' ? 'disimpan. Barang di meja retur, lanjutkan ke Inspeksi' : 'disimpan sebagai draft');
    }

    /**
     * @return array{return: SalesReturn, type: string, message: string, errors: array<string, array<int, string>>}
     */
    public function update(Request $request, SalesReturn $return, StockService $stock): array
    {
        abort_unless($return->isDraft(), 403, $return->isFinal() ? 'Retur yang sudah difinalisasi tidak bisa diubah.' : 'Retur yang sudah dicek diubah lewat halaman Inspeksi.');

        $data = $this->validated($request, $return);

        Activity::track($return, fn () => DB::transaction(function () use ($request, $return, $data) {
            // Kunci & cek ulang: orang lain bisa menginspeksi / memfinalisasi dokumen ini bersamaan.
            if (! SalesReturn::whereKey($return->id)->lockForUpdate()->firstOrFail()->isDraft()) {
                throw ValidationException::withMessages(['return' => "{$return->number} baru saja dicek / difinalisasi orang lain, jadi tidak bisa diubah lewat form ini."]);
            }

            $return->update($data['header']);
            $this->fillItems($request, $return, $data['items']);
        }));

        return $this->afterSave($request, $return, $stock, 'diperbarui');
    }

    /** Hapus draft (beserta fotonya). @return array{type: string, message: string} */
    public function destroy(SalesReturn $return): array
    {
        if (! $return->isDraft()) {
            return ['type' => 'error', 'message' => "{$return->number} sudah ".($return->isFinal() ? 'difinalisasi' : 'dicek').' sehingga tidak bisa dihapus.'];
        }

        $photos = $return->items()->whereNotNull('photo_path')->pluck('photo_path');
        $return->delete();
        Storage::disk('public')->delete($photos->all());

        return ['type' => 'success', 'message' => "Draft retur {$return->number} berhasil dihapus."];
    }

    /**
     * Tombol "Simpan & Terima" langsung memposting stok setelah draft tersimpan. Bila gagal diposting,
     * draft tetap tersimpan dan pesannya dikembalikan (Blade: ke form edit; Next: peringatan + redirect edit).
     *
     * @return array{return: SalesReturn, type: string, message: string, errors: array<string, array<int, string>>}
     */
    protected function afterSave(Request $request, SalesReturn $return, StockService $stock, string $verb): array
    {
        // Jalan pintas lama (Blade / Android / form satu langkah): langsung finalisasi setelah tersimpan.
        if ($request->input('action') === 'receive') {
            abort_unless($request->user()->can('returns.finalize'), 403, 'Akun ini tidak punya hak finalisasi retur.');

            try {
                $this->post($request, $return, $stock);
            } catch (ValidationException $e) {
                return ['return' => $return, 'type' => 'warning', 'message' => "Retur {$return->number} tersimpan, tapi belum bisa difinalisasi: ".collect($e->errors())->flatten()->first(), 'errors' => $e->errors()];
            }

            return ['return' => $return, 'type' => 'success', 'message' => $this->receivedMessage($return), 'errors' => []];
        }

        return ['return' => $return, 'type' => 'success', 'message' => "Retur {$return->number} berhasil {$verb}.", 'errors' => []];
    }

    /**
     * Tahap 2 (Inspeksi): isi kondisi tiap barang yang sudah datang. Boleh diulang selama belum final.
     * `action=finalize` langsung memfinalisasi setelah tersimpan (butuh returns.finalize).
     *
     * @return array{return: SalesReturn, type: string, message: string, errors: array<string, array<int, string>>}
     */
    public function inspect(Request $request, SalesReturn $return, StockService $stock): array
    {
        abort_if($return->isFinal(), 403, 'Retur yang sudah difinalisasi tidak bisa diinspeksi ulang.');

        $request->merge(['stage' => 'inspection']);
        $data = $this->validated($request, $return);

        Activity::track($return, fn () => DB::transaction(function () use ($request, $return, $data) {
            if (SalesReturn::whereKey($return->id)->lockForUpdate()->firstOrFail()->isFinal()) {
                throw ValidationException::withMessages(['return' => "{$return->number} baru saja difinalisasi orang lain."]);
            }

            // Header (gudang / resi / catatan) boleh dirapikan saat inspeksi; sumber & pesanan tidak berubah.
            $return->update(collect($data['header'])->except(['source', 'sales_order_id', 'sender_name', 'sender_phone', 'channel_name', 'external_number'])->all()
                + ['status' => 'inspected', 'inspected_by' => $request->user()->id, 'inspected_at' => now()]);
            $this->fillItems($request, $return, $data['items']);
        }));

        if ($request->input('action') === 'finalize') {
            abort_unless($request->user()->can('returns.finalize'), 403, 'Akun ini tidak punya hak finalisasi retur.');

            try {
                $this->post($request, $return, $stock);
            } catch (ValidationException $e) {
                return ['return' => $return, 'type' => 'warning', 'message' => "Hasil inspeksi {$return->number} tersimpan, tapi belum bisa difinalisasi: ".collect($e->errors())->flatten()->first(), 'errors' => $e->errors()];
            }

            return ['return' => $return, 'type' => 'success', 'message' => $this->receivedMessage($return), 'errors' => []];
        }

        return ['return' => $return, 'type' => 'success', 'message' => "Hasil inspeksi {$return->number} tersimpan. Barang ke rak retur, menunggu finalisasi.", 'errors' => []];
    }

    /**
     * Finalisasi massal dari daftar (hanya yang berstatus Sudah Dicek). Mengembalikan ringkasan per dokumen.
     *
     * @param  list<int>  $ids
     * @return array{type: string, message: string, failures: array<string, string>}
     */
    public function finalizeMany(Request $request, array $ids, StockService $stock): array
    {
        $done = [];
        $failures = [];

        foreach (SalesReturn::whereKey($ids)->orderBy('id')->get() as $return) {
            if (! $return->isInspected()) {
                $failures[$return->number] = $return->isFinal() ? 'sudah difinalisasi' : 'belum diinspeksi';

                continue;
            }

            try {
                Activity::track($return, fn () => $this->post($request, $return, $stock));
                $done[] = $return->number;
            } catch (ValidationException $e) {
                $failures[$return->number] = collect($e->errors())->flatten()->first();
            }
        }

        $message = $done ? count($done).' retur difinalisasi ('.implode(', ', $done).').' : 'Tidak ada retur yang difinalisasi.';
        if ($failures) {
            $message .= ' '.count($failures).' dilewati.';
        }

        return ['type' => $done ? ($failures ? 'warning' : 'success') : 'error', 'message' => $message, 'failures' => $failures];
    }

    public function receivedMessage(SalesReturn $return): string
    {
        $damaged = (int) $return->items()->sum('qty_damaged') + (int) $return->items()->sum('qty_packaging_damaged');

        return ($return->movement
            ? "Retur {$return->number} difinalisasi. Barang layak jual masuk stok lewat {$return->movement->number}."
            : "Retur {$return->number} difinalisasi. Tidak ada barang layak jual, jadi stok tidak bertambah.")
            .($damaged ? " {$damaged} barang rusak / kemasan rusak masuk Stok Rusak." : '');
    }

    /**
     * Ubah status jadi Diterima dan catat Barang Masuk untuk qty layak jual.
     * Barang rusak masuk Stok Rusak gudang (terpisah dari stok jual).
     *
     * @throws ValidationException
     */
    public function post(Request $request, SalesReturn $return, StockService $stock): void
    {
        DB::transaction(function () use ($request, $return, $stock) {
            $return = SalesReturn::whereKey($return->id)->lockForUpdate()->firstOrFail();

            if ($return->isFinal()) {
                throw ValidationException::withMessages(['return' => "{$return->number} sudah difinalisasi sebelumnya."]);
            }

            $return->load(['order', 'items.location', 'items.variant']);

            // Baris lama (sebelum ada tahap Barang Datang) hanya punya kondisi: jumlah datang = jumlah kondisinya.
            $return->items->each(function ($item) {
                $checked = $item->qty_good + $item->qty_packaging_damaged + $item->qty_damaged;
                if ($item->qty_received === 0 && $checked > 0) {
                    $item->forceFill(['qty_received' => $checked])->saveQuietly();
                }
            });

            if ($return->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Belum ada barang di retur ini.']);
            }

            // Kondisi tiap barang harus sudah diisi lengkap (hasil inspeksi): layak jual + kemasan rusak + rusak = yang datang.
            $unchecked = $return->items->first(fn ($item) => $item->qty_good + $item->qty_packaging_damaged + $item->qty_damaged !== $item->qty_received || blank($item->reason));
            if ($unchecked) {
                throw ValidationException::withMessages(['items' => "{$unchecked->variant?->sku}: kondisi barang belum diisi lengkap. Lakukan Inspeksi dulu (layak jual + kemasan rusak + rusak harus sama dengan jumlah yang datang)."]);
            }

            $this->ensureNotReturnedTwice($return);

            $lines = $return->items->where('qty_good', '>', 0);

            $inactive = $lines->first(fn ($item) => $item->location && (! $item->location->is_active || $item->location->warehouse_id !== $return->warehouse_id));
            if ($inactive) {
                throw ValidationException::withMessages(['items' => "Lokasi {$inactive->location->code} sudah nonaktif atau bukan di gudang ini. Ubah lokasinya dulu."]);
            }

            $movement = null;

            if ($lines->isNotEmpty()) {
                $movement = $stock->record([
                    'type' => 'in',
                    'warehouse_id' => $return->warehouse_id,
                    'movement_date' => $return->return_date->toDateString(),
                    'reference' => $return->number,
                    'notes' => trim("Retur dari {$return->sender_name}".($return->order ? " · {$return->order->number}" : '').($return->tracking_number ? " · resi {$return->tracking_number}" : '')),
                    'created_by' => $request->user()->id,
                ], $lines->map(fn ($item) => [
                    'product_variant_id' => $item->product_variant_id,
                    'to_location_id' => $item->warehouse_location_id,
                    'qty' => $item->qty_good,
                    'notes' => $item->reasonLabel().($item->isOutsideOrder() ? ' · di luar pesanan' : ''),
                ])->values()->all());
            }

            // Barang rusak dan kemasan rusak masuk stok rusak gudang, terpisah dari stok jual (keputusan Ega: kemasan rusak ikut).
            app(DamagedStockService::class)->receive($return, 'return', $return->warehouse_id, $return->return_date->toDateString(), $return->number,
                $return->items->flatMap(fn ($item) => [
                    ['product_variant_id' => $item->product_variant_id, 'qty' => $item->qty_damaged, 'notes' => trim("Retur dari {$return->sender_name} · {$item->reasonLabel()}")],
                    ['product_variant_id' => $item->product_variant_id, 'qty' => $item->qty_packaging_damaged, 'notes' => trim("Retur dari {$return->sender_name} · kemasan rusak · {$item->reasonLabel()}")],
                ])->values()->all(), $request->user()->id);

            // Barang yang tidak ada di paket dicatat sebagai barang hilang untuk laporan.
            foreach ($return->items->where('qty_missing', '>', 0) as $item) {
                LostItem::create([
                    'warehouse_id' => $return->warehouse_id,
                    'product_variant_id' => $item->product_variant_id,
                    'source' => 'return',
                    'source_id' => $return->id,
                    'reference' => $return->number,
                    'lost_date' => $return->return_date->toDateString(),
                    'qty' => $item->qty_missing,
                    'notes' => trim('Tidak ada di paket retur'.($return->order ? " · {$return->order->number}" : '')),
                    'created_by' => $request->user()->id,
                ]);
            }

            $return->update([
                'status' => 'received',
                'stock_movement_id' => $movement?->id,
                'received_by' => $request->user()->id,
                'received_at' => now(),
                // Jalan pintas satu langkah (tanpa tahap inspeksi terpisah): yang memfinalisasi dianggap pemeriksa.
                'inspected_by' => $return->inspected_by ?? $request->user()->id,
                'inspected_at' => $return->inspected_at ?? now(),
            ]);
        });

        $return->refresh()->load('movement');
    }

    /**
     * Cek ulang saat diterima: jumlah retur ini + retur lain yang sudah diterima tidak boleh
     * melebihi jumlah yang dikirim. Draft otomatis Shopee/TikTok bisa tumpang tindih dengan
     * retur manual, jadi tanpa cek ini stok bisa bertambah dua kali.
     */
    public function ensureNotReturnedTwice(SalesReturn $return): void
    {
        if (! $return->sales_order_id) {
            return;
        }

        // Kunci pesanan supaya dua retur dari pesanan yang sama tidak diterima bersamaan.
        SalesOrder::withoutGlobalScopes()->whereKey($return->sales_order_id)->lockForUpdate()->first();

        $orderItems = SalesOrderItem::whereIn('id', $return->items->pluck('sales_order_item_id')->filter()->unique())
            ->with('variant:id,sku')->get()->keyBy('id');
        $received = SalesReturn::returnedQty($orderItems->keys()->all(), $return->id, true);

        foreach ($return->items->groupBy('sales_order_item_id') as $orderItemId => $rows) {
            $orderItem = $orderItems->get($orderItemId);
            if (! $orderItem) {
                continue;
            }

            $qty = $rows->sum(fn ($item) => $item->qty_received + $item->qty_missing);
            $done = $received[$orderItemId] ?? 0;

            if ($qty + $done > $orderItem->qty) {
                $left = max($orderItem->qty - $done, 0);

                throw ValidationException::withMessages(['items' => "{$orderItem->variant?->sku}: dikirim {$orderItem->qty}, sudah diterima di retur lain {$done}, jadi sisa yang bisa diretur {$left}. Ubah jumlah di retur ini dulu."]);
            }
        }
    }

    /**
     * Ganti semua baris retur. Foto lama yang tetap dipakai dibawa ke baris baru,
     * foto yang dihapus/diganti dibuang dari storage setelah commit.
     *
     * @param  array<int, array<string, mixed>>  $items  indeks = indeks baris di form
     */
    public function fillItems(Request $request, SalesReturn $return, array $items): void
    {
        $oldPhotos = $return->items()->whereNotNull('photo_path')->pluck('photo_path');
        $return->items()->delete();

        $kept = [];

        foreach ($items as $index => $row) {
            if ($request->hasFile("items.{$index}.photo")) {
                $row['photo_path'] = $request->file("items.{$index}.photo")->store("returns/{$return->id}", 'public');
            } elseif ($row['photo_path'] && $oldPhotos->contains($row['photo_path'])) {
                $kept[] = $row['photo_path'];
            } else {
                $row['photo_path'] = null;
            }

            $return->items()->create($row);
        }

        $removed = $oldPhotos->diff($kept)->values()->all();
        if ($removed) {
            DB::afterCommit(fn () => Storage::disk('public')->delete($removed));
        }
    }

    /**
     * Data pesanan untuk form retur: barang yang dikirim beserta sisa yang masih
     * bisa diretur (dikurangi retur lain, draft maupun diterima).
     *
     * @return array<string, mixed>
     */
    public function orderPayload(SalesOrder $order, ?int $exceptReturnId = null): array
    {
        $order->loadMissing(['items.variant.product', 'items.bundleLine.bundle', 'returns']);
        $returned = SalesReturn::returnedQty($order->items->pluck('id')->all(), $exceptReturnId);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'url' => Frontend::url('sales.orders.show', $order),
            'customer_name' => $order->customer_name,
            'channel_name' => $order->channel_name,
            'external_number' => $order->external_number,
            'tracking_number' => $order->tracking_number,
            'warehouse_id' => $order->warehouse_id,
            'shipped_at' => $order->shipped_at?->format('d/m/Y'),
            'returns' => $order->returns->where('id', '!=', $exceptReturnId)->pluck('number')->values()->all(),
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'sku' => $item->variant->sku,
                'barcode' => $item->variant->barcode,
                'label' => $item->variant->displayName(),
                'bundle' => $item->bundleLine ? $item->bundleLine->bundle->sku.' · '.$item->bundleLine->bundle->name : null,
                'shipped' => $item->qty,
                'returned' => $returned[$item->id] ?? 0,
                'remaining' => max($item->qty - ($returned[$item->id] ?? 0), 0),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formData(?SalesReturn $return = null): array
    {
        $warehouses = Warehouse::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($return, fn ($q) => $q->orWhere('id', $return->warehouse_id)))
            ->orderBy('code')
            ->get();

        return [
            'warehouses' => $warehouses,
            'reasons' => SalesReturn::REASONS,
            'locations' => WarehouseLocation::query()
                ->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'warehouse_id', 'code'])
                ->map(fn ($location) => ['id' => $location->id, 'warehouse_id' => $location->warehouse_id, 'code' => $location->code])
                ->values(),
            'variants' => ProductVariant::query()
                ->with('product:id,name')
                ->where(fn ($q) => $q->where('is_active', true)->when($return, fn ($q) => $q->orWhereIn('id', $return->items()->select('product_variant_id'))))
                ->orderBy('sku')
                ->get()
                ->map(fn ($variant) => ['id' => $variant->id, 'sku' => $variant->sku, 'barcode' => $variant->barcode, 'aliases' => Barcodes::aliasesOf($variant->id), 'label' => $variant->displayName()])
                ->values(),
            // Lokasi tetap SKU per gudang: bin baris terisi otomatis saat barang dipilih (format sama dengan form Penerimaan).
            'defaults' => app(FixedBins::class)->forForm($warehouses->pluck('id')->all()),
        ];
    }

    /**
     * @return array{header: array<string, mixed>, items: array<int, array<string, mixed>>}
     */
    /**
     * Tahap form: 'arrival' (tahap 1, hanya jumlah yang datang), 'inspection' (tahap 2, kondisi per barang),
     * atau null = form satu langkah lama (Blade / Android: kondisi langsung diisi, jumlah datang dihitung).
     */
    public static function stage(Request $request): ?string
    {
        $stage = $request->input('stage');

        return in_array($stage, ['arrival', 'inspection'], true) ? $stage : null;
    }

    public function validated(Request $request, ?SalesReturn $return = null): array
    {
        $warehouseId = $request->integer('warehouse_id');
        $fromOrder = $request->input('source', 'order') === 'order';
        $stage = self::stage($request);

        $data = $request->validate([
            'source' => ['required', Rule::in(array_keys(SalesReturn::SOURCES))],
            'sales_order_id' => [Rule::requiredIf($fromOrder), 'nullable', 'integer', Rule::exists('sales_orders', 'id')->where('status', 'shipped'), new AccessibleRecord(SalesOrder::class)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')
                ->where(fn ($q) => $q->where('is_active', true)->when($return, fn ($q) => $q->orWhere('id', $return->warehouse_id))), new AccessibleRecord(Warehouse::class)],
            'return_date' => ['required', 'date', 'before_or_equal:today'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'sender_name' => [Rule::requiredIf(! $fromOrder), 'nullable', 'string', 'max:150'],
            'sender_phone' => ['nullable', 'string', 'max:30'],
            'channel_name' => ['nullable', 'string', 'max:100'],
            'external_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            // Retur pesanan: baris tanpa sales_order_item_id = barang di luar pesanan (kelebihan / barang lain).
            'items.*.sales_order_item_id' => ['nullable', 'integer'],
            'items.*.product_variant_id' => ['required_without:items.*.sales_order_item_id', 'nullable', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.qty_received' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.qty_good' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.qty_packaging_damaged' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.qty_damaged' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.qty_missing' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.warehouse_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouseId)->where('is_active', true)],
            'items.*.reason' => ['nullable', Rule::in(array_keys(SalesReturn::REASONS))],
            'items.*.photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'items.*.photo_path' => ['nullable', 'string', 'max:255'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'sales_order_id.required' => 'Scan resi atau no. pesanan dulu untuk memilih pesanannya.',
            'sales_order_id.exists' => 'Pesanan tidak ditemukan atau belum dikirim.',
            'sender_name.required' => 'Isi nama pengirim retur.',
            'return_date.before_or_equal' => 'Tanggal retur tidak boleh di masa depan.',
            'items.*.warehouse_location_id.exists' => 'Lokasi bin harus lokasi aktif di gudang yang dipilih.',
            'items.*.photo.mimes' => 'Foto harus JPG, PNG atau WEBP.',
            'items.*.photo.max' => 'Foto maksimal 5 MB.',
            'items.*.product_variant_id.required_without' => 'Pilih barangnya.',
        ], [
            'warehouse_id' => 'gudang',
            'return_date' => 'tanggal retur',
            'tracking_number' => 'no. resi retur',
            'sender_name' => 'nama pengirim',
            'sender_phone' => 'telepon pengirim',
            'channel_name' => 'channel',
            'external_number' => 'no. pesanan / referensi',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.qty_received' => 'jumlah datang',
            'items.*.qty_good' => 'jumlah layak jual',
            'items.*.qty_packaging_damaged' => 'jumlah kemasan rusak',
            'items.*.qty_damaged' => 'jumlah rusak',
            'items.*.qty_missing' => 'jumlah hilang',
            'items.*.warehouse_location_id' => 'lokasi bin',
            'items.*.reason' => 'alasan',
            'items.*.photo' => 'foto',
            'items.*.notes' => 'keterangan',
        ]);

        $rows = collect($data['items'])->map(function ($row) use ($stage) {
            // Tahap 1 hanya mencatat jumlah yang datang; kondisi diisi saat inspeksi.
            $good = $stage === 'arrival' ? 0 : (int) ($row['qty_good'] ?? 0);
            $packaging = $stage === 'arrival' ? 0 : (int) ($row['qty_packaging_damaged'] ?? 0);
            $damaged = $stage === 'arrival' ? 0 : (int) ($row['qty_damaged'] ?? 0);

            return [
                'sales_order_item_id' => filled($row['sales_order_item_id'] ?? null) ? (int) $row['sales_order_item_id'] : null,
                'product_variant_id' => filled($row['product_variant_id'] ?? null) ? (int) $row['product_variant_id'] : null,
                // Form lama (satu langkah) tidak mengirim jumlah datang: dihitung dari kondisi yang diisi.
                'qty_received' => $stage === null ? $good + $packaging + $damaged : (int) ($row['qty_received'] ?? 0),
                'qty_good' => $good,
                'qty_packaging_damaged' => $packaging,
                'qty_damaged' => $damaged,
                'qty_missing' => $stage === 'arrival' ? 0 : (int) ($row['qty_missing'] ?? 0),
                'warehouse_location_id' => filled($row['warehouse_location_id'] ?? null) ? (int) $row['warehouse_location_id'] : null,
                'reason' => $row['reason'] ?? null,
                'photo_path' => $row['photo_path'] ?? null,
                'notes' => $row['notes'] ?? null,
            ];
        });

        // Jumlah satu baris = yang datang + yang hilang (seharusnya ikut tapi tidak ada di paket).
        $total = fn (array $row) => $row['qty_received'] + $row['qty_missing'];

        if ($stage === 'inspection') {
            $mismatch = $rows->search(fn ($row) => $row['qty_received'] !== $row['qty_good'] + $row['qty_packaging_damaged'] + $row['qty_damaged']);
            if ($mismatch !== false) {
                throw ValidationException::withMessages(["items.{$mismatch}.qty_good" => "Layak jual + kemasan rusak + rusak harus sama dengan jumlah yang datang ({$rows[$mismatch]['qty_received']})."]);
            }
        }

        $order = $fromOrder ? SalesOrder::with('items')->findOrFail($data['sales_order_id']) : null;

        if ($order) {
            // Baris pesanan yang tidak diisi jumlahnya berarti barang itu tidak ikut kembali.
            $rows = $rows->filter(fn ($row) => $total($row) > 0);

            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['items' => $stage === 'arrival' ? 'Isi jumlah yang datang minimal untuk satu barang.' : 'Isi jumlah layak jual, rusak atau hilang minimal untuk satu barang.']);
            }

            $orderItems = $order->items->keyBy('id');
            $returned = SalesReturn::returnedQty($orderItems->keys()->all(), $return?->id);
            $taken = [];

            foreach ($rows as $index => $row) {
                // Barang di luar pesanan (kelebihan kiriman / barang lain di paket): tidak dibatasi jumlah
                // pesanan dan tidak mengurangi sisa retur, tapi tetap masuk stok saat diterima.
                if ($row['sales_order_item_id'] === null) {
                    if ($row['qty_missing'] > 0) {
                        throw ValidationException::withMessages(["items.{$index}.qty_missing" => 'Barang di luar pesanan tidak bisa dicatat hilang; isi layak jual atau rusak saja.']);
                    }

                    continue;
                }

                $orderItem = $orderItems->get($row['sales_order_item_id']);

                if (! $orderItem) {
                    throw ValidationException::withMessages(["items.{$index}.qty_good" => 'Barang ini bukan bagian dari pesanan '.$order->number.'.']);
                }

                $taken[$orderItem->id] = ($taken[$orderItem->id] ?? 0) + $total($row);
                $remaining = $orderItem->qty - ($returned[$orderItem->id] ?? 0);

                if ($taken[$orderItem->id] > $remaining) {
                    $field = $stage === 'arrival' ? 'qty_received' : 'qty_good';
                    throw ValidationException::withMessages(["items.{$index}.{$field}" => "Melebihi jumlah yang bisa diretur: dikirim {$orderItem->qty}".(($returned[$orderItem->id] ?? 0) ? ", sudah diretur {$returned[$orderItem->id]}" : '').'.']);
                }

                $rows[$index] = [...$row, 'product_variant_id' => $orderItem->product_variant_id];
            }
        } else {
            $empty = $rows->search(fn ($row) => $total($row) === 0);
            if ($empty !== false) {
                throw ValidationException::withMessages(["items.{$empty}.".($stage === 'arrival' ? 'qty_received' : 'qty_good') => $stage === 'arrival' ? 'Isi jumlah yang datang.' : 'Isi jumlah layak jual, rusak atau hilang.']);
            }

            $rows = $rows->map(fn ($row) => [...$row, 'sales_order_item_id' => null]);
        }

        // Baris yang isinya hanya barang hilang otomatis beralasan "Tidak ada di paket".
        $rows = $rows->map(fn ($row) => blank($row['reason']) && $row['qty_received'] === 0 && $row['qty_missing'] > 0 ? [...$row, 'reason' => 'missing'] : $row);

        // Alasan wajib saat kondisi diisi (inspeksi / form satu langkah); saat barang datang boleh kosong dulu.
        if ($stage !== 'arrival') {
            $noReason = $rows->search(fn ($row) => blank($row['reason']));
            if ($noReason !== false) {
                throw ValidationException::withMessages(["items.{$noReason}.reason" => 'Pilih alasan retur.']);
            }
        }

        // Lokasi bin hanya berarti untuk barang layak jual yang masuk stok.
        $rows = $rows->map(fn ($row) => $row['qty_good'] > 0 ? $row : [...$row, 'warehouse_location_id' => null]);

        $header = [
            'source' => $fromOrder ? 'order' : 'manual',
            'sales_order_id' => $order?->id,
            'warehouse_id' => (int) $data['warehouse_id'],
            'return_date' => $data['return_date'],
            'tracking_number' => filled($data['tracking_number'] ?? null) ? trim($data['tracking_number']) : $order?->tracking_number,
            'notes' => $data['notes'] ?? null,
        ];

        // Retur dari pesanan memakai data pembeli dari pesanannya.
        $header += $order ? [
            'sender_name' => $order->customer_name,
            'sender_phone' => $order->customer_phone,
            'channel_name' => $order->channel_name,
            'external_number' => $order->external_number,
        ] : [
            'sender_name' => trim($data['sender_name']),
            'sender_phone' => $data['sender_phone'] ?? null,
            'channel_name' => $data['channel_name'] ?? null,
            'external_number' => $data['external_number'] ?? null,
        ];

        return ['header' => $header, 'items' => $rows->all()];
    }
}
