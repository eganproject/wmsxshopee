<?php

namespace App\Services;

use App\Models\Bundle;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderPick;
use App\Models\Stock;
use App\Models\WarehouseLocation;
use App\Support\PickPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur pesanan penjualan: konfirmasi (cadangkan stok), picking (tentukan bin),
 * kemas, kirim (stok keluar lewat StockService) dan batal (lepas cadangan).
 *
 * Cadangan stok tidak disimpan di tabel terpisah: dihitung dari baris pesanan
 * berstatus dikonfirmasi/diambil/dikemas, jadi selalu sinkron dengan status.
 */
class SalesOrderService
{
    /** Tanda Tahan QC ikut hilang saat pesanan kembali ke draft atau dibatalkan. */
    private const QC_HOLD_CLEARED = ['qc_hold_reason' => null, 'qc_held_at' => null, 'qc_held_by' => null];

    public function __construct(private StockService $stock) {}

    /**
     * Stok tersedia (fisik dikurangi cadangan pesanan lain) per varian di satu gudang.
     *
     * @param  array<int, int>  $variantIds
     * @return Collection<int, array{on_hand: int, reserved: int, available: int}>
     */
    public function availability(int $warehouseId, array $variantIds, ?int $exceptOrderId = null): Collection
    {
        // Tanpa batas akses user: gudang cadangan bisa di luar akses user yang
        // mengonfirmasi, tapi stoknya tetap dihitung (sama seperti sinkron otomatis).
        $onHand = Stock::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_variant_id', $variantIds)
            ->groupBy('product_variant_id')
            ->selectRaw('product_variant_id, SUM(qty) as qty')
            ->pluck('qty', 'product_variant_id');

        $reserved = DB::table('sales_order_items')
            ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_items.sales_order_id')
            ->where('sales_orders.warehouse_id', $warehouseId)
            ->where(fn ($q) => SalesOrder::whereReserving($q))
            ->when($exceptOrderId, fn ($q) => $q->where('sales_orders.id', '!=', $exceptOrderId))
            ->whereIn('sales_order_items.product_variant_id', $variantIds)
            ->groupBy('sales_order_items.product_variant_id')
            ->selectRaw('sales_order_items.product_variant_id, SUM(sales_order_items.qty) as qty')
            ->pluck('qty', 'product_variant_id');

        return collect($variantIds)->unique()->mapWithKeys(fn ($id) => [$id => [
            'on_hand' => $hand = (int) ($onHand[$id] ?? 0),
            'reserved' => $held = (int) ($reserved[$id] ?? 0),
            'available' => $hand - $held,
        ]]);
    }

    /**
     * Berapa paket yang bisa dipenuhi per paket di satu gudang: komponen dengan
     * stok tersedia paling sedikit (dibanding jumlahnya per paket) yang menentukan.
     *
     * @param  iterable<int, Bundle>  $bundles  dengan relasi items
     * @return Collection<int, int> per bundle id
     */
    public function bundleAvailability(int $warehouseId, iterable $bundles, ?int $exceptOrderId = null): Collection
    {
        $bundles = collect($bundles);
        $availability = $this->availability($warehouseId, $bundles->flatMap(fn (Bundle $bundle) => $bundle->items->pluck('product_variant_id'))->unique()->values()->all(), $exceptOrderId);

        return $bundles->mapWithKeys(fn (Bundle $bundle) => [$bundle->id => $bundle->items->isEmpty() ? 0 : (int) max(0, $bundle->items->min(
            fn ($component) => intdiv(max(0, $availability[$component->product_variant_id]['available'] ?? 0), max(1, $component->qty))
        ))]);
    }

    /**
     * Ganti semua baris pesanan (draft). Paket dipecah jadi baris barang per komponen
     * dengan isi paket saat ini, jadi cadangan, picking & pengiriman tetap per varian.
     *
     * @param  array<int, array{product_variant_id: int, qty: int, price: mixed, notes: ?string}>  $items
     * @param  array<int, array{bundle_id: int, qty: int, price: mixed, notes: ?string}>  $bundles
     */
    public function fillLines(SalesOrder $order, array $items, array $bundles): void
    {
        $order->items()->delete();
        $order->bundles()->delete();
        $order->items()->createMany($items);

        $masters = Bundle::with('items')->whereIn('id', collect($bundles)->pluck('bundle_id'))->get()->keyBy('id');

        foreach ($bundles as $row) {
            $bundle = $masters[$row['bundle_id']];
            $line = $order->bundles()->create($row);

            $order->items()->createMany($bundle->items->map(fn ($component) => [
                'sales_order_bundle_id' => $line->id,
                'product_variant_id' => $component->product_variant_id,
                'qty' => $row['qty'] * $component->qty,
                'bundle_component_qty' => $component->qty,
                'price' => 0,
            ])->all());
        }

        $order->unsetRelation('items')->unsetRelation('bundles');
    }

