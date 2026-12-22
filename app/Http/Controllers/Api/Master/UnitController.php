<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\UnitRequest;
use App\Models\Unit;
use App\Support\Frontend;
use App\Support\Master\Units;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $units = Units::query($request)->paginate(Units::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'status']),
            'options' => ['statuses' => $this->statusOptions()],
            'rows' => $units->getCollection()->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'products_count' => $unit->products_count,
                'is_active' => $unit->is_active,
                'edit_url' => Frontend::url('master.units.edit', $unit),
            ])->all(),
            'pagination' => $this->paginated($units),
            'urls' => ['create' => Frontend::url('master.units.create')],
            'can' => $this->can($request, 'products'),
        ]);
    }

    public function form(?Unit $unit = null): JsonResponse
    {
        $unit ??= new Unit(['is_active' => true]);

        return response()->json([
            'record' => ['id' => $unit->id, 'code' => $unit->code, 'name' => $unit->name, 'is_active' => (bool) $unit->is_active],
            'urls' => ['back' => Frontend::url('master.units.index')],
        ]);
    }

    public function store(UnitRequest $request): JsonResponse
    {
        $unit = Unit::create($request->payload());

        return $this->result("Satuan {$unit->name} berhasil ditambahkan.", redirect: Frontend::url('master.units.index'));
    }

    public function update(UnitRequest $request, Unit $unit): JsonResponse
    {
        $unit->update($request->payload());

        return $this->result("Satuan {$unit->name} berhasil diperbarui.", redirect: Frontend::url('master.units.index'));
    }

    public function destroy(Unit $unit): JsonResponse
    {
        if ($reason = Units::blocker($unit)) {
            return $this->result($reason, 'error');
        }

        $unit->delete();

        return $this->result("Satuan {$unit->name} berhasil dihapus.");
    }
}
