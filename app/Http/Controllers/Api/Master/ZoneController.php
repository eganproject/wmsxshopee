<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\ZoneRequest;
use App\Models\WarehouseZone;
use App\Support\Frontend;
use App\Support\Master\Zones;
use App\Support\ZoneDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ZoneController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $zones = Zones::query($request)->paginate(Zones::PER_PAGE)->withQueryString();
        $filters = $request->only(['search', 'warehouse', 'type']);

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'warehouse', 'type']),
            'options' => [
                'warehouses' => $this->warehouseOptions(),
                'types' => collect(WarehouseZone::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            ],
            'rows' => $zones->getCollection()->map(fn (WarehouseZone $z) => [
                'id' => $z->id,
                'code' => $z->code,
                'name' => $z->name,
                'warehouse' => "{$z->warehouse->code} · {$z->warehouse->name}",
                'type' => $z->typeLabel(),
                'moving_area' => $z->moving_area,
                'moving_area_label' => $z->movingAreaLabel(),
                'racks_count' => $z->racks_count,
                'sort_order' => $z->sort_order,
                'is_active' => $z->is_active,
                'show_url' => Frontend::url('areas.zone', $z),
                'label_url' => route('labels.areas', ['zones' => [$z->id]]),
                'racks_url' => Frontend::url('master.racks.index', ['zone' => $z->id]),
                'add_rack_url' => Frontend::url('master.racks.create', ['zone' => $z->id]),
                'edit_url' => Frontend::url('master.zones.edit', $z),
            ])->all(),
            'pagination' => $this->paginated($zones),
            'urls' => [
                'create' => Frontend::url('master.zones.create', ['warehouse' => $request->input('warehouse')]),
                'import' => route('master.locations.import'),
                'labels_all' => route('labels.areas', [...array_filter($filters), 'all' => 'zones']),
                'labels' => route('labels.areas'),
            ],
            'can' => $this->can($request, 'warehouses'),
        ]);
    }

    public function form(Request $request, ?WarehouseZone $zone = null): JsonResponse
    {
        $zone ??= new WarehouseZone(['warehouse_id' => $request->integer('warehouse') ?: null, 'type' => 'storage', 'is_active' => true]);

        return response()->json([
            'record' => [
                ...$zone->only(['id', 'warehouse_id', 'code', 'name', 'type', 'sort_order', 'moving_area', 'description']),
                'is_active' => (bool) $zone->is_active,
            ],
            'options' => [
                'warehouses' => $this->warehouseOptions(),
                'types' => collect(WarehouseZone::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
                'moving_areas' => collect(WarehouseZone::MOVING_AREAS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            ],
            'urls' => ['back' => Frontend::url('master.zones.index', ['warehouse' => $zone->warehouse_id])],
        ]);
    }

    public function store(ZoneRequest $request): JsonResponse
    {
        $zone = WarehouseZone::create($request->payload());

        return $this->result("Zona {$zone->name} berhasil ditambahkan.", redirect: Frontend::url('master.zones.index', ['warehouse' => $zone->warehouse_id]));
    }

    public function update(ZoneRequest $request, WarehouseZone $zone): JsonResponse
    {
        $data = $request->payload();

        if ($reason = Zones::updateBlocker($zone, $data)) {
            return $this->result($reason, 'error');
        }

        $zone->update($data);

        return $this->result("Zona {$zone->name} berhasil diperbarui.", redirect: Frontend::url('master.zones.index', ['warehouse' => $zone->warehouse_id]));
    }

    public function destroy(WarehouseZone $zone): JsonResponse
    {
        if ($reason = ZoneDeletion::blocker($zone)) {
            return $this->result("Zona {$zone->name} tidak bisa dihapus: {$reason}. Nonaktifkan zona sebagai gantinya.", 'error');
        }

        $deleted = ZoneDeletion::delete($zone);

        return $this->result("Zona {$zone->name} berhasil dihapus".ZoneDeletion::describe($deleted).'.');
    }

    /** Hapus massal: satu pesan per jenis hasil (berhasil / dilewati / tidak ditemukan). */
    public function destroyMany(Request $request): JsonResponse
    {
        $data = $request->validate([
            'zones' => ['required', 'array', 'max:200'],
            'zones.*' => ['integer', 'distinct'],
        ], ['zones.required' => 'Pilih zona yang akan dihapus.', 'zones.max' => 'Maksimal :max zona sekali hapus.']);

        return response()->json(['messages' => Zones::describeMany(Zones::destroyMany($data['zones']))]);
    }
}
