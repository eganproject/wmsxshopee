<?php

namespace App\Support;

use App\Models\Stock;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseVariantLocation;
use App\Models\WarehouseZone;
use Illuminate\Support\Collection;

/**
 * Isi sebuah zona atau rak: SKU apa saja yang tersimpan di bin-bin di dalamnya,
 * jumlahnya per bin, kelas perputaran (Fast/Slow Moving), dan rekomendasi
 * (restock, di bawah minimum, salah area, tercecer dari lokasi tetap).
 *
 * Dipakai halaman tujuan QR pada label A6 zona & rak. Kelas perputaran memakai
 * StockAnalytics::movingClasses (90 hari terakhir, 80/95 seperti laporan
 * Fast/Slow), saran beli memakai ReorderSuggestions (SKU per Gudang + penjualan).
 */
class AreaContents
{
    public const LOOKBACK_DAYS = 90;

    private ?Collection $stocks = null;

    private ?Collection $classes = null;

    private ?Collection $reorder = null;

    private ?Collection $fixed = null;

    private ?Collection $warehouseStock = null;

    private ?Collection $skus = null;

    /**
     * @param  Collection<int, WarehouseLocation>  $bins  bin di dalam area, sudah memuat relasi rack
     */
    public function __construct(
        private readonly int $warehouseId,
        private readonly Collection $bins,
        private readonly ?string $area,
    ) {}

    public static function forZone(WarehouseZone $zone): self
    {
        $zone->loadMissing('racks.locations');

        return new self($zone->warehouse_id, $zone->racks->flatMap(fn (WarehouseRack $rack) => $rack->locations->each->setRelation('rack', $rack))->values(), $zone->moving_area);
    }

    public static function forRack(WarehouseRack $rack): self
    {
        $rack->loadMissing('zone', 'locations');

        return new self($rack->zone->warehouse_id, $rack->locations->each->setRelation('rack', $rack)->values(), $rack->zone->moving_area);
    }

