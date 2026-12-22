<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\LocationRequest;
use App\Models\WarehouseLocation;
use App\Support\Frontend;
use App\Support\Master\Locations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $locations = Locations::query($request)->paginate(Locations::PER_PAGE)->withQueryString();
        $filters = $request->only(['search', 'warehouse', 'rack', 'status']);
        $quick = config('labels.quick_locations');

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'warehouse', 'rack', 'status']),
            'options' => [
                'warehouses' => $this->warehouseOptions(),
                'racks' => Locations::rackOptions()->map(fn ($r) => ['id' => $r->id, 'label' => "{$r->zone->warehouse->code} · Rak {$r->code}"])->all(),
                'statuses' => $this->statusOptions(),
            ],
            'rows' => $locations->getCollection()->map(fn (WarehouseLocation $l) => [
                'id' => $l->id,
                'code' => $l->code,
                'path' => "{$l->warehouse->code} · Zona {$l->rack->zone->code} · Rak {$l->rack->code}",
                'level' => $l->level,
                'position' => $l->position,
                'type' => $l->typeLabel(),
                'capacity' => Locations::capacityLabel($l),
                'is_active' => $l->is_active,
                'label_url' => route('labels.locations', ['locations' => [$l->id]]),
                'edit_url' => Frontend::url('master.locations.edit', $l),
            ])->all(),
            'pagination' => $this->paginated($locations),
            'urls' => [
                'create' => Frontend::url('master.locations.create', ['rack' => $request->input('rack')]),
                'import' => route('master.locations.import'),
                'export' => route('master.locations.index', [...$request->except('page'), 'export' => 'xlsx']),
                'labels_all' => $locations->total() ? route('labels.locations', [...array_filter($filters), 'all' => 1]) : null,
                'labels' => route('labels.locations'),
                'quick_print' => route('labels.locations.print'),
            ],
            // Cetak Langsung A6: lembar QR + kode lokasi tanpa mampir ke halaman pengaturan label.
            'quick_print' => [
                'fields' => $quick,
                'per_sheet' => config('labels.sizes.'.$quick['size'].'.sheet.columns') * config('labels.sizes.'.$quick['size'].'.sheet.rows'),
            ],
            'can' => $this->can($request, 'warehouses'),
        ]);
    }

    public function form(Request $request, ?WarehouseLocation $location = null): JsonResponse
    {
        $location ??= new WarehouseLocation(['warehouse_rack_id' => $request->integer('rack') ?: null, 'type' => 'bin', 'is_active' => true]);

        return response()->json([
            'record' => [
                ...$location->only(['id', 'warehouse_rack_id', 'code', 'level', 'position', 'type', 'max_qty']),
                'max_weight_kg' => $location->max_weight_kg !== null ? (float) $location->max_weight_kg : null,
                'is_active' => (bool) $location->is_active,
            ],
            'options' => [
                'racks' => Locations::rackOptions()->map(fn ($r) => [
                    'id' => $r->id,
                    'group' => "{$r->zone->warehouse->code} · Zona {$r->zone->code}",
                    'label' => "Rak {$r->code}".($r->name ? " · {$r->name}" : '')." ({$r->levels} level)",
                    'levels' => $r->levels,
                ])->all(),
                'types' => collect(WarehouseLocation::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            ],
            'urls' => ['back' => Frontend::url('master.locations.index', ['rack' => $location->warehouse_rack_id])],
        ]);
    }

    public function store(LocationRequest $request): JsonResponse
    {
        $location = WarehouseLocation::create($request->payload());

        return $this->result("Lokasi {$location->code} berhasil ditambahkan.", redirect: Frontend::url('master.locations.index', ['rack' => $location->warehouse_rack_id]));
    }

    public function update(LocationRequest $request, WarehouseLocation $location): JsonResponse
    {
        $location->update($request->payload());

        return $this->result("Lokasi {$location->code} berhasil diperbarui.", redirect: Frontend::url('master.locations.index', ['rack' => $location->warehouse_rack_id]));
    }

    public function destroy(WarehouseLocation $location): JsonResponse
    {
        if ($reason = Locations::blocker($location)) {
            return $this->result($reason, 'error');
        }

        $location->delete();

        return $this->result("Lokasi {$location->code} berhasil dihapus.");
    }
}
