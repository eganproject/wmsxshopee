<?php

namespace App\Support\Sales;

use App\Models\SalesOrder;
use App\Models\User;
use App\Support\Frontend;

/**
 * Satu baris daftar Pesanan untuk frontend Next.js. Isinya mengikuti komponen Blade
 * x-sales.order-lines, shipment-status, label-print-status, status-badge dan
 * marketplace-status supaya tampilan baru dan lama menampilkan hal yang sama.
 */
class OrderRow
{
    /** Jumlah SKU yang langsung tampil; sisanya di balik "+N SKU lainnya". */
    public const LINE_LIMIT = 3;

    /**
     * @return array<string, mixed>
     */
    public static function toArray(SalesOrder $order, User $user, bool $qcFilter = false): array
    {
        $syncError = $order->shopee_sync_error ?? $order->tiktok_sync_error;
        $unmapped = $order->hasStatus('draft') && $order->unmapped_skus !== null;
        $deadline = $order->shipByDeadline();
        $syncIssue = $order->syncIssue();
        $completed = $order->completedTime();
        $qcUnchecked = $order->needsQcSkipCheck();
        $showUrl = Frontend::url('sales.orders.show', $order);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'external_number' => $order->external_number,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'platform' => $order->marketplacePlatform(),
            'is_marketplace' => $order->isMarketplace(),
            'channel' => $order->channel_name ?? ($order->isOutbound() ? 'Barang Keluar' : 'Manual'),
            'warehouse' => ['code' => $order->warehouse->code, 'name' => $order->warehouse->name],
            'outbound_purpose' => $order->isOutbound() ? $order->outboundPurposeLabel() : null,
            'created_at' => $order->createdTime()->format('d/m/Y H:i'),
            'completed_at' => $completed?->format('d/m/Y H:i'),
            'qc' => [
                'unchecked' => $qcUnchecked,
                'checked' => ! $qcUnchecked && $qcFilter && $order->skippedQc(),
                'note' => $order->qc_skip_note,
            ],
            'sync_error' => $syncError ? [
                'message' => $syncError,
                'unmapped' => $unmapped,
                'url' => $showUrl.($unmapped ? '#sku-mapping' : ''),
            ] : null,
            'sync_issue' => $syncIssue,
            'lines' => self::lines($order),
            'shipment' => self::shipment($order),
            'courier' => ! $order->isSelfPickup() && ($order->courier || $order->tracking_number) ? [
                'name' => $order->courier?->name,
                'service' => $order->courier && $order->courier_service ? $order->courier_service : null,
                'speed' => ($speed = $order->deliverySpeed()) ? SalesOrder::DELIVERY_SPEEDS[$speed]['label'] : null,
                'tracking_number' => $order->tracking_number,
            ] : null,
            'label_print' => self::labelPrint($order),
            'deadline' => $deadline ? [
                'at' => $deadline->format('d/m H:i'),
                'state' => $deadline->isPast() ? 'past' : ($deadline->lte(now()->addDay()) ? 'soon' : 'later'),
            ] : null,
            'marketplace' => self::marketplace($order, $syncIssue, $qcFilter),
            'bulk' => [
                'arrange' => $order->canBulkArrangeShipment(),
                'arranged' => $order->shipmentAlreadyArranged(),
                'manual' => ! $order->isMarketplace() && $order->canArrangeShipment(),
                'label' => $order->hasShippingLabel(),
                'reprint' => $order->hasShippingLabel() && $order->isLabelPrinted(),
                'pick' => $order->canBulkPick(),
                'picklist' => $order->hasStatus(...SalesOrder::RESERVING),
                'invoice' => ! $order->isMarketplace() && ! $order->hasStatus('cancelled'),
                'qc' => $qcUnchecked,
            ],
            'actions' => [
                'show' => $showUrl,
                'edit' => $order->isEditable() && $user->can('sales.create') ? Frontend::url('sales.orders.edit', $order) : null,
                'shipment' => $user->can('sales.fulfill') && $order->canArrangeShipment() && ! ($order->isMarketplace() && $order->shipmentAlreadyArranged())
                    ? ['url' => Frontend::url('sales.orders.shipment', $order), 'label' => $order->isShipmentArranged() ? 'Ubah pengiriman' : 'Atur pengiriman']
                    : null,
                'pick_list' => $order->hasStatus(...SalesOrder::RESERVING) ? route('sales.orders.pick-list', $order) : null,
                'resync' => $order->isMarketplace() && $user->can('sales.confirm') ? [
                    'url' => route('api.sales.orders.resync', $order),
                    'confirm' => $order->hasStatus('draft')
                        ? 'Data pesanan ditarik ulang dari marketplace dan SKU dicocokkan lagi. Bila semua SKU terhubung dan stok cukup, pesanan langsung dikonfirmasi.'
                        : 'Status, resi dan data pesanan ditarik ulang dari marketplace.',
                ] : null,
                'history' => route('api.sales.orders.history', $order),
            ],
        ];
    }

    /**
     * @return list<array{sku: string, name: string, qty: ?int, tag: ?string}>
     */
    private static function lines(SalesOrder $order): array
    {
        $lines = [];
        foreach ($order->looseItems as $item) {
            $lines[] = [
                'sku' => $item->variant?->sku ?? '—',
                'name' => trim(($item->variant?->product?->name ?? '').($item->variant?->name ? ' · '.$item->variant->name : '')),
                'qty' => (int) $item->qty,
                'tag' => null,
            ];
        }
        foreach ($order->bundles as $line) {
            $lines[] = ['sku' => $line->bundle?->sku ?? '—', 'name' => $line->bundle?->name ?? '', 'qty' => (int) $line->qty, 'tag' => 'paket'];
        }
        if ($order->hasStatus('draft')) {
            foreach ($order->unmapped_skus ?? [] as $sku) {
                $lines[] = ['sku' => $sku ?: 'Tanpa SKU', 'name' => 'SKU marketplace belum terhubung ke produk', 'qty' => null, 'tag' => 'unmapped'];
            }
        }

        return $lines;
    }

    /**
     * Badge pengaturan pengiriman (x-sales.shipment-status).
     *
     * @return array{kind: string, label: string, tone: string, title: ?string, when: ?string}|null
     */
    private static function shipment(SalesOrder $order): ?array
    {
        if ($order->isSelfPickup()) {
            return ['kind' => 'self_pickup', 'label' => 'Diambil pembeli', 'tone' => 'slate', 'title' => 'Pembeli mengambil sendiri di gudang / toko, jadi tidak perlu kurir, resi maupun serah terima.', 'when' => null];
        }

        if ($order->shippingMethodLabel()) {
            $done = $order->hasStatus('shipped', 'cancelled');
            $meta = SalesOrder::SHIPPING_METHODS[$order->shipping_method];
            $when = $order->shipping_method === 'pickup' && $order->pickup_at ? $order->pickup_at->translatedFormat('D d/m H:i') : null;

            return [
                'kind' => $order->shipping_method,
                'label' => $meta['label'].($done ? '' : ' diatur'),
                'tone' => $done ? 'slate' : 'sky',
                'title' => $order->shipping_method === 'pickup' ? ($order->pickup_slot ?? $when) : $order->dropoff_point,
                'when' => $when && ! $done ? 'Jemput '.$when : null,
            ];
        }

        if ($order->shipmentAlreadyArranged() && ! $order->hasStatus('shipped', 'cancelled')) {
            $platform = $order->isShopee() ? 'Shopee' : ($order->isTiktok() ? 'TikTok' : null);
            $own = $order->isShipmentArranged() || ! $platform;

            return [
                'kind' => 'arranged',
                'label' => $own ? 'Pengiriman diatur' : 'Diatur di '.$platform,
                'tone' => 'sky',
                'title' => $own ? 'Pengiriman sudah diatur' : 'Pengiriman diatur langsung di Seller Center '.$platform,
                'when' => null,
            ];
        }

        if ($order->canArrangeShipment()) {
            return ['kind' => 'unarranged', 'label' => 'Belum diatur', 'tone' => 'amber', 'title' => 'Cara serah paket ke kurir (pickup atau drop off) belum dipilih, jadi resi belum terbit. Klik ikon Atur pengiriman di baris pesanan ini.', 'when' => null];
        }

        return null;
    }

    /**
     * Status cetak label resi (x-sales.label-print-status).
     *
     * @return array{printed: bool, label: string, title: string}|null
     */
    private static function labelPrint(SalesOrder $order): ?array
    {
        if ($order->isLabelPrinted()) {
            $times = (int) $order->shipping_label_print_count;

            return [
                'printed' => true,
                'label' => 'Resi dicetak '.$order->shipping_label_printed_at->format('d/m H:i').($times > 1 ? ' · '.$times.'x' : ''),
                'title' => 'Label resi terakhir dicetak '.$order->shipping_label_printed_at->translatedFormat('d M Y H:i').($times > 1 ? ', sudah '.$times.' kali dicetak' : '').'.',
            ];
        }

        if ($order->hasShippingLabel() && $order->hasStatus(...SalesOrder::RESERVING)) {
            return ['printed' => false, 'label' => 'Belum cetak resi', 'title' => 'Pengiriman sudah diatur dan label resi siap, tapi belum pernah dicetak dari Optima. Centang pesanan lalu klik Cetak Resi.'];
        }

        return null;
    }

    /**
     * Status di marketplace (x-sales.marketplace-status).
     *
     * @return array<string, mixed>|null
     */
    private static function marketplace(SalesOrder $order, ?string $issue, bool $showQcChecked): ?array
    {
        $platform = $order->marketplacePlatform();
        if (! $platform) {
            return null;
        }

        $key = $order->marketplaceStatus();
        $platformName = $platform === 'shopee' ? 'Shopee' : 'TikTok Shop';
        $raw = $order->marketplaceRawStatus();
        $syncedAt = $order->marketplaceSyncedAt();
        $courierAt = $order->shopee_shipped_at ?? $order->tiktok_shipped_at;

        $note = null;
        if ($issue) {
            $note = ['tone' => 'rose', 'text' => $issue, 'title' => null];
        } elseif ($order->status === 'shipped' && $courierAt) {
            $note = ['tone' => 'emerald', 'text' => 'Diterima kurir '.$courierAt->format('d/m H:i'), 'title' => 'Marketplace melaporkan paket sudah di tangan kurir.'];
        } elseif ($order->awaitingCourierScan() || $order->tiktokAwaitingCourierScan()) {
            $note = ['tone' => 'amber', 'text' => 'Belum discan kurir', 'title' => 'Paket sudah diserahkan '.$order->shipped_at?->diffForHumans().', tapi marketplace belum mencatat scan kurir. Bila lebih dari sehari, cek ke kurir apakah paket sudah benar diterima.'];
        }

        return [
            'platform' => $platform,
            'platform_name' => $platformName,
            'label' => $order->marketplaceStatusLabel(),
            'color' => SalesOrder::MARKETPLACE_STATUSES[$key]['color'] ?? 'slate',
            'hint' => ($raw ? 'Status di '.$platformName.': '.($platform === 'shopee' ? $order->shopeeStatusLabel() : $order->tiktokStatusLabel()).'. ' : '')
                .(SalesOrder::MARKETPLACE_STATUSES[$key]['hint'] ?? 'Status pesanan terakhir yang diambil dari '.$platformName.'.')
                .($order->tiktok_cancel_requested ? ' Pembeli mengajukan batal.' : ''),
            'raw' => $raw,
            'synced_at' => $syncedAt?->format('d/m/Y H:i'),
            'synced_ago' => $syncedAt?->diffForHumans(short: true),
            'note' => $note,
            'auto_shipped' => (bool) $order->shipped_automatically,
            'qc' => $order->shipped_automatically
                ? ($order->needsQcSkipCheck() ? 'unchecked' : ($showQcChecked && $order->qc_skip_checked_at ? 'checked' : null))
                : null,
        ];
    }
}
