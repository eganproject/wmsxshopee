<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\SkuSettingsRequest;
use App\Services\FixedBins;
use App\Support\Inventory\SkuSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** SKU per Gudang untuk frontend Next.js (/app/inventori/sku-gudang): lokasi tetap + stok min/maks per SKU. */
class SkuSettingController extends Controller
{
    use RespondsForNext;

    public function index(Request $request, FixedBins $fixed): JsonResponse
    {
        $data = SkuSettings::pageData($request, $fixed);
        $warehouse = $data['warehouse'];
        $variants = $data['variants'];

        return response()->json([
            'query' => $this->query($request),
            'warehouse' => $warehouse ? ['id' => $warehouse->id, 'code' => $warehouse->code, 'name' => $warehouse->name, 'has_supply' => (bool) $warehouse->supply_warehouse_id] : null,
            'options' => [
                'warehouses' => $data['warehouses']->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"])->values(),
                'locations' => $data['locations']->map(fn ($l) => ['value' => (string) $l->id, 'text' => $l->code.' · '.$l->typeLabel()])->values(),
                'filters' => [['value' => '', 'label' => 'Semua SKU'], ['value' => 'stocked', 'label' => 'Ada stok di gudang ini'], ['value' => 'unset', 'label' => 'Belum punya lokasi tetap']],
            ],
            'rows' => $variants->getCollection()->map(function ($variant) use ($data) {
                $setting = $data['settings'][$variant->id] ?? null;
                $qty = (int) ($data['stock'][$variant->id] ?? 0);

                return [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'label' => trim($variant->product?->name.' · '.$variant->name, ' ·').($variant->pcs_per_carton ? ' · isi '.$variant->pcs_per_carton.'/koli' : ''),
                    'qty' => $qty,
                    'carton_label' => $variant->cartonLabel($qty),
                    'bins_now' => ($data['bins'][$variant->id] ?? collect())->values(),
                    'fixed' => $data['fixedBins'][$variant->id] ?? [],
                    'min_qty' => $setting?->min_qty,
                    'max_qty' => $setting?->max_qty,
                    'min_default' => $variant->min_stock,
                ];
            })->values(),
            'pagination' => $this->paginated($variants),
            'urls' => ['import' => route('inventory.sku-settings.import', ['warehouse' => $warehouse?->id])],
            'can' => ['edit' => $request->user()->can('inventory.create')],
        ]);
    }

    public function update(SkuSettingsRequest $request, FixedBins $fixed): JsonResponse
    {
        SkuSettings::save($request->validated(), $fixed);

        return $this->result('Lokasi tetap & stok min/maks disimpan.');
    }
}
