<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\LostItem;
use App\Models\Stock;
use App\Models\StockLedger;
use App\Models\WarehouseZone;
use App\Support\ReorderSuggestions;
use App\Support\ReportsMenu;
use App\Support\SalesRevenue;
use App\Support\StockAnalytics;
use App\Support\StockLevels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Laporan di aplikasi Android: laporan yang sama dengan menu Laporan di web,
 * dihitung dengan kelas Support yang sama, tapi selalu untuk gudang aktif
 * aplikasi dan disajikan sebagai daftar kartu (JSON per halaman) supaya
 * nyaman di layar HP. Hanya membaca data.
 */
class ReportController extends Controller
{
    use MobileContext;

    private const PER_PAGE = 30;

    /** Laporan yang tersedia di aplikasi: kunci URL => route web (untuk judul & deskripsi dari ReportsMenu). */
    public const REPORTS = [
        'stock-locations' => 'reports.stock-locations',
        'balance' => 'reports.balance',
        'movements' => 'reports.movements',
        'moving' => 'reports.moving',
        'min-stock' => 'reports.min-stock',
        'reorder' => 'reports.reorder',
        'runout' => 'reports.runout',
        'lost-items' => 'reports.lost-items',
    ];

    public function index(Request $request): View
    {
        $keys = array_flip(self::REPORTS);

        $groups = collect(ReportsMenu::groups())->map(fn ($group) => [
            'heading' => $group['heading'],
            'items' => collect($group['items'])
                ->filter(fn ($item) => isset($keys[$item['route']]))
                ->map(fn ($item) => [...$item, 'key' => $keys[$item['route']], 'icon' => self::icon($keys[$item['route']])])
                ->values()->all(),
        ])->filter(fn ($group) => $group['items'] !== [])->values()->all();

        return view('mobile.reports', [
            'warehouse' => $this->mobileWarehouse($request),
            'groups' => $groups,
        ]);
    }

    public function show(Request $request, string $report): View
    {
        abort_unless(isset(self::REPORTS[$report]), 404);
        $menu = collect(ReportsMenu::items())->firstWhere('route', self::REPORTS[$report]);
        $warehouse = $this->mobileWarehouse($request);

        return view('mobile.report', [
            'report' => $report,
            'title' => $menu['label'] ?? $report,
            'description' => $menu['description'] ?? '',
            'warehouse' => $warehouse,
            'filters' => $warehouse ? $this->filters($report, $warehouse->id) : [],
        ]);
    }

    /** Data satu laporan (JSON): ringkasan, baris halaman ini dan apakah masih ada halaman berikutnya. */
    public function data(Request $request, string $report): JsonResponse
    {
        abort_unless(isset(self::REPORTS[$report]), 404);
        $warehouseId = $this->mobileWarehouseId($request);
        $page = max(1, (int) $request->integer('page', 1));

        $method = str_replace('-', '', ucwords($report, '-'));
        /** @var array{summary: array<int, array{label: string, value: mixed}>, rows: Collection<int, array<string, mixed>>, note?: string} $result */
        $result = $this->{'report'.$method}($request, $warehouseId);

        $rows = $result['rows'];
        $slice = $rows instanceof Builder || $rows instanceof \Illuminate\Database\Query\Builder
            ? $rows->forPage($page, self::PER_PAGE + 1)->get()
            : $rows->forPage($page, self::PER_PAGE + 1)->values();
        $mapped = $slice->take(self::PER_PAGE)->map($result['map'])->values();

        return response()->json([
            'page' => $page,
            'has_more' => $slice->count() > self::PER_PAGE,
            'summary' => $page === 1 ? $result['summary'] : null,
            'note' => $result['note'] ?? null,
            'rows' => $mapped,
        ]);
    }

