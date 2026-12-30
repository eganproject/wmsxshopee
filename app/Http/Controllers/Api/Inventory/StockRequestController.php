<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockRequestRequest;
use App\Models\StockRequest;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\StockRequestService;
use App\Support\ActivityHistory;
use App\Support\Frontend;
use App\Support\Inventory\ItemSummary;
use App\Support\Inventory\StockRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Permintaan Barang antar gudang untuk frontend Next.js (/app/inventori/permintaan): daftar, form, detail + pengiriman, tutup. */
class StockRequestController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = StockRequests::query($request)->paginate(StockRequests::PER_PAGE)->withQueryString();
        $user = $request->user();
        $items = ItemSummary::for($rows->getCollection()->pluck('id'), 'stock_request_items', 'stock_request_id', 'qty_requested');

        return response()->json([
            'query' => $this->query($request),
            'filtered' => StockRequests::filtered($request),
            'counts' => StockRequests::counts(),
            'options' => [
                'statuses' => collect(StockRequest::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
                // Gudang pemasok bisa di luar akses user (PB terlihat dari sisi peminta), jadi tanpa scope akses.
                'suppliers' => Warehouse::withoutGlobalScope('warehouse_access')->orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
                'due' => StockRequests::DUE_OPTIONS,
                'creators' => StockRequests::creators(),
            ],
            'rows' => $rows->getCollection()->map(fn (StockRequest $r) => [
                'id' => $r->id,
                'number' => $r->number,
                'date' => $r->request_date->format('d/m/Y'),
                'needed_by' => $r->needed_by?->format('d/m/Y'),
                'overdue' => $r->isOpen() && $r->needed_by && $r->needed_by->isPast() && ! $r->needed_by->isToday(),
                'from' => ['id' => $r->from_warehouse_id, 'code' => $r->fromWarehouse?->code, 'name' => $r->fromWarehouse?->name],
                'to' => ['id' => $r->to_warehouse_id, 'code' => $r->toWarehouse?->code, 'name' => $r->toWarehouse?->name],
                'requested' => (int) $r->items_sum_qty_requested,
                'sent' => (int) $r->items_sum_qty_sent,
                'received' => (int) $r->items_sum_qty_received,
                'in_transit' => (int) $r->items_sum_in_transit,
                'items' => $items[$r->id] ?? ['items' => [], 'count' => 0, 'more' => 0],
                'remaining' => max(0, (int) $r->items_sum_qty_requested - (int) $r->items_sum_qty_sent),
                'status' => $this->status($r),
                'can_send' => StockRequests::canSend($r, $user),
                'creator' => $r->creator?->name,
                'url' => Frontend::url('inventory.requests.show', $r),
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => ['create' => Frontend::url('inventory.requests.create'), 'send' => Frontend::url('inventory.transfers.create')],
            'can' => ['create' => $user->can('requests.create')],
        ]);
    }

    /**
     * Tampilan per SKU untuk gudang pemasok: sisa semua PB terbuka satu rute (pemasok → peminta)
     * digabung per SKU, dengan stok tersedia. Petugas memilih SKU + qty kirim; form Transfer
     * (`?from&to&sku=id:qty`) membagi qty itu otomatis ke PB-PB terkait.
     */
    public function sku(Request $request): JsonResponse
    {
        $user = $request->user();
        $routes = StockRequests::openRoutes($user);
        $route = $routes->first(fn ($r) => $r['from']->id === $request->integer('from') && $r['to']->id === $request->integer('to'))
            ?? ($request->filled('from') || $request->filled('to') ? null : $routes->first());
        $warehouse = fn (Warehouse $w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name];

        return response()->json([
            'query' => $this->query($request),
            'routes' => $routes->map(fn ($r) => ['from' => $warehouse($r['from']), 'to' => $warehouse($r['to']), 'requests' => $r['requests'], 'overdue' => $r['overdue'], 'remaining' => $r['remaining'], 'can_send' => $r['can_send']])->values(),
            'route' => $route ? ['from' => $warehouse($route['from']), 'to' => $warehouse($route['to']), 'requests' => $route['requests'], 'overdue' => $route['overdue'], 'can_send' => $route['can_send']] : null,
            'route_invalid' => $route === null && $request->hasAny(['from', 'to']),
            'rows' => $route ? StockRequests::skuSummary($route['from']->id, $route['to']->id) : [],
            'urls' => ['list' => Frontend::url('inventory.requests.index'), 'send' => Frontend::url('inventory.transfers.create')],
            'can' => ['create' => $user->can('requests.create')],
        ]);
    }

    public function form(Request $request, ?StockRequest $stockRequest = null): JsonResponse
    {
        if ($stockRequest && ! $stockRequest->isEditable()) {
            return response()->json(['locked' => true, 'redirect' => Frontend::url('inventory.requests.show', $stockRequest)]);
        }
        if ($stockRequest) {
            abort_unless(StockRequests::canManage($stockRequest, $request->user()), 403);
        }

        $data = StockRequests::formData($request, $stockRequest);
        $label = fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"];

        return response()->json([
            'locked' => false,
            'record' => $data['record'],
            'options' => [
                'requesters' => $data['requesters']->map($label)->values(),
                'suppliers' => $data['suppliers']->map($label)->values(),
                'supply_of' => (object) $data['supply_of'],
                'variants' => $data['variants'],
                'today' => now()->toDateString(),
            ],
            'urls' => ['back' => $stockRequest ? Frontend::url('inventory.requests.show', $stockRequest) : Frontend::url('inventory.requests.index')],
        ]);
    }

    /**
     * Info stok untuk baris form PB (dipanggil ulang saat gudang / barang berubah):
     * stok gudang peminta, tersedia di pemasok, dalam perjalanan, min/maks SKU per Gudang.
     */
    public function stock(Request $request): JsonResponse
    {
        $ids = collect(explode(',', (string) $request->query('variants')))->map(fn ($v) => (int) trim($v))->filter()->unique()->take(200)->values()->all();

        return response()->json(['rows' => (object) StockRequests::stockInfo($request->integer('to'), $request->integer('from'), $ids)]);
    }

    /** Saran isi ulang gudang peminta (dari gudang cadangannya) untuk tombol "Isi dari Saran Isi Ulang" di form PB. */
    public function suggest(Request $request): JsonResponse
    {
        return response()->json(StockRequests::suggestedRows($request->integer('to')));
    }

    public function store(StockRequestRequest $request, StockRequestService $service): JsonResponse
    {
        $data = $request->payload();
        $pb = $service->create($data['header'], $data['items'], $request->user()->id);

        return $this->result("Permintaan {$pb->number} dicatat. Gudang pemasok bisa mengirimnya lewat Transfer Antar Gudang.", redirect: Frontend::url('inventory.requests.show', $pb));
    }

    public function update(StockRequestRequest $request, StockRequest $stockRequest, StockRequestService $service): JsonResponse
    {
        abort_unless(StockRequests::canManage($stockRequest, $request->user()), 403);

        $data = $request->payload();
        $service->update($stockRequest, $data['header'], $data['items']);

        return $this->result("Permintaan {$stockRequest->number} diperbarui.", redirect: Frontend::url('inventory.requests.show', $stockRequest));
    }

    public function show(Request $request, StockRequest $stockRequest): JsonResponse
    {
        StockRequests::loadDetail($stockRequest);
        $user = $request->user();
        $shipments = StockRequests::shipments($stockRequest);
        $remaining = $stockRequest->items->sum(fn ($item) => $item->remaining());
        $transit = StockRequests::inTransit($stockRequest);

        return response()->json([
            'request' => [
                'id' => $stockRequest->id,
                'number' => $stockRequest->number,
                'status' => $this->status($stockRequest),
                'is_open' => $stockRequest->isOpen(),
                'from' => ['id' => $stockRequest->from_warehouse_id, 'code' => $stockRequest->fromWarehouse->code, 'name' => $stockRequest->fromWarehouse->name],
                'to' => ['id' => $stockRequest->to_warehouse_id, 'code' => $stockRequest->toWarehouse->code, 'name' => $stockRequest->toWarehouse->name],
                'date' => $stockRequest->request_date->translatedFormat('d F Y'),
                'needed_by' => $stockRequest->needed_by?->translatedFormat('d F Y'),
                'overdue' => $stockRequest->isOpen() && $stockRequest->needed_by && $stockRequest->needed_by->isPast() && ! $stockRequest->needed_by->isToday(),
                'reference' => $stockRequest->reference,
                'notes' => $stockRequest->notes,
                'creator' => $stockRequest->creator?->name,
                'created_at' => $stockRequest->created_at->format('d/m/Y H:i'),
                'completed_at' => $stockRequest->completed_at?->format('d/m/Y H:i'),
                'closed_at' => $stockRequest->closed_at?->format('d/m/Y H:i'),
                'closer' => $stockRequest->closer?->name,
                'close_reason' => $stockRequest->close_reason,
                'totals' => [
                    'requested' => (int) $stockRequest->items->sum('qty_requested'),
                    'sent' => (int) $stockRequest->items->sum('qty_sent'),
                    'received' => (int) $stockRequest->items->sum('qty_received'),
                    'in_transit' => (int) array_sum($transit),
                    'remaining' => (int) $remaining,
                ],
            ],
            'items' => $stockRequest->items->values()->map(fn ($item) => [
                'id' => $item->id,
                'sku' => $item->variant->sku,
                'product' => $item->variant->product->name,
                'name' => $item->variant->name,
                'unit' => $item->variant->product->unit?->code,
                'notes' => $item->notes,
                'requested' => (int) $item->qty_requested,
                'requested_label' => $item->variant->cartonLabel((int) $item->qty_requested),
                'sent' => (int) $item->qty_sent,
                'received' => (int) $item->qty_received,
                'in_transit' => $transit[$item->id] ?? 0,
                'remaining' => $item->remaining(),
            ]),
            'shipments' => $shipments->map(fn (WarehouseTransfer $t) => [
                'id' => $t->id,
                'number' => $t->number,
                'date' => $t->transfer_date->format('d/m/Y'),
                'status' => ['key' => $t->status, 'label' => $t->statusLabel(), 'color' => $t->statusColor(), 'hint' => WarehouseTransfer::STATUSES[$t->status]['hint'] ?? ''],
                'qty' => (int) $t->items->sum('qty'),
                'received_qty' => $t->isReceived() ? (int) $t->items->sum('received_qty') : null,
                'creator' => $t->creator?->name,
                'received_at' => $t->received_at?->format('d/m/Y H:i'),
                'url' => Frontend::url('inventory.transfers.show', $t),
                'delivery_note_url' => route('inventory.transfers.delivery-note', $t),
            ])->values(),
            'can' => [
                'send' => StockRequests::canSend($stockRequest, $user) && $remaining > 0,
                'edit' => $stockRequest->isEditable() && StockRequests::canManage($stockRequest, $user),
                'close' => $stockRequest->isOpen() && StockRequests::canManage($stockRequest, $user),
                'reopen' => $stockRequest->status === 'closed' && $remaining > 0 && StockRequests::canManage($stockRequest, $user),
            ],
            'urls' => [
                'list' => Frontend::url('inventory.requests.index'),
                'edit' => Frontend::url('inventory.requests.edit', $stockRequest),
                'send' => StockRequests::sendUrl([$stockRequest->id]),
                'transfers' => Frontend::url('inventory.transfers.index', ['request' => $stockRequest->number]),
            ],
            'history' => ActivityHistory::for($stockRequest, $user),
        ]);
    }

    public function close(Request $request, StockRequest $stockRequest, StockRequestService $service): JsonResponse
    {
        abort_unless(StockRequests::canManage($stockRequest, $request->user()), 403);

        $data = $request->validate(['close_reason' => ['nullable', 'string', 'max:255']]);
        $service->close($stockRequest, $data['close_reason'] ?? null, $request->user()->id);

        return $this->result("Permintaan {$stockRequest->number} ditutup. Sisa yang belum dikirim tidak akan dikirim.", redirect: Frontend::url('inventory.requests.show', $stockRequest));
    }

    public function reopen(Request $request, StockRequest $stockRequest, StockRequestService $service): JsonResponse
    {
        abort_unless(StockRequests::canManage($stockRequest, $request->user()), 403);

        $service->reopen($stockRequest);

        return $this->result("Permintaan {$stockRequest->number} dibuka kembali.", redirect: Frontend::url('inventory.requests.show', $stockRequest));
    }

    /** @return array{key: string, label: string, color: string, hint: string} */
    protected function status(StockRequest $request): array
    {
        $meta = StockRequest::STATUSES[$request->status] ?? ['label' => $request->status, 'color' => 'slate', 'hint' => ''];

        return ['key' => $request->status, 'label' => $meta['label'], 'color' => $meta['color'], 'hint' => $meta['hint']];
    }
}
