<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\ActivityHistory;
use App\Support\Frontend;
use App\Support\Inventory\MovementList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Mutasi Stok untuk frontend Next.js (/app/inventori/mutasi): daftar dokumen dan detailnya. */
class StockMovementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = MovementList::query($request)->paginate(MovementList::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => collect($request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all(),
            'filtered' => MovementList::filtered($request),
            'options' => [
                'warehouses' => Warehouse::orderBy('code')->get()->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->values(),
                'types' => collect(StockMovement::TYPES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
            ],
            'rows' => $rows->getCollection()->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'number' => $m->number,
                'date' => $m->movement_date->format('d/m/Y'),
                'type' => $this->type($m->type),
                'warehouse' => $m->warehouse?->code,
                'reference' => $m->reference,
                'items_count' => (int) $m->items_count,
                'creator' => $m->creator?->name,
                'url' => Frontend::url('inventory.movements.show', $m),
            ])->values(),
            'pagination' => [
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'from' => $rows->firstItem(),
                'to' => $rows->lastItem(),
            ],
            'urls' => ['export' => route('inventory.movements.index', [...$request->except('page'), 'export' => 'xlsx'])],
            'create_menu' => StockController::createMenu($request->user()),
        ]);
    }

    public function show(Request $request, StockMovement $movement): JsonResponse
    {
        $movement->load(['warehouse', 'creator', 'items.variant.product.unit', 'items.fromLocation', 'items.toLocation']);
        $signed = in_array($movement->type, StockMovement::SIGNED_TYPES, true);

        return response()->json([
            'movement' => [
                'id' => $movement->id,
                'number' => $movement->number,
                'type' => $this->type($movement->type),
                'date' => $movement->movement_date->translatedFormat('d F Y'),
                'warehouse' => $movement->warehouse->code.' · '.$movement->warehouse->name,
                'reference' => $movement->reference,
                'creator' => $movement->creator?->name,
                'created_at' => $movement->created_at->format('d/m/Y H:i'),
                'notes' => $movement->notes,
                'signed' => $signed,
                'show_from' => in_array($movement->type, ['out', 'transfer', 'damage', 'assembly', 'transfer_out'], true),
                'show_to' => ! in_array($movement->type, ['out', 'damage', 'transfer_out'], true),
                'to_label' => $movement->type === 'adjustment' ? 'Lokasi' : 'Lokasi Tujuan',
                'list_url' => Frontend::url('inventory.movements.index'),
            ],
            'items' => $movement->items->values()->map(fn ($item, $i) => [
                'no' => $i + 1,
                'sku' => $item->variant->sku,
                'product' => $item->variant->product->name,
                'name' => $item->variant->name,
                'unit' => $item->variant->product->unit?->code,
                'from' => $movement->type === 'assembly' && $item->qty > 0 ? '—' : ($item->fromLocation?->code ?? 'Tanpa bin'),
                'to' => $movement->type === 'assembly' && $item->qty < 0 ? '—' : ($item->toLocation?->code ?? 'Tanpa bin'),
                'qty' => (int) $item->qty,
                'notes' => $item->notes,
            ]),
            'history' => ActivityHistory::for($movement, $request->user()),
        ]);
    }

    /** @return array{key: string, label: string, color: string, hint: ?string} */
    private function type(string $type): array
    {
        $meta = StockMovement::TYPES[$type] ?? ['label' => $type, 'color' => 'slate'];

        return ['key' => $type, 'label' => $meta['label'], 'color' => $meta['color'] ?? 'slate', 'hint' => $meta['hint'] ?? null];
    }
}
