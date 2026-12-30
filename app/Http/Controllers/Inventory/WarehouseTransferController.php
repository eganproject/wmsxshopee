<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\TransferReceiveRequest;
use App\Http\Requests\Inventory\WarehouseTransferRequest;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\StockService;
use App\Services\WarehouseSupply;
use App\Services\WarehouseTransferService;
use App\Support\Frontend;
use App\Support\Inventory\Putaway;
use App\Support\Inventory\Transfers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Transfer Antar Gudang (cth. gudang besar -> gudang kecil) beserta saran isi
 * ulang untuk gudang yang punya gudang cadangan.
 */
class WarehouseTransferController extends Controller
{
    public function index(Request $request, WarehouseSupply $supply): View
    {
        return view('inventory.transfers.index', [
            'transfers' => Transfers::query($request)->paginate(Transfers::PER_PAGE)->withQueryString(),
            'suggestions' => Transfers::suggestions($supply),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'statuses' => WarehouseTransfer::STATUSES,
        ]);
    }

    public function create(Request $request, WarehouseSupply $supply): View
    {
        return view('inventory.transfers.create', Transfers::formData($request, $supply));
    }

    public function store(WarehouseTransferRequest $request, WarehouseTransferService $service): RedirectResponse
    {
        $data = $request->payload();
        $transfer = $service->send($data['header'], $data['items'], $request->user()->id);

        return redirect()->to(Frontend::url('inventory.transfers.show', $request->wantsDeliveryNote() ? ['transfer' => $transfer, 'cetak' => 1] : $transfer))
            ->with('success', "Transfer {$transfer->number} dikirim, surat jalan {$transfer->deliveryNoteNumber()} siap dicetak. Stok tercatat dalam perjalanan sampai diterima.");
    }

    public function show(WarehouseTransfer $transfer): View
    {
        Transfers::loadDetail($transfer);

        $to = $transfer->toWarehouse;

        return view('inventory.transfers.show', [
            'transfer' => $transfer,
            'canReceive' => Transfers::canReceive($transfer),
            'canCancel' => Transfers::canCancel($transfer),
            'locations' => Transfers::receiveLocations($transfer),
            'binRequired' => ! $to->stagesPutaway() && Transfers::binRequiredOnReceive($transfer),
            'stagesPutaway' => $to->stagesPutaway(),
            'area' => $to->stagesPutaway() ? $to->receivingArea()->code : null,
            // Putaway terpisah di gudang tujuan: sisa koli & pcs di Area Terima + rak yang bisa dipilih.
            'putaway' => Transfers::usesPutaway($transfer) ? Putaway::pending($transfer, request()->user()) : null,
            'racks' => $transfer->awaitsPutaway() ? Transfers::receiveLocations($transfer) : collect(),
            'cartons' => $transfer->isReceived() ? $transfer->putawayCartons()->with(['variant.product', 'location'])->get() : collect(),
        ]);
    }

    /** Surat jalan siap cetak (A4) untuk dibawa bersama barang. */
    /** Tujuan QR surat jalan: cari transfer dari nomor TAG / SJ, lalu ke halaman detailnya. */
    public function qr(string $code): RedirectResponse
    {
        $transfer = WarehouseTransfer::findByNumber($code);
        abort_unless($transfer, 404);

        return redirect(Frontend::url('inventory.transfers.show', $transfer));
    }

    public function deliveryNote(WarehouseTransfer $transfer): View
    {
        $transfer->load([
            'fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'toWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'creator', 'receiver',
            'items.variant.product.unit',
            'items.carton' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'items.requestItem.request' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'items.fromLocation' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'items.toLocation' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
        ]);

        // Baris dikelompokkan per permintaan (baris tanpa permintaan di bawah), urutan asli di dalam kelompok.
        $requests = $transfer->items->map(fn ($item) => $item->requestItem?->request)->filter()->unique('id')->sortBy('number')->values();
        $transfer->setRelation('items', $transfer->items->sortBy([
            fn ($a, $b) => ($a->requestItem?->request?->number ?? "\u{10FFFF}") <=> ($b->requestItem?->request?->number ?? "\u{10FFFF}"),
            fn ($a, $b) => $a->id <=> $b->id,
        ])->values());

        return view('inventory.transfers.delivery-note', [
            'transfer' => $transfer,
            'requests' => $requests,
            // ?print=1: langsung buka dialog cetak begitu halaman dimuat (dibuka otomatis setelah Kirim Transfer).
            'autoPrint' => request()->boolean('print'),
        ]);
    }

    public function receive(TransferReceiveRequest $request, WarehouseTransfer $transfer, WarehouseTransferService $service): RedirectResponse
    {
        abort_unless(Transfers::canReceive($transfer), 403);

        $transfer = $service->receive($transfer, $request->payload(), $request->user()->id);

        return redirect()->to(Frontend::url('inventory.transfers.show', $transfer))->with('success', Transfers::receivedMessage($transfer));
    }

    /** Putaway transfer masuk dari web: koli / pcs baris ke rak pilihan, atau semua ke rak saran (all=1). */
    public function putaway(Request $request, WarehouseTransfer $transfer, StockService $stock): RedirectResponse
    {
        abort_unless(Transfers::canReceive($transfer), 403);

        $result = Putaway::fromRequest($request, $transfer, $stock);

        return redirect()->to(Frontend::url('inventory.transfers.show', $transfer))->with('success', $result['message']);
    }

    public function cancel(Request $request, WarehouseTransfer $transfer, WarehouseTransferService $service): RedirectResponse
    {
        abort_unless(Transfers::canCancel($transfer), 403);

        $data = $request->validate(['cancel_reason' => ['nullable', 'string', 'max:255']]);
        $service->cancel($transfer, $data['cancel_reason'] ?? null, $request->user()->id);

        return redirect()->to(Frontend::url('inventory.transfers.show', $transfer))->with('success', "Transfer {$transfer->number} dibatalkan, stok kembali ke gudang asal.");
    }
}
