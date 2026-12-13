<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockLedger;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\StockOverview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cek Stok di aplikasi Android: cari / scan SKU lalu lihat fisik, dipesan,
 * tersedia dan status di gudang aktif, plus rincian per bin, stok di gudang
 * lain dan mutasi terakhir. Hanya membaca; angkanya sama dengan halaman Stok web.
 */
class StockController extends Controller
{
    use MobileContext;

    private const PER_PAGE = 30;

    private const RECENT_MOVEMENTS = 15;

    public function index(Request $request): View
    {
        return view('mobile.stock', [
            'warehouse' => $this->mobileWarehouse($request),
            'filters' => StockOverview::FILTERS,
            // ?variant=ID (dari halaman hasil scan) langsung membuka rincian SKU itu.
            'open' => $request->filled('variant') ? ProductVariant::query()->whereKey($request->integer('variant'))->first(['id', 'sku']) : null,
        ]);
    }

    /** Daftar SKU beserta angka stoknya di gudang aktif (JSON, per halaman). */
    public function search(Request $request): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(StockOverview::FILTERS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim((string) ($data['q'] ?? ''));
        $page = (int) ($data['page'] ?? 1);

        $query = StockOverview::query($warehouseId, false, $data['status'] ?? null)
            ->when($search !== '', function (Builder $query) use ($search) {
                $aliasOwners = ProductBarcode::query()->where('barcode', $search)->pluck('product_variant_id');
                $query->where(fn ($q) => $q
                    ->where('product_variants.sku', 'like', "%{$search}%")
                    ->orWhere('product_variants.barcode', $search)
                    ->orWhereIn('product_variants.id', $aliasOwners)
                    ->orWhere('products.name', 'like', "%{$search}%"));
            });

        // Ringkasan hanya dihitung sekali (halaman pertama) supaya "muat lebih" ringan.
        $totals = $page === 1 ? StockOverview::totals(clone $query) : null;

        $rows = $query->with('product.unit')
            ->orderBy('product_variants.sku')
            ->forPage($page, self::PER_PAGE + 1)
            ->get();
        $hasMore = $rows->count() > self::PER_PAGE;

        return response()->json([
            'page' => $page,
            'has_more' => $hasMore,
            'totals' => $totals,
            'rows' => $rows->take(self::PER_PAGE)->map(fn (ProductVariant $v) => $this->row($v))->values(),
        ]);
    }

    /** Rincian satu SKU: angka di gudang aktif, isi per bin, gudang lain dan mutasi terakhir. */
    public function show(Request $request, ProductVariant $variant): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);

        $overview = StockOverview::query($warehouseId, true)
            ->with('product.unit')
            ->where('product_variants.id', $variant->id)
            ->first();

        $bins = Stock::query()
            ->with('location:id,code')
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variant->id)
            ->where('qty', '!=', 0)
            ->orderByRaw('warehouse_location_id IS NULL')
            ->get()
            ->sortBy(fn (Stock $stock) => $stock->location?->code ?? '')
            ->map(fn (Stock $stock) => ['location' => $stock->location?->code ?? 'Tanpa bin', 'qty' => (int) $stock->qty])
            ->values();

        // Gudang lain yang boleh diakses user (scope global membatasi otomatis).
        $others = Stock::query()
            ->join('warehouses', 'warehouses.id', '=', 'stocks.warehouse_id')
            ->where('stocks.product_variant_id', $variant->id)
            ->where('stocks.warehouse_id', '!=', $warehouseId)
            ->where('warehouses.is_active', true)
            ->groupBy('warehouses.id', 'warehouses.code', 'warehouses.name')
            ->orderBy('warehouses.code')
            ->selectRaw('warehouses.code, warehouses.name, SUM(stocks.qty) as qty')
            ->havingRaw('SUM(stocks.qty) <> 0')
            ->get()
            ->map(fn ($row) => ['code' => $row->code, 'name' => $row->name, 'qty' => (int) $row->qty])
            ->values();

        $types = StockMovement::TYPES;
        $recent = StockLedger::query()
            ->with(['movement:id,number,type,reference', 'location:id,code'])
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variant->id)
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->limit(self::RECENT_MOVEMENTS)
            ->get()
            ->map(fn (StockLedger $row) => [
                'date' => $row->movement_date->format('d/m/Y'),
                'number' => $row->movement?->number,
                'type' => $types[$row->type]['label'] ?? ($types[$row->movement?->type]['label'] ?? $row->type),
                'reference' => $row->movement?->reference,
                'location' => $row->location?->code ?? 'Tanpa bin',
                'in' => (int) $row->qty_in,
                'out' => (int) $row->qty_out,
            ])
            ->values();

        return response()->json([
            'variant' => $overview ? $this->row($overview) : [
                'id' => $variant->id, 'sku' => $variant->sku, 'barcode' => $variant->barcode,
                'name' => $variant->product?->name, 'variant' => $variant->name, 'unit' => $variant->product?->unit?->code,
                'on_hand' => 0, 'reserved' => 0, 'available' => 0, 'held' => 0, 'minimum' => null, 'location_count' => 0,
                'status' => 'out', 'status_label' => StockOverview::STATUSES['out']['label'], 'tone' => 'plain',
            ],
            'warehouse' => Warehouse::query()->whereKey($warehouseId)->first(['id', 'code', 'name']),
            'bins' => $bins,
            'others' => $others,
            'recent' => $recent,
        ]);
    }

    /** @return array<string, mixed> */
    private function row(ProductVariant $v): array
    {
        $status = StockOverview::status($v);

        return [
            'id' => $v->id,
            'sku' => $v->sku,
            'barcode' => $v->barcode,
            'name' => $v->product?->name,
            'variant' => $v->name,
            'unit' => $v->product?->unit?->code,
            'on_hand' => (int) $v->on_hand,
            'reserved' => (int) $v->reserved,
            'available' => (int) $v->available,
            'held' => (int) $v->held,
            'minimum' => $v->minimum === null ? null : (int) $v->minimum,
            'location_count' => (int) $v->location_count,
            'status' => $status,
            'status_label' => StockOverview::STATUSES[$status]['label'],
            'tone' => match ($status) {
                'short' => 'bad',
                'out' => 'plain',
                'low' => 'warn',
                default => 'ok',
            },
        ];
    }
}
