<?php

namespace App\Support\Marketplace;

use App\Http\Controllers\Marketplace\MarketplaceController;
use App\Jobs\RunMarketplaceTask;
use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Services\AlertService;
use App\Services\MarketplaceOrderProcessing;
use App\Services\MarketplaceProductSync;
use App\Services\MarketplaceShopSync;
use App\Services\Shopee\ShopeeAuth;
use App\Services\Shopee\ShopeeClient;
use App\Services\Shopee\ShopeeException;
use App\Services\Tiktok\TiktokAuth;
use App\Services\Tiktok\TiktokClient;
use App\Services\Tiktok\TiktokException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Aksi per toko marketplace (ubah gudang / kirim stok, perbarui token, sinkron,
 * hapus koneksi, saklar proses pesanan) dan Sinkron Produk. Dipakai controller
 * Blade (shopee.* / tiktok.*) dan API Next.js; setiap aksi mengembalikan
 * [jenis pesan, teks] untuk flash / toast.
 */
class ShopActions
{
    public static function find(string $platform, int $id, bool $withoutScope = false): ShopeeShop|TiktokShop
    {
        abort_unless(isset(MarketplaceController::PLATFORMS[$platform]), 404);
        $query = ($platform === 'shopee' ? ShopeeShop::class : TiktokShop::class)::query();

        return ($withoutScope ? $query->withoutGlobalScope('warehouse_access') : $query)->findOrFail($id);
    }

    public static function platformOf(ShopeeShop|TiktokShop $shop): string
    {
        return $shop instanceof ShopeeShop ? 'shopee' : 'tiktok';
    }

    /** @return array{0: string, 1: string} */
    public static function update(Request $request, ShopeeShop|TiktokShop $shop): array
    {
        $data = $request->validate([
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id'), new AccessibleRecord(Warehouse::class)],
            'is_active' => ['nullable', 'boolean'],
            'stock_push' => ['nullable', 'boolean'],
        ], [], ['warehouse_id' => 'gudang pengirim']);

        $shop->update([...$data, 'is_active' => $data['is_active'] ?? false, 'stock_push' => ($data['stock_push'] ?? false) && $shop->process_orders]);

        return ['success', "Toko {$shop->displayName()} diperbarui."];
    }

    /** @return array{0: string, 1: string} */
    public static function refresh(ShopeeShop|TiktokShop $shop): array
    {
        try {
            if ($shop instanceof ShopeeShop) {
                $client = ShopeeClient::make($shop->environment);
                $auth = app(ShopeeAuth::class);
                $auth->refresh($shop, $client);
                $auth->syncShopInfo($client, $shop);
            } else {
                $client = TiktokClient::make();
                $auth = app(TiktokAuth::class);
                $auth->refresh($shop, $client);
                $auth->syncShopInfo($shop, $client);
            }
        } catch (ShopeeException|TiktokException $e) {
            return ['error', $e->getMessage()];
        }

        return ['success', "Token toko {$shop->displayName()} diperbarui."];
    }

    /**
     * Tarik pesanan (& retur) lalu kirim stok sekarang, lewat antrean karena toko
     * besar bisa lebih lama dari batas waktu nginx (504).
     *
     * @return array{0: string, 1: string}
     */
    public static function sync(Request $request, ShopeeShop|TiktokShop $shop): array
    {
        abort_unless($request->user()->canAccessWarehouse($shop->warehouse_id), 403, 'Anda tidak punya akses ke gudang toko ini.');

        if (! $shop->isSyncable()) {
            return ['error', "Toko {$shop->displayName()} belum bisa disinkron: pastikan terhubung, aktif dan punya gudang pengirim."];
        }

        return RunMarketplaceTask::start('orders', self::platformOf($shop), $shop, $request->user()->id)
            ? ['success', RunMarketplaceTask::queuedMessage()]
            : ['warning', RunMarketplaceTask::busyMessage()];
    }

    /** Hapus koneksi di Optima (token & pemetaan SKU ikut terhapus); akses di sisi marketplace dicabut dari Seller Center. */
    public static function destroy(ShopeeShop|TiktokShop $shop): array
    {
        $name = $shop->displayName();
        $shop->delete();

        return ['success', "Koneksi toko {$name} dihapus."];
    }

