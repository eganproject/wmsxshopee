<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Inventory\GoodsReceiptController;
use App\Http\Requests\Inventory\GoodsReceiptRequest;
use App\Models\GoodsReceipt;
use App\Services\StockService;
use App\Support\Inventory\GoodsReceipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Penerimaan barang dari HP: foto surat jalan, scan barang, jumlah diterima /
 * rusak, lalu simpan draft atau langsung terima. Lokasi bin boleh dikosongkan
 * (stok masuk tanpa bin); bila diisi, halaman putaway menuntun penyimpanan.
 * Validasi & posting stok memakai aturan yang sama dengan Optima web.
 */
class ReceiptController extends GoodsReceiptController
{
    use MobileContext;

    public function mobileIndex(Request $request): View
    {
        $receipts = GoodsReceipt::query()
            ->with('supplier')
            ->withSum('items', 'qty_received')
            ->where('warehouse_id', $this->mobileWarehouseId($request))
            ->latest('id')
            ->limit(30)
            ->get();

        return view('mobile.receipts', ['receipts' => $receipts, 'warehouse' => $this->mobileWarehouse($request)]);
    }

    public function mobileCreate(Request $request): View
    {
        return view('mobile.receipt-form', ['warehouse' => $this->mobileWarehouse($request)]);
    }

    public function mobileStore(Request $request, StockService $stock): JsonResponse
    {
        // Cek hak terima sebelum menyimpan apa pun, supaya tidak tertinggal draft setengah jadi.
        abort_if($request->input('action') === 'receive' && ! $request->user()->can('receipts.receive'), 403, 'Akun ini tidak punya hak menerima barang.');
        $request->merge(['receipt_date' => $request->input('receipt_date', now()->toDateString())]);
        // Aturan validasi yang sama dengan form web, dijalankan atas request HP ini.
        $validated = GoodsReceiptRequest::createFrom($request, new GoodsReceiptRequest);
        $validated->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

        $receipt = GoodsReceipts::create($request, $validated->payload());

        $received = false;
        $submitted = false;
        if ($request->input('action') === 'receive') {
            try {
                $received = GoodsReceipts::submit($receipt, $request->user()->id, $stock);
                $submitted = ! $received;
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => "Draft {$receipt->number} tersimpan, tapi belum bisa diterima: ".collect($e->errors())->flatten()->first(),
                    'number' => $receipt->number,
                    'received' => false,
                ]);
            }
        }

        return response()->json([
            'message' => $received ? GoodsReceipts::receivedMessage($receipt) : ($submitted ? GoodsReceipts::submittedMessage($receipt) : "Draft penerimaan {$receipt->number} tersimpan."),
            'number' => $receipt->number,
            'received' => $received,
            'submitted' => $submitted,
            // Putaway terpisah: barang menunggu di Area Terima, panduan rak tidak berlaku di layar ini.
            'staged' => $receipt->stagesPutaway(),
            'putaway' => $receipt->stagesPutaway() ? [] : $this->putawayHints($receipt),
            // Koli berlabel yang baru dibuat: untuk cetak label dari HP (Bluetooth) atau tautan cetak web.
            'cartons' => $received ? $this->cartons($receipt) : [],
            'labels_url' => $received && $receipt->carton_label === 'print' && $receipt->cartons()->exists() && $request->user()->can('cartons.manage') ? route('labels.cartons', ['receipt' => $receipt->id]) : null,
        ]);
    }

    public function mobileShow(GoodsReceipt $receipt): View
    {
        $receipt->load(['supplier', 'items.variant.product', 'items.location', 'submitter', 'approver']);

        return view('mobile.receipt-show', [
            'receipt' => $receipt,
            // Putaway terpisah punya menu sendiri; panduan rak di sini hanya untuk gudang naik rak langsung.
            'putaway' => $receipt->stagesPutaway() ? [] : $this->putawayHints($receipt),
            'cartons' => $this->cartons($receipt),
        ]);
    }

    public function mobileReceive(Request $request, GoodsReceipt $receipt, StockService $stock): JsonResponse
    {
        $posted = GoodsReceipts::submit($receipt, $request->user()->id, $stock);

        return response()->json(['message' => $posted ? GoodsReceipts::receivedMessage($receipt) : GoodsReceipts::submittedMessage($receipt), 'number' => $receipt->number, 'received' => $posted, 'submitted' => ! $posted]);
    }

    public function mobileApprove(Request $request, GoodsReceipt $receipt, StockService $stock): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => 'catatan']);
        GoodsReceipts::approve($receipt, $request->user()->id, $data['note'] ?? null, $stock);

        return response()->json(['message' => 'Disetujui. '.GoodsReceipts::receivedMessage($receipt), 'number' => $receipt->number, 'received' => true]);
    }

    public function mobileReject(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Tulis alasan penolakan.'], ['note' => 'alasan']);
        GoodsReceipts::reject($receipt, $request->user()->id, $data['note']);

        return response()->json(['message' => "{$receipt->number} ditolak dan kembali jadi Draft.", 'number' => $receipt->number, 'received' => false]);
    }

    /**
     * Koli berlabel dokumen ini untuk label Bluetooth: kode, SKU, nama, isi, asal.
     *
     * @return list<array<string, mixed>>
     */
    private function cartons(GoodsReceipt $receipt): array
    {
        if (! $receipt->labelsCartons()) {
            return [];
        }

        return $receipt->cartons()->with(['variant.product', 'location'])->get()->map(fn ($c) => [
            'id' => $c->id,
            'code' => $c->code,
            'sku' => $c->variant->sku,
            'name' => $c->variant->fullName(),
            'qty' => $c->qty_initial,
            'location' => $c->location?->code,
            'status' => $c->statusLabel(),
            'number' => $receipt->number,
            'at' => ($c->received_at ?? $c->created_at)?->format('d/m/Y H:i'),
            'qr_url' => $c->qrUrl(),
        ])->values()->all();
    }

    /**
     * Daftar simpan barang ke rak (hanya baris yang punya lokasi bin).
     *
     * @return list<array<string, mixed>>
     */
    private function putawayHints(GoodsReceipt $receipt): array
    {
        $receipt->loadMissing(['items.variant.product', 'items.location']);

        return $receipt->items
            ->filter(fn ($item) => $item->location && $item->qty_received > 0)
            ->map(fn ($item) => [
                'sku' => $item->variant->sku,
                'name' => $item->variant->fullName(),
                'qty' => (int) $item->qty_received,
                'location' => $item->location->code,
            ])
            ->values()
            ->all();
    }
}
