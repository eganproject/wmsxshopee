<?php

namespace App\Support\Sales;

use App\Models\Courier;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\ShippingLabelCache;
use App\Services\Shopee\ShopeeException;
use App\Services\Shopee\ShopeeLogistics;
use App\Services\Tiktok\TiktokException;
use App\Services\Tiktok\TiktokLogistics;
use App\Support\Activity;
use App\Support\Frontend;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Halaman Atur Pengiriman satu pesanan (pickup / drop off): pesanan Shopee & TikTok lewat API
 * logistik platformnya, pesanan manual cukup dicatat. Dipakai Blade (ShipmentController) dan API Next.js.
 */
class Shipments
{
    /** Pilihan kirim pesanan manual: Pickup / Drop Off. */
    public const MANUAL_METHODS = SalesOrder::SHIPPING_METHODS;

    /** Pilihan "Resi Sendiri" untuk pesanan Shopee dengan kurir di luar integrasi. */
    public const NON_INTEGRATED = ['label' => 'Resi Sendiri', 'description' => 'Kurir di luar integrasi Shopee; isi resi dari kurir', 'icon' => 'heroicon-o-qr-code'];

    /** Alasan pengiriman tidak bisa diatur, atau null bila boleh. */
    public static function blocked(SalesOrder $order): ?string
    {
        if ($order->canArrangeShipment()) {
            return null;
        }

        return match (true) {
            $order->shopeeShipmentArranged() => "Pengiriman {$order->number} sudah diatur di Shopee.",
            $order->tiktokShipmentArranged() => "Pengiriman {$order->number} sudah diatur di TikTok.",
            $order->isTiktok() && $order->tiktok_cancel_requested => "Pembeli {$order->number} mengajukan pembatalan di TikTok. Tunggu keputusan di Seller Center.",
            default => "Pengiriman {$order->number} bisa diatur setelah pesanan dikonfirmasi dan sebelum dikirim.",
        };
    }