    /**
     * Filter yang ditampilkan di atas daftar untuk tiap laporan. Gudang tidak
     * ditawarkan karena aplikasi selalu memakai gudang aktif.
     *
     * @return list<array<string, mixed>>
     */
    private function filters(string $report, int $warehouseId): array
    {
        $search = ['type' => 'search', 'name' => 'search', 'placeholder' => 'Cari SKU / nama produk'];
        $range = fn (int $days) => ['type' => 'range', 'from' => 'from', 'to' => 'to',
            'default_from' => now()->subDays($days)->toDateString(), 'default_to' => now()->toDateString()];
        $chips = fn (string $name, array $options, string $default = '') => ['type' => 'chips', 'name' => $name, 'default' => $default,
            'options' => collect($options)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all()];

        return match ($report) {
            'stock-locations' => [
                ['type' => 'search', 'name' => 'search', 'placeholder' => 'Cari SKU / produk / kode rak'],
                $chips('zone', ['' => 'Semua zona', ...WarehouseZone::query()->where('warehouse_id', $warehouseId)->orderBy('code')->pluck('code', 'id')->all(), 'none' => 'Tanpa bin']),
            ],
            'balance' => [
                ['type' => 'date', 'name' => 'date', 'label' => 'Saldo per tanggal', 'default' => now()->toDateString()],
                $search,
            ],
            'movements' => [$range(now()->day - 1), $search],
            'moving' => [
                $range(89),
                $search,
                $chips('class', ['' => 'Semua', ...collect(StockAnalytics::MOVING_CLASSES)->map(fn ($m) => $m['label'])->all()]),
            ],
            'min-stock' => [$search, ['type' => 'toggle', 'name' => 'show', 'on' => 'all', 'label' => 'Tampilkan yang masih aman']],
            'reorder' => [$search, ['type' => 'toggle', 'name' => 'show', 'on' => 'all', 'label' => 'Tampilkan yang belum perlu dibeli']],
            'runout' => [
                $search,
                $chips('status', ['' => 'Akan habis', ...collect(StockAnalytics::RUNOUT_STATUSES)->map(fn ($m) => $m['label'])->all(), 'all' => 'Semua']),
            ],
            'lost-items' => [
                $range(now()->day - 1),
                ['type' => 'search', 'name' => 'search', 'placeholder' => 'Cari SKU / produk / dokumen'],
                $chips('source', ['' => 'Semua sumber', ...collect(LostItem::SOURCES)->map(fn ($m) => $m['label'])->all()]),
            ],
            default => [],
        };
    }

    private static function icon(string $report): string
    {
        return match ($report) {
            'stock-locations' => 'pin',
            'balance' => 'clock',
            'movements' => 'refresh',
            'moving' => 'zap',
            'min-stock' => 'bell',
            'reorder' => 'bag',
            'runout' => 'alert',
            'lost-items' => 'search',
            default => 'file',
        };
    }

    /** @return array{from: Carbon, to: Carbon} */
    private function range(Request $request, int $defaultDays): array
    {
        $from = ($request->date('from') ?? now()->subDays($defaultDays))->startOfDay();
        $to = ($request->date('to') ?? now())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    private static function num(int|float|null $n, int $decimals = 0): string
    {
        return $n === null ? '–' : number_format($n, $decimals, ',', '.');
    }

    private static function money(int|float|string|null $n): string
    {
        return 'Rp '.number_format(round((float) $n), 0, ',', '.');
    }

    /** @param  list<array{0: string, 1: mixed}>  $meta */
    private static function row(string $title, ?string $subtitle, int|float|string|null $value, string $valueLabel, array $meta = [], ?string $badge = null, string $tone = 'plain'): array
    {
        return [
            'title' => $title,
            'subtitle' => $subtitle,
            'value' => is_numeric($value) ? self::num($value) : ($value ?? '–'),
            'value_label' => $valueLabel,
            'badge' => $badge,
            'tone' => $tone,
            'meta' => array_values(array_filter($meta, fn ($pair) => $pair[1] !== null && $pair[1] !== '')),
        ];
    }

    private static function name(object $row): string
    {
        return $row->product_name.($row->variant_name ? ' / '.$row->variant_name : '');
    }

    private static function tone(string $color): string
    {
        return match ($color) {
            'emerald' => 'ok', 'amber' => 'warn', 'rose' => 'bad', 'sky' => 'info',
            default => 'plain',
        };
    }

    /* ---------- Laporan ---------- */

    private function reportStockLocations(Request $request, int $warehouseId): array
    {
        $zone = $request->input('zone');

        $query = Stock::query()
            ->join('product_variants', 'product_variants.id', '=', 'stocks.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->leftJoin('warehouse_locations', 'warehouse_locations.id', '=', 'stocks.warehouse_location_id')
            ->leftJoin('warehouse_racks', 'warehouse_racks.id', '=', 'warehouse_locations.warehouse_rack_id')
            ->leftJoin('warehouse_zones', 'warehouse_zones.id', '=', 'warehouse_racks.warehouse_zone_id')
            ->where('stocks.warehouse_id', $warehouseId)
            ->where('stocks.qty', '!=', 0)
            ->when($zone === 'none', fn ($q) => $q->whereNull('stocks.warehouse_location_id'))
            ->when(filled($zone) && $zone !== 'none', fn ($q) => $q->where('warehouse_zones.id', (int) $zone))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('product_variants.sku', 'like', $like)
                    ->orWhere('product_variants.barcode', 'like', $like)
                    ->orWhere('products.name', 'like', $like)
                    ->orWhere('warehouse_locations.code', 'like', $like));
            })
            ->orderByRaw('stocks.warehouse_location_id IS NULL')
            ->orderBy('warehouse_zones.code')
            ->orderBy('warehouse_locations.code')
            ->orderBy('product_variants.sku')
            ->select([
                'stocks.id', 'stocks.qty', 'warehouse_zones.code as zone_code', 'warehouse_racks.code as rack_code',
                'warehouse_locations.code as location_code', 'product_variants.sku', 'product_variants.name as variant_name',
                'products.name as product_name', 'units.code as unit_code',
            ]);

