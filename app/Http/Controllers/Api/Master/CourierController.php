<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\CourierRequest;
use App\Models\Courier;
use App\Support\Frontend;
use App\Support\Master\Couriers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourierController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $couriers = Couriers::query($request)->paginate(Couriers::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'status']),
            'options' => ['statuses' => $this->statusOptions()],
            'rows' => $couriers->getCollection()->map(fn (Courier $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'services' => array_values($c->services ?? []),
                'pickup_cutoff' => $c->pickup_cutoff ? substr((string) $c->pickup_cutoff, 0, 5) : null,
                'contact_name' => $c->contact_name,
                'contact_phone' => $c->contact_phone,
                'is_active' => $c->is_active,
                'edit_url' => Frontend::url('master.couriers.edit', $c),
            ])->all(),
            'pagination' => $this->paginated($couriers),
            'urls' => [
                'create' => Frontend::url('master.couriers.create'),
                'export' => route('master.couriers.index', [...$request->except('page'), 'export' => 'xlsx']),
            ],
            'can' => $this->can($request, 'couriers'),
        ]);
    }

    public function form(?Courier $courier = null): JsonResponse
    {
        $courier ??= new Courier(['is_active' => true, 'services' => []]);

        return response()->json([
            'record' => [
                ...$courier->only(['id', 'code', 'name', 'tracking_url', 'shopee_logistics_channel_id', 'contact_name', 'contact_phone', 'notes']),
                'pickup_cutoff' => $courier->pickup_cutoff ? substr((string) $courier->pickup_cutoff, 0, 5) : null,
                'services' => array_values($courier->services ?? []),
                'is_active' => (bool) $courier->is_active,
            ],
            'urls' => ['back' => Frontend::url('master.couriers.index')],
        ]);
    }

    public function store(CourierRequest $request): JsonResponse
    {
        $courier = Courier::create($request->payload());

        return $this->result("Kurir {$courier->name} berhasil ditambahkan.", redirect: Frontend::url('master.couriers.index'));
    }

    public function update(CourierRequest $request, Courier $courier): JsonResponse
    {
        $courier->update($request->payload());

        return $this->result("Kurir {$courier->name} berhasil diperbarui.", redirect: Frontend::url('master.couriers.index'));
    }

    public function destroy(Courier $courier): JsonResponse
    {
        if ($reason = Couriers::blocker($courier)) {
            return $this->result($reason, 'error');
        }

        $courier->delete();

        return $this->result("Kurir {$courier->name} berhasil dihapus.");
    }
}
