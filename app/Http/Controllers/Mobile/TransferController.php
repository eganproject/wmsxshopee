<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\TransferReceiveRequest;
use App\Models\WarehouseTransfer;
use App\Services\WarehouseTransferService;
use App\Support\Frontend;
use App\Support\Inventory\Transfers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\View\View;

/**
 * Menu Transfer Masuk di Android: kiriman antar gudang yang sedang Dalam Perjalanan ke gudang
 * aktif, dibuka lewat daftar atau scan QR surat jalan, lalu diterima dari HP (jumlah per baris,
 * rak lewat scan / pilihan, koli × isi di gudang berlabel koli). Validasi & posting stok memakai
 * aturan yang sama dengan Terima di web; gudang berputaway terpisah lanjut ke menu Putaway.
 */
class TransferController extends Controller
{
    use MobileContext;

    public function index(Request $request): View
    {
        $warehouse = $this->mobileWarehouse($request);
        $incoming = $warehouse ? $this->incoming($warehouse->id)->get() : collect();
        $recent = $warehouse ? WarehouseTransfer::query()->whereIn('status', WarehouseTransfer::RECEIVED_STATUSES)->where('to_warehouse_id', $warehouse->id)
            ->with(['fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access')])->withSum('items', 'qty')->latest('received_at')->limit(10)->get() : collect();

        return view('mobile.transfers', ['warehouse' => $warehouse, 'incoming' => $incoming, 'recent' => $recent, 'canReceive' => $request->user()->can('inventory.create')]);
    }

    public function show(Request $request, WarehouseTransfer $transfer): View
    {
        $warehouse = $this->mobileWarehouse($request);
        Transfers::loadDetail($transfer);
        $to = $transfer->toWarehouse;
        $user = $request->user();
        $receiving = $transfer->isSent() && $warehouse && $warehouse->id === $transfer->to_warehouse_id && Transfers::canReceive($transfer) && $user->can('inventory.create');
        $suggested = $receiving ? Transfers::suggestedBins($transfer) : [];

        return view('mobile.transfer-receive', [
            'transfer' => $transfer,
            'warehouse' => $warehouse,
            'receiving' => $receiving,
            // Gudang aktif bukan gudang tujuan: tunjukkan gudang mana yang harus dipilih dulu.
            'wrongWarehouse' => $transfer->isSent() && $warehouse && $warehouse->id !== $transfer->to_warehouse_id ? $to->code : null,
            'config' => [
                'transfer' => ['id' => $transfer->id, 'number' => $transfer->number, 'delivery_note' => $transfer->deliveryNoteNumber()],
                'items' => $transfer->items->values()->map(fn ($item) => [
                    'id' => $item->id,
                    'variant_id' => $item->product_variant_id,
                    'sku' => $item->variant->sku,
                    'name' => $item->variant->fullName(),
                    'qty' => (int) $item->qty,
                    'per' => $item->variant->pcs_per_carton ? (int) $item->variant->pcs_per_carton : 0,
                    'from_location' => $item->fromLocation?->code,
                    // Bin dari pengirim, atau bin utama lokasi tetap SKU di gudang ini.
                    'to_location_id' => $item->to_location_id ?? $suggested[$item->product_variant_id] ?? null,
                    'carton' => $item->carton?->code,
                    'request' => $item->requestItem?->request?->number,
                    'received_qty' => $item->received_qty,
                ])->all(),
                'locations' => $receiving ? Transfers::receiveLocations($transfer)->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values()->all() : [],
                'destination' => [
                    'stages_putaway' => $to->stagesPutaway(),
                    'labels_cartons' => $to->labelsCartons(),
                    'scans_cartons' => $to->carton_label === 'scan',
                    'bin_required' => $receiving && ! $to->stagesPutaway() && Transfers::binRequiredOnReceive($transfer),
                    'area' => $to->stagesPutaway() ? $to->receivingArea()->code : null,
                ],
                'urls' => [
                    'store' => route('mobile.transfers.receive', $transfer),
                    'index' => route('mobile.transfers'),
                    'putaway' => $user->can('receipts.putaway') ? route('mobile.putaway.transfer', $transfer) : null,
                ],
            ],
            'putawayUrl' => $transfer->awaitsPutaway() && $user->can('receipts.putaway') ? route('mobile.putaway.transfer', $transfer) : null,
        ]);
    }

    public function receive(Request $request, WarehouseTransfer $transfer, WarehouseTransferService $service): JsonResponse
    {
        abort_unless(Transfers::canReceive($transfer), 403, 'Akun ini tidak punya akses ke gudang tujuan transfer ini.');
        abort_unless($transfer->isSent(), 422, "Transfer {$transfer->number} sudah {$transfer->statusLabel()}.");

        // Aturan validasi yang sama dengan Terima di web, dijalankan atas request HP ini.
        $validated = TransferReceiveRequest::createFrom($request, new TransferReceiveRequest);
        $validated->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();

        $transfer = $service->receive($transfer, $validated->payload(), $request->user()->id);

        return response()->json([
            'message' => Transfers::receivedMessage($transfer),
            'number' => $transfer->number,
            'status' => $transfer->status,
            'status_label' => $transfer->statusLabel(),
            'awaits_putaway' => $transfer->awaitsPutaway(),
            'putaway_url' => $transfer->awaitsPutaway() && $request->user()->can('receipts.putaway') ? route('mobile.putaway.transfer', $transfer) : null,
            'document_url' => Frontend::url('inventory.transfers.show', $transfer),
        ]);
    }

    /** Transfer Dalam Perjalanan ke gudang ini (kiriman masuk yang perlu diterima), terlama dulu. */
    public static function incoming(int $warehouseId)
    {
        return WarehouseTransfer::query()->where('status', 'sent')->where('to_warehouse_id', $warehouseId)
            ->with(['fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access')])->withSum('items', 'qty')
            ->oldest('transfer_date')->oldest('id');
    }
}
