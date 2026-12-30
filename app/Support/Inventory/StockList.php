<?php

namespace App\Support\Inventory;

use App\Models\Bundle;
use App\Models\Carton;
use App\Models\ProductBarcode;
use App\Models\SalesOrder;
use App\Models\Stock;
use App\Models\Warehouse;
use App\Services\SalesOrderService;
use App\Services\WarehouseSupply;
use App\Support\Frontend;
use App\Support\StockOverview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Query halaman Stok (per SKU, per lokasi, paket virtual) yang dipakai bersama oleh
 * halaman Blade (Inventory\StockController) dan API Next.js (Api\Inventory\StockController).
 * Hanya membaca; tidak mengubah stok maupun pesanan.
 */
class StockList
{
    public const PER_PAGE = 25;

    /** Pilihan jumlah baris per halaman yang boleh diminta lewat ?per_page=. */
    public const PER_PAGE_OPTIONS = [25, 50, 100];

    public const MODES = ['variant', 'location', 'bundle'];

    private const MAX_SEARCH_TERMS = 500;

    public readonly string $mode;

    public readonly ?int $warehouseId;

    public readonly bool $withZero;

    /** Filter cepat per SKU (StockOverview::FILTERS), null bila tidak ada. */
    public readonly ?string $filter;

    /** @var list<string> */
    public readonly array $terms;

    public function __construct(private Request $request)
    {
        $this->mode = in_array($request->input('view'), self::MODES, true) ? $request->input('view') : 'variant';
        $this->warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;
        $this->withZero = $request->boolean('zero');
        $this->filter = $this->mode === 'variant' && array_key_exists((string) $request->input('status'), StockOverview::FILTERS) ? $request->input('status') : null;
        $this->terms = self::searchTerms($request);
    }

    /** @return Collection<int, Warehouse> */
    public function warehouses(): Collection
    {
        return Warehouse::orderBy('code')->get();
    }

    /** Baris per halaman: ?per_page= bila termasuk pilihan, selain itu bawaan 25. */
    public function perPage(): int
    {
        $perPage = (int) $this->request->input('per_page');

        return in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : self::PER_PAGE;
    }

    public function filtered(): bool
    {
        return $this->request->hasAny(['search', 'warehouse', 'zero', 'status']);
    }

    /** Per SKU: varian + angka stok (StockOverview), sudah difilter pencarian, belum diurutkan. */
    public function variantQuery(): Builder
    {
        return StockOverview::query($this->warehouseId, $this->withZero, $this->filter)
            ->when($this->terms, function (Builder $query, array $terms) {
                if (count($terms) > 1) {
                    $query->where(fn ($q) => $q
                        ->whereIn('product_variants.sku', $terms)
                        ->orWhereIn('product_variants.barcode', $terms)
                        ->orWhereIn('product_variants.id', self::aliasOwners($terms))
                        ->orWhereIn('products.name', $terms));

                    return;
                }

                $search = $terms[0];
                $query->where(fn ($q) => $q
                    ->where('product_variants.sku', 'like', "%{$search}%")
                    ->orWhere('product_variants.barcode', $search)
                    ->orWhereIn('product_variants.id', self::aliasOwners([$search]))
                    ->orWhere('products.name', 'like', "%{$search}%"));
            });
    }

    /**
     * Stok jual (yang dikirim ke marketplace) per varian; hanya bila satu gudang dipilih.
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, int>
     */
    public function sellable(array $variantIds): Collection
    {
        return $this->warehouseId && $variantIds
            ? app(WarehouseSupply::class)->sellable($this->warehouseId, $variantIds)->map(fn ($row) => $row['sellable'])
            : collect();
    }

