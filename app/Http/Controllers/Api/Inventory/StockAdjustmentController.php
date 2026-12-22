<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockAdjustmentRequest;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\StockAdjustmentService;
use App\Support\Activity;
use App\Support\ActivityHistory;
use App\Support\Frontend;
use App\Support\Inventory\Adjustments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Penyesuaian Stok untuk frontend Next.js (/app/inventori/penyesuaian): daftar, form, detail, ajukan, tarik, setujui, tolak, hapus. */
class StockAdjustmentController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = Adjustments::query($request)->paginate(Adjustments::PER_PAGE)->withQueryString();
        $counts = Adjustments::counts();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => Adjustments::filtered($request),
            'counts' => [
                'all' => (int) $counts->sum(),
                ...collect(StockAdjustment::STATUSES)->map(fn ($meta, $key) => (int) ($counts[$key] ?? 0))->all(),
            ],
            'options' => [
                'statuses' => collect(StockAdjustment::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'reasons' => collect(StockAdjustment::REASONS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
            ],
            'rows' => $rows->getCollection()->map(fn (StockAdjustment $a) => [
                'id' => $a->id,
                'number' => $a->number,
                'date' => $a->adjustment_date->format('d/m/Y'),
                'warehouse' => $a->warehouse?->code,
                'reason' => $a->reasonLabel(),
                'reference' => $a->reference,
                'plus' => (int) $a->qty_plus,
                'minus' => abs((int) $a->qty_minus),
                'status' => $this->status($a),
                'is_draft' => $a->isDraft(),
                'creator' => $a->creator?->name,
                'url' => Frontend::url('inventory.adjustments.show', $a),
                'edit_url' => Frontend::url('inventory.adjustments.edit', $a),
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => [
                'create' => Frontend::url('inventory.adjustments.create'),
                'export' => route('inventory.adjustments.index', [...$request->query(), 'export' => 'xlsx']),
            ],
            'can' => ['create' => $request->user()->can('adjustments.create')],
        ]);
    }

    /** Data form tambah (tanpa model; ?warehouse= & ?variant= mengisi awal) atau ubah draft. */
    public function form(Request $request, ?StockAdjustment $adjustment = null): JsonResponse
    {
        if ($adjustment && ! $adjustment->isDraft()) {
            return response()->json([
                'locked' => true,
                'message' => "{$adjustment->number} berstatus {$adjustment->statusLabel()} dan tidak bisa diubah.",
                'redirect' => Frontend::url('inventory.adjustments.show', $adjustment),
            ]);
        }

        $adjustment?->load('items');
        $data = Adjustments::formData($adjustment);
        $warehouses = $data['warehouses'];
        $items = $adjustment ? Adjustments::lines($adjustment) : [];
        if (! $adjustment && $request->filled('variant')) {
            $items = [['product_variant_id' => (string) $request->integer('variant'), 'warehouse_location_id' => '', 'qty' => '', 'notes' => '']];
        }

        return response()->json([
            'locked' => false,
            'record' => [
                'id' => $adjustment?->id,
                'number' => $adjustment?->number,
                'warehouse_id' => $adjustment?->warehouse_id ?? ($request->filled('warehouse') ? $request->integer('warehouse') : ($warehouses->count() === 1 ? $warehouses->first()->id : null)),
                'adjustment_date' => ($adjustment?->adjustment_date ?? now())->toDateString(),
                'reason' => $adjustment?->reason,
                'reference' => $adjustment?->reference,
                'notes' => $adjustment?->notes,
                'items' => $items,
            ],
            'options' => [
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"])->values(),
                'reasons' => collect($data['reasons'])->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'locations' => $data['locations'],
                'variants' => $data['variants'],
                'balances' => $data['balances'],
                'today' => now()->toDateString(),
            ],
            'urls' => [
                'back' => $adjustment ? Frontend::url('inventory.adjustments.show', $adjustment) : Frontend::url('inventory.adjustments.index'),
            ],
        ]);
    }

    public function store(StockAdjustmentRequest $request, StockAdjustmentService $service): JsonResponse
    {
        $data = $request->payload();
        $submit = $request->input('action') === 'submit';
        $adjustment = $service->draft([...$data['header'], 'created_by' => $request->user()->id], $data['items'], $submit);

        return $this->result($submit
            ? "Penyesuaian {$adjustment->number} diajukan dan menunggu approval."
            : "Draft penyesuaian {$adjustment->number} disimpan.", redirect: Frontend::url('inventory.adjustments.show', $adjustment));
    }

    public function update(StockAdjustmentRequest $request, StockAdjustment $adjustment, StockAdjustmentService $service): JsonResponse
    {
        $data = $request->payload();
        $submit = $request->input('action') === 'submit';

        Activity::track($adjustment, fn () => $service->updateDraft($adjustment, $data['header'], $data['items']));
        if ($submit) {
            $service->submit($adjustment, $request->user()->id);
        }

        return $this->result($submit
            ? "Penyesuaian {$adjustment->number} diajukan dan menunggu approval."
            : "Draft penyesuaian {$adjustment->number} diperbarui.", redirect: Frontend::url('inventory.adjustments.show', $adjustment));
    }

    public function show(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service): JsonResponse
    {
        $adjustment->load(['warehouse', 'creator', 'submitter', 'approver', 'rejecter', 'movement', 'items.variant.product.unit', 'items.location']);
        $user = $request->user();
        $open = in_array($adjustment->status, ['draft', 'pending'], true);
        $current = Adjustments::currentBalances($adjustment, $service);

        return response()->json([
            'adjustment' => [
                'id' => $adjustment->id,
                'number' => $adjustment->number,
                'status' => $this->status($adjustment),
                'is_open' => $open,
                'date' => $adjustment->adjustment_date->translatedFormat('d F Y'),
                'warehouse' => ['id' => $adjustment->warehouse_id, 'code' => $adjustment->warehouse->code, 'name' => $adjustment->warehouse->name],
                'reason' => $adjustment->reasonLabel(),
                'reference' => $adjustment->reference,
                'notes' => $adjustment->notes,
                'movement' => $adjustment->movement ? ['number' => $adjustment->movement->number, 'url' => $user->can('inventory.view') ? Frontend::url('inventory.movements.show', $adjustment->movement) : null] : null,
                'creator' => $adjustment->creator?->name,
                'created_at' => $adjustment->created_at->format('d/m/Y H:i'),
                'submitter' => $adjustment->submitter?->name,
                'submitted_at' => $adjustment->submitted_at?->format('d/m/Y H:i'),
                'approver' => $adjustment->approver?->name,
                'approved_at' => $adjustment->approved_at?->format('d/m/Y H:i'),
                'rejecter' => $adjustment->rejecter?->name,
                'rejected_at' => $adjustment->rejected_at?->format('d/m/Y H:i'),
                'rejection_reason' => $adjustment->rejection_reason,
                'totals' => [
                    'plus' => (int) $adjustment->items->where('qty', '>', 0)->sum('qty'),
                    'minus' => (int) $adjustment->items->where('qty', '<', 0)->sum('qty'),
                ],
            ],
            'items' => $adjustment->items->values()->map(function ($item, $i) use ($open, $current) {
                $before = $open ? ($current[$item->id] ?? 0) : $item->qty_before;

                return [
                    'no' => $i + 1,
                    'sku' => $item->variant->sku,
                    'product' => $item->variant->product->name,
                    'name' => $item->variant->name,
                    'unit' => $item->variant->product->unit?->code,
                    'location' => $item->location?->code,
                    'before' => $before,
                    'qty' => $item->qty,
                    'after' => $before === null ? null : $before + $item->qty,
                    'notes' => $item->notes,
                ];
            }),
            'can' => [
                'edit' => $adjustment->isDraft() && $user->can('adjustments.create'),
                'delete' => $adjustment->isDraft() && $user->can('adjustments.create'),
                'submit' => $adjustment->isDraft() && $user->can('adjustments.create'),
                'recall' => $adjustment->isPending() && $user->can('adjustments.create'),
                'approve' => $adjustment->isPending() && $user->can('adjustments.approve'),
                'reject' => $adjustment->isPending() && $user->can('adjustments.approve'),
            ],
            'urls' => [
                'list' => Frontend::url('inventory.adjustments.index'),
                'edit' => Frontend::url('inventory.adjustments.edit', $adjustment),
            ],
            'history' => ActivityHistory::for($adjustment, $user),
        ]);
    }

    public function submit(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service): JsonResponse
    {
        $service->submit($adjustment, $request->user()->id);

        return $this->result("Penyesuaian {$adjustment->number} diajukan dan menunggu approval.", redirect: Frontend::url('inventory.adjustments.show', $adjustment));
    }

    public function recall(StockAdjustment $adjustment, StockAdjustmentService $service): JsonResponse
    {
        $service->recall($adjustment);

        return $this->result("Pengajuan {$adjustment->number} ditarik kembali ke draft.", redirect: Frontend::url('inventory.adjustments.show', $adjustment));
    }

    public function approve(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service): JsonResponse
    {
        $service->approve($adjustment, $request->user()->id);
        $adjustment->refresh()->load('movement');

        return $this->result("Penyesuaian {$adjustment->number} disetujui. Stok sudah diperbarui (mutasi {$adjustment->movement?->number}).", redirect: Frontend::url('inventory.adjustments.show', $adjustment));
    }

    public function reject(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service): JsonResponse
    {
        $data = $request->validate(
            ['rejection_reason' => ['required', 'string', 'max:500']],
            ['rejection_reason.required' => 'Isi alasan penolakan.'],
            ['rejection_reason' => 'alasan penolakan'],
        );

        $service->reject($adjustment, $request->user()->id, $data['rejection_reason']);

        return $this->result("Penyesuaian {$adjustment->number} ditolak. Stok tidak berubah.", redirect: Frontend::url('inventory.adjustments.show', $adjustment));
    }

    public function destroy(StockAdjustment $adjustment, StockAdjustmentService $service): JsonResponse
    {
        if (! $adjustment->isDraft()) {
            return $this->result("{$adjustment->number} berstatus {$adjustment->statusLabel()} sehingga tidak bisa dihapus.", 'error');
        }

        // Kunci baris: status dicek ulang di dalam transaksi supaya tidak balapan dengan persetujuan.
        $service->deleteDraft($adjustment);

        return $this->result("Draft {$adjustment->number} dihapus.", redirect: Frontend::url('inventory.adjustments.index'));
    }

    /** @return array{key: string, label: string, color: string, hint: string} */
    protected function status(StockAdjustment $adjustment): array
    {
        $meta = StockAdjustment::STATUSES[$adjustment->status] ?? ['label' => $adjustment->status, 'color' => 'slate', 'hint' => ''];

        return ['key' => $adjustment->status, 'label' => $meta['label'], 'color' => $meta['color'], 'hint' => $meta['hint']];
    }
}
