<?php

namespace App\Http\Controllers;

use App\Models\LostItem;
use App\Models\Stock;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Models\WarehouseZone;
use App\Support\ReorderSuggestions;
use App\Support\SalesRevenue;
use App\Support\StockAnalytics;
use App\Support\StockLevels;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Laporan stok; setiap laporan bisa diekspor ke Excel lewat ?export=xlsx. */
class ReportController extends Controller
{
    /** Stok per lokasi, termasuk stok "Tanpa bin" di level gudang. */
    public function stockLocations(Request $request): View|BinaryFileResponse
    {
        $zone = $request->input('zone');

        $query = Stock::query()
            ->join('warehouses', 'warehouses.id', '=', 'stocks.warehouse_id')
            ->join('product_variants', 'product_variants.id', '=', 'stocks.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->leftJoin('warehouse_locations', 'warehouse_locations.id', '=', 'stocks.warehouse_location_id')
            ->leftJoin('warehouse_racks', 'warehouse_racks.id', '=', 'warehouse_locations.warehouse_rack_id')
            ->leftJoin('warehouse_zones', 'warehouse_zones.id', '=', 'warehouse_racks.warehouse_zone_id')
            ->when(! $request->boolean('zero'), fn ($q) => $q->where('stocks.qty', '!=', 0))
            ->when($request->filled('warehouse'), fn ($q) => $q->where('stocks.warehouse_id', $request->integer('warehouse')))
            ->when($zone === 'none', fn ($q) => $q->whereNull('stocks.warehouse_location_id'))
            ->when(filled($zone) && $zone !== 'none', fn ($q) => $q->where('warehouse_zones.id', (int) $zone))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('product_variants.sku', 'like', $like)
                    ->orWhere('product_variants.barcode', 'like', $like)
                    ->orWhere('products.name', 'like', $like)
                    ->orWhere('warehouse_locations.code', 'like', $like));
            })
            ->orderBy('warehouses.code')
            ->orderByRaw('stocks.warehouse_location_id IS NULL')
            ->orderBy('warehouse_zones.code')
            ->orderBy('warehouse_locations.code')
            ->orderBy('product_variants.sku')
            ->select([
                'stocks.product_variant_id', 'stocks.warehouse_id', 'stocks.warehouse_location_id', 'stocks.qty',
                'warehouses.code as warehouse_code', 'warehouse_zones.code as zone_code', 'warehouse_racks.code as rack_code',
                'warehouse_locations.code as location_code', 'product_variants.sku', 'product_variants.name as variant_name',
                'products.name as product_name', 'units.code as unit_code',
            ]);

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download('stok-per-lokasi-'.now()->format('Ymd-His').'.xlsx',
                ['Gudang', 'Zona', 'Rak', 'Lokasi', 'SKU', 'Produk', 'Varian', 'Satuan', 'Stok'],
                $query->cursor()->map(fn ($row) => [
                    $row->warehouse_code, $row->zone_code ?? '', $row->rack_code ?? '', $row->location_code ?? 'Tanpa bin',
                    $row->sku, $row->product_name, $row->variant_name ?? '', $row->unit_code ?? '', (int) $row->qty,
                ]));
        }

        $summary = (clone $query)->reorder()->toBase()->select(DB::raw(
            'COALESCE(SUM(stocks.qty), 0) as qty, COUNT(DISTINCT stocks.product_variant_id) as skus, '.
            'COUNT(DISTINCT stocks.warehouse_location_id) as bins, '.
            'COALESCE(SUM(CASE WHEN stocks.warehouse_location_id IS NULL THEN stocks.qty ELSE 0 END), 0) as unbinned'
        ))->first();

        return view('reports.stock-locations', [
            'rows' => $query->paginate(50)->withQueryString(),
            'summary' => $summary,
            'warehouses' => Warehouse::orderBy('code')->get(),
            'zones' => WarehouseZone::with('warehouse:id,code')
                ->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse')))
                ->orderBy('warehouse_id')->orderBy('code')->get(),
        ]);
    }

    /**
     * Varian yang stok tersedianya (fisik dikurangi cadangan pesanan) sudah
     * mencapai atau di bawah stok minimum.
     */
    public function minStock(Request $request): View|BinaryFileResponse
    {
        $warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;
        $all = $request->input('show') === 'all';

        $query = StockLevels::minStockQuery($warehouseId)
            ->when(! $all, fn ($q) => StockLevels::belowMinimum($q))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('product_variants.sku', 'like', $like)->orWhere('products.name', 'like', $like));
            });

        $belowCount = StockLevels::belowMinimum((clone $query)->reorder())->count();

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download('stok-minimum-'.now()->format('Ymd-His').'.xlsx',
                ['SKU', 'Produk', 'Varian', 'Gudang', 'Satuan', 'Stok Minimum', 'Sumber Minimum', 'Stok Fisik', 'Dicadangkan', 'Tersedia', 'Kekurangan'],
                $query->toBase()->cursor()->map(fn ($row) => [
                    $row->sku, $row->product_name, $row->variant_name ?? '', $row->warehouse_code, $row->unit_code ?? '',
                    (int) $row->min_stock, $row->min_from_master ? 'Master Produk' : 'SKU per Gudang', (int) $row->on_hand, (int) $row->reserved, (int) $row->available,
                    max((int) $row->min_stock - (int) $row->available, 0),
                ]));
        }

        return view('reports.min-stock', [
            'rows' => $query->toBase()->paginate(50)->withQueryString(),
            'belowCount' => $belowCount,
            'withMinCount' => StockLevels::minStockQuery($warehouseId)->reorder()->count(),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /**
     * Saran jumlah pembelian ulang per varian dari stok minimum, rata-rata
     * penjualan harian dan qty yang sudah ada di draft penerimaan.
     */
    public function reorder(Request $request): View|BinaryFileResponse
    {
        $warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;
        $suggestions = ReorderSuggestions::fromConfig(
            $request->filled('lookback') ? $request->integer('lookback') : null,
            $request->filled('cover') ? $request->integer('cover') : null,
        );

        $all = $suggestions->rows($warehouseId, $request->input('search'));
        $rows = $request->input('show') === 'all' ? $all : $all->where('suggested', '>', 0)->values();

        if ($request->input('export') === 'xlsx') {
            $suppliers = ReorderSuggestions::lastSuppliers($rows->pluck('id')->all());

            return XlsxExport::download('saran-pembelian-'.now()->format('Ymd-His').'.xlsx',
                ['SKU', 'Produk', 'Varian', 'Gudang', 'Satuan', 'Stok Minimum', 'Tersedia', 'Dalam Draft Penerimaan',
                    "Terjual {$suggestions->lookbackDays} Hari", 'Rata-rata/Hari', 'Perkiraan Habis (hari)', 'Stok Target', 'Saran Beli', 'Supplier Terakhir'],
                $rows->map(fn ($row) => [
                    $row->sku, $row->product_name, $row->variant_name ?? '', $row->warehouse_code, $row->unit_code ?? '',
                    $row->min_stock ?? '', $row->available, $row->incoming, $row->sold, round($row->daily, 2),
                    $row->days_left ?? '', $row->target, $row->suggested, $suppliers[$row->id] ?? '',
                ]));
        }

        $page = new LengthAwarePaginator(
            $rows->forPage(LengthAwarePaginator::resolveCurrentPage(), 50)->values(),
            $rows->count(), 50, null, ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('reports.reorder', [
            'rows' => $page,
            'suppliers' => ReorderSuggestions::lastSuppliers($page->getCollection()->pluck('id')->all()),
            'suggestions' => $suggestions,
            'summary' => [
                'skus' => $all->where('suggested', '>', 0)->count(),
                'qty' => $all->sum('suggested'),
                'below' => $all->where('below_min', true)->count(),
            ],
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /**
     * Pergerakan barang per varian dalam rentang tanggal: saldo awal, masuk,
     * keluar, penyesuaian dan saldo akhir. Transfer antar lokasi di satu gudang
     * tidak mengubah saldo gudang sehingga tidak ditampilkan terpisah.
     */
    public function movements(Request $request): View|BinaryFileResponse
    {
        $from = ($request->date('from') ?? now()->startOfMonth())->startOfDay();
        $to = ($request->date('to') ?? now())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        // Rentang setengah terbuka [from, to+1) supaya benar untuk kolom date maupun datetime.
        $start = $from->toDateString();
        $end = $to->copy()->addDay()->toDateString();
        $inRange = "stock_ledgers.movement_date >= '{$start}'";
        $warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;
        // Dana diterima penjual (escrow Shopee) hanya untuk user yang boleh melihat pendapatan.
        $income = $request->user()->can('sales.income');

        $query = StockLedger::query()
            ->join('product_variants', 'product_variants.id', '=', 'stock_ledgers.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            // Omset per varian dari pesanan yang keluar pada periode ini (satu baris per varian, jadi MAX aman).
            ->leftJoinSub(SalesRevenue::perVariant($start, $end, $warehouseId), 'rev', 'rev.product_variant_id', '=', 'stock_ledgers.product_variant_id')
            ->where('stock_ledgers.movement_date', '<', $end)
            ->when($warehouseId, fn ($q) => $q->where('stock_ledgers.warehouse_id', $warehouseId))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('product_variants.sku', 'like', $like)->orWhere('products.name', 'like', $like));
            })
            ->groupBy('stock_ledgers.product_variant_id', 'product_variants.sku', 'product_variants.name', 'products.name', 'units.code')
            ->when(! $request->boolean('all'), fn ($q) => $q->havingRaw("SUM(CASE WHEN {$inRange} THEN 1 ELSE 0 END) > 0"))
            ->orderBy('product_variants.sku')
            // qty_in/qty_out unsigned: di MySQL "qty_in - qty_out" per baris ditolak bila
            // hasilnya minus, jadi masuk dan keluar dijumlahkan dulu baru dikurangkan.
            ->selectRaw("stock_ledgers.product_variant_id, product_variants.sku, product_variants.name as variant_name,
                products.name as product_name, units.code as unit_code,
                SUM(CASE WHEN {$inRange} THEN 0 ELSE stock_ledgers.qty_in END) - SUM(CASE WHEN {$inRange} THEN 0 ELSE stock_ledgers.qty_out END) as opening,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type IN ('in', 'repair', 'assembly') THEN stock_ledgers.qty_in ELSE 0 END) as qty_in,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type IN ('out', 'damage', 'assembly') THEN stock_ledgers.qty_out ELSE 0 END) as qty_out,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type = 'adjustment' THEN stock_ledgers.qty_in ELSE 0 END)
                    - SUM(CASE WHEN {$inRange} AND stock_ledgers.type = 'adjustment' THEN stock_ledgers.qty_out ELSE 0 END) as adjusted,
                SUM(stock_ledgers.qty_in) - SUM(stock_ledgers.qty_out) as closing,
                COALESCE(MAX(rev.revenue), 0) as revenue, COALESCE(MAX(rev.received), 0) as received, COALESCE(MAX(rev.unsettled), 0) as unsettled");

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download("pergerakan-barang-{$from->format('Ymd')}-{$to->format('Ymd')}.xlsx",
                ['SKU', 'Produk', 'Varian', 'Satuan', 'Saldo Awal', 'Masuk', 'Keluar', 'Penyesuaian', 'Saldo Akhir', 'Omset', ...($income ? ['Dana Diterima'] : [])],
                $query->cursor()->map(fn ($row) => [
                    $row->sku, $row->product_name, $row->variant_name ?? '', $row->unit_code ?? '',
                    (int) $row->opening, (int) $row->qty_in, (int) $row->qty_out, (int) $row->adjusted, (int) $row->closing,
                    round((float) $row->revenue), ...($income ? [round((float) $row->received)] : []),
                ]));
        }

        $totals = DB::query()->fromSub((clone $query)->reorder(), 'rows')
            ->selectRaw('COALESCE(SUM(opening), 0) as opening, COALESCE(SUM(qty_in), 0) as qty_in, COALESCE(SUM(qty_out), 0) as qty_out,
                COALESCE(SUM(adjusted), 0) as adjusted, COALESCE(SUM(closing), 0) as closing,
                COALESCE(SUM(revenue), 0) as revenue, COALESCE(SUM(received), 0) as received, COALESCE(SUM(unsettled), 0) as unsettled')
            ->first();

        return view('reports.movements', [
            'rows' => $query->paginate(50)->withQueryString(),
            'totals' => $totals,
            'income' => $income,
            'from' => $from,
            'to' => $to,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /**
     * Prakiraan stok habis per varian × gudang: stok tersedia dibagi rata-rata
     * terjual per hari dalam N hari terakhir.
     */
    public function runout(Request $request): View|BinaryFileResponse
    {
        $warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;
        $lookback = max(7, min(180, $request->integer('lookback', 30) ?: 30));
        $critical = max(1, min(90, $request->integer('critical', 7) ?: 7));
        $warning = max($critical + 1, min(180, $request->integer('warning', 14) ?: 14));

        $all = StockAnalytics::runout($warehouseId, $lookback, $critical, $warning, $request->input('search'));
        $status = (string) $request->input('status');
        $rows = array_key_exists($status, StockAnalytics::RUNOUT_STATUSES)
            ? $all->where('status', $status)->values()
            // Tanpa filter: yang tidak terjual disembunyikan supaya fokus ke yang akan habis.
            : ($status === 'all' ? $all : $all->where('status', '!=', 'idle')->values());

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download('prakiraan-stok-habis-'.now()->format('Ymd-His').'.xlsx',
                ['SKU', 'Produk', 'Varian', 'Gudang', 'Satuan', 'Stok Fisik', 'Dicadangkan', 'Tersedia', "Terjual {$lookback} Hari", 'Rata-rata/Hari',
                    'Sisa Hari', 'Perkiraan Habis', 'Status', 'Dalam Draft Penerimaan', 'Terakhir Terjual'],
                $rows->map(fn ($row) => [
                    $row->sku, $row->product_name, $row->variant_name ?? '', $row->warehouse_code, $row->unit_code ?? '',
                    $row->on_hand, $row->reserved, $row->available, $row->sold, round($row->daily, 2),
                    $row->days_left ?? '', $row->runout_date?->format('d/m/Y') ?? '', StockAnalytics::RUNOUT_STATUSES[$row->status]['label'],
                    $row->incoming, $row->last_sold_at ? Carbon::parse($row->last_sold_at)->format('d/m/Y') : '',
                ]));
        }

        return view('reports.runout', [
            'rows' => $this->paginate($request, $rows),
            'counts' => $all->countBy('status'),
            'lookback' => $lookback,
            'critical' => $critical,
            'warning' => $warning,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /** Saldo stok di akhir tanggal tertentu, dihitung dari kartu stok. */
    public function balance(Request $request): View|BinaryFileResponse
    {
        $date = ($request->date('date') ?? now())->startOfDay();
        if ($date->isFuture()) {
            $date = now()->startOfDay();
        }
        $warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;
        $perWarehouse = $request->input('group', 'warehouse') === 'warehouse';
        $query = StockAnalytics::balanceAsOf($date, $warehouseId, $perWarehouse, $request->input('search'), $request->boolean('zero'));

        if ($request->input('export') === 'xlsx') {
            $header = ['SKU', 'Produk', 'Varian', ...($perWarehouse ? ['Gudang'] : []), 'Satuan', 'Saldo '.$date->format('d/m/Y'), 'Mutasi Terakhir'];

            return XlsxExport::download("saldo-stok-{$date->format('Ymd')}.xlsx", $header,
                $query->toBase()->cursor()->map(fn ($row) => [
                    $row->sku, $row->product_name, $row->variant_name ?? '', ...($perWarehouse ? [$row->warehouse_code] : []),
                    $row->unit_code ?? '', (int) $row->balance, $row->last_movement ? Carbon::parse($row->last_movement)->format('d/m/Y') : '',
                ]));
        }

        // "lines" dan "rows" kata kunci MySQL/MariaDB; alias COUNT dipakai tanpa kurung terbalik, jadi jangan pakai kata kunci.
        $totals = DB::query()->fromSub((clone $query)->reorder()->toBase(), 'rows')
            ->selectRaw('COALESCE(SUM(balance), 0) as qty, COUNT(*) as row_count, COUNT(DISTINCT product_variant_id) as skus')
            ->first();

        return view('reports.balance', [
            'rows' => $query->toBase()->paginate(50)->withQueryString(),
            'totals' => $totals,
            'date' => $date,
            'perWarehouse' => $perWarehouse,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /** Klasifikasi fast / medium / slow moving dari qty terjual dalam rentang tanggal. */
    public function moving(Request $request): View|BinaryFileResponse
    {
        $from = ($request->date('from') ?? now()->subDays(89))->startOfDay();
        $to = ($request->date('to') ?? now())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $warehouseId = $request->filled('warehouse') ? $request->integer('warehouse') : null;
        $fast = max(10, min(95, $request->integer('fast', 80) ?: 80));
        $medium = max($fast + 1, min(99, $request->integer('medium', 95) ?: 95));

        $all = StockAnalytics::movingClasses($from, $to, $warehouseId, $fast, $medium, $request->input('search'));
        $class = (string) $request->input('class');
        $rows = array_key_exists($class, StockAnalytics::MOVING_CLASSES) ? $all->where('class', $class)->values() : $all;

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download("fast-slow-moving-{$from->format('Ymd')}-{$to->format('Ymd')}.xlsx",
                ['SKU', 'Produk', 'Varian', 'Satuan', 'Kelas', 'Terjual', 'Kali Keluar', 'Rata-rata/Hari', 'Porsi (%)', 'Kumulatif (%)', 'Stok Sekarang', 'Cukup (hari)', 'Terakhir Terjual'],
                $rows->map(fn ($row) => [
                    $row->sku, $row->product_name, $row->variant_name ?? '', $row->unit_code ?? '', StockAnalytics::MOVING_CLASSES[$row->class]['label'],
                    $row->sold, $row->out_count, round($row->daily, 2), round($row->share, 2), round($row->cumulative, 2), $row->stock,
                    $row->cover_days ?? '', $row->last_sold ? Carbon::parse($row->last_sold)->format('d/m/Y') : '',
                ]));
        }

        $summary = collect(StockAnalytics::MOVING_CLASSES)->map(fn ($meta, $key) => [
            'skus' => $all->where('class', $key)->count(),
            'sold' => $all->where('class', $key)->sum('sold'),
            'stock' => $all->where('class', $key)->sum('stock'),
        ]);

        return view('reports.moving', [
            'rows' => $this->paginate($request, $rows),
            'summary' => $summary,
            'totalSold' => $all->sum('sold'),
            'from' => $from,
            'to' => $to,
            'fast' => $fast,
            'medium' => $medium,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /** @param  Collection<int, object>  $rows */
    private function paginate(Request $request, $rows): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $rows->forPage(LengthAwarePaginator::resolveCurrentPage(), 50)->values(),
            $rows->count(), 50, null, ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    /**
     * Barang hilang: kekurangan saat terima transfer antar gudang dan barang yang
     * tidak ada di paket retur, per kejadian.
     */
    public function lostItems(Request $request): View|BinaryFileResponse
    {
        $from = ($request->date('from') ?? now()->startOfMonth())->startOfDay();
        $to = ($request->date('to') ?? now())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        $query = LostItem::query()
            ->with(['warehouse:id,code,name', 'fromWarehouse:id,code', 'variant.product.unit', 'creator:id,name'])
            ->where('lost_date', '>=', $from->toDateString())
            ->where('lost_date', '<', $to->copy()->addDay()->toDateString())
            ->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse')))
            ->when(isset(LostItem::SOURCES[$request->input('source')]), fn ($q) => $q->where('source', $request->input('source')))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = '%'.$request->string('search')->trim().'%';
                $q->where(fn ($q) => $q->where('reference', 'like', $like)
                    ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', $like)->orWhere('barcode', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like))));
            })
            ->latest('lost_date')
            ->latest('id');

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download("barang-hilang-{$from->format('Ymd')}-{$to->format('Ymd')}.xlsx",
                ['Tanggal', 'Gudang', 'Dari Gudang', 'Sumber', 'Dokumen', 'SKU', 'Produk', 'Varian', 'Satuan', 'Qty Hilang', 'Keterangan', 'Dicatat Oleh'],
                $query->lazy(500)->map(fn (LostItem $row) => [
                    $row->lost_date->format('d/m/Y'), $row->warehouse?->code, $row->fromWarehouse?->code ?? '', $row->sourceLabel(), $row->reference,
                    $row->variant?->sku, $row->variant?->product?->name, $row->variant?->name ?? '', $row->variant?->product?->unit?->code ?? '',
                    $row->qty, $row->notes ?? '', $row->creator?->name ?? '',
                ]));
        }

        $totals = (clone $query)->reorder()->toBase()
            ->selectRaw("COALESCE(SUM(qty), 0) as qty, COUNT(*) as events, COUNT(DISTINCT product_variant_id) as skus,
                COALESCE(SUM(CASE WHEN source = 'transfer' THEN qty ELSE 0 END), 0) as transfer_qty,
                COALESCE(SUM(CASE WHEN source = 'return' THEN qty ELSE 0 END), 0) as return_qty")
            ->first();

        return view('reports.lost-items', [
            'rows' => $query->paginate(50)->withQueryString(),
            'totals' => $totals,
            'from' => $from,
            'to' => $to,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }
}
