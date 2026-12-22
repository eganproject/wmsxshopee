<?php

namespace App\Support\Sales;

use App\Models\Courier;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesReturn;
use App\Models\User;
use App\Services\OrderSkuResolver;
use App\Services\SalesOrderService;
use App\Services\WarehouseSupply;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\ShopeeIncome;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Detail satu pesanan untuk frontend Next.js (/app/pesanan/{id}). Mengikuti
 * resources/views/sales/orders/show.blade.php: tombol aksi, peringatan, langkah
 * status, kartu pengiriman, info pesanan, tabel barang, pendapatan, retur, riwayat.
 */
class OrderDetail
{
    /** Riwayat yang ditampilkan di bawah halaman (x-activity.history). */
    public const HISTORY_LIMIT = 30;

    public const STEPS = ['draft' => 'Draft', 'confirmed' => 'Dikonfirmasi', 'picking' => 'Sedang Diambil', 'packed' => 'Dikemas', 'shipped' => 'Dikirim'];

    public function __construct(
        private SalesOrderService $service,
        private WarehouseSupply $supply,
        private OrderSkuResolver $skus,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(SalesOrder $order, User $user): array
    {
        $order->load(['warehouse', 'courier', 'creator', 'movement', 'arranger', 'qcChecker', 'qcSkipChecker', 'handover', 'items.variant.product.unit', 'items.picks.location', 'bundles.bundle.items', 'returns.items', 'qcHolder', 'qcSubstitutions.fromVariant', 'qcSubstitutions.toVariant', 'qcSubstitutions.user', 'qcManualCounts.variant', 'qcManualCounts.user']);

        $draft = $order->hasStatus('draft');
        $availability = $draft ? $this->supply->sellable($order->warehouse_id, $order->items->pluck('product_variant_id')->all(), $order->id) : collect();
        $bundleAvailability = $draft ? $this->supply->bundleSellable($order->warehouse_id, $order->bundles->pluck('bundle')->unique('id')) : collect();
        $shortage = $order->hasStatus('confirmed') ? $this->service->shortage($order) : collect();
        $unmapped = $draft ? $this->skus->unmapped($order) : collect();
        $showPicks = $order->hasStatus('picking', 'packed', 'shipped') || ($order->hasStatus('cancelled') && $order->items->contains(fn ($item) => $item->picks->isNotEmpty()));

        return [
            'order' => $this->header($order, $user),
            'actions' => $this->actions($order, $user),
            'banners' => $this->banners($order, $user, $shortage, $unmapped->isNotEmpty()),
            'sku_mapping' => $unmapped->isNotEmpty() ? $this->skuMapping($order, $user, $unmapped) : null,
            'steps' => $this->steps($order),
            'shipment' => $this->shipment($order, $user),
            'info' => $this->info($order, $user),
            'items' => [
                'show_availability' => $draft,
                'show_picks' => $showPicks,
                'rows' => $this->items($order, $availability, $bundleAvailability),
                'total_qty' => (int) $order->items->sum('qty'),
                'subtotal' => $order->subtotal(),
                'discount' => (float) $order->discount,
                'shipping_fee' => (float) $order->shipping_fee,
                'grand_total' => $order->grandTotal(),
            ],
            'ship_form' => $this->shipForm($order, $user),
            'shopee_income' => $order->shopee_income && $user->can('sales.income') ? $this->shopeeIncome($order) : null,
            'tiktok_payment' => $order->tiktok_payment && $user->can('sales.income') ? $this->tiktokPayment($order) : null,
            'hint' => $this->hint($order),
            'returns' => $order->returns->map(fn (SalesReturn $return) => [
                'id' => $return->id,
                'number' => $return->number,
                'date' => $return->return_date->format('d/m/Y'),
                'good' => (int) $return->items->sum('qty_good'),
                'damaged' => (int) $return->items->sum('qty_damaged'),
                'missing' => (int) $return->items->sum('qty_missing'),
                'status' => $return->isDraft() ? 'draft' : 'received',
                'status_label' => SalesReturn::STATUSES[$return->isDraft() ? 'draft' : 'received']['label'],
                'status_hint' => SalesReturn::STATUSES[$return->isDraft() ? 'draft' : 'received']['hint'],
                'url' => $user->can('returns.view') ? route('sales.returns.show', $return) : null,
            ])->values(),
            'history' => $this->history($order, $user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function header(SalesOrder $order, User $user): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'external_number' => $order->external_number,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'status_hint' => SalesOrder::STATUSES[$order->status]['hint'] ?? null,
            'platform' => $order->marketplacePlatform(),
            'is_marketplace' => $order->isMarketplace(),
            'is_outbound' => $order->isOutbound(),
            'is_self_pickup' => $order->isSelfPickup(),
            'customer_name' => $order->customer_name,
            'channel' => $order->channel_name,
            'description' => $order->isOutbound()
                ? 'Barang Keluar Manual · '.$order->outboundPurposeLabel().' · untuk '.$order->customer_name
                : 'Pesanan '.$order->customer_name.($order->channel_name ? ' · '.$order->channel_name : ''),
            'list_url' => Frontend::url('sales.orders.index', $order->isOutbound() ? ['kind' => 'outbound'] : []),
            'blade_url' => route('sales.orders.show', $order),
        ];
    }

    /**
     * Tombol di kepala halaman, hanya yang boleh dipakai user ini (urutan sama dengan Blade).
     *
     * @return array<string, mixed>
     */
    private function actions(SalesOrder $order, User $user): array
    {
        $reserving = $order->hasStatus(...SalesOrder::RESERVING);
        $fulfill = $user->can('sales.fulfill');

        $next = null;
        if ($fulfill) {
            if ($order->hasStatus('confirmed') && ! $order->marketplaceCancelPending()) {
                $next = ['kind' => 'picking', 'label' => 'Picking', 'url' => route('sales.orders.picking', $order)];
            } elseif ($order->hasStatus('picking')) {
                $next = ['kind' => 'qc', 'label' => 'QC Scan', 'url' => Frontend::url('sales.qc.show', $order)];
            } elseif ($order->hasStatus('packed') && $order->isSelfPickup()) {
                $next = ['kind' => 'hand_to_customer', 'label' => 'Serahkan ke Pembeli', 'url' => route('api.sales.orders.hand-to-customer', $order),
                    'confirm' => "Barang diserahkan ke {$order->customer_name}. Stok keluar dari bin hasil picking dan pesanan selesai."];
            } elseif ($order->hasStatus('packed')) {
                $next = ['kind' => 'handover', 'label' => 'Serah Terima', 'url' => route('sales.handovers.index')];
            }
        }

        return [
            'resync' => $order->isMarketplace() && ! $order->hasStatus('cancelled') && $user->can('sales.confirm') ? [
                'url' => route('api.sales.orders.resync', $order),
                'confirm' => $order->hasStatus('draft')
                    ? 'Data pesanan ditarik ulang dari marketplace dan SKU dicocokkan lagi dengan produk Optima. Bila semua SKU sudah terhubung dan stok cukup, pesanan langsung dikonfirmasi (stok dicadangkan). Perubahan manual di baris draft ini akan diganti.'
                    : 'Status, resi dan data pesanan ditarik ulang dari marketplace.',
            ] : null,
            'cancel' => $order->isCancellable() && $user->can('sales.cancel') ? route('api.sales.orders.cancel', $order) : null,
            'delete' => $order->hasStatus('draft') && $user->can('sales.delete') ? route('api.sales.orders.destroy', $order) : null,
            'edit' => $order->hasStatus('draft') && $user->can('sales.create') ? route('sales.orders.edit', $order) : null,
            'confirm' => $order->hasStatus('draft') && $user->can('sales.confirm') ? route('api.sales.orders.confirm', $order) : null,
            'reopen' => $reserving && $user->can('sales.confirm') ? route('api.sales.orders.reopen', $order) : null,
            'pick_list' => $reserving ? route('sales.orders.pick-list', $order) : null,
            'shipping_label' => $fulfill && $order->hasShippingLabel() ? route('sales.orders.shipping-label', $order) : null,
            'shipment' => $fulfill && $order->canArrangeShipment() ? [
                'url' => route('sales.orders.shipment', $order),
                'label' => $order->isShipmentArranged() ? 'Ubah Pengiriman' : 'Atur Pengiriman',
                'primary' => ! $order->isShipmentArranged() && $order->hasStatus('confirmed'),
            ] : null,
            'next' => $next,
            'return_create' => $order->hasStatus('shipped') && $user->can('returns.create') ? route('sales.returns.create', ['order' => $order->id]) : null,
        ];
    }

    /**
     * Peringatan di atas halaman: terlewat QC, QC ditahan, substitusi, hitung manual,
     * pengajuan batal pembeli, status marketplace, kekurangan stok, dibatalkan, paket siap.
     *
     * @return array<string, mixed>
     */
    private function banners(SalesOrder $order, User $user, Collection $shortage, bool $hasMappingCard): array
    {
        $platform = $order->isTiktok() ? 'TikTok' : 'Shopee';

        $qcSkip = null;
        if ($order->skippedQc()) {
            $qcSkip = [
                'checked' => (bool) $order->qc_skip_checked_at,
                'platform' => $platform,
                'shipped_at' => $order->shipped_at?->translatedFormat('d M Y H:i'),
                'checker' => $order->qcSkipChecker?->name,
                'checked_at' => $order->qc_skip_checked_at?->translatedFormat('d M Y H:i'),
                'note' => $order->qc_skip_note,
                'check_url' => ! $order->qc_skip_checked_at && $user->can('sales.skip_scan') ? route('api.sales.orders.qc-skip-check', $order) : null,
                'adjustment_url' => $user->can('adjustments.create') ? route('inventory.adjustments.create', ['warehouse' => $order->warehouse_id]) : null,
            ];
        }

        $marketplace = null;
        if ($order->isMarketplace()) {
            $shipped = $order->isTiktok() ? $order->tiktok_shipped_at : $order->shopee_shipped_at;
            $awaiting = $order->isTiktok() ? $order->tiktokAwaitingCourierScan() : $order->awaitingCourierScan();
            $synced = $order->marketplaceSyncedAt();
            $error = $order->isTiktok() ? $order->tiktok_sync_error : $order->shopee_sync_error;
            $unmapped = $order->hasStatus('draft') && $order->unmapped_skus !== null;

            $parts = [];
            if ($order->isTiktok() && $order->tiktok_ship_by && ! $order->hasStatus('shipped', 'cancelled')) {
                $parts[] = 'siap kirim sebelum '.$order->tiktok_ship_by->format('d/m/Y H:i');
            }
            if ($shipped) {
                $parts[] = 'diterima kurir '.$shipped->translatedFormat('d M Y H:i');
            } elseif ($awaiting) {
                $parts[] = 'belum discan kurir (serah terima '.$order->shipped_at?->diffForHumans().')';
            }
            if ($order->shipped_automatically) {
                $parts[] = 'dikirim otomatis mengikuti status '.$platform;
            }
            if ($synced) {
                $parts[] = 'disinkron '.$synced->diffForHumans();
            }

            $marketplace = [
                'platform' => $order->marketplacePlatform(),
                'platform_label' => $platform,
                'external_number' => $order->external_number,
                'status_label' => ($order->isTiktok() ? $order->tiktokStatusLabel() : $order->shopeeStatusLabel()) ?? '—',
                'parts' => $parts,
                'sync_error' => $error,
                'unmapped' => $error && $unmapped ? [
                    'mapping_url' => $user->can($order->marketplacePlatform().'.view')
                        ? route($order->marketplacePlatform().'.mappings.index', ['shop' => $order->isTiktok() ? $order->tiktok_shop_id : $order->shopee_shop_id, 'status' => 'unmapped'])
                        : null,
                    'has_card' => $hasMappingCard,
                ] : null,
                'arrange_hint' => $order->isTiktok() && ! $error && $order->hasStatus('confirmed', 'picking', 'packed') && ! $order->tiktokShipmentArranged(),
            ];
        }

        $cancelRequest = null;
        if ($order->isMarketplace() && ! $order->hasStatus('shipped', 'cancelled') && $order->marketplaceCancelPending()) {
            $cancelRequest = [
                'platform' => $platform,
                'requested' => $order->cancelRequested(),
                'hold' => match ($order->status) {
                    'packed' => 'Paket sudah dikemas: jangan diserahkan ke kurir.',
                    'picking' => 'Barang sudah diambil: jangan dikemas.',
                    default => 'Jangan di-picking dulu.',
                },
                'restock' => $order->restockReminder(),
            ];
        }

        return [
            'qc_skip' => $qcSkip,
            'qc_hold' => $order->hasStatus('picking') && $order->isQcHeld() ? [
                'reason' => $order->qc_hold_reason,
                'by' => $order->qcHolder?->name ?? '—',
                'at' => $order->qc_held_at?->translatedFormat('d M Y H:i'),
                'qc_url' => $user->can('sales.fulfill') ? Frontend::url('sales.qc.show', $order) : null,
            ] : null,
            'substitutions' => $order->qcSubstitutions->map(fn ($s) => [
                'qty' => (int) $s->qty,
                'from' => $s->fromVariant?->sku,
                'to' => $s->toVariant?->sku,
                'reason' => $s->reason,
                'user' => $s->user?->name ?? '—',
                'at' => $s->created_at->format('d/m H:i'),
            ])->values(),
            'manual_counts' => $order->qcManualCounts->map(fn ($m) => [
                'qty' => (int) $m->qty,
                'sku' => $m->variant?->sku,
                'reason' => $m->reason,
                'user' => $m->user?->name ?? '—',
                'source' => $m->sourceLabel(),
                'at' => $m->created_at->format('d/m H:i'),
            ])->values(),
            'cancel_request' => $cancelRequest,
            'marketplace' => $marketplace,
            'shortage' => $shortage->isNotEmpty() ? [
                'warehouse' => $order->warehouse->code,
                'items' => $shortage->map(fn ($row) => $row['sku'].' kurang '.$row['short'])->values(),
                'transfers_url' => $user->can('inventory.view') ? route('inventory.transfers.index') : null,
            ] : null,
            'cancelled' => $order->hasStatus('cancelled') ? [
                'at' => $order->cancelled_at?->format('d/m/Y H:i'),
                'reason' => $order->cancel_reason,
            ] : null,
            'packed' => $order->hasStatus('packed') && ! $order->isSelfPickup() && $user->can('sales.fulfill') ? [
                'handover_url' => route('sales.handovers.index'),
            ] : null,
        ];
    }

    /**
     * Kartu "SKU marketplace belum terhubung" dengan saran produk mirip dan pencarian.
     *
     * @return array<string, mixed>
     */
    private function skuMapping(SalesOrder $order, User $user, Collection $unmapped): array
    {
        $platform = $unmapped->first()['platform'];

        return [
            'platform' => $platform,
            'platform_label' => $platform === 'shopee' ? 'Shopee' : 'TikTok',
            'can_map' => $user->can($platform.'.mapping'),
            'map_url' => route('api.sales.orders.map-sku', $order),
            'lookup_url' => route('api.sales.orders.sku-targets', $order),
            'rows' => $unmapped->map(fn (array $row) => [
                'mapping_id' => $row['mapping']->id,
                'sku' => $row['sku'] ?: 'Tanpa SKU',
                'name' => $row['name'] ?? '—',
                'variation' => $row['variation'] ?: null,
                'qty' => (int) $row['qty'],
                'suggestions' => collect($row['suggestions'])->map(fn (array $s) => ['target' => $s['target'], 'label' => $s['label']])->values(),
                'create_product_url' => $user->can('products.create')
                    ? route('master.products.create', ['sku' => $row['sku'], 'name' => trim(($row['name'] ?? '').($row['variation'] ? ' '.$row['variation'] : '')), 'return_order' => $order->id])
                    : null,
            ])->values(),
        ];
    }

    /**
     * @return list<array{key: string, label: string, state: string}>|null
     */
    private function steps(SalesOrder $order): ?array
    {
        if ($order->hasStatus('cancelled')) {
            return null;
        }

        $keys = array_keys(self::STEPS);
        $current = array_search($order->status, $keys, true);
        $shipped = $order->hasStatus('shipped');

        return collect(self::STEPS)->map(fn (string $label, string $key) => [
            'key' => $key,
            'label' => $label,
            'state' => match (true) {
                $shipped, array_search($key, $keys, true) < $current => 'done',
                $key === $order->status => 'current',
                default => 'todo',
            },
        ])->values()->all();
    }

    /**
     * Kartu pengaturan pengiriman (cara kirim, jadwal / resi, jejak QC & serah terima).
     *
     * @return array<string, mixed>|null
     */
    private function shipment(SalesOrder $order, User $user): ?array
    {
        if (! $order->shipmentAlreadyArranged() && ! $order->shipment_handover_id) {
            return null;
        }

        $platform = $order->isTiktok() ? 'TikTok' : 'Shopee';
        $deadline = $order->shipByDeadline();

        return [
            'method' => $order->shipping_method,
            'method_label' => $order->shippingMethodLabel() ?? 'Diatur di '.($order->isTiktok() ? 'TikTok Seller Center' : 'Shopee Seller Centre'),
            'arranged' => $order->shipment_arranged_at ? ($order->arranger?->name ?? 'Sistem').' · '.$order->shipment_arranged_at->format('d/m/Y H:i') : null,
            'detail' => match ($order->shipping_method) {
                'pickup' => ['label' => 'Jadwal & Alamat Pickup', 'value' => $order->pickup_slot ?? $order->pickup_at?->translatedFormat('l, d M Y H:i') ?? '—', 'note' => $order->pickup_address, 'mono' => false],
                'dropoff' => ['label' => 'Lokasi Drop Off', 'value' => $order->dropoff_point ?? '—', 'note' => null, 'mono' => false],
                default => ['label' => 'Resi', 'value' => $order->tracking_number ?? 'Menunggu resi dari '.$platform, 'note' => null, 'mono' => true],
            },
            'deadline' => $deadline ? [
                'label' => ($deadline->isPast() ? 'Lewat batas kirim ' : 'Batas kirim ').$platform.' '.$deadline->format('d/m/Y H:i'),
                'past' => $deadline->isPast(),
            ] : null,
            'label_print' => $order->shipping_label_printed_at
                ? 'dicetak '.$order->shipping_label_printed_at->format('d/m H:i').($order->shipping_label_print_count > 1 ? ' ('.$order->shipping_label_print_count.'x)' : '')
                : 'belum dicetak',
            'qc_checker' => $order->qc_checked_by ? $order->qcChecker?->name : null,
            'packing_photo_url' => $order->packing_photo_path ? Storage::disk('public')->url($order->packing_photo_path) : null,
            'handover' => $order->handover ? [
                'number' => $order->handover->number,
                'url' => $user->can('sales.fulfill') ? route('sales.handovers.show', $order->handover) : null,
            ] : null,
        ];
    }

    /**
     * Kotak info pesanan (status, tanggal, saluran, gudang, pembeli, alamat, pembayaran, kurir, dibuat, riwayat status, mutasi, catatan).
     *
     * @return array<string, mixed>
     */
    private function info(SalesOrder $order, User $user): array
    {
        $timeline = [];
        foreach (['confirmed_at' => 'Dikonfirmasi', 'picking_at' => 'Sedang Diambil', 'packed_at' => 'Dikemas', 'shipped_at' => 'Dikirim'] as $field => $label) {
            if ($order->{$field}) {
                $timeline[] = ['label' => $label, 'at' => $order->{$field}->format('d/m/Y H:i')];
            }
        }

        return [
            'order_date' => $order->order_date->translatedFormat('d F Y'),
            'channel' => $order->channel_name,
            'external_number' => $order->external_number,
            'warehouse' => ['code' => $order->warehouse->code, 'name' => $order->warehouse->name],
            'outbound_purpose' => $order->isOutbound() ? $order->outboundPurposeLabel() : null,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'shipping_address' => $order->shipping_address,
            'payment' => $order->isOutbound() ? null : [
                'method' => $order->paymentMethodLabel(),
                'status' => $order->payment_status,
                'status_label' => $order->paymentStatusLabel(),
            ],
            'delivery' => [
                'self_pickup' => $order->isSelfPickup(),
                'courier' => $order->courier?->name,
                'service' => $order->courier_service,
                'tracking_number' => $order->tracking_number,
                'tracking_url' => $order->trackingUrl(),
            ],
            'creator' => $order->creator?->name,
            'created_at' => $order->created_at->format('d/m/Y H:i'),
            'timeline' => $timeline,
            'movement' => $order->movement ? [
                'number' => $order->movement->number,
                'url' => $user->can('inventory.view') ? route('inventory.movements.show', $order->movement) : null,
            ] : null,
            'notes' => $order->notes,
        ];
    }

    /**
     * Baris barang: barang lepas, lalu tiap paket diikuti isinya (seperti tabel di Blade).
     *
     * @return list<array<string, mixed>>
     */
    private function items(SalesOrder $order, Collection $availability, Collection $bundleAvailability): array
    {
        $rows = [];
        $line = 0;
        $draft = $order->hasStatus('draft');

        $item = function (SalesOrderItem $item, ?int $number) use ($order, $availability, $draft): array {
            $component = $item->sales_order_bundle_id !== null;
            $available = $draft ? (int) ($availability[$item->product_variant_id]['sellable'] ?? 0) : null;
            $needed = (int) $order->items->where('product_variant_id', $item->product_variant_id)->sum('qty');

            return [
                'key' => 'item-'.$item->id,
                'number' => $number,
                'kind' => $component ? 'component' : 'item',
                'sku' => $item->variant->sku,
                'product' => $item->variant->product->name,
                'variant' => $item->variant->name,
                'qty' => (int) $item->qty,
                'unit' => $item->variant->product->unit->code,
                'per_bundle' => $component ? (int) $item->bundle_component_qty : null,
                'available' => $available,
                'short' => $draft && $available < $needed,
                'picks' => $item->picks->map(fn ($pick) => ['location' => $pick->location?->code, 'qty' => (int) $pick->qty])->values(),
                'price' => $component ? null : (float) $item->price,
                'subtotal' => $component ? null : (float) ($item->qty * $item->price),
                'notes' => $component ? 'Isi paket' : $item->notes,
            ];
        };

        foreach ($order->items->whereNull('sales_order_bundle_id') as $row) {
            $rows[] = $item($row, ++$line);
        }

        foreach ($order->bundles as $bundleLine) {
            $possible = $draft ? (int) ($bundleAvailability[$bundleLine->bundle_id] ?? 0) : null;
            $rows[] = [
                'key' => 'bundle-'.$bundleLine->id,
                'number' => ++$line,
                'kind' => 'bundle',
                'sku' => $bundleLine->bundle->sku,
                'product' => $bundleLine->bundle->name,
                'variant' => null,
                'qty' => (int) $bundleLine->qty,
                'unit' => 'paket',
                'per_bundle' => null,
                'available' => $possible,
                'short' => $draft && $possible < $bundleLine->qty,
                'picks' => [],
                'price' => (float) $bundleLine->price,
                'subtotal' => (float) ($bundleLine->qty * $bundleLine->price),
                'notes' => $bundleLine->notes,
            ];
            foreach ($order->items->where('sales_order_bundle_id', $bundleLine->id) as $row) {
                $rows[] = $item($row, null);
            }
        }

        return $rows;
    }

    /**
     * Form "Kirim tanpa Serah Terima" (cadangan bila scan tidak bisa dipakai).
     *
     * @return array<string, mixed>|null
     */
    private function shipForm(SalesOrder $order, User $user): ?array
    {
        if (! $order->hasStatus('packed') || $order->isSelfPickup() || ! $user->can('sales.skip_scan')) {
            return null;
        }

        return [
            'url' => route('api.sales.orders.ship', $order),
            'couriers' => Courier::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($order->courier_id, fn ($q) => $q->orWhere('id', $order->courier_id)))
                ->orderBy('name')
                ->get(['id', 'name']),
            'courier_id' => $order->courier_id,
            'courier_service' => $order->courier_service,
            'tracking_number' => $order->tracking_number,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shopeeIncome(SalesOrder $order): array
    {
        $income = $order->shopee_income;

        return [
            'final' => (bool) $order->shopee_income_final,
            'sections' => collect(ShopeeIncome::sections($income))->map(fn (array $rows, string $title) => ['title' => $title, 'rows' => $rows])->values(),
            'escrow' => (float) ($order->shopee_escrow_amount ?? 0),
            'fees' => ShopeeIncome::fees($income),
            'synced_at' => $order->shopee_income_synced_at?->diffForHumans(),
            'items' => collect($income['items'] ?? [])->map(fn (array $item) => [
                'name' => $item['item_name'] ?? 'Item '.($item['item_id'] ?? ''),
                'sku' => $item['model_sku'] ?? $item['item_sku'] ?? '',
                'model' => filled($item['model_name'] ?? null) ? $item['model_name'] : null,
                'voucher' => (float) ($item['discount_from_voucher_seller'] ?? 0) + (float) ($item['discount_from_voucher_shopee'] ?? 0),
                'qty' => (int) ($item['quantity_purchased'] ?? 1),
                'original_price' => (float) ($item['original_price'] ?? 0),
                'discounted_price' => (float) ($item['discounted_price'] ?? $item['original_price'] ?? 0),
            ])->values(),
            'funded' => ShopeeIncome::shopeeFunded($income),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tiktokPayment(SalesOrder $order): array
    {
        $payment = $order->tiktok_payment;
        $labels = [
            'original_total_product_price' => ['Harga asli produk', 1],
            'seller_discount' => ['Diskon penjual', -1],
            'platform_discount' => ['Diskon dari TikTok', -1],
            'sub_total' => ['Subtotal produk', 1],
            'original_shipping_fee' => ['Ongkir asli', 1],
            'shipping_fee_seller_discount' => ['Subsidi ongkir dari penjual', -1],
            'shipping_fee_platform_discount' => ['Subsidi ongkir dari TikTok', -1],
            'shipping_fee' => ['Ongkir dibayar pembeli', 1],
            'tax' => ['Pajak', 1],
            'total_amount' => ['Total dibayar pembeli', 1],
        ];
        $totals = ['sub_total', 'total_amount'];

        $rows = [];
        foreach ($labels as $key => [$label, $sign]) {
            if (! isset($payment[$key]) || ((float) $payment[$key] == 0 && ! in_array($key, $totals, true))) {
                continue;
            }
            $rows[] = ['label' => $label, 'amount' => (float) $payment[$key] * ($sign < 0 ? -1 : 1), 'total' => in_array($key, $totals, true)];
        }

        return ['currency' => $payment['currency'] ?? 'IDR', 'rows' => $rows];
    }

    private function hint(SalesOrder $order): string
    {
        if ($order->isSelfPickup() && $order->hasStatus('confirmed', 'picking', 'packed', 'shipped')) {
            return match ($order->status) {
                'confirmed' => 'Stok sudah dicadangkan. Diambil pembeli: tidak perlu atur pengiriman atau resi. Cetak picking list lalu klik Picking.',
                'picking' => 'Barang sudah diambil dari bin. Cek barang lewat QC Scan (scan nomor SO lalu tiap barang) sebelum diserahkan.',
                'packed' => 'Barang siap. Klik Serahkan ke Pembeli saat pembeli mengambil; stok keluar dari gudang.',
                default => 'Barang sudah diserahkan ke pembeli dan stok sudah keluar lewat mutasi Barang Keluar.',
            };
        }

        return match ($order->status) {
            'draft' => 'Stok belum dicadangkan. Klik Konfirmasi bila barang siap diproses.',
            'confirmed' => 'Stok sudah dicadangkan. Atur pengiriman (pickup / drop off) dan cetak resi, lalu cetak picking list dan klik Picking.',
            'picking' => 'Barang sudah diambil dari bin. Lakukan QC Scan: scan resi lalu scan tiap barang sebelum paket ditutup.',
            'packed' => 'Paket lolos QC. Scan resinya di Serah Terima saat diserahkan ke kurir; stok keluar dari gudang.',
            'shipped' => 'Pesanan sudah dikirim dan stok sudah keluar lewat mutasi Barang Keluar.',
            default => 'Pesanan dibatalkan; cadangan stok sudah dilepas.',
        };
    }

    /**
     * Riwayat perubahan (x-activity.history): 30 terakhir + tautan "Lihat semua".
     *
     * @return array<string, mixed>
     */
    private function history(SalesOrder $order, User $user): array
    {
        $logs = $order->activityLogs()->with('user:id,name')->limit(self::HISTORY_LIMIT + 1)->get();
        $more = $logs->count() > self::HISTORY_LIMIT;

        return [
            'more_url' => $more && $user->can('activity.view') ? route('admin.activity.index', ['search' => Activity::label($order)]) : null,
            'logs' => $logs->take(self::HISTORY_LIMIT)->map(fn ($log) => [
                'id' => $log->id,
                'event' => $log->event,
                'event_label' => $log->eventLabel(),
                'description' => $log->description,
                'user' => $log->user?->name ?? $log->user_name ?? 'Sistem',
                'at' => $log->created_at->format('d/m/Y H:i'),
                'at_full' => $log->created_at->format('d/m/Y H:i:s'),
                'changes' => $log->hasDiff() ? $log->diffRows() : [],
            ])->values(),
        ];
    }
}
