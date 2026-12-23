<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\RackRequest;
use App\Models\WarehouseRack;
use App\Support\Frontend;
use App\Support\Master\Racks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RackController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $racks = Racks::query($request)->paginate(Racks::PER_PAGE)->withQueryString();
        $filters = $request->only(['search', 'warehouse', 'zone']);

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'warehouse', 'zone']),
            'options' => [
                'warehouses' => $this->warehouseOptions(),
                'zones' => Racks::zoneOptions()->map(fn ($z) => ['id' => $z->id, 'label' => "{$z->warehouse->code} · {$z->code} · {$z->name}"])->all(),
            ],
            'rows' => $racks->getCollection()->map(fn (WarehouseRack $r) => [
                'id' => $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'warehouse' => $r->zone->warehouse->code,
                'zone' => "Zona {$r->zone->code} · {$r->zone->name}",
                'levels' => $r->levels,
                'locations_count' => $r->locations_count,
                'sort_order' => $r->sort_order,
                'is_active' => $r->is_active,
                'show_url' => Frontend::url('areas.rack', $r),
                'label_url' => route('labels.areas', ['racks' => [$r->id]]),
                'locations_url' => Frontend::url('master.locations.index', ['rack' => $r->id]),
                'add_location_url' => Frontend::url('master.locations.create', ['rack' => $r->id]),
                'edit_url' => Frontend::url('master.racks.edit', $r),
            ])->all(),
            'pagination' => $this->paginated($racks),
            'urls' => [
                'create' => Frontend::url('master.racks.create', ['zone' => $request->input('zone')]),
                'import' => route('master.locations.import'),
                'labels_all' => route('labels.areas', [...array_filter($filters), 'all' => 'racks']),
                'labels' => route('labels.areas'),
            ],
            'can' => $this->can($request, 'warehouses'),
        ]);
    }

    public function form(Request $request, ?WarehouseRack $rack = null): JsonResponse
    {
        $rack ??= new WarehouseRack(['warehouse_zone_id' => $request->integer('zone') ?: null, 'levels' => 4, 'is_active' => true]);

        return response()->json([
            'record' => [
                ...$rack->only(['id', 'warehouse_zone_id', 'code', 'name', 'levels', 'sort_order', 'description']),
                'is_active' => (bool) $rack->is_active,
                'locations_count' => $rack->exists ? $rack->locations()->count() : 0,
            ],
            'options' => [
                'zones' => Racks::zoneOptions()->map(fn ($z) => ['id' => $z->id, 'group' => "{$z->warehouse->code} · {$z->warehouse->name}", 'label' => "{$z->code} · {$z->name}"])->all(),
            ],
            'urls' => ['back' => Frontend::url('master.racks.index', ['zone' => $rack->warehouse_zone_id])],
        ]);
    }

    public function store(RackRequest $request): JsonResponse
    {
        $rack = new WarehouseRack;
        $created = Racks::save($rack, $request->payload());

        return $this->result("Rak {$rack->code} berhasil ditambahkan".($created ? " beserta {$created} lokasi bin." : '.'), redirect: Frontend::url('master.racks.index', ['zone' => $rack->warehouse_zone_id]));
    }

    public function update(RackRequest $request, WarehouseRack $rack): JsonResponse
    {
        $data = $request->payload();

        if ($reason = Racks::updateBlocker($rack, $data)) {
            return $this->result($reason, 'error');
        }

        $created = Racks::save($rack, $data);

        return $this->result("Rak {$rack->code} berhasil diperbarui".($created ? " dan {$created} lokasi bin baru dibuat." : '.'), redirect: Frontend::url('master.racks.index', ['zone' => $rack->warehouse_zone_id]));
    }

    public function destroy(WarehouseRack $rack): JsonResponse
    {
        if ($reason = Racks::blocker($rack)) {
            return $this->result($reason, 'error');
        }

        $rack->delete();

        return $this->result("Rak {$rack->code} berhasil dihapus.");
    }
}
