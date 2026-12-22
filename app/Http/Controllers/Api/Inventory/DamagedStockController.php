<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\DamagedStock;
use App\Models\DamagedStockLedger;
use App\Models\Warehouse;
use App\Support\Frontend;
use App\Support\Inventory\DamagedStocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Stok Rusak untuk frontend Next.js (/app/inventori/stok-rusak): saldo per gudang dan kartu stok rusak. */
class DamagedStockController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = DamagedStocks::balanceQuery($request)->paginate(DamagedStocks::PER_PAGE)->withQueryString();
        $user = $request->user();
        $actions = collect(DamagedStocks::allowedTypes($user));
        $warehouse = $request->filled('warehouse') ? ['warehouse' => $request->integer('warehouse')] : [];

        return response()->json([
            'query' => $this->query($request),
            'filtered' => DamagedStocks::balanceFiltered($request),
            'summary' => DamagedStocks::summary($request),
            'drafts' => DamagedStocks::draftCount($request),
            'options' => ['warehouses' => $this->warehouses()],
            'create_menu' => $this->createMenu($user, $warehouse),
            'rows' => $rows->getCollection()->map(fn (DamagedStock $s) => [
                'id' => $s->id,
                'variant_id' => $s->product_variant_id,
                'sku' => $s->variant->sku,
                'product' => $s->variant->product->name,
                'name' => $s->variant->name,
                'unit' => $s->variant->product->unit?->code,
                'warehouse' => $s->warehouse->code,
                'warehouse_id' => $s->warehouse_id,
                'qty' => (int) $s->qty,
                'ledger_url' => Frontend::url('inventory.damaged.ledger', ['variant' => $s->product_variant_id, 'warehouse' => $s->warehouse_id]),
                // Aksi alokasi per baris (selain Pindah ke Rusak) hanya bila masih ada saldo.
                'actions' => $s->qty > 0 ? $actions->except('intake')->map(fn ($meta, $type) => [
                    'type' => $type,
                    'label' => $meta['label'],
                    'url' => Frontend::url('inventory.damaged.documents.create', ['type' => $type, 'warehouse' => $s->warehouse_id, 'variant' => $s->product_variant_id]),
                ])->values() : [],
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => [
                'export' => route('inventory.damaged.index', [...$request->query(), 'export' => 'xlsx']),
                'drafts' => Frontend::url('inventory.damaged.documents.index', ['status' => 'draft', ...$warehouse]),
                'intake' => $user->can('damaged.move') ? Frontend::url('inventory.damaged.documents.create', ['type' => 'intake', ...$warehouse]) : null,
            ],
        ]);
    }

    public function ledger(Request $request): JsonResponse
    {
        $rows = DamagedStocks::ledgerQuery($request)->paginate(DamagedStocks::PER_PAGE)->withQueryString();
        $user = $request->user();
        $types = DamagedStockLedger::types();
        $warehouse = $request->filled('warehouse') ? ['warehouse' => $request->integer('warehouse')] : [];

        return response()->json([
            'query' => $this->query($request),
            'filtered' => DamagedStocks::ledgerFiltered($request),
            'options' => [
                'types' => collect($types)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'warehouses' => $this->warehouses(),
            ],
            'create_menu' => $this->createMenu($user, $warehouse),
            'rows' => $rows->getCollection()->map(fn (DamagedStockLedger $l) => [
                'id' => $l->id,
                'date' => $l->movement_date->format('d/m/Y'),
                'type' => ['key' => $l->type, 'label' => $types[$l->type]['label'] ?? $l->type, 'hint' => $types[$l->type]['hint'] ?? null],
                'reference' => $l->reference,
                'source_url' => DamagedStocks::ledgerSourceUrl($l, $user),
                'sku' => $l->variant->sku,
                'product' => $l->variant->product->name,
                'name' => $l->variant->name,
                'warehouse' => $l->warehouse->code,
                'in' => (int) $l->qty_in,
                'out' => (int) $l->qty_out,
                'notes' => $l->notes,
                'creator' => $l->creator?->name,
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => ['export' => route('inventory.damaged.ledger', [...$request->query(), 'export' => 'xlsx'])],
        ]);
    }

    /** @return array<int, array{type: string, label: string, url: string}> */
    public static function createMenu($user, array $params): array
    {
        return collect(DamagedStocks::allowedTypes($user))->map(fn ($meta, $type) => [
            'type' => $type,
            'label' => $meta['label'],
            'url' => Frontend::url('inventory.damaged.documents.create', ['type' => $type, ...$params]),
        ])->values()->all();
    }

    private function warehouses(): Collection
    {
        return Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]);
    }
}
