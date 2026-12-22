<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SupplierRequest;
use App\Models\Supplier;
use App\Support\Frontend;
use App\Support\Master\Suppliers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupplierController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = Suppliers::query($request);

        if ($request->input('export') === 'xlsx') {
            return Suppliers::export($query);
        }

        return view('master.suppliers.index', ['suppliers' => $query->paginate(Suppliers::PER_PAGE)->withQueryString()]);
    }

    public function create(): View
    {
        return view('master.suppliers.create', ['supplier' => new Supplier(['is_active' => true])]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::create($request->payload());

        return redirect()->to(Frontend::url('master.suppliers.index'))
            ->with('success', "Supplier {$supplier->name} berhasil ditambahkan.");
    }

    public function edit(Supplier $supplier): View
    {
        return view('master.suppliers.edit', ['supplier' => $supplier]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->payload());

        return redirect()->to(Frontend::url('master.suppliers.index'))
            ->with('success', "Supplier {$supplier->name} berhasil diperbarui.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($reason = Suppliers::blocker($supplier)) {
            return back()->with('error', $reason);
        }

        $supplier->delete();

        return redirect()->to(Frontend::url('master.suppliers.index'))
            ->with('success', "Supplier {$supplier->name} berhasil dihapus.");
    }
}