    /**
     * Pilihan kirim dari marketplace (null untuk pesanan manual) dan pesan error bila gagal diambil.
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    public static function options(SalesOrder $order, ShopeeLogistics $logistics, TiktokLogistics $tiktok): array
    {
        $options = null;
        $error = null;

        if ($order->isShopee()) {
            try {
                $options = $logistics->options($order);
            } catch (ShopeeException $e) {
                $error = $e->getMessage();
            }
        } elseif ($order->isTiktok()) {
            try {
                $options = $tiktok->options($order);
            } catch (TiktokException|ValidationException $e) {
                $error = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            }
        }

        return [$options, $error];
    }

    /** Kurir aktif plus kurir yang sedang dipakai pesanan. */
    public static function couriers(SalesOrder $order): Collection
    {
        return Courier::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($order->courier_id, fn ($q) => $q->orWhere('id', $order->courier_id)))
            ->orderBy('name')
            ->get();
    }

    /**
     * Cara kirim yang bisa dipilih untuk pesanan ini, mengikuti pilihan dari marketplace.
     *
     * @param  array<string, mixed>|null  $options
     * @return array<string, array{label: string, description: string, icon: string}>
     */
    public static function methods(SalesOrder $order, ?array $options): array
    {
        if (! $order->isMarketplace()) {
            return self::MANUAL_METHODS;
        }

        $methods = [];
        foreach (['pickup', 'dropoff'] as $key) {
            if ($options[$key] ?? null) {
                $methods[$key] = SalesOrder::SHIPPING_METHODS[$key];
            }
        }
        if ($order->isShopee() && ($options['non_integrated'] ?? null)) {
            $methods['non_integrated'] = self::NON_INTEGRATED;
        }

        return $methods;
    }

    /**
     * Data halaman Next.js.
     *
     * @return array<string, mixed>
     */
    public static function api(SalesOrder $order, ShopeeLogistics $logistics, TiktokLogistics $tiktok, User $user): array
    {
        $order->load(['warehouse', 'courier', 'shopeeShop', 'tiktokShop']);
        [$options, $error] = self::options($order, $logistics, $tiktok);
        $shopee = $order->isShopee();
        $marketplace = $order->isMarketplace();
        $methods = self::methods($order, $options);
        $warehouse = $order->warehouse;
        $shipBy = $order->shopee_ship_by ?? $order->tiktok_ship_by;
        $needs = fn (string $method) => $options[$method]['needs'] ?? [];

        return [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'platform' => $order->marketplacePlatform(),
                'platform_name' => $order->isTiktok() ? 'TikTok' : 'Shopee',
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'shipping_address' => $order->shipping_address,
                'courier' => $order->courier ? $order->courier->name.($order->courier_service ? ' · '.$order->courier_service : '') : null,
                'ship_by' => $shipBy ? ['label' => 'Kirim sebelum '.$shipBy->format('d/m/Y H:i'), 'urgent' => $shipBy->isPast() || $shipBy->lt(now()->addDay())] : null,
                'url' => Frontend::url('sales.orders.show', $order),
            ],
            'record' => [
                'shipping_method' => $order->shipping_method,
                'pickup_at' => $order->pickup_at?->format('Y-m-d\TH:i') ?? now()->addHour()->startOfHour()->format('Y-m-d\TH:i'),
                'pickup_address' => $order->pickup_address ?? collect([$warehouse->address, $warehouse->city, $warehouse->province, $warehouse->postal_code])->filter()->implode(', '),
                'dropoff_point' => $order->dropoff_point,
                'courier_id' => $order->courier_id,
                'courier_service' => $order->courier_service,
                'tracking_number' => $order->tracking_number,
                'sender_real_name' => $warehouse->pic_name,
            ],
            'error' => $marketplace ? $error : null,
            'methods' => collect($methods)->map(fn ($meta, $value) => ['value' => $value, 'label' => $meta['label'], 'description' => $meta['description'], 'icon' => $meta['icon']])->values()->all(),
            'default_method' => $order->shipping_method && isset($methods[$order->shipping_method]) ? $order->shipping_method : array_key_first($methods),
            'shopee' => $shopee && $options ? [
                'pickup' => $options['pickup'] ? [
                    'needs' => $needs('pickup'),
                    'addresses' => collect($options['pickup']['addresses'] ?? [])->map(fn ($address) => [
                        'address_id' => (string) $address['address_id'],
                        'label' => $address['label'],
                        'flags' => array_values($address['flags'] ?? []),
                        'slots' => collect($address['slots'] ?? [])->map(fn ($slot) => ['pickup_time_id' => (string) $slot['pickup_time_id'], 'label' => $slot['label'], 'recommended' => (bool) ($slot['recommended'] ?? false)])->values()->all(),
                    ])->values()->all(),
                ] : null,
                'dropoff' => $options['dropoff'] ? [
                    'needs' => $needs('dropoff'),
                    'branches' => collect($options['dropoff']['branches'] ?? [])->map(fn ($b) => ['value' => (string) $b['branch_id'], 'label' => $b['label']])->values()->all(),
                    'slugs' => collect($options['dropoff']['slugs'] ?? [])->map(fn ($s) => ['value' => $s['slug'], 'label' => $s['label']])->values()->all(),
                ] : null,
                'non_integrated' => (bool) ($options['non_integrated'] ?? false),
            ] : null,
            'tiktok' => $order->isTiktok() && $options ? [
                'pickup' => $options['pickup'] ? ['slots' => collect($options['pickup']['slots'] ?? [])->map(fn ($s) => ['value' => $s['key'], 'label' => $s['label']])->values()->all()] : null,
                'dropoff' => $options['dropoff'] ? ['url' => $options['dropoff']['url'] ?? null] : null,
            ] : null,
            // Hanya Super Admin: isi asli dari marketplace untuk mengecek pilihan jam pickup.
            'raw' => $marketplace && ! empty($options['raw']) && $user->isSuperAdmin() ? $options['raw'] : null,
            'couriers' => self::couriers($order)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'urls' => [
                'save' => route('api.sales.orders.shipment.store', $order),
                'self' => Frontend::url('sales.orders.shipment', $order),
            ],
        ];
    }

    /**
     * Atur pengiriman. Error dari marketplace dikembalikan sebagai type error (bukan exception)
     * supaya Blade bisa back()->withInput dan Next menampilkan toast.
     *
     * @return array{type: string, message: string}
     *
     * @throws ValidationException
     */
    public static function store(Request $request, SalesOrder $order, ShopeeLogistics $logistics, TiktokLogistics $tiktok): array
    {
        abort_unless($order->canArrangeShipment(), 403, 'Pengiriman pesanan ini tidak bisa diatur.');

        if ($order->isTiktok()) {
            $data = $request->validate([
                'method' => ['required', Rule::in(['pickup', 'dropoff'])],
                'pickup_slot' => ['nullable', 'string', 'max:50'],
            ], [], ['method' => 'cara kirim', 'pickup_slot' => 'jadwal pickup']);

            try {
                Activity::track($order, fn () => $tiktok->arrange($order, $data['method'], $data, $request->user()->id));
            } catch (TiktokException $e) {
                return ['type' => 'error', 'message' => $e->getMessage()];
            }

            $order->refresh();
            ShippingLabelCache::queue(collect([$order]));

            return ['type' => 'success', 'message' => "Pengiriman {$order->number} diatur di TikTok ({$order->shippingMethodLabel()}).".($order->tracking_number ? " Resi {$order->tracking_number}." : ' Resi terisi otomatis begitu terbit.')];
        }

        if ($order->isShopee()) {
            $data = $request->validate([
                'method' => ['required', Rule::in(['pickup', 'dropoff', 'non_integrated'])],
                'address_id' => ['nullable', 'integer'],
                'pickup_time_id' => ['nullable', 'string', 'max:100'],
                'branch_id' => ['nullable', 'integer'],
                'sender_real_name' => ['nullable', 'string', 'max:100'],
                'slug' => ['nullable', 'string', 'max:50'],
                'tracking_number' => ['nullable', 'string', 'max:100'],
            ], [], ['method' => 'cara kirim']);

            try {
                Activity::track($order, fn () => $logistics->arrange($order, $data['method'], $data, $request->user()->id));
            } catch (ShopeeException $e) {
                return ['type' => 'error', 'message' => $e->getMessage()];
            }

            $order->refresh();
            ShippingLabelCache::queue(collect([$order]));

            return ['type' => 'success', 'message' => "Pengiriman {$order->number} diatur di Shopee ({$order->shippingMethodLabel()}).".($order->tracking_number ? " Resi {$order->tracking_number}." : ' Resi terisi otomatis begitu terbit.')];
        }

        $data = $request->validate([
            'shipping_method' => ['required', Rule::in(array_keys(SalesOrder::SHIPPING_METHODS))],
            'pickup_at' => ['nullable', 'required_if:shipping_method,pickup', 'date'],
            'pickup_address' => ['nullable', 'string', 'max:1000'],
            'dropoff_point' => ['nullable', 'required_if:shipping_method,dropoff', 'string', 'max:255'],
            'courier_id' => ['nullable', 'integer', Rule::exists('couriers', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $order->courier_id))],
            'courier_service' => ['nullable', 'string', 'max:50'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
        ], [], [
            'shipping_method' => 'cara kirim',
            'pickup_at' => 'jadwal pickup',
            'pickup_address' => 'alamat pickup',
            'dropoff_point' => 'lokasi drop off',
            'courier_id' => 'kurir',
            'courier_service' => 'layanan',
            'tracking_number' => 'nomor resi',
        ]);

        if (filled($data['tracking_number'] ?? null) && ($taken = SalesOrder::trackingUsedBy($data['tracking_number'], $order->id))) {
            throw ValidationException::withMessages(['tracking_number' => "Nomor resi ini sudah dipakai {$taken}."]);
        }

        $pickup = $data['shipping_method'] === 'pickup';

        Activity::track($order, fn () => $order->update([
            'shipping_method' => $data['shipping_method'],
            'pickup_at' => $pickup ? Date::parse($data['pickup_at']) : null,
            'pickup_slot' => null,
            'pickup_address' => $pickup ? ($data['pickup_address'] ?? null) : null,
            'dropoff_point' => $pickup ? null : $data['dropoff_point'],
            'courier_id' => $data['courier_id'] ?? $order->courier_id,
            'courier_service' => $data['courier_service'] ?? $order->courier_service,
            'tracking_number' => filled($data['tracking_number'] ?? null) ? trim($data['tracking_number']) : $order->tracking_number,
            'shipment_arranged_at' => now(),
            'shipment_arranged_by' => $request->user()->id,
        ]));

        return ['type' => 'success', 'message' => "Pengiriman {$order->number} dicatat: {$order->shippingMethodLabel()}."];
    }
}
