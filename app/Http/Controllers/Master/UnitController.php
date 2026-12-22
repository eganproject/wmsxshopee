<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\UnitRequest;
use App\Models\Unit;
use App\Support\Frontend;
use App\Support\Master\Units;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UnitController extends Controller
{
    public function index(Request $request): View
    {
        return view('master.units.index', ['units' => Units::query($request)->paginate(Units::PER_PAGE)->withQueryString()]);
    }

    public function create(): View
    {
        return view('master.units.create', ['unit' => new Unit(['is_active' => true])]);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        $unit = Unit::create($request->payload());

        return redirect()->to(Frontend::url('master.units.index'))
            ->with('success', "Satuan {$unit->name} berhasil ditambahkan.");
    }

    public function edit(Unit $unit): View
    {
        return view('master.units.edit', ['unit' => $unit]);
    }

    public function update(UnitRequest $request, Unit $unit): RedirectResponse
    {
        $unit->update($request->payload());

        return redirect()->to(Frontend::url('master.units.index'))
            ->with('success', "Satuan {$unit->name} berhasil diperbarui.");
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        if ($reason = Units::blocker($unit)) {
            return back()->with('error', $reason);
        }

        $unit->delete();

        return redirect()->to(Frontend::url('master.units.index'))
            ->with('success', "Satuan {$unit->name} berhasil dihapus.");
    }
}
