<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Courier;
use App\Models\GoodsReceipt;
use App\Models\SalesOrder;
use App\Models\StockLedger;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Data ringkasan operasional gudang untuk Dashboard. Dipakai halaman Blade
 * (DashboardController) dan API /api/dashboard (frontend Next.js) supaya
 * angkanya selalu sama. Setiap panel hanya diisi kalau user punya permission
 * modulnya, dan mengikuti filter gudang (?warehouse=).
 */
class DashboardData
{
    /** Jumlah hari pada grafik pergerakan barang. */
    public const CHART_DAYS = 14;

    /** Jumlah hari bawaan & maksimum pada rekap resi harian per ekspedisi. */
    public const RESI_DAYS = 7;

    public const RESI_MAX_DAYS = 31;

    public function __construct(private User $user, private Request $request) {}

    public static function for(Request $request): self
    {
        return new self($request->user(), $request);
    }

    /** ID gudang yang dipilih di filter (?warehouse=), null = semua gudang. */
    public function warehouseId(): ?int
    {
        return $this->request->filled('warehouse') ? $this->request->integer('warehouse') : null;
    }

    /**
     * Semua panel dashboard dengan kunci yang sama seperti yang dipakai view dashboard.blade.php.
     *
     * @return array{warehouses: Collection, orders: ?array, resi: ?array, lowStock: ?array, receipts: ?array, chart: ?array, activities: ?Collection}
     */
    public function build(): array
    {
        $user = $this->user;
        $request = $this->request;
        $warehouseId = $this->warehouseId();
        $today = today();

        // Statistik hanya untuk user dengan hak dashboard.view; tiap panel juga
        // butuh hak lihat modulnya. Tanpa hak itu halaman tetap terbuka (halaman
        // awal setelah login) tetapi hanya berisi keterangan tanpa angka.
        $can = fn (string $permission) => $user->can('dashboard.view') && $user->can($permission);

        $orders = null;
        if ($can('sales.view')) {
            $counts = SalesOrder::query()
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
            // Sama dengan tab di daftar pesanan: Selesai dipisah dari Dikirim.
            $counts['completed'] = SalesOrder::query()
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->inListTab('completed')->count();
            $counts['shipped'] = ($counts['shipped'] ?? 0) - $counts['completed'];

            $orders = [
                'counts' => collect(array_keys(SalesOrder::LIST_TABS))->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)]),
                'open' => collect(SalesOrder::RESERVING)->sum(fn ($status) => (int) ($counts[$status] ?? 0)),
                'shipped_today' => SalesOrder::query()
                    ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                    ->where('status', 'shipped')->where('shipped_at', '>=', $today)->count(),
            ];
        }

        $lowStock = null;
        if ($can('inventory.view')) {
            $query = StockLevels::belowMinimum(StockLevels::minStockQuery($warehouseId));
            $lowStock = [
                'count' => (clone $query)->reorder()->count(),
                'rows' => $query->limit(8)->get(),
            ];
        }

        $receipts = null;
        if ($can('receipts.view')) {
            $todayReceipts = GoodsReceipt::query()
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->whereDate('receipt_date', $today);

            $receipts = [
                'today' => (clone $todayReceipts)
                    ->with(['supplier:id,name', 'warehouse:id,code'])
                    ->withCount('items')
                    ->latest('id')->limit(6)->get(),
                'today_count' => $todayReceipts->count(),
                'drafts' => GoodsReceipt::query()
                    ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                    ->where('status', 'draft')->count(),
            ];
        }

        return [
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name']),
            'orders' => $orders,
            'resi' => $can('sales.view') ? $this->dailyShipments($request, $warehouseId, $today) : null,
            'lowStock' => $lowStock,
            'receipts' => $receipts,
            'chart' => $can('inventory.view') ? $this->movementChart($warehouseId, $today) : null,
            'activities' => $can('activity.view')
                ? ActivityLog::query()->latest('id')->limit(8)->get()
                : null,
        ];
    }

    /**
     * Qty masuk & keluar per hari (penyesuaian dihitung sesuai arahnya).
     * Transfer antar lokasi tidak mengubah saldo gudang sehingga tidak dihitung.
     * Tanpa filter gudang, transfer antar gudang yang kedua gudangnya terlihat
     * juga dilewati (keluar di asal dan masuk di tujuan bukan barang masuk/keluar baru).
     *
     * @return array{days: Collection, max: int, in: int, out: int}
     */
    private function movementChart(?int $warehouseId, Carbon $today): array
    {
        $from = $today->copy()->subDays(self::CHART_DAYS - 1);

        $rows = StockLedger::query()
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('type', '!=', 'transfer')
            ->when(! $warehouseId, fn ($q) => $this->skipInternalTransfers($q))
            ->where('movement_date', '>=', $from->toDateString())
            ->where('movement_date', '<', $today->copy()->addDay()->toDateString())
            ->toBase()
            ->groupByRaw('DATE(movement_date)')
            ->selectRaw('DATE(movement_date) as day, SUM(qty_in) as qty_in, SUM(qty_out) as qty_out')
            ->get()
            ->keyBy('day');

        $days = collect(range(0, self::CHART_DAYS - 1))->map(function ($offset) use ($from, $rows) {
            $date = $from->copy()->addDays($offset);
            $row = $rows[$date->toDateString()] ?? null;

            return ['date' => $date, 'in' => (int) ($row->qty_in ?? 0), 'out' => (int) ($row->qty_out ?? 0)];
        });

        return [
            'days' => $days,
            'max' => max(1, $days->max('in'), $days->max('out')),
            'in' => $days->sum('in'),
            'out' => $days->sum('out'),
        ];
    }

    /**
     * Rekap resi harian per ekspedisi: jumlah pesanan kurir yang sudah diserahkan
     * (status Dikirim) per kurir per tanggal kirim. Tanggal kirim memakai
     * shipped_at, yaitu saat resi discan di Serah Terima atau saat pesanan ikut
     * dikirim otomatis mengikuti marketplace, sehingga satu pesanan dihitung satu resi.
     * Pesanan Diambil Pembeli tidak ikut karena tidak punya resi.
     * Rentang dari ?resi_from & ?resi_to (bawaan 7 hari terakhir, maksimal 31 hari).
     *
     * @return array{from: Carbon, to: Carbon, days: Collection, rows: Collection, day_totals: Collection, total: int}
     */
    private function dailyShipments(Request $request, ?int $warehouseId, Carbon $today): array
    {
        $parse = fn (string $key): ?Carbon => $request->filled($key) ? rescue(fn () => Carbon::parse($request->input($key)), null, false) : null;
        $to = ($parse('resi_to') ?? $today->copy())->startOfDay()->min($today->copy());
        $from = ($parse('resi_from') ?? $to->copy()->subDays(self::RESI_DAYS - 1))->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy(), $from];
        }
        if ($from->diffInDays($to) >= self::RESI_MAX_DAYS) {
            $from = $to->copy()->subDays(self::RESI_MAX_DAYS - 1);
        }

        $counts = SalesOrder::query()
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('status', 'shipped')
            ->where('delivery_type', 'courier')
            ->where('shipped_at', '>=', $from->toDateTimeString())
            ->where('shipped_at', '<', $to->copy()->addDay()->toDateTimeString())
            ->toBase()
            ->groupByRaw('courier_id, DATE(shipped_at)')
            ->selectRaw('courier_id, DATE(shipped_at) as ship_day, COUNT(*) as total')
            ->get();

        $days = collect(range(0, (int) $from->diffInDays($to)))->map(fn ($offset) => $from->copy()->addDays($offset));
        $couriers = Courier::query()->whereIn('id', $counts->pluck('courier_id')->filter()->unique())->get(['id', 'code', 'name'])->keyBy('id');

        $rows = $counts->groupBy(fn ($row) => (string) ($row->courier_id ?? ''))
            ->map(function (Collection $group, string $key) use ($couriers, $days) {
                $byDay = $group->mapWithKeys(fn ($row) => [$row->ship_day => (int) $row->total]);
                $courier = $key === '' ? null : $couriers->get((int) $key);

                return [
                    'courier_id' => $key === '' ? null : (int) $key,
                    'name' => $courier?->name ?? ($key === '' ? 'Kurir belum diatur' : 'Kurir #'.$key),
                    'code' => $courier?->code,
                    'days' => $days->map(fn (Carbon $day) => $byDay[$day->toDateString()] ?? 0),
                    'total' => $byDay->sum(),
                ];
            })
            ->sortBy([['total', 'desc'], ['name', 'asc']])
            ->values();

        return [
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'rows' => $rows,
            'day_totals' => $days->map(fn (Carbon $day, int $i) => $rows->sum(fn ($row) => $row['days'][$i])),
            'total' => $rows->sum('total'),
        ];
    }

    /**
     * Lewati baris transfer_out/transfer_in dari transfer antar gudang yang
     * gudang asal dan tujuannya sama-sama bisa diakses user.
     */
    private function skipInternalTransfers(Builder $query): void
    {
        $ids = WarehouseAccess::ids();

        $query->whereNot(fn ($q) => $q->whereIn('stock_ledgers.type', ['transfer_out', 'transfer_in'])
            ->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('stock_movements')
                ->join('warehouse_transfers', 'warehouse_transfers.number', '=', 'stock_movements.reference')
                ->whereColumn('stock_movements.id', 'stock_ledgers.stock_movement_id')
                ->when($ids !== null, fn ($w) => $w->whereIn('warehouse_transfers.from_warehouse_id', $ids)
                    ->whereIn('warehouse_transfers.to_warehouse_id', $ids))));
    }
}
