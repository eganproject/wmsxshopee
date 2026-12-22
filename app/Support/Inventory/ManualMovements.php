<?php

namespace App\Support\Inventory;

use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Support\Barcodes;
use Illuminate\Support\Collection;

/** Data form Catat Mutasi manual (Transfer Lokasi); dipakai Blade dan API. */
class ManualMovements
{
    public const HINTS = [
        'transfer' => 'Pindahkan stok dari satu lokasi bin ke lokasi lain di gudang yang sama.',
    ];

    /** @return array{type: string, meta: array<string, mixed>, warehouses: Collection, locations: Collection, variants: Collection} */
    public static function formData(string $type): array
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('code')->get();

        return [
            'type' => $type,
            'meta' => StockMovement::TYPES[$type],
            'warehouses' => $warehouses,
            'locations' => WarehouseLocation::query()
                ->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->orderBy('code')
                ->get(['id', 'warehouse_id', 'code', 'is_active'])
                ->map(fn ($location) => ['id' => $location->id, 'warehouse_id' => $location->warehouse_id, 'code' => $location->code, 'active' => $location->is_active])
                ->values(),
            'variants' => ProductVariant::query()
                ->with('product:id,name')
                ->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->orderBy('sku')
                ->get()
                ->map(fn ($variant) => ['id' => $variant->id, 'sku' => $variant->sku, 'barcode' => $variant->barcode, 'aliases' => Barcodes::aliasesOf($variant->id), 'label' => $variant->displayName()])
                ->values(),
        ];
    }
}
