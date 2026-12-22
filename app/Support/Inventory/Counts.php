<?php

namespace App\Support\Inventory;

use App\Models\ProductVariant;
use App\Models\StockCount;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseZone;
use App\Services\StockCountService;
use App\Support\Barcodes;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Daftar, form, dan lembar hitung stock opname; dipakai controller Blade dan API. */
class Counts
{
    public const PER_PAGE = 20;

    public static function query(Request $request): Builder
    {
        return StockCount::query()
            ->with(['warehouse', 'zone', 'creator'])
            ->withCount(['items', 'items as counted_count' => fn ($q) => $q->whereNotNull('counted_qty')])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('search'), fn ($query) => $query->where('number', 'like', '%'.$request->string('search').'%'))
            ->latest('count_date')
            ->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'warehouse']);
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('stock-opname-'.now()->format('Ymd-His').'.xlsx',
            ['No. Dokumen', 'Tanggal', 'Status', 'Gudang', 'Cakupan', 'Jumlah Item', 'Sudah Dihitung', 'Dibuat Oleh', 'Catatan'],
            $query->lazy(500)->map(fn ($c) => [
                $c->number, $c->count_date->format('d/m/Y'), $c->statusLabel(), $c->warehouse?->code, $c->scopeLabel(), $c->items_count, $c->counted_count, $c->creator?->name, $c->notes,
            ]));
    }

    /** @return array{warehouses: Collection, zones: Collection} */
    public static function formData(): array
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('code')->get();

        return [
            'warehouses' => $warehouses,
            'zones' => WarehouseZone::whereIn('warehouse_id', $warehouses->pluck('id'))->orderBy('code')->get(['id', 'warehouse_id', 'code', 'name'])
                ->map(fn ($zone) => ['id' => $zone->id, 'warehouse_id' => $zone->warehouse_id, 'text' => "{$zone->code} · {$zone->name}"])->values(),
        ];
    }

    /**
     * Data lembar hitung draft: baris dengan saldo terbaru, lokasi yang boleh ditambah, bin tujuan, dan daftar varian.
     *
     * @return array{lines: Collection, scopeLocations: Collection, bins: Collection, allowUnbinned: bool, variants: Collection}
     */
    public static function sheet(StockCount $count, StockCountService $service): array
    {
        $count->loadMissing(['items.variant.product.unit', 'items.location', 'items.target']);
        $current = $service->currentBalances($count);
        $locations = WarehouseLocation::query()
            ->with('rack:id,warehouse_zone_id')
            ->where('warehouse_id', $count->warehouse_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'warehouse_id', 'warehouse_rack_id']);

        return [
            'lines' => $count->items->map(fn ($item) => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'sku' => $item->variant->sku,
                'barcode' => $item->variant->barcode,
                'label' => $item->variant->product->name.($item->variant->name ? ' / '.$item->variant->name : ''),
                'unit' => $item->variant->product->unit->code,
                'warehouse_location_id' => $item->warehouse_location_id,
                'location_code' => $item->location?->code,
                'system_qty' => $item->system_qty,
                'current_qty' => (int) ($current[$item->product_variant_id.':'.($item->warehouse_location_id ?? 'none')] ?? 0),
                'counted_qty' => $item->counted_qty,
                'target_location_id' => $item->target_location_id,
                'notes' => $item->notes,
            ])->values(),
            // Lokasi yang boleh ditambahkan sebagai baris baru (sesuai cakupan) & bin tujuan untuk stok tanpa bin.
            'scopeLocations' => $locations->filter(fn ($location) => $count->coversLocation($location))
                ->map(fn ($location) => ['id' => $location->id, 'code' => $location->code])->values(),
            'bins' => $locations->map(fn ($location) => ['id' => $location->id, 'code' => $location->code])->values(),
            'allowUnbinned' => $count->coversLocation(null),
            'variants' => ProductVariant::query()
                ->with('product:id,name,unit_id', 'product.unit:id,code')
                ->where('is_active', true)
                ->orderBy('sku')
                ->get()
                ->map(fn ($variant) => [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'barcode' => $variant->barcode, 'aliases' => Barcodes::aliasesOf($variant->id),
                    'label' => $variant->product->name.($variant->name ? ' / '.$variant->name : ''),
                    'unit' => $variant->product->unit?->code,
                ])
                ->values(),
        ];
    }

    /** Ringkasan lembar: baris dihitung, selisih lebih/kurang. @return array{total: int, counted: int, plus: int, minus: int} */
    public static function summary(StockCount $count): array
    {
        $variances = $count->items->map(fn ($item) => $item->variance())->filter(fn ($v) => $v !== null);

        return [
            'total' => $count->items->count(),
            'counted' => $variances->count(),
            'plus' => (int) $variances->filter(fn ($v) => $v > 0)->sum(),
            'minus' => (int) $variances->filter(fn ($v) => $v < 0)->sum(),
        ];
    }
}
