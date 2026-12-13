<?php

namespace App\Support;

use App\Models\MovingPlacement;
use App\Models\Stock;
use App\Models\WarehouseVariantLocation;
use App\Models\WarehouseZone;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Checklist penataan barang fast/slow moving di satu gudang.
 *
 * Kelas tiap SKU diambil dari laporan Fast/Slow Moving (StockAnalytics::movingClasses,
 * dihitung dari semua SKU gudang). Area tujuan: fast & medium moving → area fast,
 * slow → area slow, tidak bergerak → area dead stock. Zona yang ditandai moving_area dipakai untuk
 * membaca di area mana stok SKU sekarang berada; centang (MovingPlacement) menandai
 * SKU sudah ditata oleh petugas. Centang tidak memindahkan stok.
 */
class MovingPlacements
{
    /** Area tujuan beserta kelas yang masuk ke dalamnya. */
    public const AREAS = [
        'fast' => ['label' => 'Area Fast Moving', 'short' => 'Fast', 'classes' => ['fast', 'medium'], 'tone' => 'ok'],
        'slow' => ['label' => 'Area Slow Moving', 'short' => 'Slow', 'classes' => ['slow'], 'tone' => 'warn'],
        'dead' => ['label' => 'Area Dead Stock', 'short' => 'Dead', 'classes' => ['dead'], 'tone' => 'plain'],
    ];

    /** Status centang per SKU. */
    public const STATUSES = [
        'pending' => 'Belum ditata',
        'changed' => 'Kelas berubah',
        'done' => 'Sudah ditata',
    ];

    public static function targetArea(string $class): string
    {
        foreach (self::AREAS as $area => $meta) {
            if (in_array($class, $meta['classes'], true)) {
                return $area;
            }
        }

        return 'slow';
    }

    /**
     * Baris checklist: satu per SKU yang muncul di laporan Fast/Slow Moving gudang ini.
     *
     * @return Collection<int, object>
     */
    public static function rows(int $warehouseId, CarbonInterface $from, CarbonInterface $to, int $fastShare = 80, int $mediumShare = 95): Collection
    {
        $rows = StockAnalytics::movingClasses($from, $to, $warehouseId, $fastShare, $mediumShare);
        if ($rows->isEmpty()) {
            return $rows;
        }

        $variantIds = $rows->pluck('id')->all();
        $bins = self::bins($warehouseId, $variantIds);
        $fixed = self::fixedBins($warehouseId, $variantIds);
        $placements = MovingPlacement::withoutGlobalScope('warehouse_access')
            ->with('placer:id,name')
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_variant_id', $variantIds)
            ->get()
            ->keyBy('product_variant_id');

        return $rows->map(function ($row) use ($bins, $fixed, $placements) {
            $row->target = self::targetArea($row->class);
            $row->bins = $bins->get($row->id, collect())->values();
            $row->fixed = $fixed->get($row->id, collect())->values();
            // Area tempat stok sekarang: fast/slow bila semua bin bertanda sama, mixed bila campur, null bila tak ada bin bertanda.
            $areas = $row->bins->pluck('area')->filter()->unique()->values();
            $row->stock_area = match ($areas->count()) {
                0 => null,
                1 => $areas->first(),
                default => 'mixed',
            };
            $row->placement = $placements->get($row->id);
            $row->status = match (true) {
                $row->placement === null => 'pending',
                $row->placement->area !== $row->target => 'changed',
                default => 'done',
            };

            return $row;
        });
    }

    /**
     * Ringkasan kemajuan: total & sudah ditata, keseluruhan dan per area tujuan.
     *
     * @param  Collection<int, object>  $rows
     * @return array{total: int, done: int, percent: int, areas: array<string, array{total: int, done: int}>}
     */
    public static function progress(Collection $rows): array
    {
        $done = $rows->where('status', 'done')->count();
        $areas = [];
        foreach (self::AREAS as $area => $meta) {
            $inArea = $rows->where('target', $area);
            $areas[$area] = ['total' => $inArea->count(), 'done' => $inArea->where('status', 'done')->count()];
        }

        return [
            'total' => $rows->count(),
            'done' => $done,
            'percent' => $rows->count() > 0 ? (int) round($done / $rows->count() * 100) : 0,
            'areas' => $areas,
        ];
    }

    /** Apakah gudang ini sudah punya zona bertanda area fast/slow. */
    public static function hasTaggedZones(int $warehouseId): bool
    {
        return WarehouseZone::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $warehouseId)
            ->whereNotNull('moving_area')
            ->exists();
    }

    /**
     * Bin berisi stok per varian: kode bin, qty, zona dan area zona.
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, Collection<int, array{location: string, qty: int, zone: ?string, area: ?string}>>
     */
    private static function bins(int $warehouseId, array $variantIds): Collection
    {
        return Stock::withoutGlobalScope('warehouse_access')
            ->leftJoin('warehouse_locations as loc', 'loc.id', '=', 'stocks.warehouse_location_id')
            ->leftJoin('warehouse_racks as rack', 'rack.id', '=', 'loc.warehouse_rack_id')
            ->leftJoin('warehouse_zones as zone', 'zone.id', '=', 'rack.warehouse_zone_id')
            ->where('stocks.warehouse_id', $warehouseId)
            ->whereIn('stocks.product_variant_id', $variantIds)
            ->where('stocks.qty', '>', 0)
            ->orderBy('loc.code')
            ->toBase()
            ->get(['stocks.product_variant_id', 'stocks.qty', 'loc.code as location', 'zone.code as zone', 'zone.moving_area as area'])
            ->groupBy('product_variant_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => [
                'location' => $r->location ?? 'Tanpa bin',
                'qty' => (int) $r->qty,
                'zone' => $r->zone,
                'area' => $r->area,
            ]));
    }

    /**
     * Lokasi tetap per varian (urut prioritas) beserta area zonanya.
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, Collection<int, array{location: string, area: ?string}>>
     */
    private static function fixedBins(int $warehouseId, array $variantIds): Collection
    {
        return WarehouseVariantLocation::withoutGlobalScope('warehouse_access')
            ->join('warehouse_locations as loc', 'loc.id', '=', 'warehouse_variant_locations.warehouse_location_id')
            ->leftJoin('warehouse_racks as rack', 'rack.id', '=', 'loc.warehouse_rack_id')
            ->leftJoin('warehouse_zones as zone', 'zone.id', '=', 'rack.warehouse_zone_id')
            ->where('warehouse_variant_locations.warehouse_id', $warehouseId)
            ->whereIn('warehouse_variant_locations.product_variant_id', $variantIds)
            ->orderBy('warehouse_variant_locations.priority')
            ->toBase()
            ->get(['warehouse_variant_locations.product_variant_id', 'loc.code as location', 'zone.moving_area as area'])
            ->groupBy('product_variant_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => ['location' => $r->location, 'area' => $r->area]));
    }
}
