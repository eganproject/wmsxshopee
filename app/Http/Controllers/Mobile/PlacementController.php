<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\MovingPlacement;
use App\Models\ProductVariant;
use App\Support\MovingPlacements;
use App\Support\StockAnalytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Penataan Fast/Slow Moving di aplikasi Android: checklist per SKU gudang aktif,
 * apakah barangnya sudah dipindah ke area fast atau slow moving sesuai kelasnya
 * di laporan Fast/Slow Moving. Centang hanya menandai, tidak memindahkan stok.
 */
class PlacementController extends Controller
{
    use MobileContext;

    private const PER_PAGE = 40;

    public function index(Request $request): View
    {
        $warehouse = $this->mobileWarehouse($request);

        return view('mobile.placement', [
            'warehouse' => $warehouse,
            'tagged' => $warehouse ? MovingPlacements::hasTaggedZones($warehouse->id) : false,
            'areas' => collect(MovingPlacements::AREAS)->map(fn ($a) => ['label' => $a['label'], 'short' => $a['short'], 'tone' => $a['tone']])->all(),
            'classes' => collect(StockAnalytics::MOVING_CLASSES)->map(fn ($c) => $c['label'])->all(),
            'defaults' => ['from' => now()->subDays(89)->toDateString(), 'to' => now()->toDateString()],
        ]);
    }

    /** Daftar checklist (JSON per halaman) + kemajuan untuk seluruh gudang. */
    public function data(Request $request): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        ['from' => $from, 'to' => $to] = $this->range($request);
        $all = MovingPlacements::rows($warehouseId, $from, $to);

        $area = (string) $request->input('area');
        $status = (string) $request->input('status', 'open');
        $search = mb_strtolower(trim((string) $request->input('search')));

        $rows = $all
            ->when(isset(MovingPlacements::AREAS[$area]), fn ($c) => $c->where('target', $area))
            ->when($status === 'open', fn ($c) => $c->whereIn('status', ['pending', 'changed']))
            ->when(isset(MovingPlacements::STATUSES[$status]), fn ($c) => $c->where('status', $status))
            ->when($search !== '', fn ($c) => $c->filter(fn ($row) => str_contains(mb_strtolower($row->sku), $search)
                || str_contains(mb_strtolower($row->product_name), $search)
                || str_contains(mb_strtolower((string) $row->variant_name), $search)
                || $row->bins->contains(fn ($bin) => str_contains(mb_strtolower($bin['location']), $search))))
            ->values();

        $page = max(1, (int) $request->integer('page', 1));
        $slice = $rows->forPage($page, self::PER_PAGE + 1)->values();

        return response()->json([
            'page' => $page,
            'has_more' => $slice->count() > self::PER_PAGE,
            'progress' => $page === 1 ? MovingPlacements::progress($all) : null,
            'filtered' => $rows->count(),
            'note' => 'Kelas dari penjualan '.$from->format('d/m/Y').' – '.$to->format('d/m/Y'),
            'rows' => $slice->take(self::PER_PAGE)->map(fn ($row) => $this->row($row))->values(),
        ]);
    }

    /** Centang / batalkan centang satu SKU. Kelas & area dihitung ulang saat dicentang. */
    public function store(Request $request, ProductVariant $variant): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $data = $request->validate([
            'done' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ], [], ['done' => 'status', 'note' => 'catatan']);

        ['from' => $from, 'to' => $to] = $this->range($request);
        $all = MovingPlacements::rows($warehouseId, $from, $to);
        $row = $all->firstWhere('id', $variant->id);

        if ($data['done']) {
            abort_unless($row, 422, 'SKU ini tidak ada di laporan Fast/Slow Moving gudang ini untuk periode tersebut.');
            $placement = MovingPlacement::withoutGlobalScope('warehouse_access')->updateOrCreate(
                ['warehouse_id' => $warehouseId, 'product_variant_id' => $variant->id],
                [
                    'moving_class' => $row->class,
                    'area' => $row->target,
                    'placed_by' => $request->user()->id,
                    'placed_at' => now(),
                    'note' => $data['note'] ?? null,
                ],
            );
            $row->placement = $placement->load('placer:id,name');
            $row->status = 'done';
        } else {
            MovingPlacement::withoutGlobalScope('warehouse_access')
                ->where('warehouse_id', $warehouseId)
                ->where('product_variant_id', $variant->id)
                ->delete();
            if ($row) {
                $row->placement = null;
                $row->status = 'pending';
            }
        }

        return response()->json([
            'row' => $row ? $this->row($row) : null,
            'progress' => MovingPlacements::progress($all),
        ]);
    }

    /** @return array{from: Carbon, to: Carbon} */
    private function range(Request $request): array
    {
        $from = ($request->date('from') ?? now()->subDays(89))->startOfDay();
        $to = ($request->date('to') ?? now())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    /** @return array<string, mixed> */
    private function row(object $row): array
    {
        $class = StockAnalytics::MOVING_CLASSES[$row->class];
        $target = MovingPlacements::AREAS[$row->target];
        $p = $row->placement;

        return [
            'id' => $row->id,
            'sku' => $row->sku,
            'name' => $row->product_name.($row->variant_name ? ' / '.$row->variant_name : ''),
            'class' => $row->class,
            'class_label' => $class['label'],
            'class_tone' => match ($class['color']) {
                'emerald' => 'ok', 'amber' => 'warn', 'sky' => 'info', default => 'plain',
            },
            'target' => $row->target,
            'target_label' => $target['label'],
            'target_tone' => $target['tone'],
            'sold' => $row->sold,
            'stock' => $row->stock,
            'unit' => $row->unit_code,
            'last_sold' => $row->last_sold ? Carbon::parse($row->last_sold)->format('d/m/Y') : null,
            'stock_area' => $row->stock_area,
            // Stok berada di area yang salah menurut tanda zona (hanya bila zona sudah ditandai).
            'misplaced' => $row->stock_area !== null && $row->stock_area !== $row->target,
            'bins' => $row->bins->all(),
            'fixed' => $row->fixed->all(),
            'status' => $row->status,
            'status_label' => MovingPlacements::STATUSES[$row->status],
            'done' => $row->status === 'done',
            'placement' => $p ? [
                'by' => $p->placer?->name,
                'at' => $p->placed_at?->format('d/m/Y H:i'),
                'area' => $p->area,
                'area_label' => MovingPlacements::AREAS[$p->area]['label'] ?? $p->area,
                'class_label' => StockAnalytics::MOVING_CLASSES[$p->moving_class]['label'] ?? $p->moving_class,
                'note' => $p->note,
            ] : null,
        ];
    }
}