    /**
     * Saklar "Proses pesanan di Optima" (hanya Super Admin). Dimatikan selama
     * pesanan toko masih diproses di sistem lain, cth. Ginee.
     *
     * @return array{0: string|null, 1: string|null} null bila tidak ada perubahan
     */
    public static function orderProcessing(Request $request, string $platform, ShopeeShop|TiktokShop $shop): array
    {
        self::guardOrderProcessing($request);
        $processing = app(MarketplaceOrderProcessing::class);
        $label = ($platform === 'shopee' ? 'Shopee' : 'TikTok').' · '.$shop->displayName();

        if ($request->boolean('process_orders')) {
            if ($shop->process_orders) {
                return [null, null];
            }
            $processing->enable($shop);

            return ['success', "Pesanan {$label} sekarang diproses di Optima. Sinkron berikutnya menarik pesanan 3 hari terakhir yang masih menunggu dikirim. Nyalakan Kirim stok setelah stok gudang dicek."];
        }

        if (! $shop->process_orders) {
            return [null, null];
        }
        $deleted = $processing->disable($platform, $shop, $request->user()->id);
        AlertService::forget($request->user());

        return ['success', "Pesanan {$label} ditandai diproses di sistem lain. Pesanan & retur toko ini tidak ditarik lagi dan kirim stok dimatikan".($deleted ? "; {$deleted} pesanan yang belum dikirim dihapus dari Optima." : '.')];
    }

    /** Dipanggil controller SEBELUM memuat toko lintas gudang, agar user biasa tidak bisa meraba id toko (403 dulu, baru 404). */
    public static function guardOrderProcessing(Request $request): void
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya Super Admin yang boleh mengatur toko yang pesanannya diproses di sistem lain.');
    }

    /**
     * Tombol "Sinkron Produk": tarik produk dari semua toko platform yang boleh
     * dipetakan user ini, cocokkan SKU otomatis, lalu kirim stok ke toko yang
     * gudangnya bisa diakses user. Satu job antrean per toko (hindari 504).
     *
     * @return array{0: string, 1: string}
     */
    public static function syncProducts(Request $request): array
    {
        $user = $request->user();
        $platforms = array_values(array_filter(MarketplaceProductSync::PLATFORMS, fn ($p) => $user->can($p.'.mapping')));
        abort_if($platforms === [], 403, 'Anda tidak punya izin memetakan produk marketplace.');

        $shops = MarketplaceProductSync::shops($platforms);
        if ($shops === []) {
            return ['error', MarketplaceProductSync::summary([])];
        }

        $queued = 0;
        foreach ($shops as [$platform, $shop]) {
            $pushStock = $user->can("{$platform}.sync") && $user->canAccessWarehouse($shop->warehouse_id);
            $queued += (int) RunMarketplaceTask::start('products', $platform, $shop, $user->id, $pushStock);
        }

        return self::queued($queued);
    }

    /** Tombol "Sinkron Semua" di panel Toko Terhubung (topbar). */
    public static function syncAll(Request $request): array
    {
        $user = $request->user();
        $shops = MarketplaceShopSync::shopsFor($user)
            ->filter(fn ($row) => $row['shop']->is_active && $row['shop']->isConnected() && MarketplaceShopSync::canSync($user, $row['platform'], $row['shop']));

        if ($shops->isEmpty()) {
            return ['error', MarketplaceShopSync::summary([])];
        }

        return self::queued($shops->sum(fn ($row) => (int) RunMarketplaceTask::start('full', $row['platform'], $row['shop'], $user->id, $user->can("{$row['platform']}.mapping"))));
    }

    /** Tombol sinkron satu toko di panel Toko Terhubung (topbar). */
    public static function syncShop(Request $request, string $platform, ShopeeShop|TiktokShop $shop): array
    {
        $user = $request->user();
        abort_unless(MarketplaceShopSync::canSync($user, $platform, $shop), 403, 'Anda tidak punya izin menyinkron toko ini.');

        if (! $shop->is_active || ! $shop->isConnected()) {
            return ['error', ($platform === 'shopee' ? 'Shopee' : 'TikTok').' · '.$shop->displayName().': GAGAL, toko nonaktif atau perlu otorisasi ulang.'];
        }

        return self::queued((int) RunMarketplaceTask::start('full', $platform, $shop, $user->id, $user->can("{$platform}.mapping")));
    }

    /** @return array{0: string, 1: string} */
    private static function queued(int $queued): array
    {
        return $queued
            ? ['success', RunMarketplaceTask::queuedMessage($queued)]
            : ['warning', 'Sinkron untuk toko ini masih berjalan. Tunggu sampai selesai.'];
    }
}