    /**
     * SKU di area ini, paling perlu perhatian dulu lalu qty terbanyak.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function skus(): Collection
    {
        return $this->skus ??= $this->stocks()
            ->groupBy('product_variant_id')
            ->map(fn (Collection $rows) => $this->skuRow($rows))
            ->sortBy([fn (array $a, array $b) => ($b['priority'] <=> $a['priority']) ?: ($b['qty'] <=> $a['qty']) ?: strcmp($a['sku'], $b['sku'])])
            ->values();
    }

    /**
     * Isi per bin, urut kode bin: SKU dan qty di tiap bin.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function bins(): Collection
    {
        $byBin = $this->stocks()->groupBy('warehouse_location_id');

        return $this->bins
            ->sortBy([['level', 'asc'], ['position', 'asc'], ['code', 'asc']])
            ->map(function (WarehouseLocation $bin) use ($byBin) {
                $rows = $byBin->get($bin->id, collect());

                return [
                    'id' => $bin->id,
                    'code' => $bin->code,
                    'level' => $bin->level,
                    'position' => $bin->position,
                    'type' => $bin->typeLabel(),
                    'rack' => $bin->rack?->code,
                    'active' => $bin->is_active,
                    'max_qty' => $bin->max_qty,
                    'qty' => (int) $rows->sum('qty'),
                    'items' => $rows->sortByDesc('qty')->map(fn (Stock $stock) => [
                        'id' => $stock->product_variant_id,
                        'sku' => $stock->variant->sku,
                        'name' => $stock->variant->product->name.($stock->variant->name ? " / {$stock->variant->name}" : ''),
                        'qty' => (int) $stock->qty,
                        'class' => $this->classes()->get($stock->product_variant_id)?->class,
                    ])->values()->all(),
                ];
            })
            ->values();
    }

    /**
     * SKU yang lokasi tetapnya di area ini tapi stoknya di sini kosong,
     * padahal gudang masih punya stok di tempat lain (bisa ditarik ke sini).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function missing(): Collection
    {
        $here = $this->stocks()->pluck('product_variant_id')->unique();
        $binIds = $this->bins->pluck('id');

        return $this->fixed()
            ->filter(fn (Collection $rows) => $rows->contains(fn ($row) => $binIds->contains($row->warehouse_location_id)))
            ->keys()
            ->reject(fn ($variantId) => $here->contains($variantId))
            ->map(function ($variantId) use ($binIds) {
                $fixed = $this->fixed()->get($variantId);
                $first = $fixed->first();
                $class = $this->classes()->get($variantId);
                $reorder = $this->reorder()->get($variantId);

                return [
                    'id' => (int) $variantId,
                    'sku' => $first->variant->sku,
                    'name' => $first->variant->product->name.($first->variant->name ? " / {$first->variant->name}" : ''),
                    'unit' => $first->variant->product->unit?->code,
                    'bins' => $fixed->filter(fn ($row) => $binIds->contains($row->warehouse_location_id))->map(fn ($row) => $row->location->code)->values()->all(),
                    'available' => $reorder?->available ?? $this->warehouseStock((int) $variantId),
                    'class' => $class?->class,
                ];
            })
            ->filter(fn (array $row) => $row['available'] > 0)
            ->sortBy('sku')
            ->values();
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $skus = $this->skus();
        $filled = $this->stocks()->pluck('warehouse_location_id')->unique()->count();

        return [
            'skus' => $skus->count(),
            'qty' => (int) $skus->sum('qty'),
            'bins' => $this->bins->count(),
            'filled' => $filled,
            'empty' => max(0, $this->bins->count() - $filled),
            'restock' => $skus->where('suggested', '>', 0)->count(),
            'attention' => $skus->where('priority', '>', 0)->count(),
            'missing' => $this->missing()->count(),
            'classes' => collect(StockAnalytics::MOVING_CLASSES)->map(fn ($meta, $key) => $skus->where('class', $key)->count())->all(),
            'area' => $this->area,
            'lookback' => self::LOOKBACK_DAYS,
        ];
    }

    /** @param  Collection<int, Stock>  $rows */
    private function skuRow(Collection $rows): array
    {
        $first = $rows->first();
        $variant = $first->variant;
        $variantId = $first->product_variant_id;
        $class = $this->classes()->get($variantId);
        $reorder = $this->reorder()->get($variantId);
        $fixed = $this->fixed()->get($variantId, collect());
        $binIds = $this->bins->pluck('id');
        $fixedHere = $fixed->filter(fn ($row) => $binIds->contains($row->warehouse_location_id));
        $fixedElsewhere = $fixed->reject(fn ($row) => $binIds->contains($row->warehouse_location_id));

        $row = [
            'id' => $variantId,
            'sku' => $variant->sku,
            'product_name' => $variant->product->name,
            'variant_name' => $variant->name,
            'unit' => $variant->product->unit?->code,
            'qty' => (int) $rows->sum('qty'),
            'bins' => $rows->sortBy(fn (Stock $stock) => $stock->location->code)->map(fn (Stock $stock) => [
                'id' => $stock->warehouse_location_id,
                'code' => $stock->location->code,
                'qty' => (int) $stock->qty,
                'fixed' => $fixedHere->contains(fn ($f) => $f->warehouse_location_id === $stock->warehouse_location_id),
            ])->values()->all(),
            'class' => $class?->class,
            'sold' => $class?->sold ?? 0,
            'daily' => $class?->daily ?? 0,
            'last_sold' => $class?->last_sold,
            'available' => $reorder?->available ?? $this->warehouseStock($variantId),
            'reserved' => $reorder?->reserved ?? 0,
            'incoming' => $reorder?->incoming ?? 0,
            'min_stock' => $reorder?->min_stock,
            'below_min' => (bool) ($reorder?->below_min ?? false),
            'days_left' => $reorder?->days_left ?? $class?->cover_days,
            'suggested' => $reorder?->suggested ?? 0,
            'fixed_here' => $fixedHere->isNotEmpty(),
            'fixed_elsewhere' => $fixedElsewhere->map(fn ($row) => $row->location->code)->values()->all(),
        ];

        [$row['advice'], $row['priority']] = $this->advice($row);

        return $row;
    }

