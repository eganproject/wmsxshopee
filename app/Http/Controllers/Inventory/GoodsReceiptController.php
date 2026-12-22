<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\GoodsReceiptRequest;
use App\Models\GoodsReceipt;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\Inventory\GoodsReceipts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GoodsReceiptController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = GoodsReceipts::query($request);

        if ($request->input('export') === 'xlsx') {
            return GoodsReceipts::export($query);
        }

        return view('inventory.receipts.index', [
            'receipts' => $query->paginate(GoodsReceipts::PER_PAGE)->withQueryString(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return view('inventory.receipts.create', [
            'receipt' => new GoodsReceipt(['receipt_date' => now()]),
            ...GoodsReceipts::formData(),
        ]);
    }

    public function store(GoodsReceiptRequest $request, StockService $stock): RedirectResponse
    {
        $receipt = GoodsReceipts::create($request, $request->payload());

        return $this->afterSave($request, $receipt, $stock, 'disimpan sebagai draft');
    }

    public function show(GoodsReceipt $receipt): View
    {
        $receipt->load(['supplier', 'warehouse', 'creator', 'receiver', 'movement', 'items.variant.product.unit', 'items.location']);

        return view('inventory.receipts.show', ['receipt' => $receipt]);
    }

    public function edit(GoodsReceipt $receipt): View|RedirectResponse
    {
        if (! $receipt->isDraft()) {
            return redirect()->to(Frontend::url('inventory.receipts.show', $receipt))->with('error', "{$receipt->number} sudah diterima dan tidak bisa diubah.");
        }

        $receipt->load('items');

        return view('inventory.receipts.edit', ['receipt' => $receipt, ...GoodsReceipts::formData($receipt)]);
    }

    public function update(GoodsReceiptRequest $request, GoodsReceipt $receipt, StockService $stock): RedirectResponse
    {
        abort_unless($receipt->isDraft(), 403, 'Penerimaan yang sudah diterima tidak bisa diubah.');

        $data = $request->payload();
        Activity::track($receipt, fn () => GoodsReceipts::update($request, $receipt, $data));

        return $this->afterSave($request, $receipt, $stock, 'diperbarui');
    }

    public function receive(Request $request, GoodsReceipt $receipt, StockService $stock): RedirectResponse
    {
        GoodsReceipts::post($receipt, $request->user()->id, $stock);

        return redirect()->to(Frontend::url('inventory.receipts.show', $receipt))
            ->with('success', GoodsReceipts::receivedMessage($receipt));
    }

    public function destroy(GoodsReceipt $receipt): RedirectResponse
    {
        if (! $receipt->isDraft()) {
            return back()->with('error', "{$receipt->number} sudah diterima sehingga tidak bisa dihapus.");
        }

        GoodsReceipts::delete($receipt);

        return redirect()->to(Frontend::url('inventory.receipts.index'))
            ->with('success', "Draft penerimaan {$receipt->number} berhasil dihapus.");
    }

    /** Tombol "Simpan & Terima" langsung memposting stok setelah draft tersimpan. */
    protected function afterSave(Request $request, GoodsReceipt $receipt, StockService $stock, string $verb): RedirectResponse
    {
        if ($request->input('action') === 'receive') {
            abort_unless($request->user()->can('receipts.receive'), 403);

            try {
                GoodsReceipts::post($receipt, $request->user()->id, $stock);
            } catch (ValidationException $e) {
                // Draft sudah tersimpan; kembalikan ke form edit dengan pesan kenapa belum bisa diterima.
                return redirect()->route('inventory.receipts.edit', $receipt)->withErrors($e->errors());
            }

            return redirect()->to(Frontend::url('inventory.receipts.show', $receipt))
                ->with('success', GoodsReceipts::receivedMessage($receipt));
        }

        return redirect()->to(Frontend::url('inventory.receipts.show', $receipt))
            ->with('success', "Penerimaan {$receipt->number} berhasil {$verb}.");
    }
}