    /** Per lokasi bin: baris stocks, sudah difilter, belum diurutkan / di-eager-load. */
    public function locationQuery(): Builder
    {
        return Stock::query()
            ->when(! $this->withZero, fn ($query) => $query->where('stocks.qty', '!=', 0))
            ->when($this->warehouseId, fn ($query) => $query->where('stocks.warehouse_id', $this->warehouseId))
            ->when($this->terms, function (Builder $query, array $terms) {
                if (count($terms) > 1) {
                    $query->where(fn ($q) => $q
                        ->whereHas('variant', fn ($v) => $v
                            ->whereIn('sku', $terms)
                            ->orWhereIn('barcode', $terms)
                            ->orWhereIn('id', self::aliasOwners($terms))
                            ->orWhereHas('product', fn ($p) => $p->whereIn('name', $terms)))
                        ->orWhereHas('location', fn ($l) => $l->whereIn('code', $terms)));

                    return;
                }

                $search = $terms[0];
                $query->where(fn ($q) => $q
                    ->whereHas('variant', fn ($v) => $v
                        ->where('sku', 'like', "%{$search}%")
                        ->orWhere('barcode', $search)
                        ->orWhereHas('aliases', fn ($a) => $a->where('barcode', $search))
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")))
                    ->orWhereHas('location', fn ($l) => $l->where('code', 'like', "%{$search}%")));
            });
    }

    /** Urutan tampilan per lokasi: gudang, kode bin, lalu id. */
    public function locationOrdered(): Builder
    {
        return $this->locationQuery()
            ->with(['variant.product.unit', 'warehouse', 'location'])
            ->leftJoin('warehouse_locations', 'warehouse_locations.id', '=', 'stocks.warehouse_location_id')
            ->orderBy('stocks.warehouse_id')
            ->orderBy('warehouse_locations.code')
            ->orderBy('stocks.id')
            ->select('stocks.*');
    }

    /** Qty per bin yang sudah dialokasikan picking: closure(Stock) => int. */
    public function pickedQty(): \Closure
    {
        $picked = StockOverview::pickedByLocation($this->warehouseId);

        return fn (Stock $s) => (int) ($picked[StockOverview::locationKey($s->product_variant_id, $s->warehouse_id, $s->warehouse_location_id)] ?? 0);
    }

    /** Paket virtual: bundle aktif (atau semua bila zero) yang punya isi, difilter pencarian, urut SKU. */
    public function bundleQuery(): Builder
    {
        return Bundle::query()
            ->with('items.variant.product.unit')
            ->whereHas('items')
            ->when(! $this->withZero, fn ($query) => $query->where('is_active', true))
            ->when($this->terms, function (Builder $query, array $terms) {
                if (count($terms) > 1) {
                    $query->where(fn ($q) => $q
                        ->whereIn('sku', $terms)
                        ->orWhereIn('barcode', $terms)
                        ->orWhereIn('name', $terms)
                        ->orWhereHas('items.variant', fn ($v) => $v->whereIn('sku', $terms)->orWhereIn('id', self::aliasOwners($terms))));

                    return;
                }

                $search = $terms[0];
                $query->where(fn ($q) => $q
                    ->where('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', $search)
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', "%{$search}%")->orWhereIn('id', self::aliasOwners([$search]))));
            })
            ->orderBy('sku');
    }

    /**
     * Per paket: tersedia (bisa dibuat), dipesan, stok jual, plus tersedia per barang isi.
     * Tanpa filter gudang, angka per gudang aktif dijumlah (paket tidak bisa dirakit dari dua gudang).
     *
     * @param  Collection<int, Bundle>  $bundles
     * @return array{available: Collection, reserved: Collection, components: Collection, sellable: Collection}
     */
    public function bundleLevels(Collection $bundles): array
    {
        $warehouses = $this->warehouses();
        $selected = $this->warehouseId ? $warehouses->where('id', $this->warehouseId) : $warehouses->where('is_active', true);

        $variantIds = $bundles->flatMap(fn (Bundle $b) => $b->items->pluck('product_variant_id'))->unique()->values()->all();
        $components = collect();
        $available = collect();

        foreach ($selected as $warehouse) {
            $stock = app(SalesOrderService::class)->availability($warehouse->id, $variantIds);
            foreach ($stock as $id => $row) {
                $components[$id] = ($components[$id] ?? 0) + $row['available'];
            }
            foreach ($bundles as $bundle) {
                $available[$bundle->id] = ($available[$bundle->id] ?? 0) + (int) max(0, $bundle->items->min(
                    fn ($item) => intdiv(max(0, $stock[$item->product_variant_id]['available'] ?? 0), max(1, $item->qty))
                ));
            }
        }

        $reserved = SalesOrder::query()
            ->join('sales_order_bundles', 'sales_order_bundles.sales_order_id', '=', 'sales_orders.id')
            ->where(fn ($q) => SalesOrder::whereReserving($q))
            ->whereIn('sales_orders.warehouse_id', $selected->pluck('id'))
            ->whereIn('sales_order_bundles.bundle_id', $bundles->pluck('id'))
            ->groupBy('sales_order_bundles.bundle_id')
            ->selectRaw('sales_order_bundles.bundle_id, SUM(sales_order_bundles.qty) as qty')
            ->pluck('qty', 'bundle_id');

        return [
            'available' => $available,
            'reserved' => $reserved->map(fn ($qty) => (int) $qty),
            'components' => $components,
            'sellable' => $this->warehouseId ? app(WarehouseSupply::class)->bundleSellable($this->warehouseId, $bundles) : collect(),
        ];
    }

    /**
     * Varian pemilik barcode alias (Master › Barcode) untuk kode-kode ini, sebagai subquery.
     *
     * @param  list<string>  $codes
     */
    public static function aliasOwners(array $codes): QueryBuilder
    {
        return ProductBarcode::query()->toBase()->whereIn('barcode', $codes)->select('product_variant_id');
    }

    /**
     * Koli nyata (tabel cartons, status masih berisi) per varian pada gudang yang dipilih:
     * jumlah koli dan isi pcs. Beda dengan ProductVariant::cartonLabel() yang hanya
     * perkiraan dari "Isi per Koli" master produk.
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, array{count: int, pcs: int}>
     */
    public function cartonsByVariant(array $variantIds): Collection
    {
        if (! $variantIds) {
            return collect();
        }

        return Carton::query()
            ->active()
            ->whereIn('product_variant_id', $variantIds)
            ->when($this->warehouseId, fn ($q) => $q->where('warehouse_id', $this->warehouseId))
            ->groupBy('product_variant_id')
            ->selectRaw('product_variant_id, COUNT(*) as cartons, SUM(qty_current) as pcs')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->product_variant_id => ['count' => (int) $row->cartons, 'pcs' => (int) $row->pcs]]);
    }

