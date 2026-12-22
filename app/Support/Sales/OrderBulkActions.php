<?php

namespace App\Support\Sales;

use App\Models\SalesOrder;
use App\Models\User;
use App\Services\AlertService;
use App\Services\SalesOrderService;
use App\Services\ShippingLabelCache;
use App\Services\Shopee\ShopeeLogistics;
use App\Services\Tiktok\TiktokLogistics;
use Illuminate\Validation\ValidationException;

/**
 * Aksi massal di daftar Pesanan. Dipakai controller Blade (hasilnya jadi flash +
 * redirect) dan API Next.js (hasilnya jadi JSON) supaya aturan dan pesannya sama.
 */
class OrderBulkActions
{
    /** Batas pesanan per aksi massal. */
    public const MAX = 100;

    /**
     * Tandai Sedang Diambil dengan bin usulan otomatis.
     *
     * @param  list<int>  $ids
     * @return array{type: string, message: string, failures: array<string, string>}
     */
    public static function pick(array $ids, SalesOrderService $service): array
    {
        // Scope gudang: pesanan di gudang yang tidak bisa diakses user tidak ikut terambil.
        $orders = SalesOrder::whereKey($ids)->orderBy('id')->get();
        $picked = [];
        $skipped = [];
        $failed = [];

        foreach ($orders as $order) {
            if (! $order->hasStatus('confirmed')) {
                $skipped[] = $order->number;

                continue;
            }

            if ($order->marketplaceCancelPending()) {
                $failed[$order->number] = 'Pembeli mengajukan pembatalan di marketplace. Cek pesanan sebelum picking.';

                continue;
            }

            try {
                $service->pickSuggested($order);
                $picked[] = $order->number;
            } catch (ValidationException $e) {
                $failed[$order->number] = collect($e->errors())->flatten()->first();
            }
        }

        $messages = [];
        if ($picked) {
            $messages[] = count($picked).' pesanan ditandai Sedang Diambil. Lanjut kemas barangnya.';
        }
        if ($skipped) {
            $messages[] = count($skipped).' pesanan dilewati karena tidak berstatus Dikonfirmasi ('.implode(', ', $skipped).').';
        }
        if ($missing = count($ids) - $orders->count()) {
            $messages[] = "{$missing} pesanan tidak ditemukan.";
        }

        return [
            'type' => match (true) {
                (bool) $picked => 'success',
                ! $failed => 'info',
                default => 'error',
            },
            'message' => implode(' ', $messages) ?: count($failed).' pesanan belum bisa ditandai Sedang Diambil.',
            'failures' => $failed,
        ];
    }

    /**
     * Atur pickup / drop off di Shopee & TikTok untuk banyak pesanan sekaligus.
     *
     * @param  list<int>  $ids
     * @return array{type: string, message: string, failures: array<string, string>}
     */
    public static function arrangeShipment(array $ids, string $method, User $user, ShopeeLogistics $logistics, TiktokLogistics $tiktok): array
    {
        $orders = SalesOrder::with(['shopeeShop', 'tiktokShop', 'warehouse'])->whereKey($ids)->orderBy('id')->get();
        $manual = $orders->reject->isMarketplace();
        // Pesanan yang pengirimannya sudah diatur dilewati, bukan dianggap gagal.
        $arranged = $orders->filter(fn (SalesOrder $order) => $order->isMarketplace() && $order->shipmentAlreadyArranged());
        $orders = $orders->diff($arranged);

        $shopee = $logistics->arrangeMany($orders->filter->isShopee(), $method, $user->id);
        $tiktokResult = $tiktok->arrangeMany($orders->filter->isTiktok(), $method, $user->id);
        $result = ['arranged' => [...$shopee['arranged'], ...$tiktokResult['arranged']], 'failed' => $shopee['failed'] + $tiktokResult['failed']];
        // Label pesanan yang baru diatur disiapkan di latar belakang supaya Cetak Resi nanti cepat.
        ShippingLabelCache::queue($orders->filter(fn (SalesOrder $order) => in_array($order->number, $result['arranged'], true)));

        $label = SalesOrder::SHIPPING_METHODS[$method]['label'];
        $messages = [];
        if ($shopee['arranged']) {
            $messages[] = count($shopee['arranged'])." pesanan diatur {$label} di Shopee.";
        }
        if ($tiktokResult['arranged']) {
            $messages[] = count($tiktokResult['arranged'])." pesanan diatur {$label} di TikTok.";
        }
        if ($arranged->isNotEmpty()) {
            $messages[] = $arranged->count().' pesanan dilewati karena pengirimannya sudah diatur ('.$arranged->pluck('number')->implode(', ').').';
        }
        if ($manual->isNotEmpty()) {
            $messages[] = 'Pesanan manual ('.$manual->pluck('number')->implode(', ').') diatur satu per satu dari halaman pesanan.';
        }

        return [
            'type' => match (true) {
                (bool) $result['arranged'] => 'success',
                ! $result['failed'] && ($arranged->isNotEmpty() || $manual->isNotEmpty()) => 'info',
                default => 'error',
            },
            'message' => implode(' ', $messages) ?: 'Tidak ada pesanan yang diatur.',
            'failures' => $result['failed'],
        ];
    }

    /**
     * Terlewat QC: tandai sudah dicek banyak pesanan sekaligus dengan satu catatan.
     *
     * @param  list<int>  $ids
     * @return array{type: string, message: string, failures: array<string, string>}
     */
    public static function qcSkipCheck(array $ids, ?string $note, User $user): array
    {
        $note = filled($note) ? trim($note) : null;

        // Scope gudang: pesanan di gudang yang tidak bisa diakses user tidak ikut terambil.
        $orders = SalesOrder::whereKey($ids)->orderBy('id')->get();
        $checked = [];
        $skipped = [];

        foreach ($orders as $order) {
            if (! $order->needsQcSkipCheck()) {
                $skipped[] = $order->number;

                continue;
            }

            $order->update([
                'qc_skip_checked_at' => now(),
                'qc_skip_checked_by' => $user->id,
                'qc_skip_note' => $note,
            ]);
            $checked[] = $order->number;
        }

        if ($checked) {
            AlertService::forget($user);
        }

        $messages = [];
        if ($checked) {
            $messages[] = count($checked).' pesanan ditandai sudah dicek.';
        }
        if ($skipped) {
            $messages[] = count($skipped).' pesanan dilewati karena tidak terlewat QC atau sudah dicek ('.implode(', ', $skipped).').';
        }
        if ($missing = count($ids) - $orders->count()) {
            $messages[] = "{$missing} pesanan tidak ditemukan.";
        }

        return ['type' => $checked ? 'success' : 'info', 'message' => implode(' ', $messages), 'failures' => []];
    }
}
