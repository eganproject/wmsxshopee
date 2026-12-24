<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockRequestRequest;
use App\Models\StockRequest;
use App\Models\Warehouse;
use App\Services\StockRequestService;
use App\Support\Frontend;
use App\Support\Inventory\StockRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Permintaan Barang antar gudang di web. Bila frontend Next.js aktif semua halaman
 * dialihkan ke sana; tanpa Next.js tersedia daftar & detail sederhana (Blade) dan
 * aksi tutup; form buat/ubah hanya di Next.js.
 */
class StockRequestController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('inventory.requests.index', $request->query())) {
            return redirect($next);
        }

        return view('inventory.requests.index', [
            'requests' => StockRequests::query($request)->paginate(StockRequests::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'statuses' => StockRequest::STATUSES,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('inventory.requests.create', $request->query())) {
            return redirect($next);
        }

        return view('inventory.requests.form', StockRequests::formData($request));
    }

    public function store(StockRequestRequest $request, StockRequestService $service): RedirectResponse
    {
        $data = $request->payload();
        $pb = $service->create($data['header'], $data['items'], $request->user()->id);

        return redirect()->to(Frontend::url('inventory.requests.show', $pb))->with('success', "Permintaan {$pb->number} dicatat.");
    }

    public function show(Request $request, StockRequest $stockRequest): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('inventory.requests.show', $stockRequest)) {
            return redirect($next);
        }

        StockRequests::loadDetail($stockRequest);

        return view('inventory.requests.show', [
            'request' => $stockRequest,
            'shipments' => StockRequests::shipments($stockRequest),
            'canSend' => StockRequests::canSend($stockRequest, $request->user()),
            'canManage' => StockRequests::canManage($stockRequest, $request->user()),
        ]);
    }

    public function edit(Request $request, StockRequest $stockRequest): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('inventory.requests.edit', $stockRequest)) {
            return redirect($next);
        }
        if (! $stockRequest->isEditable()) {
            return redirect()->route('inventory.requests.show', $stockRequest)->with('error', "{$stockRequest->number} sudah dikirimi barang, isinya tidak bisa diubah.");
        }
        abort_unless(StockRequests::canManage($stockRequest, $request->user()), 403);

        return view('inventory.requests.form', StockRequests::formData($request, $stockRequest));
    }

    public function update(StockRequestRequest $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        abort_unless(StockRequests::canManage($stockRequest, $request->user()), 403);

        $data = $request->payload();
        $service->update($stockRequest, $data['header'], $data['items']);

        return redirect()->to(Frontend::url('inventory.requests.show', $stockRequest))->with('success', "Permintaan {$stockRequest->number} diperbarui.");
    }

    public function close(Request $request, StockRequest $stockRequest, StockRequestService $service): RedirectResponse
    {
        abort_unless(StockRequests::canManage($stockRequest, $request->user()), 403);

        $data = $request->validate(['close_reason' => ['nullable', 'string', 'max:255']]);
        $service->close($stockRequest, $data['close_reason'] ?? null, $request->user()->id);

        return redirect()->to(Frontend::url('inventory.requests.show', $stockRequest))->with('success', "Permintaan {$stockRequest->number} ditutup.");
    }
}
