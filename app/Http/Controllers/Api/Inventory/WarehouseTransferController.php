<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\TransferReceiveRequest;
use App\Http\Requests\Inventory\WarehouseTransferRequest;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\WarehouseSupply;
use App\Services\WarehouseTransferService;
use App\Support\ActivityHistory;
use App\Support\Frontend;
use App\Support\Inventory\Cartons;
use App\Support\Inventory\Putaway;
use App\Support\Inventory\StockRequests;
use App\Support\Inventory\ItemSummary;
use App\Support\Inventory\Transfers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Transfer Antar Gudang untuk frontend Next.js (/app/inventori/transfer): daftar + saran isi ulang, form, detail, terima, batal. */
class WarehouseTransferController extends Controller
{
    use RespondsForNext;

    public function index(Request $request, WarehouseSupply $supply): JsonResponse
    {
        $rows = Transfers::query($request)->paginate(Transfers::PER_PAGE)->withQueryString();
        $user = $request->user();
        $requestNumbers = Transfers::requestNumbers($rows->getCollection());
        $canReceive = $user->can('inventory.create');
        $items = ItemSummary::for($rows->getCollection()->pluck('id'), 'warehouse_transfer_items', 'warehouse_transfer_id', 'qty');

        return response()->json([
            'query' => $this->query($request),
            'filtered' => Transfers::filtered($request),
            'counts' => Transfers::counts(),
            'options' => [
                'statuses' => collect(WarehouseTransfer::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
                // Gudang tujuan bisa di luar akses user (transfer terlihat dari sisi pengirim), jadi tanpa scope akses.
                'destinations' => Warehouse::withoutGlobalScope('warehouse_access')->orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
                'sources' => Transfers::SOURCE_OPTIONS,
                'creators' => Transfers::creators(),
            ],
            'suggestions' => Transfers::suggestions($supply)->map(fn ($group) => [
                'warehouse' => ['id' => $group['warehouse']->id, 'code' => $group['warehouse']->code],
                'supply' => $group['rows']->first()->supply->code,
                'create_url' => $user->can('inventory.create') ? Frontend::url('inventory.transfers.create', ['suggest' => $group['warehouse']->id]) : null,
                'rows' => $group['rows']->map(fn ($row) => [
                    'sku' => $row->variant->sku,
                    'name' => trim($row->variant->product?->name.' · '.$row->variant->name, ' ·'),
                    'urgent' => (bool) $row->urgent,
                    'available' => (int) $row->available,
                    'transit' => (int) $row->transit,
                    'min' => $row->min,
                    'max' => $row->max,
                    'source_free' => (int) $row->source_free,
                    'source_free_label' => $row->variant->cartonLabel((int) $row->source_free),
                    'qty' => (int) $row->qty,
                    'qty_label' => $row->qty ? $row->variant->cartonLabel((int) $row->qty) : null,
                ])->values(),
            ])->values(),
            'rows' => $rows->getCollection()->map(fn (WarehouseTransfer $t) => [
                'id' => $t->id,
                'number' => $t->number,
                'delivery_note' => $t->deliveryNoteNumber(),
                'delivery_note_url' => route('inventory.transfers.delivery-note', $t),
                'date' => $t->transfer_date->format('d/m/Y'),
                'from' => $t->fromWarehouse?->code,
                'to' => $t->toWarehouse?->code,
                'qty' => (int) $t->items_sum_qty,
                'items' => $items[$t->id] ?? ['items' => [], 'count' => 0, 'more' => 0],
                'status' => $this->status($t),
                'creator' => $t->creator?->name,
                'requests' => $requestNumbers[$t->id] ?? [],
                // Kiriman masuk yang bisa diterima user ini: tombol Terima langsung dari daftar.
                'can_receive' => $canReceive && $t->isSent() && Transfers::canReceive($t),
                'url' => Frontend::url('inventory.transfers.show', $t),
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => ['create' => Frontend::url('inventory.transfers.create')],
            'can' => ['create' => $user->can('inventory.create')],
        ]);
    }

    public function form(Request $request, WarehouseSupply $supply): JsonResponse
    {
        $data = Transfers::formData($request, $supply);
        $label = fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"];

        return response()->json([
            'record' => [
                'from_warehouse_id' => $data['from'],
                'to_warehouse_id' => $data['to'],
                'transfer_date' => now()->toDateString(),
                'items' => $data['prefill'],
            ],
            'held_order' => $data['heldOrder'] ? ['number' => $data['heldOrder']->number, 'url' => Frontend::url('sales.orders.show', $data['heldOrder'])] : null,
            // Permintaan Barang yang sedang dipenuhi (?request=1,2); null bila form transfer biasa.
            'requests' => $data['requests']?->map(fn ($pb) => ['id' => $pb->id, 'number' => $pb->number, 'url' => Frontend::url('inventory.requests.show', $pb), 'remaining' => (int) $pb->items->sum(fn ($i) => $i->remaining())])->values(),
            'request_invalid' => $request->hasAny(['request', 'sku']) && $data['requests'] === null,
            // true bila baris diisi dari tampilan per SKU (jumlah pilihan petugas, bukan seluruh sisa PB).
            'request_by_sku' => $request->filled('sku') && $data['requests'] !== null,
            // Peringatan: jumlah per SKU yang melebihi sisa PB tidak ikut jadi baris (sisa bisa berubah sejak halaman per SKU dibuka).
            'sku_excess' => $data['skuExcess']->values(),
            'options' => [
                'sources' => $data['sources']->map($label)->values(),
                'destinations' => $data['destinations']->map($label)->values(),
                'locations' => $data['locations'],
                'defaults' => $data['defaults'],
                'variants' => $data['variants'],
                'today' => now()->toDateString(),
            ],
            'urls' => ['back' => Frontend::url('inventory.transfers.index')],
        ]);
    }

    /**
     * Stok lepas per SKU-bin di gudang asal (hanya bin yang berisi koli ber-QR), untuk petunjuk
     * di form: pcs tanpa scan dibatasi stok lepas, sisanya harus discan sebagai koli utuh.
     */
    public function loose(Request $request): JsonResponse
    {
        $from = $request->integer('from');
        $warehouse = $from ? Warehouse::find($from) : null;

        return response()->json(['rows' => $warehouse ? Cartons::looseByLocation($warehouse->id)->values() : []]);
    }

    public function store(WarehouseTransferRequest $request, WarehouseTransferService $service): JsonResponse
    {
        $data = $request->payload();
        $transfer = $service->send($data['header'], $data['items'], $request->user()->id);

        // Surat jalan ikut terbit otomatis; ?cetak=1 membuat halaman detail langsung membuka dialog cetaknya.
        return $this->result("Transfer {$transfer->number} dikirim, surat jalan {$transfer->deliveryNoteNumber()} siap dicetak. Stok tercatat dalam perjalanan sampai diterima.",
            redirect: Frontend::url('inventory.transfers.show', $request->wantsDeliveryNote() ? ['transfer' => $transfer, 'cetak' => 1] : $transfer));
    }

    public function show(Request $request, WarehouseTransfer $transfer): JsonResponse
    {
        Transfers::loadDetail($transfer);
        $user = $request->user();
        $receiving = $transfer->isSent() && Transfers::canReceive($transfer) && $user->can('inventory.create');
        $movementLink = fn ($m) => $m ? ['number' => $m->number, 'url' => Frontend::url('inventory.movements.show', $m)] : null;
        $to = $transfer->toWarehouse;
        // Putaway terpisah di gudang tujuan: sisa koli & pcs yang masih di Area Terima (juga riwayatnya setelah Selesai).
        $putaway = Transfers::usesPutaway($transfer) ? Putaway::pending($transfer, $user) : null;
        $cartons = $transfer->isReceived() ? $transfer->putawayCartons()->with(['variant.product', 'location', 'warehouse'])->get() : collect();

        return response()->json([
            'transfer' => [
                'id' => $transfer->id,
                'number' => $transfer->number,
                'delivery_note_number' => $transfer->deliveryNoteNumber(),
                'status' => $this->status($transfer),
                'is_sent' => $transfer->isSent(),
                'is_received' => $transfer->isReceived(),
                'awaits_putaway' => $transfer->awaitsPutaway(),
                'from' => ['id' => $transfer->from_warehouse_id, 'code' => $transfer->fromWarehouse->code, 'name' => $transfer->fromWarehouse->name],
                'to' => ['id' => $transfer->to_warehouse_id, 'code' => $transfer->toWarehouse->code, 'name' => $transfer->toWarehouse->name],
                'date' => $transfer->transfer_date->translatedFormat('d F Y'),
                'reference' => $transfer->reference,
                'creator' => $transfer->creator?->name,
                'created_at' => $transfer->created_at->format('d/m/Y H:i'),
                'receiver' => $transfer->receiver?->name,
                'received_at' => $transfer->received_at?->format('d/m/Y H:i'),
                'completed_at' => $transfer->completed_at?->format('d/m/Y H:i'),
                'cancelled_at' => $transfer->cancelled_at?->format('d/m/Y H:i'),
                'cancel_reason' => $transfer->cancel_reason,
                'movements' => array_values(array_filter([$movementLink($transfer->outMovement), $movementLink($transfer->inMovement), $movementLink($transfer->returnMovement)])),
                'notes' => $transfer->notes,
            ],
            'items' => $transfer->items->values()->map(fn ($item) => [
                'id' => $item->id,
                'variant_id' => $item->product_variant_id,
                'sku' => $item->variant->sku,
                'product' => $item->variant->product->name,
                'name' => $item->variant->name,
                'notes' => $item->notes,
                'unit' => $item->variant->product->unit?->code,
                'from_location' => $item->fromLocation?->code,
                'to_location' => $item->toLocation?->code,
                'to_location_id' => $item->to_location_id,
                'qty' => (int) $item->qty,
                'qty_label' => $item->carton ? null : $item->variant->cartonLabel((int) $item->qty),
                // Isi per koli bawaan SKU: nilai awal rincian koli × isi saat menerima di gudang berlabel koli.
                'per' => $item->variant->pcs_per_carton ? (int) $item->variant->pcs_per_carton : null,
                'qty_putaway' => (int) $item->qty_putaway,
                // Koli yang masuk gudang tujuan lewat baris ini (tiba utuh / dibuat dari rincian pcs).
                'arrived_cartons' => $cartons->where('warehouse_transfer_item_id', $item->id)->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'qty' => (int) $c->qty_initial, 'status' => $c->statusLabel(), 'url' => $user->can('cartons.view') ? Frontend::url('cartons.qr', ['code' => $c->code]) : null])->values(),
                'carton' => $item->carton ? ['id' => $item->carton->id, 'code' => $item->carton->code, 'status' => $item->carton->statusLabel(), 'url' => $user->can('cartons.view') ? Frontend::url('cartons.qr', ['code' => $item->carton->code]) : null] : null,
                'request' => $item->requestItem?->request ? ['id' => $item->requestItem->request->id, 'number' => $item->requestItem->request->number, 'url' => $user->can('requests.view') ? Frontend::url('inventory.requests.show', $item->requestItem->request) : null] : null,
                'received_qty' => $item->received_qty,
                'lost_url' => $item->received_qty !== null && $item->received_qty < $item->qty && $user->can('reports.view')
                    ? route('reports.lost-items', ['search' => $transfer->number, 'from' => $transfer->transfer_date->toDateString()]) : null,
            ]),
            'receiving' => $receiving,
            // Setelan gudang tujuan: bin wajib untuk baris yang diterima (sama dengan penerimaan dari supplier); tidak berlaku bila stok ke Area Terima dulu.
            'bin_required' => $receiving && ! $to->stagesPutaway() && Transfers::binRequiredOnReceive($transfer),
            // Alur gudang tujuan saat menerima: Area Terima + putaway terpisah, koli berlabel (cetak / scan), kode Area Terima.
            'destination' => [
                'stages_putaway' => $to->stagesPutaway(),
                'labels_cartons' => $to->labelsCartons(),
                'scans_cartons' => $to->carton_label === 'scan',
                'stores_whole_cartons' => $to->storesWholeCartons(),
                'area' => $to->stagesPutaway() ? $to->receivingArea()->code : null,
            ],
            'locations' => $receiving ? Transfers::receiveLocations($transfer)->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values() : [],
            // Bin utama lokasi tetap tiap SKU di gudang tujuan: isi otomatis bin tujuan baris yang belum punya bin.
            'suggested_bins' => $receiving ? (object) Transfers::suggestedBins($transfer) : (object) [],
            'requests' => $user->can('requests.view') ? StockRequests::summary($transfer) : [],
            'putaway' => $putaway,
            'racks' => $transfer->awaitsPutaway() && $user->can('receipts.putaway')
                ? Transfers::receiveLocations($transfer)->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values()
                : [],
            'can' => [
                'cancel' => $transfer->isSent() && Transfers::canCancel($transfer) && $user->can('inventory.create'),
                'putaway' => $transfer->awaitsPutaway() && Transfers::canReceive($transfer) && $user->can('receipts.putaway'),
            ],
            'urls' => [
                'list' => Frontend::url('inventory.transfers.index'),
                'delivery_note' => route('inventory.transfers.delivery-note', $transfer),
                // Versi yang langsung membuka dialog cetak saat dimuat (dipakai iframe tersembunyi setelah Kirim Transfer).
                'delivery_note_print' => route('inventory.transfers.delivery-note', ['transfer' => $transfer, 'print' => 1]),
                'labels' => $cartons->isNotEmpty() && $user->can('cartons.manage') ? route('labels.cartons', ['transfer' => $transfer->id]) : null,
                'cartons' => $cartons->isNotEmpty() && $user->can('cartons.view') ? Frontend::url('inventory.cartons.index', ['transfer' => $transfer->id]) : null,
            ],
            'history' => ActivityHistory::for($transfer, $user),
        ]);
    }

    public function receive(TransferReceiveRequest $request, WarehouseTransfer $transfer, WarehouseTransferService $service): JsonResponse
    {
        abort_unless(Transfers::canReceive($transfer), 403);

        $transfer = $service->receive($transfer, $request->payload(), $request->user()->id);

        return $this->result(Transfers::receivedMessage($transfer), redirect: Frontend::url('inventory.transfers.show', $transfer));
    }

    /** Putaway transfer masuk di gudang berputaway terpisah: koli / pcs baris ke rak, atau semua ke rak saran (all=1). */
    public function putaway(Request $request, WarehouseTransfer $transfer): JsonResponse
    {
        abort_unless(Transfers::canReceive($transfer), 403);

        $result = Putaway::fromRequest($request, $transfer);

        return $this->result($result['message']);
    }

    public function cancel(Request $request, WarehouseTransfer $transfer, WarehouseTransferService $service): JsonResponse
    {
        abort_unless(Transfers::canCancel($transfer), 403);

        $data = $request->validate(['cancel_reason' => ['nullable', 'string', 'max:255']]);
        $service->cancel($transfer, $data['cancel_reason'] ?? null, $request->user()->id);

        return $this->result("Transfer {$transfer->number} dibatalkan, stok kembali ke gudang asal.", redirect: Frontend::url('inventory.transfers.show', $transfer));
    }

    /** @return array{key: string, label: string, color: string, hint: string} */
    protected function status(WarehouseTransfer $transfer): array
    {
        $meta = WarehouseTransfer::STATUSES[$transfer->status] ?? ['label' => $transfer->status, 'color' => 'slate', 'hint' => ''];

        return ['key' => $transfer->status, 'label' => $meta['label'], 'color' => $meta['color'], 'hint' => $meta['hint']];
    }
}
