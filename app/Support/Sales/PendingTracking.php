<?php

namespace App\Support\Sales;

use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Support\Frontend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Halaman "Cek Resi Pending": resi yang terbit sebelum hari ini tapi paketnya belum beres.
 *
 * A. Belum diserahkan: pesanan Dikonfirmasi / Sedang Diambil / Dikemas yang resinya sudah ada
 *    (pengiriman diatur atau nomor resi terisi) sebelum hari ini, tapi belum discan di Serah Terima.
 * B. Belum discan kurir: pesanan Dikirim (sudah serah terima) sebelum hari ini, tapi marketplace
 *    masih menunggu kurir (Shopee PROCESSED / RETRY_SHIP, TikTok AWAITING_SHIPMENT / AWAITING_COLLECTION).
 *
 * Filter: `warehouse` (id gudang) dan `before` (tanggal; bawaan hari ini = "sebelum hari ini").
 */
class PendingTracking
{
    public const LIMIT = 300;

    /** @return array<string, mixed> */
    public static function payload(Request $request): array
    {
        $before = self::before($request);
        $warehouse = $request->filled('warehouse') ? $request->integer('warehouse') : null;

        $notHanded = self::notHandedOver($before, $warehouse)->orderBy('shipment_arranged_at')->orderBy('created_at')->limit(self::LIMIT)->get();
        $notScanned = self::awaitingCourier($before, $warehouse)->orderBy('shipped_at')->limit(self::LIMIT)->get();

        return [
            'query' => collect($request->query())->filter(fn ($v) => is_string($v) && $v !== '')->all(),
            'before' => $before->toDateString(),
            'sections' => [
                'not_handed' => [
                    'total' => self::notHandedOver($before, $warehouse)->count(),
                    'orders' => $notHanded->map(fn (SalesOrder $order) => self::row($order, $order->shipment_arranged_at ?? $order->ordered_at ?? $order->created_at))->values(),
                ],
                'not_scanned' => [
                    'total' => self::awaitingCourier($before, $warehouse)->count(),
                    'orders' => $notScanned->map(fn (SalesOrder $order) => self::row($order, $order->shipped_at))->values(),
                ],
            ],
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name'])->map(fn (Warehouse $w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->values(),
            'urls' => [
                'orders' => Frontend::url('sales.orders.index'),
                'handovers' => Frontend::url('sales.handovers.index'),
                'awaiting_courier_list' => Frontend::url('sales.orders.index', ['status' => 'shipped', 'shopee' => 'courier_pending', 'dates' => 'all']),
            ],
        ];
    }

    /** Batas tanggal: resi/serah terima sebelum tanggal ini yang dianggap pending. Bawaan hari ini. */
    public static function before(Request $request): Carbon
    {
        try {
            return $request->filled('before') ? Carbon::parse((string) $request->input('before'))->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }
    }

    /** A. Resi sudah ada sebelum $before, pesanan belum diserahkan (masih Dikonfirmasi / Sedang Diambil / Dikemas). */
    public static function notHandedOver(Carbon $before, ?int $warehouse = null): Builder
    {
        return SalesOrder::query()
            ->with(['warehouse', 'courier'])
            ->whereIn('status', SalesOrder::RESERVING)
            ->where('delivery_type', 'courier')
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse))
            ->where(fn ($q) => $q
                ->where('shipment_arranged_at', '<', $before)
                ->orWhere(fn ($r) => $r->whereNull('shipment_arranged_at')
                    ->whereNotNull('tracking_number')->where('tracking_number', '!=', '')
                    ->where('created_at', '<', $before)));
    }

    /** B. Sudah serah terima sebelum $before, marketplace masih menunggu scan kurir. */
    public static function awaitingCourier(Carbon $before, ?int $warehouse = null): Builder
    {
        return SalesOrder::query()
            ->with(['warehouse', 'courier'])
            ->shopeeFilter('courier_pending')
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse))
            ->where('shipped_at', '<', $before);
    }

    /** @return array<string, mixed> */
    private static function row(SalesOrder $order, ?Carbon $since): array
    {
        $speed = $order->deliverySpeed();

        return [
            'id' => $order->id,
            'number' => $order->number,
            'url' => Frontend::url('sales.orders.show', $order),
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'customer' => $order->customer_name,
            'channel' => $order->channel_name ?? 'Manual',
            'platform' => $order->marketplacePlatform(),
            'marketplace_status' => $order->marketplaceStatusLabel(),
            'warehouse' => $order->warehouse?->code,
            'courier' => trim(($order->courier?->name ?? '').($order->courier_service ? ' · '.$order->courier_service : '')) ?: null,
            'speed' => $speed ? SalesOrder::DELIVERY_SPEEDS[$speed]['label'] : null,
            'tracking_number' => $order->tracking_number,
            'label_printed' => $order->isLabelPrinted(),
            'since' => $since?->toIso8601String(),
            'since_label' => $since?->format('d/m/Y H:i'),
            'days' => $since ? (int) $since->copy()->startOfDay()->diffInDays(today()) : null,
        ];
    }
}
