<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\SalesReturn;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\Sales\Returns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Retur Penjualan (Blade). Logikanya di App\Support\Sales\Returns, dipakai juga API Next.js dan Mobile\ReturnController. */
class SalesReturnController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = Returns::query($request);

        if ($request->input('export') === 'xlsx') {
            return Returns::export($query);
        }

        return view('sales.returns.index', [
            'returns' => $query->paginate(Returns::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /**
     * Cetak daftar retur sebagai dokumen pengecekan barang retur (kolom cek + catatan kosong).
     * Tanpa filter tanggal, yang dicetak adalah retur hari ini; filter lain (status, gudang, cari) ikut daftar.
     */
    public function print(Request $request): View
    {
        if (! $request->hasAny(['from', 'to'])) {
            $request->merge(['from' => now()->toDateString(), 'to' => now()->toDateString()]);
        }

        $returns = Returns::query($request)
            ->with(['items.variant.product', 'items.location', 'creator', 'receiver'])
            ->oldest('return_date')->oldest('id')
            ->limit(500)
            ->get();

        return view('sales.returns.print', [
            'returns' => $returns,
            'from' => $request->date('from'),
            'to' => $request->date('to'),
            'warehouse' => $request->filled('warehouse') ? Warehouse::find($request->integer('warehouse')) : null,
            'status' => $request->filled('status') ? (SalesReturn::STATUSES[$request->input('status')]['label'] ?? $request->input('status')) : null,
            'printedBy' => $request->user()?->name,
        ]);
    }

    public function create(Request $request): View
    {
        // Dari tombol "Buat Retur" di pesanan, atau isian lama setelah validasi gagal.
        $order = Returns::orderFor($request->old('sales_order_id', $request->input('order')));

        return view('sales.returns.create', [
            'return' => new SalesReturn([
                'return_date' => now(),
                'source' => $request->input('source') === 'manual' ? 'manual' : 'order',
            ]),
            'orderPayload' => $order ? $this->returns()->orderPayload($order) : null,
            ...$this->formData(),
        ]);
    }

    public function store(Request $request, StockService $stock): RedirectResponse
    {
        return $this->afterSave($this->returns()->store($request, $stock));
    }

    public function show(SalesReturn $return): View
    {
        $return->load(['order', 'warehouse', 'creator', 'receiver', 'movement', 'items.variant.product.unit', 'items.location', 'items.orderItem.bundleLine.bundle']);

        return view('sales.returns.show', ['return' => $return]);
    }

    public function edit(Request $request, SalesReturn $return): View|RedirectResponse
    {
        if (! $return->isDraft()) {
            return redirect()->route('sales.returns.show', $return)->with('error', "{$return->number} sudah ".($return->isFinal() ? 'difinalisasi' : 'dicek').' dan tidak bisa diubah lewat form ini.');
        }

        $return->load(['items', 'order']);
        $order = Returns::orderFor($request->old('sales_order_id', $return->sales_order_id));

        return view('sales.returns.edit', [
            'return' => $return,
            'orderPayload' => $order ? $this->returns()->orderPayload($order, $return->id) : null,
            ...$this->formData($return),
        ]);
    }

    public function update(Request $request, SalesReturn $return, StockService $stock): RedirectResponse
    {
        return $this->afterSave($this->returns()->update($request, $return, $stock));
    }

    /** Tahap 2 (Blade memakai form satu langkah; route ini dipakai bila form mengirim stage=inspection). */
    public function inspect(Request $request, SalesReturn $return, StockService $stock): RedirectResponse
    {
        return $this->afterSave($this->returns()->inspect($request, $return, $stock));
    }

    /** Tahap 3: finalisasi (stok berubah). Tombol "Terima" lama juga ke sini. */
    public function finalize(Request $request, SalesReturn $return, StockService $stock): RedirectResponse
    {
        $this->post($request, $return, $stock);

        return redirect()->route('sales.returns.show', $return)->with('success', $this->receivedMessage($return));
    }

    public function receive(Request $request, SalesReturn $return, StockService $stock): RedirectResponse
    {
        return $this->finalize($request, $return, $stock);
    }

    public function finalizeMany(Request $request, StockService $stock): RedirectResponse
    {
        $data = $request->validate(['returns' => ['required', 'array', 'max:100'], 'returns.*' => ['integer', 'distinct']]);
        $result = $this->returns()->finalizeMany($request, $data['returns'], $stock);

        return redirect()->route('sales.returns.index')->with($result['type'] === 'error' ? 'error' : 'success', $result['message']);
    }

    public function destroy(SalesReturn $return): RedirectResponse
    {
        $result = $this->returns()->destroy($return);

        return $result['type'] === 'success'
            ? redirect()->route('sales.returns.index')->with('success', $result['message'])
            : back()->with('error', $result['message']);
    }

    /** Cari pesanan dari scan resi, no. SO atau no. pesanan channel (dipakai form Blade). */
    public function lookup(Request $request): JsonResponse
    {
        $result = Returns::lookup((string) $request->input('code'), $request->integer('except'));

        return response()->json($result['body'], $result['status']);
    }

    /** Simpan & Terima yang gagal diposting: draft sudah tersimpan, kembali ke form edit dengan pesannya. */
    protected function afterSave(array $result): RedirectResponse
    {
        if ($result['type'] === 'warning') {
            return redirect()->route('sales.returns.edit', $result['return'])->withErrors($result['errors']);
        }

        return redirect()->route('sales.returns.show', $result['return'])->with('success', $result['message']);
    }

    protected function returns(): Returns
    {
        return new Returns;
    }

    // Pembungkus untuk Mobile\ReturnController yang mewarisi controller ini.

    protected function validated(Request $request, ?SalesReturn $return = null): array
    {
        return $this->returns()->validated($request, $return);
    }

    protected function fillItems(Request $request, SalesReturn $return, array $items): void
    {
        $this->returns()->fillItems($request, $return, $items);
    }

    protected function post(Request $request, SalesReturn $return, StockService $stock): void
    {
        $this->returns()->post($request, $return, $stock);
    }

    protected function receivedMessage(SalesReturn $return): string
    {
        return $this->returns()->receivedMessage($return);
    }

    protected function formData(?SalesReturn $return = null): array
    {
        return $this->returns()->formData($return);
    }
}
