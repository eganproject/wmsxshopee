<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\WarehouseRequest;
use App\Models\Warehouse;
use App\Support\Frontend;
use App\Support\Master\Warehouses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $warehouses = Warehouses::query($request)->paginate(Warehouses::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'status']),
            'options' => ['statuses' => $this->statusOptions()],
            'rows' => $warehouses->getCollection()->map(fn (Warehouse $w) => [
                'id' => $w->id,
                'code' => $w->code,
                'name' => $w->name,
                'supply' => $w->supplyWarehouse?->code,
                'receiving' => $w->receivingSummary(),
                'location' => collect([$w->city, $w->province])->filter()->join(', ') ?: null,
                'pic_name' => $w->pic_name,
                'phone' => $w->phone,
                'zones_count' => $w->zones_count,
                'racks_count' => $w->racks_count,
                'locations_count' => $w->locations_count,
                'is_active' => $w->is_active,
                'zones_url' => Frontend::url('master.zones.index', ['warehouse' => $w->id]),
                'racks_url' => Frontend::url('master.racks.index', ['warehouse' => $w->id]),
                'locations_url' => Frontend::url('master.locations.index', ['warehouse' => $w->id]),
                'edit_url' => Frontend::url('master.warehouses.edit', $w),
            ])->all(),
            'pagination' => $this->paginated($warehouses),
            'urls' => [
                'create' => Frontend::url('master.warehouses.create'),
                'labels' => route('labels.locations'),
            ],
            'can' => $this->can($request, 'warehouses'),
        ]);
    }

    public function form(?Warehouse $warehouse = null): JsonResponse
    {
        $warehouse ??= new Warehouse(['is_active' => true, 'supply_stock_percent' => 100]);

        return response()->json([
            'record' => [
                ...$warehouse->only(['id', 'code', 'name', 'pic_name', 'phone', 'address', 'city', 'province', 'postal_code', 'supply_warehouse_id', 'notes']),
                'supply_stock_percent' => $warehouse->supply_stock_percent ?? 100,
                'receiving_unit' => $warehouse->receiving_unit ?? 'pcs',
                'carton_label' => $warehouse->carton_label ?? 'none',
                'carton_storage' => $warehouse->carton_storage ?? 'pcs',
                'receiving_putaway' => $warehouse->receiving_putaway ?? 'direct',
                'receiving_approval' => (bool) $warehouse->receiving_approval,
                'putaway_rack_scan' => $warehouse->putaway_rack_scan ?? 'optional',
                'receiving_bin_required' => (bool) $warehouse->receiving_bin_required,
                'is_active' => (bool) $warehouse->is_active,
            ],
            'options' => [
                'receiving_units' => collect(Warehouse::RECEIVING_UNITS)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label'], 'hint' => $meta['hint']])->values()->all(),
                'carton_labels' => collect(Warehouse::CARTON_LABELS)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label'], 'hint' => $meta['hint']])->values()->all(),
                'carton_storages' => collect(Warehouse::CARTON_STORAGES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label'], 'hint' => $meta['hint']])->values()->all(),
                'putaway_modes' => collect(Warehouse::PUTAWAY_MODES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label'], 'hint' => $meta['hint']])->values()->all(),
                'rack_scans' => collect(Warehouse::RACK_SCANS)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label'], 'hint' => $meta['hint']])->values()->all(),
                'supply' => Warehouses::supplyOptions($warehouse->exists ? $warehouse : null)->map(fn ($o) => ['id' => $o->id, 'code' => $o->code, 'name' => $o->name, 'is_active' => $o->is_active])->all(),
            ],
            'urls' => ['back' => Frontend::url('master.warehouses.index')],
        ]);
    }

    public function store(WarehouseRequest $request): JsonResponse
    {
        $warehouse = Warehouses::create($request->payload(), $request->user());

        return $this->result("Gudang {$warehouse->name} berhasil ditambahkan.", redirect: Frontend::url('master.warehouses.index'));
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): JsonResponse
    {
        $warehouse->update($request->payload());

        return $this->result("Gudang {$warehouse->name} berhasil diperbarui.", redirect: Frontend::url('master.warehouses.index'));
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        if ($reason = Warehouses::blocker($warehouse)) {
            return $this->result($reason, 'error');
        }

        $warehouse->delete();

        return $this->result("Gudang {$warehouse->name} berhasil dihapus.");
    }
}
