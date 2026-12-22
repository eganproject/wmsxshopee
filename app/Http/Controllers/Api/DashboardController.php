<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\GoodsReceipt;
use App\Models\SalesOrder;
use App\Support\DashboardData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Dashboard untuk frontend Next.js. Angkanya dari DashboardData, sama persis dengan
 * halaman Blade; tautan ke halaman lain dibuat di sini supaya frontend tidak perlu
 * tahu route Laravel yang masih Blade.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = DashboardData::for($request);
        $panels = $data->build();
        $user = $request->user();
        $wh = $data->warehouseId();
        $today = today()->toDateString();
        $orders = $panels['orders'];
        $receipts = $panels['receipts'];
        $lowStock = $panels['lowStock'];
        $resi = $panels['resi'];
        $chart = $panels['chart'];

        $cards = array_values(array_filter([
            $orders ? ['key' => 'open_orders', 'label' => 'Pesanan Perlu Diproses', 'value' => $orders['open'], 'hint' => 'Dikonfirmasi, diambil & dikemas', 'icon' => 'clipboard-document-list', 'tone' => 'sky',
                'url' => route('sales.orders.index', ['warehouse' => $wh, 'dates' => 'all'])] : null,
            $orders ? ['key' => 'shipped_today', 'label' => 'Dikirim Hari Ini', 'value' => $orders['shipped_today'], 'hint' => 'Pesanan berstatus Dikirim', 'icon' => 'truck', 'tone' => 'emerald',
                'url' => route('sales.orders.index', ['status' => 'shipped', 'warehouse' => $wh, 'date_by' => 'shipped', 'from' => $today, 'to' => $today])] : null,
            $receipts ? ['key' => 'receipts_today', 'label' => 'Penerimaan Hari Ini', 'value' => $receipts['today_count'], 'hint' => number_format($receipts['drafts'], 0, ',', '.').' draft belum diterima', 'icon' => 'inbox-arrow-down', 'tone' => 'violet',
                'url' => route('inventory.receipts.index', ['from' => $today, 'to' => $today, 'warehouse' => $wh])] : null,
            $lowStock ? ['key' => 'low_stock', 'label' => 'Stok Menipis', 'value' => $lowStock['count'], 'hint' => 'SKU di bawah stok minimum', 'icon' => 'bell-alert', 'tone' => $lowStock['count'] ? 'rose' : 'slate',
                'url' => $user->can('reports.view') ? route('reports.min-stock', ['warehouse' => $wh]) : null] : null,
        ]));

        return response()->json([
            'date' => now()->translatedFormat('l, d F Y'),
            'user_name' => $user->name,
            'warehouse_id' => $wh,
            'warehouses' => $panels['warehouses'],
            'cards' => $cards,
            'orders' => $orders ? [
                'url' => route('sales.orders.index', ['warehouse' => $wh]),
                'statuses' => $orders['counts']->map(fn (int $total, string $status) => [
                    'status' => $status,
                    'label' => SalesOrder::LIST_TABS[$status]['label'],
                    'hint' => SalesOrder::LIST_TABS[$status]['hint'] ?? null,
                    'total' => $total,
                    'url' => route('sales.orders.index', ['status' => $status, 'warehouse' => $wh, 'dates' => 'all']),
                ])->values(),
            ] : null,
            'resi' => $resi ? $this->resi($resi, $wh) : null,
            'chart' => $chart ? [
                'in' => $chart['in'],
                'out' => $chart['out'],
                'max' => $chart['max'],
                'days' => $chart['days']->map(fn (array $day) => ['date' => $day['date']->toDateString(), 'label' => $day['date']->translatedFormat('D, d M'), 'today' => $day['date']->isToday(), 'in' => $day['in'], 'out' => $day['out']])->values(),
                'url' => $user->can('reports.view')
                    ? route('reports.movements', ['from' => $chart['days']->first()['date']->toDateString(), 'to' => $today, 'warehouse' => $wh])
                    : route('inventory.movements.index'),
                'url_label' => $user->can('reports.view') ? 'Laporan pergerakan barang' : 'Lihat mutasi stok',
            ] : null,
            'low_stock' => $lowStock ? [
                'count' => $lowStock['count'],
                'url' => $user->can('reports.view') ? route('reports.min-stock', ['warehouse' => $wh]) : null,
                'rows' => collect($lowStock['rows'])->map(fn ($row) => [
                    'sku' => $row->sku,
                    'product_name' => $row->product_name,
                    'variant_name' => $row->variant_name,
                    'warehouse_code' => $row->warehouse_code,
                    'available' => (int) $row->available,
                    'min_stock' => (int) $row->min_stock,
                    'unit_code' => $row->unit_code,
                    'url' => route('inventory.stocks.index', ['view' => 'location', 'search' => $row->sku, 'warehouse' => $row->warehouse_id]),
                ])->values(),
            ] : null,
            'receipts' => $receipts ? [
                'url' => route('inventory.receipts.index', ['warehouse' => $wh]),
                'today' => $receipts['today']->map(fn (GoodsReceipt $receipt) => [
                    'id' => $receipt->id,
                    'number' => $receipt->number,
                    'supplier' => $receipt->supplier?->name,
                    'warehouse_code' => $receipt->warehouse?->code,
                    'items_count' => $receipt->items_count,
                    'status' => $receipt->status,
                    'status_label' => GoodsReceipt::STATUSES[$receipt->status]['label'] ?? $receipt->status,
                    'url' => route('inventory.receipts.show', $receipt),
                ])->values(),
            ] : null,
            'activities' => $panels['activities']?->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'event_label' => ActivityLog::EVENTS[$log->event]['label'] ?? $log->event,
                'description' => $log->description,
                'user_name' => $log->user_name,
                'module_label' => $log->moduleLabel(),
                'created_at' => $log->created_at->toIso8601String(),
                'created_human' => $log->created_at->diffForHumans(),
            ])->values(),
            'activities_url' => $panels['activities'] !== null ? route('admin.activity.index') : null,
        ]);
    }

    private function resi(array $resi, ?int $wh): array
    {
        $link = fn ($courierId, ?Carbon $day) => route('sales.orders.index', array_filter([
            'warehouse' => $wh, 'date_by' => 'shipped', 'courier' => $courierId ?? 'none',
            'from' => ($day ?? $resi['from'])->toDateString(), 'to' => ($day ?? $resi['to'])->toDateString(),
        ], fn ($v) => $v !== null && $v !== ''));

        return [
            'from' => $resi['from']->toDateString(),
            'to' => $resi['to']->toDateString(),
            'total' => $resi['total'],
            'max_days' => DashboardData::RESI_MAX_DAYS,
            'days' => $resi['days']->map(fn (Carbon $day) => ['date' => $day->toDateString(), 'dow' => $day->translatedFormat('D'), 'label' => $day->format('d/m'), 'today' => $day->isToday()])->values(),
            'day_totals' => $resi['day_totals']->values(),
            'rows' => $resi['rows']->map(fn (array $row) => [
                'courier_id' => $row['courier_id'],
                'name' => $row['name'],
                'code' => $row['code'],
                'total' => $row['total'],
                'total_url' => $link($row['courier_id'], null),
                'days' => $row['days']->map(fn (int $count, int $i) => ['count' => $count, 'url' => $count ? $link($row['courier_id'], $resi['days'][$i]) : null])->values(),
            ])->values(),
        ];
    }
}
