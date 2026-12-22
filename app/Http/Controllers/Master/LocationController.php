<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\LocationRequest;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Support\Frontend;
use App\Support\Master\Locations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LocationController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = Locations::query($request);

        if ($request->input('export') === 'xlsx') {
            return Locations::export($query);
        }

        return view('master.locations.index', [
            'locations' => $query->paginate(Locations::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'racks' => Locations::rackOptions(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('master.locations.create', $this->formData(new WarehouseLocation([
            'warehouse_rack_id' => $request->integer('rack') ?: null,
            'type' => 'bin',
            'is_active' => true,
        ])));
    }

    public function store(LocationRequest $request): RedirectResponse
    {
        $location = WarehouseLocation::create($request->payload());

        return redirect()->to(Frontend::url('master.locations.index', ['rack' => $location->warehouse_rack_id]))
            ->with('success', "Lokasi {$location->code} berhasil ditambahkan.");
    }

    public function edit(WarehouseLocation $location): View
    {
        return view('master.locations.edit', $this->formData($location));
    }

    public function update(LocationRequest $request, WarehouseLocation $location): RedirectResponse
    {
        $location->update($request->payload());

        return redirect()->to(Frontend::url('master.locations.index', ['rack' => $location->warehouse_rack_id]))
            ->with('success', "Lokasi {$location->code} berhasil diperbarui.");
    }

    public function destroy(WarehouseLocation $location): RedirectResponse
    {
        if ($reason = Locations::blocker($location)) {
            return back()->with('error', $reason);
        }

        $location->delete();

        return back()->with('success', "Lokasi {$location->code} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(WarehouseLocation $location): array
    {
        return [
            'location' => $location,
            'racks' => Locations::rackOptions(),
            'types' => WarehouseLocation::TYPES,
        ];
    }
}
