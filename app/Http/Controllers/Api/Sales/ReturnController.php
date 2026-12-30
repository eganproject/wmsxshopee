<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\SalesReturn;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\ActivityHistory;
use App\Support\DocumentNumber;
use App\Support\Frontend;
use App\Support\Sales\Returns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Retur Penjualan untuk frontend Next.js (/app/retur): daftar, cari pesanan, form, simpan, terima, hapus. */
class ReturnController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = Returns::query($request)->paginate(Returns::PER_PAGE)->withQueryString();
        $user = $request->user();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => Returns::filtered($request),
            'options' => [
                'statuses' => collect(SalesReturn::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'sources' => collect(SalesReturn::SOURCES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
            ],
            'rows' => $rows->getCollection()->map(fn (SalesReturn $r) => [
                'id' => $r->id,
                'number' => $r->number,
                'date' => $r->return_date->format('d/m/Y'),
                'order' => $r->order ? ['number' => $r->order->number, 'url' => $user->can('sales.view') ? Frontend::url('sales.orders.show', $r->order) : null] : null,
                'channel' => $r->external_number ? trim("{$r->channel_name} #{$r->external_number}") : null,
                'sender' => $r->sender_name,
                'tracking' => $r->tracking_number,
                'warehouse' => $r->warehouse->code,
                'received' => (int) $r->items_sum_qty_received,
                'good' => (int) $r->items_sum_qty_good,
                'damaged' => (int) $r->items_sum_qty_damaged + (int) $r->items_sum_qty_packaging_damaged,
                'missing' => (int) $r->items_sum_qty_missing,
                'status' => $this->status($r),
                'stage' => $r->stage(),
                'is_draft' => $r->isDraft(),
                'is_inspected' => $r->isInspected(),
                'url' => Frontend::url('sales.returns.show', $r),
                'edit_url' => Frontend::url('sales.returns.edit', $r),
                'inspect_url' => Frontend::url('sales.returns.inspect', $r),
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => [
                'create' => Frontend::url('sales.returns.create'),
                'create_manual' => Frontend::url('sales.returns.create', ['source' => 'manual']),
                'export' => route('sales.returns.index', [...$request->query(), 'export' => 'xlsx']),
                'print' => route('sales.returns.print', collect($request->query())->except('page')->all()),
                'print_today' => route('sales.returns.print', ['from' => now()->toDateString(), 'to' => now()->toDateString()]),
            ],
            'can' => ['create' => $user->can('returns.create'), 'inspect' => $user->can('returns.receive'), 'finalize' => $user->can('returns.finalize')],
            'stages' => collect(SalesReturn::STATUSES)->map(fn ($meta, $key) => ['key' => $key, 'label' => $meta['label'], 'hint' => $meta['hint']])->values(),
            'finalize_url' => route('api.sales.returns.finalize.bulk'),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $result = Returns::lookup((string) $request->input('code'), $request->integer('except'));

        return response()->json($result['body'], $result['status']);
    }

    /**
     * Data form buat (?order= dari tombol "Buat Retur", ?source=manual) atau ubah draft (tahap 1),
     * atau form inspeksi (?stage=inspection, tahap 2: kondisi per barang, boleh diulang selama belum final).
     */
    public function form(Request $request, ?SalesReturn $return = null): JsonResponse
    {
        $stage = $request->input('stage') === 'inspection' ? 'inspection' : 'arrival';

        if ($return && $return->isFinal()) {
            return response()->json([
                'locked' => true,
                'message' => "{$return->number} sudah difinalisasi dan tidak bisa diubah.",
                'redirect' => Frontend::url('sales.returns.show', $return),
            ]);
        }

        if ($return && $stage === 'arrival' && ! $return->isDraft()) {
            return response()->json([
                'locked' => true,
                'message' => "{$return->number} sudah dicek; ubah kondisinya lewat halaman Inspeksi.",
                'redirect' => Frontend::url('sales.returns.inspect', $return),
            ]);
        }

        if ($stage === 'inspection') {
            abort_unless($return && $request->user()->can('returns.receive'), 403);
        }

        $return?->load('items');
        $returns = new Returns;
        $data = $returns->formData($return);
        $order = Returns::orderFor($return ? $return->sales_order_id : $request->input('order'));
        $warehouses = $data['warehouses'];
        $orderPayload = $order ? $returns->orderPayload($order, $return?->id) : null;

        return response()->json([
            'locked' => false,
            'stage' => $stage,
            'record' => [
                'id' => $return?->id,
                'status' => $return?->status ?? 'draft',
                'number' => $return?->number,
                'source' => $return?->source ?? ($request->input('source') === 'manual' ? 'manual' : 'order'),
                'warehouse_id' => $return?->warehouse_id ?? ($orderPayload['warehouse_id'] ?? ($warehouses->count() === 1 ? $warehouses->first()->id : null)),
                'return_date' => ($return?->return_date ?? now())->toDateString(),
                'tracking_number' => $return?->tracking_number,
                'sender_name' => $return?->source === 'manual' ? $return->sender_name : null,
                'sender_phone' => $return?->source === 'manual' ? $return->sender_phone : null,
                'channel_name' => $return?->source === 'manual' ? $return->channel_name : null,
                'external_number' => $return?->source === 'manual' ? $return->external_number : null,
                'notes' => $return?->notes,
                'items' => $return ? $return->items->map(fn ($item) => [
                    'sales_order_item_id' => (string) ($item->sales_order_item_id ?? ''),
                    'product_variant_id' => (string) $item->product_variant_id,
                    'qty_received' => $item->qty_received ?: '',
                    'qty_good' => $item->qty_good ?: '',
                    'qty_packaging_damaged' => $item->qty_packaging_damaged ?: '',
                    'qty_damaged' => $item->qty_damaged ?: '',
                    'qty_missing' => $item->qty_missing ?: '',
                    'warehouse_location_id' => (string) ($item->warehouse_location_id ?? ''),
                    'reason' => $item->reason ?? '',
                    'photo_path' => $item->photo_path ?? '',
                    'photo_url' => $item->photo_path ? Storage::url($item->photo_path) : '',
                    'notes' => $item->notes ?? '',
                ])->values() : [],
            ],
            'order' => $orderPayload,
            'options' => [
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"])->values(),
                'reasons' => collect($data['reasons'])->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'locations' => $data['locations'],
                'variants' => $data['variants'],
                'today' => now()->toDateString(),
                'number_example' => DocumentNumber::example(SalesReturn::PREFIX),
            ],
            'can' => ['inspect' => $request->user()->can('returns.receive'), 'finalize' => $request->user()->can('returns.finalize')],
            'urls' => [
                'back' => $return ? Frontend::url('sales.returns.show', $return) : Frontend::url('sales.returns.index'),
                'inspect' => $return ? route('api.sales.returns.inspect', $return) : null,
            ],
        ]);
    }

    public function store(Request $request, StockService $stock): JsonResponse
    {
        return $this->saved((new Returns)->store($request, $stock));
    }

    public function update(Request $request, SalesReturn $return, StockService $stock): JsonResponse
    {
        return $this->saved((new Returns)->update($request, $return, $stock));
    }

    /** Simpan & Terima yang gagal diposting: draft tersimpan, kembali ke form edit dengan peringatan. */
    protected function saved(array $result): JsonResponse
    {
        $route = $result['type'] === 'warning' ? ($result['return']->isDraft() ? 'sales.returns.edit' : 'sales.returns.inspect') : 'sales.returns.show';

        return $this->result($result['message'], $result['type'], Frontend::url($route, $result['return']));
    }

    public function show(Request $request, SalesReturn $return): JsonResponse
    {
        $return->load(['order', 'warehouse', 'creator', 'receiver', 'inspector', 'movement', 'items.variant.product.unit', 'items.location', 'items.orderItem.bundleLine.bundle']);
        $user = $request->user();
        $totals = [
            'received' => (int) $return->items->sum('qty_received'),
            'good' => (int) $return->items->sum('qty_good'),
            'packaging_damaged' => (int) $return->items->sum('qty_packaging_damaged'),
            'damaged' => (int) $return->items->sum('qty_damaged'),
            'missing' => (int) $return->items->sum('qty_missing'),
        ];
        $marketplace = $return->shopee_return_status ?? $return->tiktok_return_status;

        return response()->json([
            'return' => [
                'id' => $return->id,
                'number' => $return->number,
                'status' => $this->status($return),
                'stage' => $return->stage(),
                'is_draft' => $return->isDraft(),
                'is_inspected' => $return->isInspected(),
                'is_final' => $return->isFinal(),
                'date' => $return->return_date->translatedFormat('d F Y'),
                'source' => $return->source,
                'sender' => $return->sender_name,
                'sender_phone' => $return->sender_phone,
                'tracking' => $return->tracking_number,
                'channel' => collect([$return->channel_name, $return->external_number ? "#{$return->external_number}" : null])->filter()->join(' '),
                'order' => $return->order ? ['number' => $return->order->number, 'url' => $user->can('sales.view') ? Frontend::url('sales.orders.show', $return->order) : null] : null,
                'marketplace_status' => $marketplace ? ($return->shopee_return_status ? 'Shopee' : 'TikTok').': '.Str::of($marketplace)->replace('_', ' ')->lower()->ucfirst() : null,
                'warehouse' => ['id' => $return->warehouse_id, 'code' => $return->warehouse->code, 'name' => $return->warehouse->name],
                'notes' => $return->notes,
                'movement' => $return->movement ? ['number' => $return->movement->number, 'url' => $user->can('inventory.view') ? Frontend::url('inventory.movements.show', $return->movement) : null] : null,
                'damaged_url' => ($totals['damaged'] || $totals['packaging_damaged']) && $return->isFinal() && $user->can('damaged.view') ? Frontend::url('inventory.damaged.index', ['warehouse' => $return->warehouse_id]) : null,
                'creator' => $return->creator?->name,
                'created_at' => $return->created_at->format('d/m/Y H:i'),
                'inspector' => $return->inspector?->name,
                'inspected_at' => $return->inspected_at?->format('d/m/Y H:i'),
                'receiver' => $return->receiver?->name,
                'received_at' => $return->received_at?->format('d/m/Y H:i'),
                'totals' => $totals,
            ],
            'items' => $return->items->values()->map(fn ($item, $i) => [
                'no' => $i + 1,
                'photo_url' => $item->photo_path ? Storage::url($item->photo_path) : null,
                'sku' => $item->variant->sku,
                'product' => $item->variant->product->name,
                'name' => $item->variant->name,
                'unit' => $item->variant->product->unit?->code,
                'bundle' => $item->orderItem?->bundleLine ? $item->orderItem->bundleLine->bundle->sku : null,
                'outside_order' => $return->sales_order_id !== null && $item->sales_order_item_id === null,
                'received' => $item->qty_received,
                'good' => $item->qty_good,
                'packaging_damaged' => $item->qty_packaging_damaged,
                'damaged' => $item->qty_damaged,
                'missing' => $item->qty_missing,
                'checked' => $item->qty_good + $item->qty_packaging_damaged + $item->qty_damaged === $item->qty_received && filled($item->reason),
                'location' => $item->qty_good ? ($item->location?->code ?? 'Tanpa bin') : null,
                'reason' => $item->reason ? $item->reasonLabel() : null,
                'notes' => $item->notes,
            ]),
            'can' => [
                'edit' => $return->isDraft() && $user->can('returns.create'),
                'delete' => $return->isDraft() && $user->can('returns.delete'),
                'inspect' => $return->isOpen() && $user->can('returns.receive'),
                'finalize' => $return->isInspected() && $user->can('returns.finalize'),
            ],
            'stages' => collect(SalesReturn::STATUSES)->map(fn ($meta, $key) => ['key' => $key, 'label' => $meta['label'], 'hint' => $meta['hint']])->values(),
            'urls' => [
                'list' => Frontend::url('sales.returns.index'),
                'edit' => Frontend::url('sales.returns.edit', $return),
                'inspect' => Frontend::url('sales.returns.inspect', $return),
                'finalize' => route('api.sales.returns.finalize', $return),
            ],
            'history' => ActivityHistory::for($return, $user),
        ]);
    }

    /** Tahap 2: simpan hasil inspeksi (action=finalize langsung memfinalisasi). */
    public function inspect(Request $request, SalesReturn $return, StockService $stock): JsonResponse
    {
        $result = (new Returns)->inspect($request, $return, $stock);
        $route = $result['type'] === 'warning' ? 'sales.returns.inspect' : 'sales.returns.show';

        return $this->result($result['message'], $result['type'], Frontend::url($route, $result['return']));
    }

    /** Tahap 3: finalisasi satu dokumen (route lama /receive juga ke sini). */
    public function finalize(Request $request, SalesReturn $return, StockService $stock): JsonResponse
    {
        $returns = new Returns;
        $returns->post($request, $return, $stock);

        return $this->result($returns->receivedMessage($return));
    }

    /** Finalisasi massal dari daftar: {returns: [id, ...]}. */
    public function finalizeMany(Request $request, StockService $stock): JsonResponse
    {
        $data = $request->validate(['returns' => ['required', 'array', 'max:100'], 'returns.*' => ['integer', 'distinct']]);
        $result = (new Returns)->finalizeMany($request, $data['returns'], $stock);

        return response()->json($result);
    }

    public function destroy(SalesReturn $return): JsonResponse
    {
        $result = (new Returns)->destroy($return);

        return $this->result($result['message'], $result['type'], $result['type'] === 'success' ? Frontend::url('sales.returns.index') : null);
    }

    protected function status(SalesReturn $return): array
    {
        $meta = SalesReturn::STATUSES[$return->status] ?? ['label' => $return->status, 'color' => 'slate', 'hint' => ''];

        return ['key' => $return->status, 'label' => $meta['label'], 'color' => $meta['color'], 'hint' => $meta['hint']];
    }
}
