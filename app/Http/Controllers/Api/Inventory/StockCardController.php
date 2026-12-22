<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockLedger;
use App\Models\StockMovement;
use App\Support\Frontend;
use App\Support\Inventory\StockCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Kartu Stok untuk frontend Next.js (/app/inventori/kartu-stok). */
class StockCardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $card = new StockCard($request);
        $variant = $card->variant;
        $rows = $card->rows;

        return response()->json([
            'query' => collect($request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all(),
            'from' => $card->from->toDateString(),
            'to' => $card->to->toDateString(),
            'from_label' => $card->from->translatedFormat('d M Y'),
            'to_label' => $card->to->translatedFormat('d M Y'),
            'missing_code' => $card->missingCode,
            'options' => [
                'warehouses' => $card->warehouses()->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->values(),
                'locations' => $card->locations()->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values(),
            ],
            'variant' => $variant ? [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'product' => $variant->product->name,
                'name' => $variant->name,
                'label' => $variant->displayName(),
                'unit' => $variant->product->unit?->code,
            ] : null,
            'summary' => $variant ? [
                'opening' => $card->opening,
                'in' => $card->totalIn,
                'out' => $card->totalOut,
                'closing' => $card->closing(),
                'carried' => $card->carried,
                'first_page' => $rows->onFirstPage(),
            ] : null,
            'rows' => $rows ? $rows->getCollection()->map(fn (StockLedger $row) => [
                'id' => $row->id,
                'date' => $row->movement_date->format('d/m/Y'),
                'number' => $row->movement->number,
                'movement_url' => Frontend::url('inventory.movements.show', $row->stock_movement_id),
                'type' => $row->type,
                'type_label' => StockMovement::TYPES[$row->type]['label'] ?? $row->type,
                'type_color' => StockMovement::TYPES[$row->type]['color'] ?? 'slate',
                'type_hint' => StockMovement::TYPES[$row->type]['hint'] ?? null,
                'location' => $row->warehouse->code.' · '.($row->location?->code ?? 'Tanpa bin'),
                'reference' => $row->movement->reference,
                'in' => (int) $row->qty_in,
                'out' => (int) $row->qty_out,
                'balance' => (int) $row->balance,
            ])->values() : [],
            'pagination' => $rows ? [
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'from' => $rows->firstItem(),
                'to' => $rows->lastItem(),
            ] : null,
            'urls' => ['variants' => route('inventory.lookup.variants')],
            'create_menu' => StockController::createMenu($request->user()),
        ]);
    }
}
