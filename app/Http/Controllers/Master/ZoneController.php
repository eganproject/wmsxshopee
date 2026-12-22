<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ZoneRequest;
use App\Models\Warehouse;
use App\Models\WarehouseZone;
use App\Support\Frontend;
use App\Support\Master\Zones;
use App\Support\ZoneDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ZoneController extends Controller
{
    public function index(Request $request): View
    {
        return view('master.zones.index', [
            'zones' => Zones::query($request)->paginate(Zones::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('master.zones.create', $this->formData(new WarehouseZone([
            'warehouse_id' => $request->integer('warehouse') ?: null,
            'type' => 'storage',
            'is_active' => true,
        ])));
    }

    public function store(ZoneRequest $request): RedirectResponse
    {
        $zone = WarehouseZone::create($request->payload());

        return redirect()->to(Frontend::url('master.zones.index', ['warehouse' => $zone->warehouse_id]))
            ->with('success', "Zona {$zone->name} berhasil ditambahkan.");
    }

    public function edit(WarehouseZone $zone): View
    {
        return view('master.zones.edit', $this->formData($zone));
    }

    public function update(ZoneRequest $request, WarehouseZone $zone): RedirectResponse
    {
        $data = $request->payload();

        if ($reason = Zones::updateBlocker($zone, $data)) {
            return back()->withInput()->with('error', $reason);
        }

        $zone->update($data);

        return redirect()->to(Frontend::url('master.zones.index', ['warehouse' => $zone->warehouse_id]))
            ->with('success', "Zona {$zone->name} berhasil diperbarui.");
    }

    public function destroy(WarehouseZone $zone): RedirectResponse
    {
        if ($reason = ZoneDeletion::blocker($zone)) {
            return back()->with('error', "Zona {$zone->name} tidak bisa dihapus: {$reason}. Nonaktifkan zona sebagai gantinya.");
        }

        $deleted = ZoneDeletion::delete($zone);

        return back()->with('success', "Zona {$zone->name} berhasil dihapus".ZoneDeletion::describe($deleted).'.');
    }

    /**
     * Hapus beberapa zona sekaligus. Zona yang masih berisi stok, dipakai sebagai
     * lokasi tetap, atau dirujuk dokumen dilewati dengan alasannya; sisanya dihapus.
     */
    public function destroyMany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'zones' => ['required', 'array', 'max:200'],
            'zones.*' => ['integer', 'distinct'],
        ], ['zones.required' => 'Pilih zona yang akan dihapus.', 'zones.max' => 'Maksimal :max zona sekali hapus.']);

        $response = redirect()->to(Frontend::url('master.zones.index', $request->only(['warehouse', 'type', 'search'])));

        foreach (Zones::describeMany(Zones::destroyMany($data['zones'])) as $flash) {
            $response->with($flash['type'], $flash['message']);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(WarehouseZone $zone): array
    {
        return [
            'zone' => $zone,
            'warehouses' => Warehouse::orderBy('code')->get(),
            'types' => WarehouseZone::TYPES,
            'movingAreas' => WarehouseZone::MOVING_AREAS,
        ];
    }
}
