<?php

namespace App\Services;

use App\Models\QcExemptVariant;
use App\Models\QcManualCount;
use App\Models\SalesOrder;
use App\Models\ScanDuplicateAttempt;
use App\Models\ShipmentHandover;
use App\Models\User;
use App\Support\Activity;
use App\Support\Barcodes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses berbasis scan di gudang:
 *
 *   QC kemas     : scan resi / no. SO -> scan barcode atau SKU tiap barang. Bila semua
 *                  jumlah cocok, pesanan Sedang Diambil -> Sudah Dikemas.
 *   Serah terima : scan resi / no. pesanan saat diserahkan ke kurir / cabang drop off.
 *                  Tiap scan langsung mengirim pesanan (stok keluar) dan otomatis masuk
 *                  manifest harian gudang & kurirnya.
 */
class FulfillmentScan
{
    public function __construct(private readonly SalesOrderService $orders) {}

    /**
     * Barang yang harus di-scan per varian, plus kode paket yang boleh di-scan
     * sekaligus (satu scan paket = semua isinya).
     *
     * @return array{lines: list<array<string, mixed>>, bundles: array<string, array<int, int>>}
     */
    public function expected(SalesOrder $order): array
    {
        $order->loadMissing(['items.variant.product', 'bundles.bundle']);
        $variantIds = $order->items->pluck('product_variant_id')->unique()->values();
        $aliases = Barcodes::aliasMap($variantIds);
        $exempt = QcExemptVariant::whereIn('product_variant_id', $variantIds)->pluck('reason', 'product_variant_id');

        $lines = $order->items->groupBy('product_variant_id')->map(function (Collection $rows) use ($aliases, $exempt) {
            $variant = $rows->first()->variant;

            return [
                'variant_id' => $variant->id,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                // Barcode tambahan (alias) yang juga sah untuk barang ini.
                'aliases' => $aliases[$variant->id] ?? [],
                'name' => trim($variant->product->name.($variant->name ? ' / '.$variant->name : '')),
                'qty' => (int) $rows->sum('qty'),
                // SKU tanpa scan QC (hadiah, bonus, kemasan): otomatis dianggap cocok.
                'exempt' => $exempt->has($variant->id),
                'exempt_reason' => $exempt->get($variant->id),
            ];
        })->values()->all();

        // Isi satu paket diambil dari baris pesanan itu sendiri (isi saat pesanan masuk, termasuk
        // barang pengganti dari Ganti SKU), bukan dari Master Paket yang bisa sudah berubah.
        // Bila isinya tidak lagi sama untuk tiap paket, scan paket dimatikan: barang discan satu per satu.
        $bundles = [];
        foreach ($order->bundles as $line) {
            $components = $order->items->where('sales_order_bundle_id', $line->id)->groupBy('product_variant_id')
                ->map(fn (Collection $rows) => (int) $rows->sum('qty'));
            if ($line->qty < 1 || $components->isEmpty() || $components->contains(fn ($qty) => $qty % $line->qty !== 0)) {
                continue;
            }
            $contents = $components->map(fn ($qty) => intdiv($qty, $line->qty))->all();
            foreach (array_filter([$line->bundle->sku, $line->bundle->barcode]) as $code) {
                $bundles[mb_strtolower($code)] = $contents;
            }
        }

        return ['lines' => $lines, 'bundles' => $bundles];
    }

