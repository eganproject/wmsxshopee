<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Support\Frontend;
use App\Support\Inventory\StockList;
use App\Support\StockOverview;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Halaman Stok untuk frontend Next.js (/app/inventori/stok): per SKU, per lokasi, paket virtual. */
class StockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $list = new StockList($request);
        $user = $request->user();
        $canViewOrders = $user->can('sales.view');
        $wh = $list->warehouseId;
        $ordersUrl = fn (array $params) => $canViewOrders ? Frontend::url('sales.orders.index', array_filter([...$params, 'warehouse' => $wh])) : null;

        $payload = match ($list->mode) {
            'location' => $this->byLocation($list),
            'bundle' => $this->byBundle($list, $ordersUrl, $user->can('products.edit')),
            default => $this->byVariant($list, $ordersUrl),
        };

        return response()->json($payload + [
            'mode' => $list->mode,
            'query' => collect($request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all(),
            'filter' => $list->filter,
            'filtered' => $list->filtered(),
            'search_terms' => count($list->terms),
            'show_sellable' => (bool) $wh,
            'options' => [
                'warehouses' => $list->warehouses()->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->values(),
                'filters' => collect(StockOverview::FILTERS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'per_page' => StockList::PER_PAGE_OPTIONS,
            ],
            'urls' => [
                'export' => route('inventory.stocks.index', [...$request->except('page'), 'export' => 'xlsx']),
                'blade' => route('inventory.stocks.index', $request->query()),
            ],
            'create_menu' => self::createMenu($user),
        ]);
    }

    /**
     * Tombol "Catat Mutasi": pilihan jenis sesuai hak akses (padanan x-inventory.create-menu).
     *
     * @return list<array{label: string, hint: ?string, url: string, icon: string}>
     */
    public static function createMenu($user): array
    {
        $items = [];
        if ($user->can('inventory.create')) {
            foreach (StockMovement::MANUAL_TYPES as $type) {
                $items[] = ['label' => StockMovement::TYPES[$type]['label'], 'hint' => null, 'url' => Frontend::url('inventory.movements.create', ['type' => $type]), 'icon' => StockMovement::TYPES[$type]['icon']];
            }
        }
        if ($user->can('adjustments.create')) {
            $items[] = ['label' => 'Penyesuaian', 'hint' => 'Perlu approval sebelum stok berubah', 'url' => Frontend::url('inventory.adjustments.create'), 'icon' => 'heroicon-o-adjustments-horizontal'];
        }
        if ($user->can('inventory.create')) {
            $items[] = ['label' => 'Impor Stok Awal (Excel)', 'hint' => null, 'url' => route('inventory.opening-stock.create'), 'icon' => 'heroicon-o-arrow-up-tray'];
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function byVariant(StockList $list, \Closure $ordersUrl): array
    {
        $query = $list->variantQuery();
        $rows = $query->with('product.unit')->orderBy('product_variants.sku')->paginate($list->perPage())->withQueryString();
        $sellable = $list->sellable($rows->pluck('id')->all());
        $cartons = $list->cartonsByVariant($rows->pluck('id')->all());
        $canViewCartons = request()->user()->can('cartons.view');
        $wh = $list->warehouseId;

        return [
            'rows' => $rows->getCollection()->map(function (ProductVariant $row) use ($ordersUrl, $sellable, $cartons, $canViewCartons, $wh) {
                $status = StockOverview::status($row);

                return [
                    'id' => $row->id,
                    'sku' => $row->sku,
                    'product' => $row->product?->name,
                    'name' => $row->name,
                    'unit' => $row->product?->unit?->code,
                    'on_hand' => (int) $row->on_hand,
                    'location_count' => (int) $row->location_count,
                    'reserved' => (int) $row->reserved,
                    'reserved_waiting' => (int) $row->reserved_waiting,
                    'reserved_picked' => (int) $row->reserved_picked,
                    'available' => (int) $row->available,
                    'carton' => StockList::cartonInfo($cartons[$row->id] ?? null, (int) $row->on_hand, $row->on_hand > 0 ? $row->cartonLabel((int) $row->on_hand) : null, StockList::cartonsUrl($canViewCartons, $row->id, $wh)),
                    'held' => (int) $row->held,
                    'sellable' => $wh ? (int) ($sellable[$row->id] ?? 0) : null,
                    'minimum' => $row->minimum === null ? null : (int) $row->minimum,
                    'status' => ['key' => $status] + StockOverview::STATUSES[$status],
                    'orders_url' => $row->reserved > 0 ? $ordersUrl(['search' => $row->sku]) : null,
                    'drafts_url' => $row->held > 0 ? $ordersUrl(['search' => $row->sku, 'status' => 'draft']) : null,
                    'location_url' => Frontend::url('inventory.stocks.index', array_filter(['view' => 'location', 'search' => $row->sku, 'warehouse' => $wh])),
                    'card_url' => Frontend::url('inventory.stock-card.index', array_filter(['variant' => $row->id, 'warehouse' => $wh])),
                ];
            })->values(),
            'pagination' => $this->pagination($rows),
        ];
    }

    /** @return array<string, mixed> */
    private function byLocation(StockList $list): array
    {
        $totalQty = (int) $list->locationQuery()->sum('stocks.qty');
        $pickedQty = $list->pickedQty();
        $rows = $list->locationOrdered()->paginate($list->perPage())->withQueryString();
        $cartons = $list->cartonsByStock($rows->getCollection());
        $canViewCartons = request()->user()->can('cartons.view');

        return [
            'total_qty' => $totalQty,
            'rows' => $rows->getCollection()->map(function (Stock $stock) use ($pickedQty, $cartons, $canViewCartons) {
                $taken = $pickedQty($stock);
                $key = StockList::stockKey($stock->product_variant_id, $stock->warehouse_id, $stock->warehouse_location_id);

                return [
                    'id' => $stock->id,
                    'sku' => $stock->variant->sku,
                    'product' => $stock->variant->product->name,
                    'name' => $stock->variant->name,
                    'unit' => $stock->variant->product->unit?->code,
                    'warehouse' => $stock->warehouse->code,
                    'location' => $stock->location?->code,
                    'qty' => (int) $stock->qty,
                    'carton' => StockList::cartonInfo($cartons[$key] ?? null, (int) $stock->qty, $stock->variant->cartonLabel((int) $stock->qty), StockList::cartonsUrl($canViewCartons, $stock->product_variant_id, $stock->warehouse_id, $stock->warehouse_location_id)),
                    'picked' => $taken,
                    'free' => (int) $stock->qty - $taken,
                    'card_url' => Frontend::url('inventory.stock-card.index', array_filter([
                        'variant' => $stock->product_variant_id,
                        'warehouse' => $stock->warehouse_id,
                        'location' => $stock->warehouse_location_id ?? 'none',
                    ])),
                ];
            })->values(),
            'pagination' => $this->pagination($rows),
        ];
    }

    /** @return array<string, mixed> */
    private function byBundle(StockList $list, \Closure $ordersUrl, bool $canEdit): array
    {
        $rows = $list->bundleQuery()->paginate($list->perPage())->withQueryString();
        $levels = $list->bundleLevels($rows->getCollection());
        $wh = $list->warehouseId;

        return [
            'rows' => $rows->getCollection()->map(function (Bundle $bundle) use ($levels, $ordersUrl, $canEdit, $wh) {
                $available = (int) ($levels['available'][$bundle->id] ?? 0);
                $reserved = (int) ($levels['reserved'][$bundle->id] ?? 0);
                // Barang isi yang membatasi jumlah paket.
                $limits = $bundle->items->map(fn ($item) => intdiv(max(0, $levels['components'][$item->product_variant_id] ?? 0), max(1, $item->qty)));
                $lowest = $limits->min();

                return [
                    'id' => $bundle->id,
                    'sku' => $bundle->sku,
                    'name' => $bundle->name,
                    'is_active' => (bool) $bundle->is_active,
                    'items' => $bundle->items->values()->map(fn ($item, $i) => [
                        'sku' => $item->variant?->sku,
                        'qty' => (int) $item->qty,
                        'available' => (int) ($levels['components'][$item->product_variant_id] ?? 0),
                        'unit' => $item->variant?->product?->unit?->code,
                        'limiting' => $limits[$i] === $lowest && $bundle->items->count() > 1,
                        'stock_url' => Frontend::url('inventory.stocks.index', array_filter(['search' => $item->variant?->sku, 'warehouse' => $wh])),
                    ])->all(),
                    'reserved' => $reserved,
                    'available' => $available,
                    'sellable' => $wh ? (int) ($levels['sellable'][$bundle->id] ?? 0) : null,
                    'orders_url' => $reserved > 0 ? $ordersUrl(['search' => $bundle->sku]) : null,
                    'edit_url' => $canEdit ? route('master.bundles.edit', $bundle) : null,
                ];
            })->values(),
            'pagination' => $this->pagination($rows),
        ];
    }

    /** @return array<string, mixed> */
    private function pagination(LengthAwarePaginator $rows): array
    {
        return [
            'total' => $rows->total(),
            'per_page' => $rows->perPage(),
            'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),
            'from' => $rows->firstItem(),
            'to' => $rows->lastItem(),
        ];
    }
}