    /**
     * Koli nyata per baris stok (varian + gudang + bin), untuk tampilan per lokasi.
     *
     * @param  Collection<int, Stock>  $stocks
     * @return Collection<string, array{count: int, pcs: int}> kunci "variant:warehouse:location"
     */
    public function cartonsByStock(Collection $stocks): Collection
    {
        if ($stocks->isEmpty()) {
            return collect();
        }

        return Carton::query()
            ->active()
            ->whereIn('product_variant_id', $stocks->pluck('product_variant_id')->unique()->all())
            ->whereIn('warehouse_id', $stocks->pluck('warehouse_id')->unique()->all())
            ->groupBy('product_variant_id', 'warehouse_id', 'warehouse_location_id')
            ->selectRaw('product_variant_id, warehouse_id, warehouse_location_id, COUNT(*) as cartons, SUM(qty_current) as pcs')
            ->get()
            ->mapWithKeys(fn ($row) => [
                self::stockKey((int) $row->product_variant_id, (int) $row->warehouse_id, $row->warehouse_location_id ? (int) $row->warehouse_location_id : null) => ['count' => (int) $row->cartons, 'pcs' => (int) $row->pcs],
            ]);
    }

    public function canViewCartons(): bool
    {
        return (bool) $this->request->user()?->can('cartons.view');
    }

    public static function stockKey(int $variantId, int $warehouseId, ?int $locationId): string
    {
        return $variantId.':'.$warehouseId.':'.($locationId ?? '');
    }

    /**
     * Info koli satu baris: koli nyata bila ada (count, pcs, pcs lepas = stok − isi koli,
     * tautan ke daftar Koli), kalau tidak ada perkiraan dari Isi per Koli (estimate), atau null.
     *
     * @param  array{count: int, pcs: int}|null  $real
     * @return array{count: int, pcs: int, loose: int, text: string, url: ?string}|null
     */
    public static function cartonInfo(?array $real, int $qty, ?string $estimate, ?string $url): ?array
    {
        if ($real && $real['count'] > 0) {
            $loose = max(0, $qty - $real['pcs']);
            $fmt = fn (int $n) => number_format($n, 0, ',', '.');
            $text = $fmt($real['count']).' koli ('.$fmt($real['pcs']).' pcs)'.($loose > 0 ? ' · '.$fmt($loose).' pcs lepas' : '');

            return ['count' => $real['count'], 'pcs' => $real['pcs'], 'loose' => $loose, 'text' => $text, 'url' => $url];
        }

        return $estimate === null ? null : ['count' => 0, 'pcs' => 0, 'loose' => $qty, 'text' => '≈ '.$estimate, 'url' => null];
    }

    /** Tautan daftar Koli yang masih berisi untuk satu varian (dan gudang / bin bila dipilih). */
    public static function cartonsUrl(bool $allowed, int $variantId, ?int $warehouseId, ?int $locationId = null): ?string
    {
        return $allowed ? Frontend::url('inventory.cartons.index', array_filter(['variant' => $variantId, 'warehouse' => $warehouseId, 'location' => $locationId, 'status' => 'active'])) : null;
    }

    /**
     * Isi kotak cari dipecah per baris, koma atau titik koma, supaya banyak SKU / barcode
     * bisa ditempel sekaligus (sama seperti cari banyak di halaman Pesanan). Spasi tidak
     * memecah karena nama produk memakai spasi. Banyak kata dicocokkan persis.
     *
     * @return list<string>
     */
    public static function searchTerms(Request $request): array
    {
        return collect(preg_split('/[\r\n,;]+/', (string) $request->input('search')) ?: [])
            ->map(fn ($term) => trim($term))
            ->filter(fn ($term) => $term !== '')
            ->unique()
            ->take(self::MAX_SEARCH_TERMS)
            ->values()
            ->all();
    }
}
