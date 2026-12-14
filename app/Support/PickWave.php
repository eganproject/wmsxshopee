<?php

namespace App\Support;

use App\Models\SalesOrder;
use App\Models\SalesOrderPick;
use App\Services\SalesOrderService;
use Illuminate\Support\Collection;

/**
 * Picking list gelombang: beberapa pesanan digabung menjadi satu daftar ambil yang
 * urut jalur gudang (zona → rak → level → posisi). Pesanan Dikonfirmasi memakai
 * usulan bin bersama (stok satu bin tidak diusulkan dua kali), pesanan yang sudah
 * Sedang Diambil / Dikemas memakai bin hasil picking-nya. Dipakai halaman cetak
 * web dan menu Ambil Barang di Android.
 */
class PickWave
{
    public function __construct(private SalesOrderService $service) {}

    /**
     * Baris ambil per (pesanan, baris pesanan, bin), urut jalur.
     *
     * @param  Collection<int, SalesOrder>  $orders  status Dikonfirmasi / Sedang Diambil / Dikemas
     * @return Collection<int, array<string, mixed>>
     */
    public function lines(Collection $orders): Collection
    {
        $orders->each(fn (SalesOrder $order) => $order->loadMissing(['items.variant.product.unit', 'items.picks', 'items.bundleLine.bundle']));
        $suggestion = $this->service->suggestPicksForMany($orders->filter(fn (SalesOrder $order) => $order->hasStatus('confirmed'))->values());

        $rows = $orders->flatMap(function (SalesOrder $order) use ($suggestion) {
            return $order->items->flatMap(function ($item) use ($order, $suggestion) {
                $bins = $order->hasStatus('confirmed')
                    ? collect($suggestion[$order->id][$item->id] ?? [])->map(fn ($row) => ['location_id' => $row['warehouse_location_id'], 'qty' => $row['qty']])
                    : $item->picks->map(fn (SalesOrderPick $pick) => ['location_id' => $pick->warehouse_location_id, 'qty' => $pick->qty]);

                return $bins->map(fn ($bin) => ['order' => $order, 'item' => $item, 'location_id' => $bin['location_id'], 'qty' => (int) $bin['qty']]);
            });
        });

        $paths = PickPath::for($rows->pluck('location_id'));
        $variantIds = $rows->map(fn ($row) => $row['item']->product_variant_id)->unique()->values();
        $aliases = Barcodes::aliasMap($variantIds);

        return $rows->map(function ($row) use ($paths, $aliases) {
            $path = $paths[$row['location_id']] ?? null;
            $variant = $row['item']->variant;

            return [
                'key' => $row['order']->id.':'.$row['item']->id.':'.($row['location_id'] ?? 0),
                'order_id' => $row['order']->id,
                'order_number' => $row['order']->number,
                'item_id' => $row['item']->id,
                'variant_id' => $variant->id,
                'sku' => $variant->sku,
                'name' => trim($variant->product->name.($variant->name ? ' / '.$variant->name : '')),
                'barcode' => $variant->barcode,
                'aliases' => $aliases[$variant->id] ?? [],
                'unit' => $variant->product->unit?->code ?? 'pcs',
                'bundle' => $row['item']->bundleLine?->bundle?->sku,
                'qty' => $row['qty'],
                'location_id' => $row['location_id'],
                'code' => $path['code'] ?? null,
                'zone_code' => $path['zone_code'] ?? null,
                'zone_name' => $path['zone_name'] ?? null,
                'rack_code' => $path['rack_code'] ?? null,
                'rack_name' => $path['rack_name'] ?? null,
                'active' => $path['active'] ?? true,
                'path' => $path['key'] ?? PickPath::NO_BIN,
                'rack_key' => $path['rack_key'] ?? PickPath::NO_BIN,
            ];
        })->sortBy([['path', 'asc'], ['sku', 'asc'], ['order_number', 'asc']])->values();
    }

    /**
     * Baris gabungan per (bin, SKU) dengan total qty dan rincian per pesanan,
     * dikelompokkan per rak (urut jalur) untuk dicetak.
     *
     * @param  Collection<int, array<string, mixed>>  $lines  hasil lines()
     * @return Collection<int, array{rack_key: string, zone_code: ?string, zone_name: ?string, rack_code: ?string, rack_name: ?string, lines: Collection<int, array<string, mixed>>}>
     */
    public function grouped(Collection $lines): Collection
    {
        return $lines
            ->groupBy(fn ($line) => ($line['location_id'] ?? 0).':'.$line['variant_id'])
            ->map(fn (Collection $same) => [
                ...collect($same->first())->except(['key', 'order_id', 'order_number', 'item_id', 'qty', 'bundle'])->all(),
                'qty' => (int) $same->sum('qty'),
                'orders' => $same->groupBy('order_id')->map(fn (Collection $rows) => [
                    'order_id' => $rows->first()['order_id'],
                    'number' => $rows->first()['order_number'],
                    'qty' => (int) $rows->sum('qty'),
                ])->values(),
            ])
            ->sortBy([['path', 'asc'], ['sku', 'asc']])
            ->values()
            ->groupBy('rack_key')
            ->map(fn (Collection $rows, $rackKey) => [
                'rack_key' => $rackKey,
                'zone_code' => $rows->first()['zone_code'],
                'zone_name' => $rows->first()['zone_name'],
                'rack_code' => $rows->first()['rack_code'],
                'rack_name' => $rows->first()['rack_name'],
                'lines' => $rows->values(),
            ])
            ->sortBy('rack_key')
            ->values();
    }
}