        $summary = (clone $query)->reorder()->toBase()->select(DB::raw(
            'COALESCE(SUM(stocks.qty), 0) as qty, COUNT(DISTINCT stocks.product_variant_id) as skus, '.
            'COUNT(DISTINCT stocks.warehouse_location_id) as bins, '.
            'COALESCE(SUM(CASE WHEN stocks.warehouse_location_id IS NULL THEN stocks.qty ELSE 0 END), 0) as unbinned'
        ))->first();

        return [
            'summary' => [
                ['label' => 'Total stok', 'value' => self::num((int) $summary->qty)],
                ['label' => 'SKU', 'value' => self::num((int) $summary->skus)],
                ['label' => 'Bin terisi', 'value' => self::num((int) $summary->bins)],
                ['label' => 'Tanpa bin', 'value' => self::num((int) $summary->unbinned)],
            ],
            'rows' => $query,
            'map' => fn ($row) => self::row($row->sku, self::name($row), (int) $row->qty, $row->unit_code ?: 'stok', [
                ['Zona', $row->zone_code], ['Rak', $row->rack_code],
            ], $row->location_code ?? 'Tanpa bin', $row->location_code ? 'info' : 'warn'),
        ];
    }

    private function reportBalance(Request $request, int $warehouseId): array
    {
        $date = ($request->date('date') ?? now())->startOfDay();
        if ($date->isFuture()) {
            $date = now()->startOfDay();
        }
        $query = StockAnalytics::balanceAsOf($date, $warehouseId, false, $request->input('search'));

        $totals = DB::query()->fromSub((clone $query)->reorder()->toBase(), 'rows')
            ->selectRaw('COALESCE(SUM(balance), 0) as qty, COUNT(*) as row_count')
            ->first();

        return [
            'summary' => [
                ['label' => 'Saldo '.$date->format('d/m/Y'), 'value' => self::num((int) $totals->qty)],
                ['label' => 'SKU', 'value' => self::num((int) $totals->row_count)],
            ],
            'rows' => $query->toBase(),
            'map' => fn ($row) => self::row($row->sku, self::name($row), (int) $row->balance, 'saldo '.$date->format('d/m'), [
                ['Mutasi terakhir', $row->last_movement ? Carbon::parse($row->last_movement)->format('d/m/Y') : null],
                ['Satuan', $row->unit_code],
            ]),
        ];
    }

    private function reportMovements(Request $request, int $warehouseId): array
    {
        ['from' => $from, 'to' => $to] = $this->range($request, now()->day - 1);
        $start = $from->toDateString();
        $end = $to->copy()->addDay()->toDateString();
        $inRange = "stock_ledgers.movement_date >= '{$start}'";
        $income = $request->user()->can('sales.income');

        $query = StockLedger::query()
            ->join('product_variants', 'product_variants.id', '=', 'stock_ledgers.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->leftJoinSub(SalesRevenue::perVariant($start, $end, $warehouseId), 'rev', 'rev.product_variant_id', '=', 'stock_ledgers.product_variant_id')
            ->where('stock_ledgers.movement_date', '<', $end)
            ->where('stock_ledgers.warehouse_id', $warehouseId)
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('product_variants.sku', 'like', $like)->orWhere('products.name', 'like', $like));
            })
            ->groupBy('stock_ledgers.product_variant_id', 'product_variants.sku', 'product_variants.name', 'products.name', 'units.code')
            ->havingRaw("SUM(CASE WHEN {$inRange} THEN 1 ELSE 0 END) > 0")
            ->orderBy('product_variants.sku')
            // qty_in/qty_out unsigned: dijumlahkan dulu baru dikurangkan (lihat ReportController web).
            ->selectRaw("stock_ledgers.product_variant_id, product_variants.sku, product_variants.name as variant_name,
                products.name as product_name, units.code as unit_code,
                SUM(CASE WHEN {$inRange} THEN 0 ELSE stock_ledgers.qty_in END) - SUM(CASE WHEN {$inRange} THEN 0 ELSE stock_ledgers.qty_out END) as opening,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type IN ('in', 'repair', 'assembly') THEN stock_ledgers.qty_in ELSE 0 END) as qty_in,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type IN ('out', 'damage', 'assembly') THEN stock_ledgers.qty_out ELSE 0 END) as qty_out,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type = 'adjustment' THEN stock_ledgers.qty_in ELSE 0 END)
                    - SUM(CASE WHEN {$inRange} AND stock_ledgers.type = 'adjustment' THEN stock_ledgers.qty_out ELSE 0 END) as adjusted,
                SUM(stock_ledgers.qty_in) - SUM(stock_ledgers.qty_out) as closing,
                COALESCE(MAX(rev.revenue), 0) as revenue, COALESCE(MAX(rev.received), 0) as received");

        $totals = DB::query()->fromSub((clone $query)->reorder()->toBase(), 'rows')
            ->selectRaw('COALESCE(SUM(opening), 0) as opening, COALESCE(SUM(qty_in), 0) as qty_in, COALESCE(SUM(qty_out), 0) as qty_out,
                COALESCE(SUM(adjusted), 0) as adjusted, COALESCE(SUM(closing), 0) as closing,
                COALESCE(SUM(revenue), 0) as revenue, COALESCE(SUM(received), 0) as received')
            ->first();

        return [
            'summary' => [
                ['label' => 'Saldo awal', 'value' => self::num((int) $totals->opening)],
                ['label' => 'Masuk', 'value' => self::num((int) $totals->qty_in)],
                ['label' => 'Keluar', 'value' => self::num((int) $totals->qty_out)],
                ['label' => 'Penyesuaian', 'value' => self::num((int) $totals->adjusted)],
                ['label' => 'Saldo akhir', 'value' => self::num((int) $totals->closing)],
                ['label' => 'Omset', 'value' => self::money($totals->revenue)],
                ...($income ? [['label' => 'Dana diterima (Shopee)', 'value' => self::money($totals->received)]] : []),
            ],
            'note' => $from->format('d/m/Y').' – '.$to->format('d/m/Y'),
            'rows' => $query->toBase(),
            'map' => fn ($row) => self::row($row->sku, self::name($row), (int) $row->closing, 'saldo akhir', [
                ['Saldo awal', self::num((int) $row->opening)], ['Masuk', '+'.self::num((int) $row->qty_in)],
                ['Keluar', '-'.self::num((int) $row->qty_out)], ['Penyesuaian', self::num((int) $row->adjusted)],
                ['Omset', self::money($row->revenue)],
                ['Dana diterima', $income && (float) $row->received > 0 ? self::money($row->received) : null],
            ]),
        ];
    }

    private function reportMoving(Request $request, int $warehouseId): array
    {
        ['from' => $from, 'to' => $to] = $this->range($request, 89);
        $all = StockAnalytics::movingClasses($from, $to, $warehouseId, 80, 95, $request->input('search'));
        $class = (string) $request->input('class');
        $rows = array_key_exists($class, StockAnalytics::MOVING_CLASSES) ? $all->where('class', $class)->values() : $all;

        return [
            'summary' => collect(StockAnalytics::MOVING_CLASSES)
                ->map(fn ($meta, $key) => ['label' => $meta['label'], 'value' => self::num($all->where('class', $key)->count()).' SKU'])
                ->values()->all(),
            'note' => $from->format('d/m/Y').' – '.$to->format('d/m/Y').' · terjual '.self::num($all->sum('sold')),
            'rows' => $rows,
            'map' => fn ($row) => self::row($row->sku, self::name($row), $row->sold, 'terjual', [
                ['Kali keluar', self::num($row->out_count)], ['Rata-rata/hari', self::num($row->daily, 2)],
                ['Porsi', self::num($row->share, 1).'%'], ['Stok sekarang', self::num($row->stock)],
                ['Cukup untuk', $row->cover_days !== null ? self::num($row->cover_days).' hari' : null],
                ['Terakhir terjual', $row->last_sold ? Carbon::parse($row->last_sold)->format('d/m/Y') : null],
            ], StockAnalytics::MOVING_CLASSES[$row->class]['label'], self::tone(StockAnalytics::MOVING_CLASSES[$row->class]['color'])),
        ];
    }

    private function reportMinStock(Request $request, int $warehouseId): array
    {
        $all = $request->input('show') === 'all';

        $query = StockLevels::minStockQuery($warehouseId)
            ->when(! $all, fn ($q) => StockLevels::belowMinimum($q))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('product_variants.sku', 'like', $like)->orWhere('products.name', 'like', $like));
            });

        return [
            'summary' => [
                ['label' => 'Di bawah minimum', 'value' => self::num(StockLevels::belowMinimum((clone $query)->reorder())->count())],
                ['label' => 'SKU punya minimum', 'value' => self::num(StockLevels::minStockQuery($warehouseId)->reorder()->count())],
            ],
            'rows' => $query->toBase(),
            'map' => function ($row) {
                $short = max((int) $row->min_stock - (int) $row->available, 0);

                return self::row($row->sku, self::name($row), (int) $row->available, 'tersedia', [
                    ['Stok minimum', self::num((int) $row->min_stock).($row->min_from_master ? ' (master)' : '')],
                    ['Fisik', self::num((int) $row->on_hand)], ['Dicadangkan', self::num((int) $row->reserved)],
                    ['Kekurangan', $short > 0 ? self::num($short) : null],
                ], $short > 0 ? 'Kurang '.self::num($short) : 'Aman', $short > 0 ? 'bad' : 'ok');
            },
        ];
    }

    private function reportReorder(Request $request, int $warehouseId): array
    {
        $suggestions = ReorderSuggestions::fromConfig();
        $all = $suggestions->rows($warehouseId, $request->input('search'));
        $rows = $request->input('show') === 'all' ? $all : $all->where('suggested', '>', 0)->values();

        return [
            'summary' => [
                ['label' => 'Perlu dibeli', 'value' => self::num($all->where('suggested', '>', 0)->count()).' SKU'],
                ['label' => 'Total saran', 'value' => self::num($all->sum('suggested'))],
                ['label' => 'Di bawah minimum', 'value' => self::num($all->where('below_min', true)->count())],
            ],
            'note' => "Penjualan {$suggestions->lookbackDays} hari terakhir, stok untuk {$suggestions->coverDays} hari",
            'rows' => $rows,
            'map' => fn ($row) => self::row($row->sku, self::name($row), $row->suggested, 'saran beli', [
                ['Tersedia', self::num($row->available)], ['Stok minimum', self::num($row->min_stock)],
                ['Dalam draft penerimaan', $row->incoming > 0 ? self::num($row->incoming) : null],
                ["Terjual {$suggestions->lookbackDays} hari", self::num($row->sold)], ['Rata-rata/hari', self::num($row->daily, 2)],
                ['Perkiraan habis', $row->days_left !== null ? self::num($row->days_left).' hari' : null], ['Stok target', self::num($row->target)],
            ], $row->below_min ? 'Di bawah minimum' : null, $row->below_min ? 'bad' : 'plain'),
        ];
    }

    private function reportRunout(Request $request, int $warehouseId): array
    {
        $lookback = 30;
        $all = StockAnalytics::runout($warehouseId, $lookback, 7, 14, $request->input('search'));
        $status = (string) $request->input('status');
        $rows = array_key_exists($status, StockAnalytics::RUNOUT_STATUSES)
            ? $all->where('status', $status)->values()
            : ($status === 'all' ? $all : $all->where('status', '!=', 'idle')->values());
        $counts = $all->countBy('status');

        return [
            'summary' => collect(StockAnalytics::RUNOUT_STATUSES)
                ->map(fn ($meta, $key) => ['label' => $meta['label'], 'value' => self::num($counts[$key] ?? 0)])
                ->values()->all(),
            'note' => "Rata-rata penjualan {$lookback} hari terakhir · kritis ≤ 7 hari, waspada ≤ 14 hari",
            'rows' => $rows,
            'map' => fn ($row) => self::row($row->sku, self::name($row),
                $row->days_left !== null ? self::num($row->days_left) : '–', $row->days_left !== null ? 'hari lagi' : 'tidak terjual', [
                    ['Tersedia', self::num($row->available)], ['Dicadangkan', $row->reserved > 0 ? self::num($row->reserved) : null],
                    ["Terjual {$lookback} hari", self::num($row->sold)], ['Rata-rata/hari', self::num($row->daily, 2)],
                    ['Perkiraan habis', $row->runout_date?->format('d/m/Y')],
                    ['Dalam draft penerimaan', $row->incoming > 0 ? self::num($row->incoming) : null],
                    ['Terakhir terjual', $row->last_sold_at ? Carbon::parse($row->last_sold_at)->format('d/m/Y') : null],
                ], StockAnalytics::RUNOUT_STATUSES[$row->status]['label'], self::tone(StockAnalytics::RUNOUT_STATUSES[$row->status]['color'])),
        ];
    }

    private function reportLostItems(Request $request, int $warehouseId): array
    {
        ['from' => $from, 'to' => $to] = $this->range($request, now()->day - 1);

        $query = LostItem::query()
            ->with(['fromWarehouse:id,code', 'variant.product.unit', 'creator:id,name'])
            ->where('warehouse_id', $warehouseId)
            ->where('lost_date', '>=', $from->toDateString())
            ->where('lost_date', '<', $to->copy()->addDay()->toDateString())
            ->when(isset(LostItem::SOURCES[$request->input('source')]), fn ($q) => $q->where('source', $request->input('source')))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('reference', 'like', $like)
                    ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', $like)->orWhere('barcode', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like))));
            })
            ->latest('lost_date')
            ->latest('id');

        $totals = (clone $query)->reorder()->toBase()
            ->selectRaw('COALESCE(SUM(qty), 0) as qty, COUNT(*) as events, COUNT(DISTINCT product_variant_id) as skus')
            ->first();

        return [
            'summary' => [
                ['label' => 'Qty hilang', 'value' => self::num((int) $totals->qty)],
                ['label' => 'Kejadian', 'value' => self::num((int) $totals->events)],
                ['label' => 'SKU', 'value' => self::num((int) $totals->skus)],
            ],
            'note' => $from->format('d/m/Y').' – '.$to->format('d/m/Y'),
            'rows' => $query,
            'map' => fn (LostItem $row) => self::row($row->variant?->sku ?? '-', $row->variant ? $row->variant->fullName() : null, (int) $row->qty, 'hilang', [
                ['Tanggal', $row->lost_date->format('d/m/Y')], ['Dokumen', $row->reference],
                ['Dari gudang', $row->fromWarehouse?->code], ['Dicatat oleh', $row->creator?->name], ['Keterangan', $row->notes],
            ], $row->sourceLabel(), 'warn'),
        ];
    }
}
