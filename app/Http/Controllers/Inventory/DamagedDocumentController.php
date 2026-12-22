<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\DamagedDocumentRequest;
use App\Models\DamagedDocument;
use App\Models\Warehouse;
use App\Services\DamagedStockService;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\Inventory\DamagedStocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dokumen alokasi barang rusak: draft bisa diubah/dihapus oleh pemegang hak
 * jenisnya (lihat DamagedDocument::TYPES); stok berubah saat disetujui
 * (damaged.approve) dan dokumen terkunci. Validasi di DamagedDocumentRequest,
 * logika daftar / form di App\Support\Inventory\DamagedStocks (dipakai juga API Next.js).
 */
class DamagedDocumentController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = DamagedStocks::documentQuery($request);

        if ($request->input('export') === 'xlsx') {
            return DamagedStocks::exportDocuments($query);
        }

        return view('inventory.damaged.documents.index', [
            'documents' => $query->paginate(DamagedStocks::DOCS_PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'types' => DamagedDocument::TYPES,
        ]);
    }

    public function create(Request $request): View
    {
        $allowed = DamagedStocks::allowedTypes($request->user());
        abort_if($allowed === [], 403);

        $type = $request->query('type', array_key_first($allowed));
        $this->authorizeType($request, $type);

        return view('inventory.damaged.documents.create', [
            ...DamagedStocks::formData($type),
            'document' => null,
            'prefill' => [
                'warehouse' => $request->query('warehouse'),
                'variant' => $request->query('variant'),
            ],
        ]);
    }

    public function store(DamagedDocumentRequest $request, DamagedStockService $damaged): RedirectResponse
    {
        $type = $request->type();
        $this->authorizeType($request, $type);
        $data = $request->payload();

        $document = $damaged->draft([...$data['header'], 'type' => $type, 'created_by' => $request->user()->id], $data['items']);

        return $this->afterSave($request, $document, $damaged, 'disimpan sebagai draft');
    }

    public function edit(Request $request, DamagedDocument $document): View|RedirectResponse
    {
        $this->authorizeType($request, $document->type);

        if (! $document->isDraft()) {
            return redirect()->to(Frontend::url('inventory.damaged.documents.show', $document))->with('error', "{$document->number} sudah disetujui dan tidak bisa diubah.");
        }

        $document->load('items');

        return view('inventory.damaged.documents.create', [
            ...DamagedStocks::formData($document->type, $document),
            'document' => $document,
            'prefill' => ['warehouse' => $document->warehouse_id, 'variant' => null],
        ]);
    }

    public function update(DamagedDocumentRequest $request, DamagedDocument $document, DamagedStockService $damaged): RedirectResponse
    {
        $this->authorizeType($request, $document->type);
        abort_unless($document->isDraft(), 403, 'Dokumen yang sudah disetujui tidak bisa diubah.');

        $data = $request->payload();

        Activity::track($document, fn () => $damaged->updateDraft($document, $data['header'], $data['items']));

        return $this->afterSave($request, $document, $damaged, 'diperbarui');
    }

    public function approve(Request $request, DamagedDocument $document, DamagedStockService $damaged): RedirectResponse
    {
        $damaged->approve($document, $request->user()->id);

        return redirect()->to(Frontend::url('inventory.damaged.documents.show', $document))->with('success', DamagedStocks::approvedMessage($document->refresh()));
    }

    public function destroy(Request $request, DamagedDocument $document, DamagedStockService $damaged): RedirectResponse
    {
        $this->authorizeType($request, $document->type);

        if (! $document->isDraft()) {
            return back()->with('error', "{$document->number} sudah disetujui sehingga tidak bisa dihapus.");
        }

        $damaged->deleteDraft($document);

        return redirect()->to(Frontend::url('inventory.damaged.documents.index'))->with('success', "Draft {$document->number} berhasil dihapus.");
    }

    public function show(DamagedDocument $document): View
    {
        $document->load(['warehouse', 'supplier', 'creator', 'approver', 'movement', 'items.variant.product.unit', 'items.fromLocation', 'items.toLocation']);

        return view('inventory.damaged.documents.show', ['document' => $document]);
    }

    /** Tombol "Simpan & Setujui" langsung menyetujui setelah draft tersimpan. */
    private function afterSave(Request $request, DamagedDocument $document, DamagedStockService $damaged, string $verb): RedirectResponse
    {
        if ($request->input('action') === 'approve') {
            abort_unless($request->user()->can('damaged.approve'), 403);

            try {
                $damaged->approve($document, $request->user()->id);
            } catch (ValidationException $e) {
                // Draft sudah tersimpan; kembalikan ke form edit dengan pesan kenapa belum bisa disetujui.
                return redirect()->to(Frontend::url('inventory.damaged.documents.edit', $document))->withErrors($e->errors());
            }

            return redirect()->to(Frontend::url('inventory.damaged.documents.show', $document))->with('success', DamagedStocks::approvedMessage($document->refresh()));
        }

        return redirect()->to(Frontend::url('inventory.damaged.documents.show', $document))
            ->with('success', "{$document->typeLabel()} {$document->number} berhasil {$verb}.");
    }

    private function authorizeType(Request $request, string $type): void
    {
        abort_unless(isset(DamagedDocument::TYPES[$type]), 404);
        abort_unless($request->user()->can(DamagedDocument::TYPES[$type]['permission']), 403);
    }
}