    /**
     * Draft -> Dikonfirmasi. Gagal bila stok tersedia di gudang tidak cukup.
     *
     * @throws ValidationException
     */
    public function confirm(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['draft']);
            $order->load(['items.variant', 'items.bundleLine.bundle']);

            $this->lockVariants($order);
            $this->ensureAvailable($order);

            $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        });
    }

    /**
     * Usulan pengambilan: tiap baris diambil dari bin lokasi tetap SKU dulu
     * (bin utama, lalu bin cadangan sesuai urutan), kemudian bin lain dengan
     * stok bebas terbanyak dulu (supaya sesedikit mungkin bin). Bin nonaktif
     * hanya dipakai bila tidak ada bin aktif yang cukup.
     *
     * @return array<int, array<int, array{warehouse_location_id: ?int, qty: int}>> per item id
     */
    public function suggestPicks(SalesOrder $order): array
    {
        return $this->suggestPicksForMany(collect([$order]))[$order->id] ?? [];
    }

    /**
     * Usulan pengambilan beberapa pesanan Dikonfirmasi sekaligus (picking list
     * gelombang, Ambil Barang di Android). Stok bebas satu bin dibagi berurutan
     * antar pesanan, jadi dua pesanan tidak diusulkan mengambil stok yang sama.
     *
     * @param  Collection<int, SalesOrder>  $orders
     * @return array<int, array<int, array<int, array{warehouse_location_id: ?int, qty: int}>>> per order id, per item id
     */
    public function suggestPicksForMany(Collection $orders): array
    {
        $suggestion = [];

        foreach ($orders->groupBy('warehouse_id') as $warehouseId => $group) {
            $group->each(fn (SalesOrder $order) => $order->loadMissing('items'));
            $variantIds = $group->flatMap(fn (SalesOrder $order) => $order->items->pluck('product_variant_id'))->unique()->values()->all();
            $priorities = app(FixedBins::class)->priorities($warehouseId, $variantIds);
            // Alokasi pesanan di gelombang ini sendiri tidak dikurangkan (status masih Dikonfirmasi,
            // atau sedang dihitung ulang untuk satu pesanan).
            $free = $this->freeByLocation($warehouseId, $variantIds, $group->count() === 1 ? $group->first()->id : null)
                ->map(fn ($slots, $variantId) => $slots->sortBy([
                    fn ($a, $b) => (int) ! $a['active'] <=> (int) ! $b['active'],
                    fn ($a, $b) => ($priorities[$variantId][$a['location_id']] ?? PHP_INT_MAX) <=> ($priorities[$variantId][$b['location_id']] ?? PHP_INT_MAX),
                    fn ($a, $b) => $b['qty'] <=> $a['qty'],
                    fn ($a, $b) => strcmp($a['path'], $b['path']),
                ])->values()->all())
                ->all();

            foreach ($group as $order) {
                $suggestion[$order->id] = $this->allocate($order, $free);
            }
        }

        return $suggestion;
    }

    /**
     * Bagi tiap baris pesanan ke bin dari daftar stok bebas, sambil mengurangi
     * stok bebas yang dipakai (supaya baris/pesanan berikutnya tidak memakai yang sama).
     *
     * @param  array<int, list<array{location_id: ?int, qty: int}>>  $free  per varian, urut prioritas
     * @return array<int, array<int, array{warehouse_location_id: ?int, qty: int}>> per item id
     */
    private function allocate(SalesOrder $order, array &$free): array
    {
        $suggestion = [];

        foreach ($order->items as $item) {
            $needed = $item->qty;
            $rows = [];

            foreach ($free[$item->product_variant_id] ?? [] as $key => $slot) {
                $take = min($needed, $slot['qty']);
                if ($take <= 0) {
                    continue;
                }
                $rows[] = ['warehouse_location_id' => $slot['location_id'], 'qty' => $take];
                $needed -= $take;
                $free[$item->product_variant_id][$key]['qty'] -= $take;
            }

            if ($needed > 0) {
                $rows[] = ['warehouse_location_id' => $rows[0]['warehouse_location_id'] ?? null, 'qty' => $needed];
            }

            $suggestion[$item->id] = $rows;
        }

        return $suggestion;
    }

    /**
     * Dikonfirmasi -> Sedang Diambil. Simpan dari bin mana tiap baris diambil.
     *
     * @param  array<int, array<int, array{warehouse_location_id: ?int, qty: int}>>  $picks  per item id
     *
     * @throws ValidationException
     */
    public function pick(SalesOrder $order, array $picks): void
    {
        DB::transaction(function () use ($order, $picks) {
            $order = $this->lock($order, ['confirmed']);
            $this->ensureNotCancelRequested($order);
            $order->load('items.variant');
            $this->lockVariants($order);

            $short = $this->shortage($order);
            if ($short->isNotEmpty()) {
                throw ValidationException::withMessages($short->mapWithKeys(fn ($row, $variantId) => [
                    "stock.{$variantId}" => "Stok {$row['sku']} di gudang ini belum cukup untuk picking (butuh {$row['needed']}, ada {$row['free']}). Tunggu transfer dari gudang cadangan diterima.",
                ])->all());
            }

            $free = $this->freeByLocation($order->warehouse_id, $order->items->pluck('product_variant_id')->all(), $order->id);
            $used = [];

            foreach ($order->items as $item) {
                $rows = collect($picks[$item->id] ?? [])->filter(fn ($row) => (int) $row['qty'] > 0);

                if ($rows->sum('qty') !== $item->qty) {
                    throw ValidationException::withMessages([
                        "picks.{$item->id}" => "Jumlah diambil untuk {$item->variant->sku} harus {$item->qty} (sekarang {$rows->sum('qty')}).",
                    ]);
                }

                foreach ($rows as $row) {
                    $locationId = $row['warehouse_location_id'] ? (int) $row['warehouse_location_id'] : null;
                    $key = $item->product_variant_id.':'.($locationId ?? 'none');
                    $used[$key] = ($used[$key] ?? 0) + (int) $row['qty'];
                    $available = $free->get($item->product_variant_id, collect())->firstWhere('location_id', $locationId)['qty'] ?? 0;

                    if ($used[$key] > $available) {
                        $place = $locationId ? 'di bin '.WarehouseLocation::whereKey($locationId)->value('code') : 'tanpa bin';
                        throw ValidationException::withMessages([
                            "picks.{$item->id}" => "Stok {$item->variant->sku} {$place} tidak cukup (bebas {$available}).",
                        ]);
                    }
                }
            }

            foreach ($order->items as $item) {
                $item->picks()->delete();
                $item->picks()->createMany(collect($picks[$item->id])->filter(fn ($row) => (int) $row['qty'] > 0)->map(fn ($row) => [
                    'warehouse_location_id' => $row['warehouse_location_id'] ? (int) $row['warehouse_location_id'] : null,
                    'qty' => (int) $row['qty'],
                ])->values()->all());
            }

            $order->update(['status' => 'picking', 'picking_at' => now()]);
        });
    }

    /**
     * Dikonfirmasi -> Sedang Diambil memakai bin usulan otomatis (dipakai aksi massal
     * di daftar pesanan). Usulan dihitung ulang setelah pesanan & varian dikunci,
     * supaya pesanan lain yang diproses bersamaan tidak memakai stok bin yang sama.
     * Validasinya sama dengan picking satu pesanan.
     *
     * @throws ValidationException
     */
    public function pickSuggested(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = $this->lock($order, ['confirmed']);
            $locked->load('items.variant');
            $this->lockVariants($locked);

            $this->pick($locked, $this->suggestPicks($locked));
        });
    }

    /** Sedang Diambil -> Sudah Dikemas. */
    public function pack(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $this->lock($order, ['picking'])->update(['status' => 'packed', 'packed_at' => now()]);
        });
    }

    /**
     * Sudah Dikemas -> Dikirim. Stok keluar dari bin hasil picking lewat mutasi Barang Keluar.
     *
     * @param  array{courier_id: int, courier_service?: ?string, tracking_number: string}  $shipping
     *
     * @throws ValidationException
     */
    public function ship(SalesOrder $order, array $shipping, ?int $userId): void
    {
        DB::transaction(function () use ($order, $shipping, $userId) {
            $order = $this->lock($order, ['packed']);
            $order->load('items.picks');

            $movement = $this->stock->record([
                'type' => 'out',
                'warehouse_id' => $order->warehouse_id,
                'movement_date' => now()->toDateString(),
                'reference' => $order->number,
                'notes' => trim("Pengiriman ke {$order->customer_name}".($order->channel_name ? " · {$order->channel_name}" : '').($order->external_number ? " #{$order->external_number}" : '')),
                'created_by' => $userId,
            ], $order->items->flatMap(fn ($item) => $item->picks->map(fn (SalesOrderPick $pick) => [
                'product_variant_id' => $item->product_variant_id,
                'from_location_id' => $pick->warehouse_location_id,
                'qty' => $pick->qty,
            ]))->values()->all(), protectOrders: false);

            $order->update([
                ...$shipping,
                'status' => 'shipped',
                'stock_movement_id' => $movement->id,
                'shipped_at' => now(),
                'shipped_by' => $userId,
            ]);
        });
    }

    /**
     * Shopee melaporkan paket sudah di tangan kurir padahal di gudang belum
     * diserahkan: selesaikan langkah yang tersisa (picking sesuai usulan bin,
     * kemas, kirim) supaya stok keluar dan status ikut Shopee.
     *
     * @throws ValidationException
     */
    public function shipFromMarketplace(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            if ($order->fresh()->hasStatus('confirmed')) {
                $this->pick($order, $this->suggestPicks($order->fresh()));
            }
            if ($order->fresh()->hasStatus('picking')) {
                $this->pack($order);
            }

            $this->ship($order, ['shipped_automatically' => true], null);
        });
    }

    /** Batal dari status mana pun sebelum dikirim; cadangan stok otomatis lepas. */
    public function cancel(SalesOrder $order, ?string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            $this->lock($order, ['draft', ...SalesOrder::RESERVING])->update([
                'status' => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
                ...self::QC_HOLD_CLEARED,
            ]);
        });
    }

    /** Kembalikan pesanan yang belum dikirim ke draft supaya bisa diubah; hasil picking dihapus. */
    public function reopen(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, SalesOrder::RESERVING);
            SalesOrderPick::whereIn('sales_order_item_id', $order->items()->pluck('id'))->delete();
            $order->update(['status' => 'draft', 'confirmed_at' => null, 'picking_at' => null, 'packed_at' => null, ...self::QC_HOLD_CLEARED]);
        });
    }

    /**
     * @param  array<int, string>  $allowed
     *
     * @throws ValidationException
     */
    /**
     * Pesanan yang sedang diajukan / sudah dibatalkan pembeli di Shopee / TikTok tidak boleh
     * di-picking: barangnya hanya akan tertahan di QC lalu harus dikembalikan ke bin.
     *
     * @throws ValidationException
     */
    public function ensureNotCancelRequested(SalesOrder $order): void
    {
        if ($order->marketplaceCancelPending()) {
            $platform = $order->isTiktok() ? 'TikTok' : 'Shopee';
            $message = $order->cancelRequested()
                ? "{$order->number}: pembeli mengajukan pembatalan di {$platform}. Jangan di-picking dulu; tunggu keputusan di Seller Center, lalu sinkronkan ulang."
                : "{$order->number} sudah dibatalkan di {$platform}. Batalkan pesanan ini di Optima, jangan di-picking.";

            throw ValidationException::withMessages(['order' => $message]);
        }
    }

    private function lock(SalesOrder $order, array $allowed): SalesOrder
    {
        $locked = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (! in_array($locked->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'order' => "{$locked->number} berstatus {$locked->statusLabel()}, aksi ini tidak bisa dilakukan.",
            ]);
        }

        return $locked;
    }

    /** Serialkan konfirmasi/picking pesanan lain yang memakai varian yang sama. */
    private function lockVariants(SalesOrder $order): void
    {
        ProductVariant::whereIn('id', $order->items->pluck('product_variant_id')->unique()->sort()->values())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /** @throws ValidationException */
    private function ensureAvailable(SalesOrder $order): void
    {
        // Gudang dengan gudang cadangan boleh menerima pesanan sebesar stok gabungan;
        // kekurangan di gudang ini menunggu transfer dari gudang cadangan sebelum picking.
        $availability = app(WarehouseSupply::class)->sellable($order->warehouse_id, $order->items->pluck('product_variant_id')->all(), $order->id)
            ->map(fn ($row) => ['available' => $row['sellable']]);
        $needed = $order->items->groupBy('product_variant_id')->map(fn ($rows) => $rows->sum('qty'));
        $messages = [];

        foreach ($needed as $variantId => $qty) {
            $available = $availability[$variantId]['available'];
            if ($qty > $available) {
                $rows = $order->items->where('product_variant_id', $variantId);
                $sku = $rows->first()->variant->sku;
                $bundles = $rows->map(fn ($item) => $item->bundleLine?->bundle?->sku)->filter()->unique();
                $source = $bundles->isNotEmpty() ? ' (termasuk isi paket '.$bundles->join(', ').')' : '';
                $messages["stock.{$variantId}"] = "Stok {$sku} tidak cukup{$source}: dipesan {$qty}, tersedia {$available}.";
            }
        }

        if ($messages) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * Kekurangan stok bebas di gudang pesanan untuk picking, per varian (hanya
     * yang kurang). Terjadi bila pesanan diterima memakai stok gudang cadangan
     * yang belum ditransfer ke gudang ini.
     *
     * @return Collection<int, array{sku: string, needed: int, free: int, short: int}>
     */
    public function shortage(SalesOrder $order): Collection
    {
        $order->loadMissing('items.variant');
        $free = $this->freeByLocation($order->warehouse_id, $order->items->pluck('product_variant_id')->all(), $order->id);

        return $order->items->groupBy('product_variant_id')->map(function ($rows, $variantId) use ($free) {
            $needed = (int) $rows->sum('qty');
            $have = (int) $free->get($variantId, collect())->sum('qty');

            return ['sku' => $rows->first()->variant->sku, 'needed' => $needed, 'free' => $have, 'short' => max(0, $needed - $have)];
        })->filter(fn ($row) => $row['short'] > 0);
    }

    /**
     * Stok bebas per bin: saldo fisik dikurangi yang sudah dialokasikan picking
     * pesanan lain (diambil/dikemas, belum dikirim).
     *
     * @param  array<int, int>  $variantIds
     * @return Collection<int, Collection<int, array{location_id: ?int, code: ?string, qty: int, active: bool, path: string}>> per varian, urut jalur gudang
     */
    public function freeByLocation(int $warehouseId, array $variantIds, ?int $exceptOrderId = null): Collection
    {
        $allocated = DB::table('sales_order_picks')
            ->join('sales_order_items', 'sales_order_items.id', '=', 'sales_order_picks.sales_order_item_id')
            ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_items.sales_order_id')
            ->where('sales_orders.warehouse_id', $warehouseId)
            ->whereIn('sales_orders.status', ['picking', 'packed'])
            ->when($exceptOrderId, fn ($q) => $q->where('sales_orders.id', '!=', $exceptOrderId))
            ->whereIn('sales_order_items.product_variant_id', $variantIds)
            ->groupBy('sales_order_items.product_variant_id', 'sales_order_picks.warehouse_location_id')
            ->selectRaw('sales_order_items.product_variant_id as variant_id, sales_order_picks.warehouse_location_id as location_id, SUM(sales_order_picks.qty) as qty')
            ->get()
            ->keyBy(fn ($row) => $row->variant_id.':'.($row->location_id ?? 'none'));

        $stocks = Stock::withoutGlobalScope('warehouse_access')
            ->with('location:id,code,is_active,is_receiving')
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_variant_id', $variantIds)
            ->where('qty', '>', 0)
            ->get()
            // Area Terima (putaway terpisah): barang belum di rak, tidak diambil picking.
            ->reject(fn (Stock $stock) => $stock->location?->is_receiving);
        $paths = PickPath::for($stocks->pluck('warehouse_location_id'));

        return $stocks
            ->map(fn (Stock $stock) => [
                'variant_id' => $stock->product_variant_id,
                'location_id' => $stock->warehouse_location_id,
                'code' => $stock->location?->code,
                'qty' => $stock->qty - (int) ($allocated[$stock->product_variant_id.':'.($stock->warehouse_location_id ?? 'none')]->qty ?? 0),
                'active' => $stock->location === null || $stock->location->is_active,
                // Urutan jalur gudang (zona → rak → level → posisi); stok tanpa bin paling akhir.
                'path' => $paths[$stock->warehouse_location_id]['key'] ?? PickPath::NO_BIN,
            ])
            ->filter(fn ($slot) => $slot['qty'] > 0)
            ->groupBy('variant_id')
            ->map(fn ($slots) => $slots->sortBy('path')->values());
    }
}
