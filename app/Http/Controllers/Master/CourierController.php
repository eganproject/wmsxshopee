<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\CourierRequest;
use App\Models\Courier;
use App\Support\Frontend;
use App\Support\Master\Couriers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CourierController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = Couriers::query($request);

        if ($request->input('export') === 'xlsx') {
            return Couriers::export($query);
        }

        return view('master.couriers.index', ['couriers' => $query->paginate(Couriers::PER_PAGE)->withQueryString()]);
    }

    public function create(): View
    {
        return view('master.couriers.create', ['courier' => new Courier(['is_active' => true, 'services' => []])]);
    }

    public function store(CourierRequest $request): RedirectResponse
    {
        $courier = Courier::create($request->payload());

        return redirect()->to(Frontend::url('master.couriers.index'))
            ->with('success', "Kurir {$courier->name} berhasil ditambahkan.");
    }

    public function edit(Courier $courier): View
    {
        return view('master.couriers.edit', ['courier' => $courier]);
    }

    public function update(CourierRequest $request, Courier $courier): RedirectResponse
    {
        $courier->update($request->payload());

        return redirect()->to(Frontend::url('master.couriers.index'))
            ->with('success', "Kurir {$courier->name} berhasil diperbarui.");
    }

    public function destroy(Courier $courier): RedirectResponse
    {
        if ($reason = Couriers::blocker($courier)) {
            return back()->with('error', $reason);
        }

        $courier->delete();

        return redirect()->to(Frontend::url('master.couriers.index'))
            ->with('success', "Kurir {$courier->name} berhasil dihapus.");
    }
}
