<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\SupplierRequest;
use App\Models\Supplier;
use App\Support\Frontend;
use App\Support\Master\Suppliers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $suppliers = Suppliers::query($request)->paginate(Suppliers::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'status']),
            'options' => ['statuses' => $this->statusOptions()],
            'rows' => $suppliers->getCollection()->map(fn (Supplier $s) => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'contact_name' => $s->contact_name,
                'phone' => $s->phone,
                'city' => $s->city,
                'payment_term' => $s->paymentTermLabel(),
                'receipts_count' => $s->receipts_count,
                'is_active' => $s->is_active,
                'edit_url' => Frontend::url('master.suppliers.edit', $s),
            ])->all(),
            'pagination' => $this->paginated($suppliers),
            'urls' => [
                'create' => Frontend::url('master.suppliers.create'),
                'export' => route('master.suppliers.index', [...$request->except('page'), 'export' => 'xlsx']),
            ],
            'can' => $this->can($request, 'suppliers'),
        ]);
    }

    public function form(?Supplier $supplier = null): JsonResponse
    {
        $supplier ??= new Supplier(['is_active' => true]);

        return response()->json([
            'record' => [
                ...$supplier->only(['id', 'code', 'name', 'contact_name', 'phone', 'email', 'address', 'city', 'npwp', 'payment_term_days', 'notes']),
                'is_active' => (bool) $supplier->is_active,
            ],
            'urls' => ['back' => Frontend::url('master.suppliers.index')],
        ]);
    }

    public function store(SupplierRequest $request): JsonResponse
    {
        $supplier = Supplier::create($request->payload());

        return $this->result("Supplier {$supplier->name} berhasil ditambahkan.", redirect: Frontend::url('master.suppliers.index'));
    }

    public function update(SupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier->update($request->payload());

        return $this->result("Supplier {$supplier->name} berhasil diperbarui.", redirect: Frontend::url('master.suppliers.index'));
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        if ($reason = Suppliers::blocker($supplier)) {
            return $this->result($reason, 'error');
        }

        $supplier->delete();

        return $this->result("Supplier {$supplier->name} berhasil dihapus.");
    }
}
