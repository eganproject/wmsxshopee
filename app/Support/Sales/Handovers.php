<?php

namespace App\Support\Sales;

use App\Models\SalesOrder;
use App\Models\ShipmentHandover;
use App\Models\User;
use App\Services\FulfillmentScan;
use App\Support\Frontend;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Serah terima paket ke ekspedisi, dipakai Blade dan API Next.js: scan resi mengirim pesanan
 * dan memasukkannya ke manifest harian per gudang & kurir.
 */
class Handovers
{
    public const PER_PAGE = 20;

    public static function paginate(Request $request): LengthAwarePaginator
    {
        ShipmentHandover::closeStale();

        return ShipmentHandover::query()
            ->with(['warehouse', 'courier'])
            ->withCount('orders')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /** Paket lolos QC yang belum diserahkan, dihitung per kurir. */
    public static function ready(): Collection
    {
        return SalesOrder::query()
            ->with('courier')
            ->where('status', 'packed')
            ->where('delivery_type', 'courier')
            ->get(['id', 'warehouse_id', 'courier_id'])
            ->groupBy(fn ($order) => $order->courier?->name ?? 'Tanpa kurir')
            ->map->count();
    }

    public static function recent(): Collection
    {
        return SalesOrder::query()
            ->with('courier')
            ->whereNotNull('shipment_handover_id')
            ->where('shipped_at', '>=', today())
            ->latest('shipped_at')
            ->latest('id')
            ->limit(15)
            ->get();
    }

    public static function todayCount(): int
    {
        return SalesOrder::whereNotNull('shipment_handover_id')->where('shipped_at', '>=', today())->count();
    }

    /**
     * Scan satu paket. Umpan balik dikembalikan sebagai [type, message, speech] karena tampil di bawah
     * kolom scan (bukan toast) supaya tidak menumpuk saat scan beruntun; speech = nama ekspedisi yang
     * diucapkan (lihat HandoverVoice), null bila scan gagal.
     *
     * @return array{0: string, 1: string, 2: string|null}
     */
    public static function scan(Request $request, FulfillmentScan $scan): array
    {
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:100']], [], ['code' => 'resi'])['code']);

        try {
            $order = $scan->handover($code, $request->user()->id);
        } catch (ValidationException $e) {
            return ['error', collect($e->errors())->flatten()->first(), null];
        }

        return ['success', "{$order->number} · {$order->customer_name} dikirim".($order->tracking_number ? " (resi {$order->tracking_number})" : '').'.', HandoverVoice::for($order)];
    }

    /** @return array<string, mixed> */
    public static function indexApi(Request $request): array
    {
        $handovers = self::paginate($request);
        $user = $request->user();

        return [
            'query' => collect($request->query())->map(fn ($v) => is_string($v) ? $v : '')->all(),
            'today_count' => self::todayCount(),
            'ready' => self::ready()->map(fn ($count, $courier) => ['courier' => $courier, 'count' => $count])->values(),
            'recent' => self::recent()->map(fn ($order) => self::orderRow($order, $user))->values(),
            'rows' => $handovers->getCollection()->map(fn (ShipmentHandover $h) => [
                'id' => $h->id,
                'number' => $h->number,
                'date' => $h->created_at->format('d/m/Y'),
                'warehouse' => $h->warehouse->code,
                'courier' => $h->courier?->name ?? 'Tanpa kurir',
                'orders_count' => $h->orders_count,
                'is_open' => $h->isOpen(),
                'url' => Frontend::url('sales.handovers.show', $h),
                'manifest_url' => route('sales.handovers.manifest', $h),
            ])->values(),
            'pagination' => [
                'total' => $handovers->total(), 'per_page' => $handovers->perPage(), 'current_page' => $handovers->currentPage(),
                'last_page' => $handovers->lastPage(), 'from' => $handovers->firstItem(), 'to' => $handovers->lastItem(),
            ],
            'statuses' => [['value' => 'open', 'label' => 'Hari ini'], ['value' => 'closed', 'label' => 'Selesai']],
        ];
    }

    /** @return array<string, mixed> */
    public static function showApi(ShipmentHandover $handover, User $user): array
    {
        $handover->load(['warehouse', 'courier', 'creator', 'orders.courier']);
        $last = $handover->closed_at ?? $handover->orders->max('shipped_at');

        return [
            'handover' => [
                'id' => $handover->id,
                'number' => $handover->number,
                'date' => $handover->created_at->format('d/m/Y'),
                'warehouse' => $handover->warehouse->code,
                'courier' => $handover->courier?->name ?? 'Tanpa kurir',
                'is_open' => $handover->isOpen(),
                'last_scan' => $last?->format('d/m/Y H:i'),
                'creator' => $handover->creator?->name,
                'orders_count' => $handover->orders->count(),
                'signed' => $handover->signed_at ? [
                    'receiver' => $handover->receiver_name,
                    'at' => $handover->signed_at->format('d/m/Y H:i'),
                    'signature_url' => $handover->receiver_signature_path ? Storage::disk('public')->url($handover->receiver_signature_path) : null,
                ] : null,
            ],
            'orders' => $handover->orders->sortByDesc('shipped_at')->values()->map(fn ($order) => self::orderRow($order, $user)),
            'urls' => [
                'list' => Frontend::url('sales.handovers.index'),
                'manifest' => route('sales.handovers.manifest', $handover),
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected static function orderRow(SalesOrder $order, User $user): array
    {
        return [
            'id' => $order->id,
            'code' => $order->tracking_number ?? $order->number,
            'number' => $order->number,
            'customer' => $order->customer_name,
            'courier' => $order->courier?->name,
            'time' => $order->shipped_at?->format('H:i'),
            'url' => $user->can('sales.view') ? Frontend::url('sales.orders.show', $order) : null,
        ];
    }
}
