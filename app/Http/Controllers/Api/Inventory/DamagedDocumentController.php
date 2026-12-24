<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\DamagedDocumentRequest;
use App\Models\DamagedDocument;
use App\Models\Warehouse;
use App\Services\DamagedStockService;
use App\Support\Activity;
use App\Support\ActivityHistory;
use App\Support\Frontend;
use App\Support\Inventory\DamagedStocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Dokumen barang rusak untuk frontend Next.js (/app/inventori/stok-rusak/dokumen): daftar, form per jenis, detail, setujui, hapus. */
class DamagedDocumentController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = DamagedStocks::documentQuery($request)->paginate(DamagedStocks::DOCS_PER_PAGE)->withQueryString();
        $user = $request->user();
        $warehouse = $request->filled('warehouse') ? ['warehouse' => $request->integer('warehouse')] : [];

        return response()->json([
            'query' => $this->query($request),
            'filtered' => DamagedStocks::documentFiltered($request),
            'options' => [
                'types' => collect(DamagedDocument::TYPES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'statuses' => collect(DamagedDocument::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
            ],
            'create_menu' => DamagedStockController::createMenu($user, $warehouse),
            'rows' => $rows->getCollection()->map(fn (DamagedDocument $d) => [
                'id' => $d->id,
                'number' => $d->number,
                'date' => $d->document_date->format('d/m/Y'),
                'type' => $this->type($d),
                'warehouse' => $d->warehouse?->code,
                'recipient' => $d->recipientName(),
                'reference' => $d->reference,
                'lines' => (int) $d->items_count,
                'qty' => (int) $d->items_sum_qty,
                'status' => $this->status($d),
                'is_draft' => $d->isDraft(),
                'can_edit' => $d->isDraft() && $user->can(DamagedDocument::typeMeta($d->type, 'permission')),
                'creator' => $d->creator?->name,
                'url' => Frontend::url('inventory.damaged.documents.show', $d),
                'edit_url' => Frontend::url('inventory.damaged.documents.edit', $d),
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => ['export' => route('inventory.damaged.documents.index', [...$request->query(), 'export' => 'xlsx'])],
        ]);
    }

    /** Data form tambah (?type=&warehouse=&variant=) atau ubah draft. */
    public function form(Request $request, ?DamagedDocument $document = null): JsonResponse
    {
        $user = $request->user();

        if ($document) {
            $this->authorizeType($request, $document->type);
            if (! $document->isDraft()) {
                return response()->json([
                    'locked' => true,
                    'message' => "{$document->number} sudah disetujui dan tidak bisa diubah.",
                    'redirect' => Frontend::url('inventory.damaged.documents.show', $document),
                ]);
            }
            $type = $document->type;
            $document->load('items');
        } else {
            $allowed = DamagedStocks::allowedTypes($user);
            abort_if($allowed === [], 403);
            $type = $request->query('type', array_key_first($allowed));
            $this->authorizeType($request, $type);
        }

        $data = DamagedStocks::formData($type, $document);
        $warehouses = $data['warehouses'];
        $prefillWarehouse = $request->filled('warehouse') ? $request->integer('warehouse') : null;

        return response()->json([
            'locked' => false,
            'type' => $type,
            'meta' => ['label' => $data['meta']['label'], 'hint' => $data['meta']['hint'], 'permission' => $data['meta']['permission']],
            'record' => [
                'id' => $document?->id,
                'number' => $document?->number,
                'warehouse_id' => $document?->warehouse_id ?? $prefillWarehouse ?? ($warehouses->count() === 1 ? $warehouses->first()->id : null),
                'document_date' => ($document?->document_date ?? now())->toDateString(),
                'supplier_id' => $document?->supplier_id,
                'recipient' => $document?->recipient,
                'reference' => $document?->reference,
                'notes' => $document?->notes,
                'items' => $document ? DamagedStocks::lines($document) : [],
                'prefill_variant' => ! $document && $request->filled('variant') ? (string) $request->integer('variant') : null,
            ],
            'options' => [
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"])->values(),
                'suppliers' => $data['suppliers']->map(fn ($s) => ['id' => $s->id, 'label' => "{$s->code} · {$s->name}"])->values(),
                'locations' => $data['locations'],
                'variants' => $data['variants'],
                'damaged' => $data['damaged'],
                'today' => now()->toDateString(),
            ],
            'can' => ['approve' => $user->can('damaged.approve')],
            'urls' => [
                'back' => $document
                    ? Frontend::url('inventory.damaged.documents.show', $document)
                    : Frontend::url('inventory.damaged.index', array_filter(['warehouse' => $prefillWarehouse])),
            ],
        ]);
    }

    public function store(DamagedDocumentRequest $request, DamagedStockService $damaged): JsonResponse
    {
        $type = $request->type();
        $this->authorizeType($request, $type);
        $data = $request->payload();

        $document = $damaged->draft([...$data['header'], 'type' => $type, 'created_by' => $request->user()->id], $data['items']);

        return $this->afterSave($request, $document, $damaged, 'disimpan sebagai draft');
    }

    public function update(DamagedDocumentRequest $request, DamagedDocument $document, DamagedStockService $damaged): JsonResponse
    {
        $this->authorizeType($request, $document->type);
        abort_unless($document->isDraft(), 403, 'Dokumen yang sudah disetujui tidak bisa diubah.');

        $data = $request->payload();
        Activity::track($document, fn () => $damaged->updateDraft($document, $data['header'], $data['items']));

        return $this->afterSave($request, $document, $damaged, 'diperbarui');
    }

    public function show(Request $request, DamagedDocument $document): JsonResponse
    {
        $document->load(['warehouse', 'supplier', 'creator', 'approver', 'movement', 'items.variant.product.unit', 'items.fromLocation', 'items.toLocation']);
        $user = $request->user();
        $own = $user->can(DamagedDocument::typeMeta($document->type, 'permission'));

        $row = fn ($item, $i) => [
            'no' => $i + 1,
            'sku' => $item->variant->sku,
            'product' => $item->variant->product->name,
            'name' => $item->variant->name,
            'unit' => $item->variant->product->unit?->code,
            'role' => $item->role,
            'source' => $item->source,
            'is_output' => $item->isOutput(),
            'from_location' => $item->fromLocation?->code,
            'to_location' => $item->toLocation?->code,
            'qty' => (int) $item->qty,
            'notes' => $item->notes,
        ];

        return response()->json([
            'document' => [
                'id' => $document->id,
                'number' => $document->number,
                'type' => $this->type($document),
                'status' => $this->status($document),
                'is_draft' => $document->isDraft(),
                'date' => $document->document_date->translatedFormat('d F Y'),
                'warehouse' => ['id' => $document->warehouse_id, 'code' => $document->warehouse->code, 'name' => $document->warehouse->name],
                'reference' => $document->reference,
                'recipient' => $document->type === 'supplier_return' ? ['label' => $document->supplier ? 'Supplier' : 'Penerima', 'name' => $document->recipientName()] : null,
                'movement' => $document->movement ? ['number' => $document->movement->number, 'url' => $user->can('inventory.view') ? Frontend::url('inventory.movements.show', $document->movement) : null] : null,
                'creator' => $document->creator?->name,
                'created_at' => $document->created_at->format('d/m/Y H:i'),
                'approver' => $document->approver?->name,
                'approved_at' => $document->approved_at?->format('d/m/Y H:i'),
                'notes' => $document->notes,
                'effect' => DamagedStocks::EFFECTS[$document->type] ?? null,
            ],
            'inputs' => $document->items->where('role', 'input')->values()->map($row),
            'outputs' => $document->items->where('role', 'output')->values()->map($row),
            'leftovers' => $document->items->where('role', 'leftover')->values()->map($row),
            'summary' => $document->type === 'assembly' ? DamagedStocks::reworkSummary($document) : null,
            'can' => [
                'edit' => $document->isDraft() && $own,
                'delete' => $document->isDraft() && $own,
                'approve' => $document->isDraft() && $user->can('damaged.approve'),
            ],
            'urls' => [
                'list' => Frontend::url('inventory.damaged.documents.index'),
                'edit' => Frontend::url('inventory.damaged.documents.edit', $document),
            ],
            'history' => ActivityHistory::for($document, $user),
        ]);
    }

    public function approve(Request $request, DamagedDocument $document, DamagedStockService $damaged): JsonResponse
    {
        $damaged->approve($document, $request->user()->id);

        return $this->result(DamagedStocks::approvedMessage($document->refresh()), redirect: Frontend::url('inventory.damaged.documents.show', $document));
    }

    public function destroy(Request $request, DamagedDocument $document, DamagedStockService $damaged): JsonResponse
    {
        $this->authorizeType($request, $document->type);

        if (! $document->isDraft()) {
            return $this->result("{$document->number} sudah disetujui sehingga tidak bisa dihapus.", 'error');
        }

        $damaged->deleteDraft($document);

        return $this->result("Draft {$document->number} berhasil dihapus.", redirect: Frontend::url('inventory.damaged.documents.index'));
    }

    /** Tombol "Simpan & Setujui" langsung menyetujui setelah draft tersimpan. */
    private function afterSave(Request $request, DamagedDocument $document, DamagedStockService $damaged, string $verb): JsonResponse
    {
        $show = Frontend::url('inventory.damaged.documents.show', $document);

        if ($request->input('action') === 'approve') {
            abort_unless($request->user()->can('damaged.approve'), 403);

            try {
                $damaged->approve($document, $request->user()->id);
            } catch (ValidationException $e) {
                // Draft sudah tersimpan; lanjut ke form edit dengan pesan kenapa belum bisa disetujui.
                return $this->result("Draft {$document->number} tersimpan, tapi belum bisa disetujui: ".collect($e->errors())->flatten()->first(), 'warning', Frontend::url('inventory.damaged.documents.edit', $document));
            }

            return $this->result(DamagedStocks::approvedMessage($document->refresh()), redirect: $show);
        }

        return $this->result("{$document->typeLabel()} {$document->number} berhasil {$verb}.", redirect: $show);
    }

    private function authorizeType(Request $request, string $type): void
    {
        abort_unless(isset(DamagedDocument::TYPES[$type]), 404);
        abort_unless($request->user()->can(DamagedDocument::TYPES[$type]['permission']), 403);
    }

    /** @return array{key: string, label: string, hint: string} */
    private function type(DamagedDocument $document): array
    {
        $meta = DamagedDocument::TYPES[$document->type] ?? ['label' => $document->type, 'hint' => ''];

        return ['key' => $document->type, 'label' => $meta['label'], 'hint' => $meta['hint']];
    }

    /** @return array{key: string, label: string, color: string, hint: string} */
    private function status(DamagedDocument $document): array
    {
        $meta = DamagedDocument::STATUSES[$document->status] ?? ['label' => $document->status, 'color' => 'slate', 'hint' => ''];

        return ['key' => $document->status, 'label' => $meta['label'], 'color' => $meta['color'], 'hint' => $meta['hint']];
    }
}