    /**
     * Selesaikan QC: jumlah hasil scan per varian harus sama persis dengan pesanan.
     *
     * Bagian yang dihitung manual (tombol + / −, tanpa scan barcode) dikirim terpisah di
     * $manual: hanya boleh oleh pemilik izin sales.qc_manual_count, wajib alasan, dan
     * dicatat per barang di qc_manual_counts + log aktivitas supaya bisa diaudit.
     *
     * @param  array<int|string, int|string>  $scanned  product_variant_id => qty (termasuk yang manual)
     * @param  array<int|string, int|string>  $manual  product_variant_id => qty yang dihitung tanpa scan
     *
     * @throws ValidationException
     */
    public function completeQc(SalesOrder $order, array $scanned, ?int $userId, array $manual = [], ?string $manualReason = null, string $source = 'web'): void
    {
        $expected = collect($this->expected($order)['lines'])->keyBy('variant_id');
        $problems = [];
        $manual = collect($manual)->map(fn ($qty) => (int) $qty)->filter(fn ($qty) => $qty > 0);
        $manualReason = trim((string) $manualReason);

        if ($manual->isNotEmpty()) {
            $user = $userId ? User::find($userId) : null;
            if (! $user?->can('sales.qc_manual_count')) {
                throw ValidationException::withMessages(['manual' => 'Anda tidak punya izin menghitung barang tanpa scan. Scan tiap barang, atau Tahan QC bila barcodenya bermasalah.']);
            }
            if ($manualReason === '') {
                throw ValidationException::withMessages(['manual_reason' => 'Isi alasan hitung manual (cth. barcode rusak).']);
            }
            foreach ($manual as $variantId => $qty) {
                $line = $expected->get((int) $variantId);
                if (! $line || $line['exempt']) {
                    throw ValidationException::withMessages(['manual' => "Barang hitung manual (varian #{$variantId}) tidak ada di pesanan."]);
                }
                if ($qty > (int) ($scanned[$variantId] ?? 0)) {
                    throw ValidationException::withMessages(['manual' => "{$line['sku']}: hitung manual {$qty} melebihi jumlah yang dihitung."]);
                }
            }
        }

        if ($order->cancelRequested()) {
            throw ValidationException::withMessages(['scan' => "{$order->number}: pembeli mengajukan pembatalan di ".($order->isTiktok() ? 'TikTok' : 'Shopee').'. Jangan dikemas sampai ada keputusan di Seller Center.']);
        }

        if ($order->isQcHeld()) {
            throw ValidationException::withMessages(['scan' => "QC {$order->number} sedang ditahan: {$order->qc_hold_reason}. Lepas tahan dulu."]);
        }

        foreach ($expected as $variantId => $line) {
            if ($line['exempt']) {
                continue;
            }
            $qty = (int) ($scanned[$variantId] ?? 0);
            if ($qty !== $line['qty']) {
                $problems[] = "{$line['sku']}: di-scan {$qty} dari {$line['qty']}";
            }
        }

        foreach (array_diff(array_map('intval', array_keys(array_filter($scanned))), $expected->keys()->all()) as $variantId) {
            $problems[] = "Ada barang di-scan yang tidak ada di pesanan (varian #{$variantId})";
        }

        if ($problems) {
            throw ValidationException::withMessages(['scan' => 'QC belum cocok. '.implode('; ', $problems).'.']);
        }

        DB::transaction(function () use ($order, $userId, $manual, $manualReason, $source, $expected) {
            $this->orders->pack($order);
            $order->refresh()->update(['qc_checked_by' => $userId]);

            if ($manual->isEmpty()) {
                return;
            }

            $summary = [];
            foreach ($manual as $variantId => $qty) {
                QcManualCount::create([
                    'sales_order_id' => $order->id,
                    'product_variant_id' => (int) $variantId,
                    'qty' => $qty,
                    'reason' => mb_substr($manualReason, 0, 255),
                    'source' => $source,
                    'user_id' => $userId,
                ]);
                $summary[] = "{$qty} × {$expected[(int) $variantId]['sku']}";
            }

            Activity::record('updated', 'sales', "Pesanan {$order->number}: ".implode(', ', $summary).' dihitung manual tanpa scan saat QC', $order,
                [], ['Hitung Manual' => implode(', ', $summary), 'Alasan' => $manualReason, 'Sumber' => QcManualCount::SOURCES[$source] ?? $source]);
        });
    }

    /**
     * Scan resi / no. pesanan di serah terima: kirim pesanan & catat di manifest hari ini.
     *
     * @throws ValidationException
     */
    public function handover(string $code, ?int $userId): SalesOrder
    {
        $order = SalesOrder::findByScan($code);

        if (! $order) {
            throw ValidationException::withMessages(['code' => "Resi / pesanan \"{$code}\" tidak ditemukan."]);
        }

        if ($order->hasStatus('shipped')) {
            ScanDuplicateAttempt::record($order, $code, 'handover', $userId);

            throw ValidationException::withMessages(['code' => "{$order->number} sudah dikirim".($order->handover ? " lewat {$order->handover->number}" : '').'.']);
        }

        if (! $order->hasStatus('packed')) {
            throw ValidationException::withMessages(['code' => "{$order->number} berstatus {$order->statusLabel()}; paket harus lolos QC (Sudah Dikemas) sebelum diserahkan."]);
        }

        if ($order->isSelfPickup()) {
            throw ValidationException::withMessages(['code' => "{$order->number} diambil pembeli, bukan lewat kurir. Serahkan dari halaman pesanannya."]);
        }

        $this->ensureMarketplaceReady($order);

        DB::transaction(function () use ($order, $userId) {
            $handover = ShipmentHandover::forToday($order->warehouse_id, $order->courier_id, $userId);

            $this->orders->ship($order, ['shipment_handover_id' => $handover->id], $userId);
        });

        return $order->refresh();
    }

    /**
     * Paket marketplace boleh keluar gudang hanya bila tidak sedang diajukan batal
     * dan pengirimannya sudah diatur di Shopee / TikTok. Dipakai serah terima scan
     * dan tombol Kirim manual.
     *
     * @throws ValidationException
     */
    public function ensureMarketplaceReady(SalesOrder $order): void
    {
        if ($order->isShopee()) {
            if ($order->shopee_order_status === 'IN_CANCEL' || $order->shopee_order_status === 'CANCELLED') {
                throw ValidationException::withMessages(['code' => "{$order->number}: pembeli mengajukan pembatalan di Shopee. Tahan paket ini."]);
            }
            if (! $order->shopeeShipmentArranged()) {
                throw ValidationException::withMessages(['code' => "{$order->number}: pengiriman belum diatur di Shopee. Atur pickup / drop off dulu."]);
            }
        }

        if ($order->isTiktok()) {
            if ($order->tiktok_order_status === 'CANCELLED') {
                throw ValidationException::withMessages(['code' => "{$order->number}: pesanan dibatalkan di TikTok. Tahan paket ini."]);
            }
            if ($order->tiktok_cancel_requested) {
                throw ValidationException::withMessages(['code' => "{$order->number}: pembeli mengajukan pembatalan di TikTok. Tahan paket ini."]);
            }
            if (! $order->tiktokShipmentArranged()) {
                throw ValidationException::withMessages(['code' => "{$order->number}: pengiriman belum diatur di TikTok Shop Seller Center. Atur pickup / drop off dulu."]);
            }
        }
    }
}
