<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\WarehouseRequest;
use App\Models\Warehouse;
use App\Support\Frontend;
use App\Support\Master\Warehouses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function index(Request $request): View
    {
        return view('master.warehouses.index', ['warehouses' => Warehouses::query($request)->paginate(Warehouses::PER_PAGE)->withQueryString()]);
    }

    public function create(): View
    {
        return view('master.warehouses.create', ['warehouse' => new Warehouse(['is_active' => true, 'supply_stock_percent' => 100]), 'supplyOptions' => Warehouses::supplyOptions()]);
    }

    public function store(WarehouseRequest $request): RedirectResponse
    {
        $warehouse = Warehouses::create($request->payload(), $request->user());

        return redirect()->to(Frontend::url('master.warehouses.index'))
            ->with('success', "Gudang {$warehouse->name} berhasil ditambahkan.");
    }

    public function edit(Warehouse $warehouse): View
    {
        return view('master.warehouses.edit', ['warehouse' => $warehouse, 'supplyOptions' => Warehouses::supplyOptions($warehouse)]);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($request->payload());

        return redirect()->to(Frontend::url('master.warehouses.index'))
            ->with('success', "Gudang {$warehouse->name} berhasil diperbarui.");
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        if ($reason = Warehouses::blocker($warehouse)) {
            return back()->with('error', $reason);
        }

        $warehouse->delete();

        return redirect()->to(Frontend::url('master.warehouses.index'))
            ->with('success', "Gudang {$warehouse->name} berhasil dihapus.");
    }
}
