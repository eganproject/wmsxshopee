<?php

namespace App\Support\Inventory;

use App\Models\Carton;
use App\Models\CartonEvent;
use App\Models\GoodsReceipt;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Services\StockService;
use App\Support\Frontend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Koli berlabel: dibuat saat penerimaan diterima (gudang bermode koli dengan label),
 * diambil sebagian / dipindah rak dari halaman Koli (web & Android), dan diimpor
 * dari sistem lama. Stok selalu pcs di tabel stocks; koli hanya mencatat isi
 * koli mana yang masih utuh. Dipakai Blade, API Next.js dan controller Android.
 */
class Cartons
{
    public const PER_PAGE = 30;

    /** Kode koli impor / scan: huruf, angka, titik, strip, garis bawah dan garis miring. */
    public const CODE_PATTERN = '/^[A-Za-z0-9._\/-]{3,60}$/';

    public static function query(Request $request): Builder
    {
        return Carton::query()
            ->with(['variant.product', 'location', 'warehouse', 'receipt'])
            ->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('variant'), fn ($q) => $q->where('product_variant_id', $request->integer('variant')))
            ->when($request->filled('receipt'), fn ($q) => $q->where('goods_receipt_id', $request->integer('receipt')))
            ->when($request->filled('transfer'), fn ($q) => $q->where('warehouse_transfer_id', $request->integer('transfer')))
            ->when($request->filled('location'), fn ($q) => $q->where('warehouse_location_id', $request->integer('location')))
            ->when($request->input('status') === 'active', fn ($q) => $q->active())
            ->when($request->filled('status') && $request->input('status') !== 'active', fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim((string) $request->string('search'));
                $q->where(fn ($w) => $w->where('code', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', "%{$search}%"))
                    ->orWhereHas('location', fn ($l) => $l->where('code', 'like', "%{$search}%")));
            })
            ->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'warehouse', 'variant', 'receipt', 'transfer', 'location']);
    }

    /**
     * Buat baris koli untuk penerimaan yang baru diterima. Mode cetak: kode nomor
     * penerimaan + urutan; mode scan: kode yang discan petugas (carton_codes).
     * Gudang simpan pcs: koli langsung Dipecah (isinya jadi stok pcs di bin).
     * Panggil di dalam transaksi posting.
     *
     * @return Collection<int, Carton>
     */
    public static function createForReceipt(GoodsReceipt $receipt, int $userId): Collection
    {
        if (! $receipt->labelsCartons()) {
            return collect();
        }

        $receipt->loadMissing('items');
        $whole = $receipt->storesWholeCartons();
        // Putaway terpisah: koli utuh menunggu di Area Terima sampai discan ke rak.
        $staged = $receipt->stagesPutaway();
        $area = $staged ? $receipt->warehouse->receivingArea() : null;
        $sequence = 0;
        $created = collect();

        foreach ($receipt->items as $item) {
            if (! $item->isCarton()) {
                continue;
            }
            foreach (array_values($item->carton_qtys ?? []) as $j => $qty) {
                $qty = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }
                $sequence++;
                $code = $receipt->scansCartons() ? trim((string) ($item->carton_codes[$j] ?? '')) : Carton::makeCode($receipt->number, $sequence);
                if ($code === '') {
                    $code = Carton::makeCode($receipt->number, $sequence);
                }

                $carton = Carton::create([
                    'code' => $code,
                    'warehouse_id' => $receipt->warehouse_id,
                    'product_variant_id' => $item->product_variant_id,
                    'warehouse_location_id' => $staged ? $area->id : $item->warehouse_location_id,
                    'goods_receipt_id' => $receipt->id,
                    'goods_receipt_item_id' => $item->id,
                    'qty_initial' => $qty,
                    'qty_current' => $whole ? $qty : 0,
                    'status' => $whole ? ($staged ? 'pending' : 'stored') : 'broken_down',
                    'source' => 'receipt',
                    'reference' => $receipt->number,
                    'received_at' => now(),
                    'created_by' => $userId,
                ]);
                $at = $staged ? $area->id : $item->warehouse_location_id;
                self::event($carton, 'received', $qty, null, $at, $receipt->number, $staged ? 'Menunggu putaway di Area Terima' : null, $userId);
                if (! $whole) {
                    self::event($carton, 'broken_down', -$qty, $at, $at, $receipt->number, 'Isi koli jadi stok pcs di bin', $userId);
                }
                $created->push($carton);
            }
        }

        return $created;
    }

    /**
     * Koli berlabel dari baris pcs transfer yang diterima di gudang berlabel koli: kode
     * nomor transfer + urutan (mode cetak) atau kode yang discan (mode scan). Gudang
     * berputaway terpisah: koli utuh menunggu di Area Terima; gudang simpan pcs: koli
     * langsung Dipecah. Panggil di dalam transaksi terima; mengembalikan urutan terakhir.
     *
     * @param  list<int|string>  $qtys
     * @param  list<string>  $codes
     */
    public static function createForTransferItem(WarehouseTransfer $transfer, WarehouseTransferItem $item, Warehouse $to, ?int $location, array $qtys, array $codes, int $sequence, ?int $userId): int
    {
        $whole = $to->storesWholeCartons();
        $staged = $to->stagesPutaway();
        $scan = $to->carton_label === 'scan';

        foreach (array_values($qtys) as $j => $qty) {
            $qty = (int) $qty;
            if ($qty <= 0) {
                continue;
            }
            $sequence++;
            $code = $scan ? trim((string) ($codes[$j] ?? '')) : '';
            if ($code === '') {
                $code = Carton::makeCode($transfer->number, $sequence);
            }

            $carton = Carton::create([
                'code' => $code,
                'warehouse_id' => $to->id,
                'product_variant_id' => $item->product_variant_id,
                'warehouse_location_id' => $location,
                'warehouse_transfer_id' => $transfer->id,
                'warehouse_transfer_item_id' => $item->id,
                'qty_initial' => $qty,
                'qty_current' => $whole ? $qty : 0,
                'status' => $whole ? ($staged ? 'pending' : 'stored') : 'broken_down',
                'source' => 'transfer',
                'reference' => $transfer->number,
                'received_at' => now(),
                'created_by' => $userId,
            ]);
            self::event($carton, 'received', $qty, null, $location, $transfer->number, $staged ? 'Tiba lewat transfer, menunggu putaway di Area Terima' : 'Tiba lewat transfer', $userId);
            if (! $whole) {
                self::event($carton, 'broken_down', -$qty, $location, $location, $transfer->number, 'Isi koli jadi stok pcs', $userId);
            }
        }

        return $sequence;
    }

    /**
     * Ambil sebagian isi koli (mis. untuk picking atau dipecah ke bin). Hanya
     * mengubah isi koli; stok pcs tidak berubah karena masih di bin yang sama.
     *
     * @throws ValidationException
     */
    public static function take(Carton $carton, int $qty, ?string $notes, int $userId): Carton
    {
        return DB::transaction(function () use ($carton, $qty, $notes, $userId) {
            $carton = Carton::withoutGlobalScope('warehouse_access')->whereKey($carton->id)->lockForUpdate()->firstOrFail();

            if (! $carton->isActive()) {
                throw ValidationException::withMessages(['qty' => "Koli {$carton->code} sudah {$carton->statusLabel()}, isinya tidak bisa diambil lagi."]);
            }
            if ($qty < 1 || $qty > $carton->qty_current) {
                throw ValidationException::withMessages(['qty' => "Jumlah yang diambil harus 1 sampai {$carton->qty_current} (isi koli sekarang)."]);
            }

            $after = $carton->qty_current - $qty;
            $carton->update(['qty_current' => $after, 'status' => $after === 0 ? 'empty' : 'opened']);
            self::event($carton, $after === 0 ? 'emptied' : 'taken', -$qty, $carton->warehouse_location_id, null, null, $notes, $userId);

            return $carton;
        });
    }

    /**
     * Pindahkan koli utuh ke rak lain: isi koli ikut pindah sebagai Transfer Lokasi
     * (stok pcs berpindah bin), lalu lokasi koli diperbarui.
     *
     * @throws ValidationException
     */
    public static function move(Carton $carton, WarehouseLocation $to, int $userId, ?StockService $stock = null, ?string $notes = null): StockMovement
    {
        $stock ??= app(StockService::class);

        return DB::transaction(function () use ($carton, $to, $userId, $stock, $notes) {
            $carton = Carton::withoutGlobalScope('warehouse_access')->whereKey($carton->id)->lockForUpdate()->firstOrFail();

            if (! $carton->isActive()) {
                throw ValidationException::withMessages(['to_location_id' => "Koli {$carton->code} sudah {$carton->statusLabel()}, tidak bisa dipindah."]);
            }
            if ($to->warehouse_id !== $carton->warehouse_id) {
                throw ValidationException::withMessages(['to_location_id' => "Rak {$to->code} bukan di gudang koli ini."]);
            }
            if (! $to->is_active) {
                throw ValidationException::withMessages(['to_location_id' => "Rak {$to->code} nonaktif."]);
            }
            if ($to->id === $carton->warehouse_location_id) {
                throw ValidationException::withMessages(['to_location_id' => "Koli sudah berada di rak {$to->code}."]);
            }

            $from = $carton->warehouse_location_id;
            $movement = $stock->record([
                'type' => 'transfer',
                'warehouse_id' => $carton->warehouse_id,
                'movement_date' => now()->toDateString(),
                'reference' => $carton->code,
                'notes' => trim("Pindah koli {$carton->code}".($notes ? " · {$notes}" : '')),
                'created_by' => $userId,
            ], [[
                'product_variant_id' => $carton->product_variant_id,
                'from_location_id' => $from,
                'to_location_id' => $to->id,
                'qty' => $carton->qty_current,
                'notes' => "Koli {$carton->code}",
            ]]);

            $wasPending = $carton->status === 'pending';
            // Koli dari Area Terima yang discan ke rak: putaway selesai, status jadi Di rak.
            $carton->update(['warehouse_location_id' => $to->id, 'status' => $wasPending ? 'stored' : $carton->status]);
            self::event($carton, $wasPending ? 'putaway' : 'moved', 0, $from, $to->id, $movement->number, $notes, $userId);

            return $movement;
        });
    }

    public static function event(Carton $carton, string $type, int $delta, ?int $from, ?int $to, ?string $reference, ?string $notes, ?int $userId): CartonEvent
    {
        return $carton->events()->create([
            'type' => $type,
            'qty_delta' => $delta,
            'qty_after' => $carton->qty_current,
            'from_location_id' => $from,
            'to_location_id' => $to,
            'reference' => $reference,
            'notes' => $notes,
            'user_id' => $userId,
            'created_at' => now(),
        ]);
    }

    // ---- Payload bersama (API Next.js, Android, Blade) -----------------------

    /** @return array<string, mixed> */
    public static function row(Carton $carton, ?User $user = null): array
    {
        $carton->loadMissing(['variant.product', 'location', 'warehouse', 'receipt', 'transfer' => fn ($q) => $q->withoutGlobalScope('warehouse_access')]);

        return [
            'id' => $carton->id,
            'code' => $carton->code,
            'sku' => $carton->variant->sku,
            'name' => $carton->variant->fullName(),
            'variant_id' => $carton->product_variant_id,
            'warehouse' => ['id' => $carton->warehouse_id, 'code' => $carton->warehouse->code, 'name' => $carton->warehouse->name],
            'location' => $carton->location ? ['id' => $carton->location->id, 'code' => $carton->location->code] : null,
            'qty_initial' => $carton->qty_initial,
            'qty_current' => $carton->qty_current,
            'status' => ['key' => $carton->status, 'label' => $carton->statusLabel(), 'color' => $carton->statusColor(), 'hint' => Carton::STATUSES[$carton->status]['hint'] ?? ''],
            'source' => $carton->sourceLabel(),
            'reference' => $carton->reference,
            'receipt' => $carton->receipt ? ['id' => $carton->receipt->id, 'number' => $carton->receipt->number, 'url' => $user?->can('receipts.view') ? Frontend::url('inventory.receipts.show', $carton->receipt) : null] : null,
            'received_at' => $carton->received_at?->format('d/m/Y H:i'),
            'transfer' => $carton->warehouse_transfer_id && $carton->transfer
                ? ['id' => $carton->transfer->id, 'number' => $carton->transfer->number, 'url' => $user?->can('inventory.view') ? Frontend::url('inventory.transfers.show', $carton->transfer) : null] : null,
            'is_active' => $carton->isActive(),
            'url' => Frontend::url('cartons.qr', ['code' => $carton->code]),
            'qr_url' => $carton->qrUrl(),
        ];
    }

    /** Detail + riwayat koli untuk halaman QR. */
    public static function detail(Carton $carton, User $user): array
    {
        $carton->load(['events.fromLocation:id,code', 'events.toLocation:id,code', 'events.user:id,name', 'creator:id,name']);
        $canManage = $user->can('cartons.manage');

        return [
            'carton' => [...self::row($carton, $user), 'notes' => $carton->notes, 'creator' => $carton->creator?->name, 'created_at' => $carton->created_at?->format('d/m/Y H:i')],
            'events' => $carton->events->map(fn (CartonEvent $e) => [
                'id' => $e->id,
                'at' => $e->created_at?->format('d/m/Y H:i'),
                'type' => ['key' => $e->type, 'label' => $e->typeLabel(), 'color' => $e->typeColor()],
                'qty_delta' => $e->qty_delta,
                'qty_after' => $e->qty_after,
                'from' => $e->fromLocation?->code,
                'to' => $e->toLocation?->code,
                'reference' => $e->reference,
                'notes' => $e->notes,
                'user' => $e->user?->name,
            ])->values(),
            'locations' => $canManage && $carton->isActive()
                ? WarehouseLocation::query()->where('warehouse_id', $carton->warehouse_id)->where('is_active', true)->orderBy('code')->get(['id', 'code'])->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values()
                : [],
            'can' => [
                'take' => $canManage && $carton->isActive(),
                'move' => $canManage && $carton->isActive(),
                'print' => $canManage,
            ],
            'urls' => [
                'list' => Frontend::url('inventory.cartons.index', ['warehouse' => $carton->warehouse_id]),
                'labels' => $canManage ? route('labels.cartons', ['cartons' => [$carton->id]]) : null,
                'stock_card' => $user->can('inventory.view') ? Frontend::url('inventory.stock-card.index', ['variant' => $carton->product_variant_id, 'warehouse' => $carton->warehouse_id]) : null,
                'bin' => $carton->location && $user->can('areas.view') ? Frontend::url('areas.bin', ['code' => $carton->location->code, 'w' => $carton->warehouse_id]) : null,
            ],
        ];
    }

    /**
     * Stok "lepas" (di luar koli ber-QR) per SKU per bin di satu gudang: stok bin dikurangi
     * isi koli aktif (menunggu putaway / di rak / dibuka) yang tercatat di bin itu. Hanya
     * pasangan SKU-bin yang punya koli aktif yang dikembalikan; SKU-bin lain seluruhnya lepas.
     *
     * Dipakai Transfer Antar Gudang: baris pcs tanpa scan koli hanya boleh mengambil stok
     * lepas; isi koli ber-QR harus dikirim dengan scan QR koli (baris koli utuh).
     *
     * @return Collection<string, array{variant_id: int, location_id: ?int, stock: int, carton_pcs: int, cartons: int, loose: int}> kunci "variant:location"
     */
    public static function looseByLocation(int $warehouseId): Collection
    {
        $cartons = Carton::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $warehouseId)
            ->active()
            ->groupBy('product_variant_id', 'warehouse_location_id')
            ->selectRaw('product_variant_id, warehouse_location_id, SUM(qty_current) as pcs, COUNT(*) as cartons')
            ->get();

        if ($cartons->isEmpty()) {
            return collect();
        }

        $stocks = Stock::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_variant_id', $cartons->pluck('product_variant_id')->unique()->all())
            ->groupBy('product_variant_id', 'warehouse_location_id')
            ->selectRaw('product_variant_id, warehouse_location_id, SUM(qty) as qty')
            ->get()
            ->keyBy(fn ($s) => $s->product_variant_id.':'.($s->warehouse_location_id ?? ''));

        return $cartons->mapWithKeys(function ($row) use ($stocks) {
            $key = $row->product_variant_id.':'.($row->warehouse_location_id ?? '');
            $stock = (int) ($stocks[$key]->qty ?? 0);
            $pcs = (int) $row->pcs;

            return [$key => [
                'variant_id' => (int) $row->product_variant_id,
                'location_id' => $row->warehouse_location_id ? (int) $row->warehouse_location_id : null,
                'stock' => $stock,
                'carton_pcs' => $pcs,
                'cartons' => (int) $row->cartons,
                'loose' => max(0, $stock - $pcs),
            ]];
        });
    }

    /** Ringkasan koli per gudang untuk kartu di daftar. */
    public static function summary(?int $warehouseId): array
    {
        $base = Carton::query()->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId));

        return [
            'stored' => (clone $base)->where('status', 'stored')->count(),
            'opened' => (clone $base)->where('status', 'opened')->count(),
            'pcs' => (int) (clone $base)->active()->sum('qty_current'),
            'no_bin' => (clone $base)->active()->whereNull('warehouse_location_id')->count(),
        ];
    }

    /** Pilihan filter untuk halaman daftar. */
    public static function filterOptions(): array
    {
        return [
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->values(),
            'statuses' => [
                ['value' => 'active', 'label' => 'Masih berisi'],
                ...collect(Carton::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values()->all(),
            ],
        ];
    }
}
