<?php

namespace App\Support\Inventory;

use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseVariantSetting;
use App\Services\FixedBins;
use App\Support\SearchTerms;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Halaman SKU per Gudang: lokasi tetap SKU (satu atau beberapa bin berurutan:
 * utama lalu cadangan) dan stok min/maks per gudang. Dipakai Blade dan API.
 */
class SkuSettings
{
    public const PER_PAGE = 50;

    /**
     * @return array{warehouses: Collection, warehouse: ?Warehouse, variants: LengthAwarePaginator, fixedBins: Collection, settings: Collection, stock: Collection, bins: Collection, locations: Collection}
     */
    public static function pageData(Request $request, FixedBins $fixed): array
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('code')->get();
        $warehouse = $warehouses->firstWhere('id', $request->integer('warehouse')) ?? $warehouses->first();
        $variants = ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            // Banyak SKU ditempel sekaligus: cocok persis SKU / barcode / nama produk.
            ->tap(fn ($query) => SearchTerms::apply($query, SearchTerms::fromRequest($request),
                fn ($q, string $search, string $like) => $q->where('sku', 'like', $like)->orWhere('barcode', $search)
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like)),
                fn ($q, array $terms) => $q->whereIn('sku', $terms)->orWhereIn('barcode', $terms)
                    ->orWhereHas('product', fn ($p) => $p->whereIn('name', $terms))))
            ->when($warehouse && $request->input('filter') === 'unset', fn ($q) => $q->whereDoesntHave('warehouseSettings', fn ($s) => $s->where('warehouse_id', $warehouse->id)->whereNotNull('default_location_id')))
            ->when($warehouse && $request->input('filter') === 'stocked', fn ($q) => $q->whereHas('stocks', fn ($s) => $s->where('warehouse_id', $warehouse->id)->where('qty', '>', 0)))
            ->orderBy('sku')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $ids = $variants->pluck('id');

        return [
            'warehouses' => $warehouses,
            'warehouse' => $warehouse,
            'variants' => $variants,
            // Bin lokasi tetap per varian: [[lokasi, kapasitas], ...] urut prioritas.
            'fixedBins' => $warehouse ? $fixed->for([$warehouse->id], $ids->all())
                ->mapWithKeys(fn ($bins, $key) => [(int) explode(':', $key)[1] => $bins->map(fn ($b) => ['location_id' => (string) $b['location_id'], 'capacity' => (string) ($b['capacity'] ?? '')])->all()]) : collect(),
            'settings' => $warehouse ? WarehouseVariantSetting::where('warehouse_id', $warehouse->id)->whereIn('product_variant_id', $ids)->get()->keyBy('product_variant_id') : collect(),
            'stock' => $warehouse ? Stock::where('warehouse_id', $warehouse->id)->whereIn('product_variant_id', $ids)->groupBy('product_variant_id')
                ->selectRaw('product_variant_id, SUM(qty) as qty')->pluck('qty', 'product_variant_id') : collect(),
            'bins' => $warehouse ? Stock::with('location:id,code')->where('warehouse_id', $warehouse->id)->whereIn('product_variant_id', $ids)->where('qty', '>', 0)
                ->whereNotNull('warehouse_location_id')->get()->groupBy('product_variant_id')->map(fn ($rows) => $rows->pluck('location.code')->filter()->unique()->values()) : collect(),
            'locations' => $warehouse ? WarehouseLocation::where('warehouse_id', $warehouse->id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'type']) : collect(),
        ];
    }

    /**
     * Bin lokasi tetap per varian dari isian form: baris tanpa lokasi diabaikan, format lama default_location_id tetap diterima.
     *
     * @param  array<int|string, array<string, mixed>>  $settings
     * @return array<int|string, array<int, array{location_id: int, capacity: ?int}>>
     */
    public static function normalizeBins(array $settings): array
    {
        return collect($settings)->map(fn ($row) => collect($row['bins'] ?? (filled($row['default_location_id'] ?? null) ? [['location_id' => $row['default_location_id']]] : []))
            ->filter(fn ($bin) => filled($bin['location_id'] ?? null))
            ->map(fn ($bin) => ['location_id' => (int) $bin['location_id'], 'capacity' => filled($bin['capacity'] ?? null) ? (int) $bin['capacity'] : null])
            ->values()->all())->all();
    }

    /**
     * Simpan min/maks + lokasi tetap untuk SKU yang dikirim (hanya SKU di halaman itu).
     *
     * @param  array{warehouse_id: int|string, settings: array<int|string, array<string, mixed>>}  $data
     */
    public static function save(array $data, FixedBins $fixed): void
    {
        $warehouseId = (int) $data['warehouse_id'];
        $variantIds = ProductVariant::whereIn('id', array_keys($data['settings']))->pluck('id')->all();
        $bins = self::normalizeBins($data['settings']);

        DB::transaction(function () use ($data, $warehouseId, $variantIds, $bins, $fixed) {
            foreach ($data['settings'] as $variantId => $row) {
                if (! in_array((int) $variantId, $variantIds, true)) {
                    continue;
                }

                $values = [
                    'default_location_id' => $bins[$variantId][0]['location_id'] ?? null,
                    'min_qty' => filled($row['min_qty'] ?? null) ? (int) $row['min_qty'] : null,
                    'max_qty' => filled($row['max_qty'] ?? null) ? (int) $row['max_qty'] : null,
                ];
                $match = ['warehouse_id' => $warehouseId, 'product_variant_id' => (int) $variantId];

                if (array_filter($values, fn ($v) => $v !== null) === []) {
                    WarehouseVariantSetting::where($match)->delete();
                } else {
                    WarehouseVariantSetting::updateOrCreate($match, $values);
                }

                $fixed->sync($warehouseId, (int) $variantId, $bins[$variantId]);
            }
        });
    }
}
