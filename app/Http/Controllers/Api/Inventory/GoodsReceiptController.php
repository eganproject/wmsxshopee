<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\GoodsReceiptRequest;
use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Support\Activity;
use App\Support\ActivityHistory;
use App\Support\Frontend;
use App\Support\Inventory\Cartons;
use App\Support\Inventory\GoodsReceipts;
use App\Support\Inventory\Putaway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Penerimaan Barang untuk frontend Next.js (/app/inventori/penerimaan): daftar, form, detail, terima, hapus. */
class GoodsReceiptController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = GoodsReceipts::query($request)->paginate(GoodsReceipts::PER_PAGE)->withQueryString();
        $user = $request->user();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => GoodsReceipts::filtered($request),
            'options' => [
                'statuses' => collect(GoodsReceipt::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'suppliers' => Supplier::orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name]),
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
            ],
            'rows' => $rows->getCollection()->map(fn (GoodsReceipt $r) => [
                'id' => $r->id,
                'number' => $r->number,
                'date' => $r->receipt_date->format('d/m/Y'),
                'supplier' => $r->supplier?->name,
                'reference' => $r->supplier_reference,
                'warehouse' => $r->warehouse?->code,
                'received' => (int) $r->items_sum_qty_received,
                'damaged' => (int) $r->items_sum_qty_damaged,
                'status' => $this->status($r),
                'is_draft' => $r->isDraft(),
                'url' => Frontend::url('inventory.receipts.show', $r),
                'edit_url' => Frontend::url('inventory.receipts.edit', $r),
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => [
                'create' => Frontend::url('inventory.receipts.create'),
                'export' => route('inventory.receipts.index', [...$request->query(), 'export' => 'xlsx']),
            ],
            'can' => ['create' => $user->can('receipts.create')],
        ]);
    }

    /** Data form tambah (tanpa model) atau ubah draft. */
    public function form(Request $request, ?GoodsReceipt $receipt = null): JsonResponse
    {
        if ($receipt && ! $receipt->isDraft()) {
            return response()->json([
                'locked' => true,
                'message' => "{$receipt->number} sudah diterima dan tidak bisa diubah.",
                'redirect' => Frontend::url('inventory.receipts.show', $receipt),
            ]);
        }

        $receipt?->load('items');
        $data = GoodsReceipts::formData($receipt);
        $warehouses = $data['warehouses'];

        return response()->json([
            'locked' => false,
            'record' => [
                'id' => $receipt?->id,
                'number' => $receipt?->number,
                'example_number' => GoodsReceipt::PREFIX.now()->format('ym').'-001',
                'supplier_id' => $receipt?->supplier_id,
                'warehouse_id' => $receipt?->warehouse_id ?? ($warehouses->count() === 1 ? $warehouses->first()->id : null),
                'receipt_date' => ($receipt?->receipt_date ?? now())->toDateString(),
                'supplier_reference' => $receipt?->supplier_reference,
                'notes' => $receipt?->notes,
                'attachment_url' => $receipt?->attachment_path ? Storage::url($receipt->attachment_path) : null,
                'items' => $receipt ? $receipt->items->map(fn ($item) => [
                    'product_variant_id' => (string) $item->product_variant_id,
                    'warehouse_location_id' => (string) ($item->warehouse_location_id ?? ''),
                    'unit' => $item->unit ?? 'pcs',
                    'carton_qtys' => array_map('strval', $item->carton_qtys ?? []),
                    'carton_codes' => $item->carton_codes ? array_map('strval', $item->carton_codes) : null,
                    'loose_qty' => $item->loose_qty ? (string) $item->loose_qty : '',
                    'qty_ordered' => $item->qty_ordered === null ? '' : (string) $item->qty_ordered,
                    'qty_received' => (string) $item->qty_received,
                    'qty_damaged' => $item->qty_damaged ? (string) $item->qty_damaged : '',
                    'notes' => $item->notes ?? '',
                ])->values() : [],
            ],
            'options' => [
                'suppliers' => $data['suppliers']->map(fn ($s) => ['id' => $s->id, 'label' => "{$s->code} · {$s->name}"])->values(),
                // Setelan alur per gudang menentukan kolom form: koli vs satuan, bin wajib.
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}", 'receiving_unit' => $w->receiving_unit ?? 'pcs', 'carton_label' => $w->receivesCartons() ? ($w->carton_label ?? 'none') : 'none', 'bin_required' => (bool) $w->receiving_bin_required])->values(),
                'locations' => $data['locations'],
                'variants' => $data['variants'],
                'defaults' => $data['defaults'],
                'today' => now()->toDateString(),
            ],
            'can' => ['receive' => $request->user()->can('receipts.receive')],
            'urls' => [
                'back' => $receipt ? Frontend::url('inventory.receipts.show', $receipt) : Frontend::url('inventory.receipts.index'),
                'list' => Frontend::url('inventory.receipts.index'),
            ],
        ]);
    }

    public function store(GoodsReceiptRequest $request): JsonResponse
    {
        $receipt = GoodsReceipts::create($request, $request->payload());

        return $this->afterSave($request, $receipt, 'disimpan sebagai draft');
    }

    public function update(GoodsReceiptRequest $request, GoodsReceipt $receipt): JsonResponse
    {
        abort_unless($receipt->isDraft(), 403, 'Penerimaan yang sudah diterima tidak bisa diubah.');

        $data = $request->payload();
        Activity::track($receipt, fn () => GoodsReceipts::update($request, $receipt, $data));

        return $this->afterSave($request, $receipt, 'diperbarui');
    }

    public function show(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        $receipt->load(['supplier', 'warehouse', 'creator', 'receiver', 'submitter', 'approver', 'movement', 'items.variant.product.unit', 'items.location', 'cartons.variant.product', 'cartons.location', 'cartons.warehouse']);
        $user = $request->user();
        $totals = [
            'ordered' => $receipt->items->sum(fn ($item) => $item->qty_ordered ?? 0),
            'received' => $receipt->items->sum('qty_received'),
            'damaged' => $receipt->items->sum('qty_damaged'),
        ];

        return response()->json([
            'receipt' => [
                'id' => $receipt->id,
                'number' => $receipt->number,
                'status' => $this->status($receipt),
                'is_draft' => $receipt->isDraft(),
                'date' => $receipt->receipt_date->translatedFormat('d F Y'),
                'supplier' => ['name' => $receipt->supplier->name, 'code' => $receipt->supplier->code],
                'warehouse' => ['id' => $receipt->warehouse_id, 'code' => $receipt->warehouse->code, 'name' => $receipt->warehouse->name],
                'reference' => $receipt->supplier_reference,
                'attachment' => $receipt->attachment_path ? ['url' => Storage::url($receipt->attachment_path), 'label' => $receipt->attachmentIsImage() ? 'Foto surat jalan' : 'Dokumen surat jalan'] : null,
                'creator' => $receipt->creator?->name,
                'created_at' => $receipt->created_at->format('d/m/Y H:i'),
                'receiver' => $receipt->receiver?->name,
                'received_at' => $receipt->received_at?->format('d/m/Y H:i'),
                'movement' => $receipt->movement ? ['number' => $receipt->movement->number, 'url' => $user->can('inventory.view') ? Frontend::url('inventory.movements.show', $receipt->movement) : null] : null,
                'damaged_url' => $totals['damaged'] && $user->can('damaged.view') ? route('inventory.damaged.index', ['warehouse' => $receipt->warehouse_id]) : null,
                'notes' => $receipt->notes,
                'totals' => $totals,
                'has_ordered' => $receipt->items->contains(fn ($item) => $item->qty_ordered !== null),
                'has_cartons' => $receipt->items->contains(fn ($item) => $item->isCarton()),
                'cartons_total' => $receipt->items->sum(fn ($item) => $item->cartonCount()),
                // Mode label koli (salinan setelan gudang): koli berkode tercatat di tabel koli setelah Terima.
                'carton_label' => $receipt->carton_label ?? 'none',
                'carton_storage' => $receipt->carton_storage ?? 'pcs',
                // Alur tahap 3 (salinan setelan gudang): persetujuan dan putaway terpisah.
                'requires_approval' => $receipt->requiresApproval(),
                'stages_putaway' => $receipt->stagesPutaway(),
                'rack_scan' => $receipt->rackScanMode(),
                'approval' => $receipt->requiresApproval() ? [
                    'submitter' => $receipt->submitter?->name,
                    'submitted_at' => $receipt->submitted_at?->format('d/m/Y H:i'),
                    'approver' => $receipt->approver?->name,
                    'approved_at' => $receipt->approved_at?->format('d/m/Y H:i'),
                    'note' => $receipt->approval_note,
                    'rejected' => $receipt->isDraft() && $receipt->approved_at !== null,
                ] : null,
            ],
            // Putaway terpisah: sisa koli & pcs yang masih di Area Terima, plus rak tujuan yang bisa dipilih.
            'putaway' => $receipt->stagesPutaway() && $receipt->isPosted() ? Putaway::pending($receipt, $user) : null,
            'racks' => $receipt->awaitsPutaway() && $user->can('receipts.putaway')
                ? WarehouseLocation::where('warehouse_id', $receipt->warehouse_id)->where('is_active', true)->where('is_receiving', false)->orderBy('code')->get(['id', 'code'])->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values()
                : [],
            // Koli berlabel dokumen ini (setelah Terima): kode QR, isi, rak, status.
            'cartons' => $receipt->cartons->map(fn ($c) => Cartons::row($c, $user))->values(),
            'items' => $receipt->items->values()->map(fn ($item, $i) => [
                'no' => $i + 1,
                'sku' => $item->variant->sku,
                'product' => $item->variant->product->name,
                'name' => $item->variant->name,
                'unit' => $item->variant->product->unit?->code,
                'qty_ordered' => $item->qty_ordered,
                'qty_received' => $item->qty_received,
                'qty_damaged' => $item->qty_damaged,
                'cartons' => $item->cartonLabel(),
                'carton_codes' => $item->carton_codes,
                'variance' => $item->variance(),
                'location' => $item->location?->code,
                'notes' => $item->notes,
            ]),
            'can' => [
                'edit' => $receipt->isDraft() && $user->can('receipts.create'),
                'delete' => $receipt->isDraft() && $user->can('receipts.delete'),
                'receive' => $receipt->isDraft() && $user->can('receipts.receive'),
                'approve' => $receipt->isPendingApproval() && $user->can('receipts.approve'),
                'putaway' => $receipt->awaitsPutaway() && $user->can('receipts.putaway'),
            ],
            'urls' => [
                'list' => Frontend::url('inventory.receipts.index'),
                'edit' => Frontend::url('inventory.receipts.edit', $receipt),
                'labels' => $receipt->cartons->isNotEmpty() && $user->can('cartons.manage') ? route('labels.cartons', ['receipt' => $receipt->id]) : null,
                'cartons' => $receipt->cartons->isNotEmpty() && $user->can('cartons.view') ? Frontend::url('inventory.cartons.index', ['receipt' => $receipt->id]) : null,
            ],
            'history' => ActivityHistory::for($receipt, $user),
        ]);
    }

    public function receive(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        $posted = GoodsReceipts::submit($receipt, $request->user()->id);

        return $this->result($posted ? GoodsReceipts::receivedMessage($receipt) : GoodsReceipts::submittedMessage($receipt), redirect: Frontend::url('inventory.receipts.show', $receipt));
    }

    public function approve(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => 'catatan']);
        GoodsReceipts::approve($receipt, $request->user()->id, $data['note'] ?? null);

        return $this->result('Disetujui. '.GoodsReceipts::receivedMessage($receipt), redirect: Frontend::url('inventory.receipts.show', $receipt));
    }

    public function reject(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Tulis alasan penolakan supaya petugas tahu yang harus diperbaiki.'], ['note' => 'alasan']);
        GoodsReceipts::reject($receipt, $request->user()->id, $data['note']);

        return $this->result("{$receipt->number} ditolak dan kembali jadi Draft.", redirect: Frontend::url('inventory.receipts.show', $receipt));
    }

    /** Putaway dari web: koli utuh (carton_id) atau pcs per baris (item_id + qty) ke rak tujuan. */
    public function putaway(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        $data = $request->validate([
            'carton_id' => ['nullable', 'integer', Rule::exists('cartons', 'id')->where('goods_receipt_id', $receipt->id)],
            'item_id' => ['required_without:carton_id', 'nullable', 'integer', Rule::exists('goods_receipt_items', 'id')->where('goods_receipt_id', $receipt->id)],
            'qty' => ['required_with:item_id', 'nullable', 'integer', 'min:1'],
            'to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $receipt->warehouse_id)->where('is_active', true)],
        ], [], ['carton_id' => 'koli', 'item_id' => 'baris', 'qty' => 'jumlah', 'to_location_id' => 'rak tujuan']);

        $to = filled($data['to_location_id'] ?? null) ? WarehouseLocation::withoutGlobalScope('warehouse_access')->find($data['to_location_id']) : null;
        $receipt = filled($data['carton_id'] ?? null)
            ? Putaway::carton(Carton::withoutGlobalScope('warehouse_access')->findOrFail($data['carton_id']), $to, $request->user()->id)
            : Putaway::item(GoodsReceiptItem::findOrFail($data['item_id']), (int) $data['qty'], $to, $request->user()->id);

        return $this->result($receipt->status === 'completed' ? "Putaway {$receipt->number} selesai, semua barang sudah di rak." : 'Barang dipindah ke rak.');
    }

    public function destroy(GoodsReceipt $receipt): JsonResponse
    {
        if (! $receipt->isDraft()) {
            return $this->result("{$receipt->number} sudah diterima sehingga tidak bisa dihapus.", 'error');
        }

        GoodsReceipts::delete($receipt);

        return $this->result("Draft penerimaan {$receipt->number} berhasil dihapus.", redirect: Frontend::url('inventory.receipts.index'));
    }

    /** Tombol "Simpan & Terima" langsung memposting stok setelah draft tersimpan. */
    protected function afterSave(Request $request, GoodsReceipt $receipt, string $verb): JsonResponse
    {
        $show = Frontend::url('inventory.receipts.show', $receipt);

        if ($request->input('action') === 'receive') {
            abort_unless($request->user()->can('receipts.receive'), 403);

            try {
                $posted = GoodsReceipts::submit($receipt, $request->user()->id);
            } catch (ValidationException $e) {
                // Draft sudah tersimpan; lanjut ke form edit dengan pesan kenapa belum bisa diterima.
                return $this->result("Draft {$receipt->number} tersimpan, tapi belum bisa diterima: ".collect($e->errors())->flatten()->first(), 'warning', Frontend::url('inventory.receipts.edit', $receipt));
            }
            if (! $posted) {
                return $this->result(GoodsReceipts::submittedMessage($receipt), redirect: $show);
            }

            return $this->result(GoodsReceipts::receivedMessage($receipt), redirect: $show);
        }

        return $this->result("Penerimaan {$receipt->number} berhasil {$verb}.", redirect: $show);
    }

    /** @return array{key: string, label: string, color: string, hint: string} */
    protected function status(GoodsReceipt $receipt): array
    {
        $meta = GoodsReceipt::STATUSES[$receipt->status] ?? ['label' => $receipt->status, 'color' => 'slate', 'hint' => ''];

        return ['key' => $receipt->status, 'label' => $meta['label'], 'color' => $meta['color'], 'hint' => $meta['hint']];
    }
}
