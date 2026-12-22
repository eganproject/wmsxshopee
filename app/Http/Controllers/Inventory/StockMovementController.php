<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockMovementRequest;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\Frontend;
use App\Support\Inventory\ManualMovements;
use App\Support\Inventory\MovementList;
use App\Support\XlsxExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StockMovementController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = MovementList::query($request);

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download('mutasi-stok-'.now()->format('Ymd-His').'.xlsx',
                ['No. Dokumen', 'Tanggal', 'Jenis', 'Gudang', 'Referensi', 'Jumlah Item', 'Dibuat Oleh', 'Catatan'],
                $query->lazy(500)->map(fn ($m) => [
                    $m->number, $m->movement_date->format('d/m/Y'), $m->typeLabel(), $m->warehouse?->code, $m->reference, $m->items_count, $m->creator?->name, $m->notes,
                ]));
        }

        $movements = $query->paginate(MovementList::PER_PAGE)->withQueryString();

        return view('inventory.movements.index', [
            'movements' => $movements,
            'warehouses' => Warehouse::orderBy('code')->get(),
            'types' => StockMovement::TYPES,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        // Penyesuaian kini lewat dokumen Penyesuaian Stok yang perlu approval.
        if ($request->query('type') === 'adjustment') {
            return redirect()->to(Frontend::url('inventory.adjustments.create'));
        }

        $type = $this->authorizedType($request, $request->query('type', 'transfer'));

        return view('inventory.movements.create', ManualMovements::formData($type));
    }

    public function store(StockMovementRequest $request, StockService $stock): RedirectResponse
    {
        $this->authorizedType($request, $request->type());
        $data = $request->payload();

        $movement = $stock->record([...$data['header'], 'created_by' => $request->user()->id], $data['items']);

        return redirect()->to(Frontend::url('inventory.movements.show', $movement))
            ->with('success', "{$movement->typeLabel()} {$movement->number} berhasil disimpan.");
    }

    public function show(StockMovement $movement): View
    {
        $movement->load(['warehouse', 'creator', 'items.variant.product.unit', 'items.fromLocation', 'items.toLocation']);

        return view('inventory.movements.show', ['movement' => $movement]);
    }

    /**
     * Hanya transfer lokasi yang dicatat manual (inventory.create). Penyesuaian
     * lewat dokumen Penyesuaian Stok (StockAdjustmentController) dengan approval.
     */
    private function authorizedType(Request $request, string $type): string
    {
        abort_unless(in_array($type, StockMovement::MANUAL_TYPES, true), 404);
        abort_unless($request->user()->can('inventory.create'), 403);

        return $type;
    }
}
