<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\RackRequest;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Support\Frontend;
use App\Support\Master\Racks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RackController extends Controller
{
    public function index(Request $request): View
    {
        return view('master.racks.index', [
            'racks' => Racks::query($request)->paginate(Racks::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'zones' => Racks::zoneOptions(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('master.racks.create', $this->formData(new WarehouseRack([
            'warehouse_zone_id' => $request->integer('zone') ?: null,
            'levels' => 4,
            'is_active' => true,
        ])));
    }

    public function store(RackRequest $request): RedirectResponse
    {
        $rack = new WarehouseRack;
        $created = Racks::save($rack, $request->payload());

        return redirect()->to(Frontend::url('master.racks.index', ['zone' => $rack->warehouse_zone_id]))
            ->with('success', "Rak {$rack->code} berhasil ditambahkan".($created ? " beserta {$created} lokasi bin." : '.'));
    }

    public function edit(WarehouseRack $rack): View
    {
        return view('master.racks.edit', $this->formData($rack->loadCount('locations')));
    }

    public function update(RackRequest $request, WarehouseRack $rack): RedirectResponse
    {
        $data = $request->payload();

        if ($reason = Racks::updateBlocker($rack, $data)) {
            return back()->withInput()->with('error', $reason);
        }

        $created = Racks::save($rack, $data);

        return redirect()->to(Frontend::url('master.racks.index', ['zone' => $rack->warehouse_zone_id]))
            ->with('success', "Rak {$rack->code} berhasil diperbarui".($created ? " dan {$created} lokasi bin baru dibuat." : '.'));
    }

    public function destroy(WarehouseRack $rack): RedirectResponse
    {
        if ($reason = Racks::blocker($rack)) {
            return back()->with('error', $reason);
        }

        $rack->delete();

        return back()->with('success', "Rak {$rack->code} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(WarehouseRack $rack): array
    {
        return [
            'rack' => $rack,
            'zones' => Racks::zoneOptions(),
        ];
    }
}