    /**
     * Rekomendasi per SKU: daftar [tone, text] dan skor prioritas untuk urutan.
     *
     * @param  array<string, mixed>  $row
     * @return array{0: list<array{tone: string, text: string}>, 1: int}
     */
    private function advice(array $row): array
    {
        $advice = [];
        $priority = 0;
        $unit = $row['unit'] ? " {$row['unit']}" : '';
        $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');

        if ($row['suggested'] > 0) {
            $advice[] = ['tone' => $row['below_min'] ? 'rose' : 'amber', 'text' => "Restock: saran beli {$fmt($row['suggested'])}{$unit}".($row['incoming'] > 0 ? " (sudah di draft penerimaan {$fmt($row['incoming'])})" : '')];
            $priority += $row['below_min'] ? 40 : 25;
        } elseif ($row['below_min']) {
            $advice[] = ['tone' => 'amber', 'text' => "Di bawah stok minimum {$fmt($row['min_stock'])}{$unit} (tersedia {$fmt($row['available'])})"];
            $priority += 30;
        }

        if ($row['days_left'] !== null && $row['days_left'] <= 14 && $row['sold'] > 0) {
            $advice[] = ['tone' => $row['days_left'] <= 7 ? 'rose' : 'amber', 'text' => $row['days_left'] <= 0 ? 'Stok gudang habis, padahal masih terjual' : "Perkiraan habis dalam {$row['days_left']} hari"];
            $priority += $row['days_left'] <= 7 ? 20 : 10;
        }

        if ($row['class'] && $this->area) {
            $target = WarehouseTidy::targetArea($row['class']);
            if ($target !== $this->area) {
                $label = WarehouseZone::MOVING_AREAS[$target] ?? $target;
                $advice[] = ['tone' => 'sky', 'text' => StockAnalytics::MOVING_CLASSES[$row['class']]['label'].", sebaiknya dipindah ke {$label}"];
                $priority += $row['class'] === 'fast' ? 15 : 8;
            }
        }

        if ($row['class'] === 'dead') {
            $advice[] = ['tone' => 'slate', 'text' => 'Tidak terjual '.self::LOOKBACK_DAYS.' hari terakhir; pertimbangkan promo atau pindah ke area dead stock'];
            $priority += 5;
        }

        if ($row['fixed_elsewhere'] && ! $row['fixed_here']) {
            $advice[] = ['tone' => 'sky', 'text' => 'Lokasi tetapnya di '.implode(', ', $row['fixed_elsewhere']).'; stok di sini tercecer'];
            $priority += 6;
        }

        if ($advice === []) {
            $advice[] = ['tone' => 'emerald', 'text' => $row['class'] === 'fast' ? 'Fast moving, stok aman' : 'Stok aman'];
        }

        return [$advice, $priority];
    }

    /* ---------- Data ---------- */

    /** @return Collection<int, Stock> */
    private function stocks(): Collection
    {
        return $this->stocks ??= Stock::query()
            ->with(['variant.product.unit', 'location'])
            ->whereIn('warehouse_location_id', $this->bins->pluck('id'))
            ->where('qty', '!=', 0)
            ->get()
            ->filter(fn (Stock $stock) => $stock->variant && $stock->location)
            ->values();
    }

    /** Stok fisik seluruh gudang untuk varian yang tidak masuk laporan Saran Pembelian. */
    private function warehouseStock(int $variantId): int
    {
        $this->warehouseStock ??= Stock::query()
            ->where('warehouse_id', $this->warehouseId)
            ->groupBy('product_variant_id')
            ->selectRaw('product_variant_id, SUM(qty) as qty')
            ->pluck('qty', 'product_variant_id')
            ->map(fn ($qty) => (int) $qty);

        return $this->warehouseStock->get($variantId, 0);
    }

    /** @return Collection<int, object> kelas per varian (id => baris laporan Fast/Slow) */
    private function classes(): Collection
    {
        return $this->classes ??= StockAnalytics::movingClasses(now()->subDays(self::LOOKBACK_DAYS - 1), now(), $this->warehouseId, 80, 95)->keyBy('id');
    }

    /** @return Collection<int, object> saran pembelian per varian di gudang ini */
    private function reorder(): Collection
    {
        return $this->reorder ??= ReorderSuggestions::fromConfig()->rows($this->warehouseId)->keyBy('id');
    }

    /** @return Collection<int, Collection<int, WarehouseVariantLocation>> lokasi tetap per varian di gudang ini */
    private function fixed(): Collection
    {
        return $this->fixed ??= WarehouseVariantLocation::query()
            ->with(['variant.product.unit', 'location'])
            ->where('warehouse_id', $this->warehouseId)
            ->where(fn ($q) => $q
                ->whereIn('warehouse_location_id', $this->bins->pluck('id'))
                ->orWhereIn('product_variant_id', $this->stocks()->pluck('product_variant_id')->unique()))
            ->orderBy('priority')
            ->get()
            ->filter(fn ($row) => $row->variant && $row->location)
            ->groupBy('product_variant_id');
    }
}
