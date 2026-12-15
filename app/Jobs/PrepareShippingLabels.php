<?php

namespace App\Jobs;

use App\Models\SalesOrder;
use App\Services\ShippingLabelCache;
use App\Services\Shopee\ShopeeException;
use App\Services\Shopee\ShopeeLogistics;
use App\Services\Tiktok\TiktokException;
use App\Services\Tiktok\TiktokLogistics;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Siapkan label resi beberapa pesanan satu toko di latar belakang: ambil PDF dari
 * Shopee/TikTok lalu simpan lewat ShippingLabelCache. Pesanan yang resinya belum
 * terbit atau labelnya masih dibuat marketplace dicoba lagi dengan jeda makin panjang.
 */
class PrepareShippingLabels implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $timeout = 300;

    /** @param  list<int>  $orderIds */
    public function __construct(public array $orderIds) {}

    /** @return list<int> jeda (detik) sebelum percobaan berikutnya */
    public function backoff(): array
    {
        return [60, 120, 300, 600, 900];
    }

    public function handle(ShopeeLogistics $shopee, TiktokLogistics $tiktok, ShippingLabelCache $cache): void
    {
        if (! ShippingLabelCache::enabled()) {
            return;
        }

        $orders = SalesOrder::withoutGlobalScope('warehouse_access')->with(['shopeeShop', 'tiktokShop'])
            ->whereKey($this->orderIds)->orderBy('id')->get()
            ->filter(fn (SalesOrder $order) => $order->isMarketplace() && $order->hasShippingLabel() && ! $cache->valid($order));

        $pending = 0;

        foreach ($orders->filter->isShopee()->groupBy('shopee_shop_id') as $group) {
            try {
                $results = $shopee->documentsEach($group->values());
            } catch (ShopeeException|ValidationException $e) {
                Log::warning('Label Shopee tidak bisa disiapkan untuk toko', ['orders' => $group->pluck('number')->all(), 'error' => $e->getMessage()]);
                $pending += $e instanceof ShopeeException && $e->connectionFailed ? $group->count() : 0;

                continue;
            }

            foreach ($group as $order) {
                $result = $results[$order->id] ?? null;
                if (is_string($result)) {
                    $cache->put($order, $result);
                } elseif ($result instanceof ShopeeException && self::transient($result)) {
                    $pending++;
                } else {
                    Log::info('Label Shopee tidak bisa disiapkan', ['order' => $order->number, 'error' => $result instanceof ShopeeException ? $result->getMessage() : 'tidak ada hasil']);
                }
            }
        }

        foreach ($orders->filter->isTiktok()->groupBy('tiktok_shop_id') as $group) {
            try {
                $result = $tiktok->labels($group->values(), markPrinted: false);
            } catch (TiktokException|ValidationException $e) {
                Log::warning('Label TikTok tidak bisa disiapkan untuk toko', ['orders' => $group->pluck('number')->all(), 'error' => $e->getMessage()]);
                $pending += $e instanceof TiktokException && $e->connectionFailed ? $group->count() : 0;

                continue;
            }

            foreach ($group as $order) {
                if (isset($result['pdfs'][$order->id])) {
                    $cache->put($order, $result['pdfs'][$order->id]);
                } elseif (isset($result['failed'][$order->number])) {
                    $message = $result['failed'][$order->number];
                    if (preg_match('/belum menyediakan|gagal diunduh|belum terbit/i', $message)) {
                        $pending++;
                    } else {
                        Log::info('Label TikTok tidak bisa disiapkan', ['order' => $order->number, 'error' => $message]);
                    }
                }
            }
        }

        if ($pending > 0 && $this->attempts() < $this->tries) {
            $backoff = $this->backoff();
            $this->release($backoff[min($this->attempts() - 1, count($backoff) - 1)]);
        }
    }

    /** Gangguan yang wajar dicoba lagi: resi belum terbit, label masih dibuat, koneksi putus, batas panggilan. */
    private static function transient(ShopeeException $e): bool
    {
        return $e->connectionFailed
            || $e->httpStatus === 429
            || in_array($e->shopeeError, ['optima.tracking_pending', 'optima.document_pending'], true);
    }
}
