<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockCountLinesRequest;
use App\Http\Requests\Inventory\StockCountRequest;
use App\Models\StockCount;
use App\Models\Warehouse;
use App\Services\StockCountService;
use App\Support\DocumentNumber;
use App\Support\Frontend;
use App\Support\Inventory\Counts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Stock opname untuk frontend Next.js (/app/inventori/opname): daftar, lembar baru, lembar hitung draft, detail terposting. */
class StockCountController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $rows = Counts::query($request)->paginate(Counts::PER_PAGE)->withQueryString();
        $user = $request->user();

        return response()->json([
            'query' => $this->query($request),
            'filtered' => Counts::filtered($request),
            'options' => [
                'statuses' => collect(StockCount::STATUSES)->map(fn ($meta, $key) => ['value' => $key, 'label' => $meta['label']])->values(),
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name]),
            ],
            'rows' => $rows->getCollection()->map(fn (StockCount $c) => [
                'id' => $c->id,
                'number' => $c->number,
                'date' => $c->count_date->format('d/m/Y'),
                'warehouse' => $c->warehouse?->code,
                'scope' => $c->scopeLabel(),
                'counted' => (int) $c->counted_count,
                'lines' => (int) $c->items_count,
                'creator' => $c->creator?->name,
                'status' => $this->status($c),
                'is_draft' => $c->isDraft(),
                'url' => Frontend::url('inventory.counts.show', $c),
                'sheet_url' => route('inventory.counts.sheet', $c),
            ])->values(),
            'pagination' => $this->paginated($rows),
            'urls' => ['export' => route('inventory.counts.index', [...$request->query(), 'export' => 'xlsx'])],
            'can' => ['create' => $user->can('opname.create')],
        ]);
    }

    /** Pilihan form lembar baru. */
    public function form(): JsonResponse
    {
        $data = Counts::formData();

        return response()->json([
            'record' => [
                'warehouse_id' => $data['warehouses']->count() === 1 ? $data['warehouses']->first()->id : null,
                'count_date' => now()->toDateString(),
            ],
            'options' => [
                'warehouses' => $data['warehouses']->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"])->values(),
                'zones' => $data['zones'],
                'scopes' => collect(StockCount::SCOPES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'today' => now()->toDateString(),
                'example_number' => DocumentNumber::example(StockCount::PREFIX),
            ],
            'urls' => ['back' => Frontend::url('inventory.counts.index')],
        ]);
    }

    public function store(StockCountRequest $request, StockCountService $service): JsonResponse
    {
        $count = $service->create([...$request->payload(), 'created_by' => $request->user()->id]);

        return $this->result("Lembar opname {$count->number} dibuat dengan {$count->items()->count()} baris. Isi hasil hitung lalu posting.", redirect: Frontend::url('inventory.counts.show', $count));
    }

    /** Detail: draft membawa lembar hitung (baris + saldo terbaru), terposting membawa hasil akhir. */
    public function show(Request $request, StockCount $count, StockCountService $service): JsonResponse
    {
        $count->load(['warehouse', 'zone', 'creator', 'poster', 'movement', 'items.variant.product.unit', 'items.location', 'items.target']);
        $user = $request->user();
        $summary = Counts::summary($count);

        $base = [
            'count' => [
                'id' => $count->id,
                'number' => $count->number,
                'status' => $this->status($count),
                'is_draft' => $count->isDraft(),
                'date' => $count->count_date->translatedFormat('d F Y'),
                'warehouse' => ['id' => $count->warehouse_id, 'code' => $count->warehouse->code, 'name' => $count->warehouse->name],
                'scope' => $count->scopeLabel(),
                'notes' => $count->notes,
                'creator' => $count->creator?->name,
                'created_at' => $count->created_at->format('d/m/Y H:i'),
                'poster' => $count->poster?->name,
                'posted_at' => $count->posted_at?->format('d/m/Y H:i'),
                'movement' => $count->movement ? ['number' => $count->movement->number, 'url' => $user->can('inventory.view') ? Frontend::url('inventory.movements.show', $count->movement) : null] : null,
                'summary' => $summary,
            ],
            'can' => [
                'edit' => $count->isDraft() && $user->can('opname.create'),
                'post' => $count->isDraft() && $user->can('opname.post'),
                'delete' => $count->isDraft() && $user->can('opname.delete'),
            ],
            'urls' => [
                'list' => Frontend::url('inventory.counts.index'),
                'sheet' => route('inventory.counts.sheet', $count),
                'sheet_with_system' => route('inventory.counts.sheet', ['count' => $count, 'system' => 1]),
            ],
        ];

        if (! $count->isDraft()) {
            return response()->json([
                ...$base,
                'items' => $count->items->values()->map(fn ($item, $i) => [
                    'no' => $i + 1,
                    'location' => $item->location?->code,
                    'sku' => $item->variant->sku,
                    'product' => $item->variant->product->name,
                    'name' => $item->variant->name,
                    'unit' => $item->variant->product->unit?->code,
                    'system_qty' => (int) $item->system_qty,
                    'counted_qty' => $item->counted_qty === null ? null : (int) $item->counted_qty,
                    'variance' => $item->variance(),
                    'target' => $item->target?->code,
                    'notes' => $item->notes,
                ]),
            ]);
        }

        $sheet = Counts::sheet($count, $service);

        return response()->json([
            ...$base,
            'sheet' => [
                'lines' => $sheet['lines'],
                'scope_locations' => $sheet['scopeLocations'],
                'bins' => $sheet['bins'],
                'allow_unbinned' => $sheet['allowUnbinned'],
                'variants' => $sheet['variants'],
            ],
        ]);
    }

    /** Simpan hasil hitung; action=post sekalian posting selisih ke stok. */
    public function update(StockCountLinesRequest $request, StockCount $count, StockCountService $service): JsonResponse
    {
        $post = $request->wantsPost();
        abort_if($post && ! $request->user()->can('opname.post'), 403);

        try {
            $service->save($count, $request->lines());
            if ($post) {
                $service->post($count, $request->user()->id);
            }
        } catch (ValidationException $e) {
            return $this->result(collect($e->errors())->flatten()->first() ?? 'Gagal menyimpan.', 'error');
        }

        return $this->result($post ? "Opname {$count->number} diposting; selisih sudah masuk ke stok." : "Hasil hitung {$count->number} disimpan.");
    }

    public function destroy(StockCount $count): JsonResponse
    {
        if (! $count->isDraft()) {
            return $this->result("Opname {$count->number} sudah diposting dan tidak bisa dihapus.", 'error');
        }

        $count->delete();

        return $this->result("Lembar opname {$count->number} dihapus.", redirect: Frontend::url('inventory.counts.index'));
    }

    /** @return array{key: string, label: string, color: string, hint: string} */
    private function status(StockCount $count): array
    {
        $meta = StockCount::STATUSES[$count->status] ?? ['label' => $count->status, 'color' => 'slate', 'hint' => ''];

        return ['key' => $count->status, 'label' => $meta['label'], 'color' => $meta['color'], 'hint' => $meta['hint']];
    }
}
