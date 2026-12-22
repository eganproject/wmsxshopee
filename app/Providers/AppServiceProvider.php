<?php

namespace App\Providers;

use App\Http\Middleware\RecordRequestTiming;
use App\Models\Bundle;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\ShopeeSkuMapping;
use App\Models\Stock;
use App\Models\TiktokSkuMapping;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\HeldOrderRetry;
use App\Services\MarketplaceOrderRelink;
use App\Services\MarketplaceStockPush;
use App\Support\Activity;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu instance per request supaya penghubungan ulang pesanan hanya dijadwalkan sekali.
        $this->app->singleton(MarketplaceOrderRelink::class);
        $this->app->singleton(MarketplaceStockPush::class);
        $this->app->singleton(HeldOrderRetry::class);
        // Singleton supaya instance yang sama dipakai di handle() dan terminate().
        $this->app->singleton(RecordRequestTiming::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super Admin melewati semua pengecekan permission.
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        // Menu Marketplace terbuka bila user punya hak di salah satu platform.
        Gate::define('marketplace.view', fn (User $user) => $user->canAny(['shopee.view', 'tiktok.view']));
        Gate::define('marketplace.settings', fn (User $user) => $user->canAny(['shopee.settings', 'tiktok.settings']));
        // Halaman isi zona/rak (tujuan QR label A6) boleh dibuka pemegang hak lihat stok atau lihat gudang.
        Gate::define('areas.view', fn (User $user) => $user->canAny(['inventory.view', 'warehouses.view']));

        Carbon::setLocale(config('app.locale'));

        // SKU baru / pemetaan baru: pesanan marketplace yang tertahan karena SKU
        // belum dipetakan dihubungkan ulang otomatis di akhir request.
        $relink = fn () => $this->app->make(MarketplaceOrderRelink::class)->queue();
        // Baru dibuat = wasRecentlyCreated tanpa perubahan update (flag itu menempel di instance).
        $created = fn ($model) => $model->wasRecentlyCreated && $model->getChanges() === [];
        $skuAdded = fn ($model) => $created($model) || $model->wasChanged('sku');
        ProductVariant::saved(fn (ProductVariant $variant) => $skuAdded($variant) ? $relink() : null);
        Bundle::saved(fn (Bundle $bundle) => $skuAdded($bundle) ? $relink() : null);
        $mapped = fn ($mapping) => $mapping->isMapped() && ($created($mapping) || $mapping->wasChanged(['product_variant_id', 'bundle_id']));
        ShopeeSkuMapping::saved(fn (ShopeeSkuMapping $mapping) => $mapped($mapping) ? $relink() : null);
        TiktokSkuMapping::saved(fn (TiktokSkuMapping $mapping) => $mapped($mapping) ? $relink() : null);

        // Stok jual berubah (stok fisik, cadangan pesanan, transfer dalam perjalanan,
        // gudang cadangan): kirim ke Shopee & TikTok lewat antrean, tanpa menunggu jadwal.
        $pushStock = fn () => $this->app->make(MarketplaceStockPush::class)->queue();
        Stock::saved($pushStock);
        Stock::deleted($pushStock);
        SalesOrder::saved(fn (SalesOrder $order) => $order->wasChanged(['status', 'warehouse_id', 'unmapped_skus']) || ($created($order) && in_array($order->status, SalesOrder::RESERVING, true)) ? $pushStock() : null);
        WarehouseTransfer::saved(fn (WarehouseTransfer $transfer) => $transfer->wasChanged('status') ? $pushStock() : null);
        Warehouse::saved(fn (Warehouse $warehouse) => $warehouse->wasChanged(['supply_warehouse_id', 'supply_stock_percent']) ? $pushStock() : null);

        // Stok bertambah / cadangan dilepas: pesanan marketplace yang tertahan karena
        // stok kurang dicoba dikonfirmasi lagi di akhir request (jadwal tiap menit sebagai cadangan).
        $retryHeld = fn () => $this->app->make(HeldOrderRetry::class)->queue();
        Stock::saved(fn (Stock $stock) => (int) $stock->qty > (int) ($stock->wasRecentlyCreated ? 0 : $stock->getOriginal('qty')) ? $retryHeld() : null);
        SalesOrder::saved(fn (SalesOrder $order) => $order->wasChanged('warehouse_id')
            || ($order->wasChanged('status') && in_array($order->getOriginal('status'), SalesOrder::RESERVING, true))
            // Draft SKU belum dipetakan yang lepas (dibatalkan / terhubung) ikut melepas cadangannya.
            || ($order->wasChanged(['status', 'unmapped_skus']) && $order->getOriginal('status') === 'draft' && $order->getOriginal('unmapped_skus') !== null) ? $retryHeld() : null);
        WarehouseTransfer::saved(fn (WarehouseTransfer $transfer) => $transfer->wasChanged('status') ? $retryHeld() : null);
        Warehouse::saved(fn (Warehouse $warehouse) => $warehouse->wasChanged(['supply_warehouse_id', 'supply_stock_percent']) ? $retryHeld() : null);

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Log aktivitas untuk login, logout & percobaan login gagal.
        Event::listen(Login::class, fn (Login $event) => $event->user instanceof User
            && Activity::record('login', 'auth', "{$event->user->name} login", $event->user, user: $event->user));
        Event::listen(Logout::class, fn (Logout $event) => $event->user instanceof User
            && Activity::record('logout', 'auth', "{$event->user->name} logout", $event->user, user: $event->user));
        Event::listen(Failed::class, function (Failed $event) {
            $login = Arr::first(Arr::except($event->credentials, ['password', 'is_active']));
            $user = $event->user instanceof User ? $event->user : null;

            Activity::record('login_failed', 'auth', "Login gagal untuk \"{$login}\"", $user,
                new: ['Login' => (string) $login, 'Alasan' => $user ? 'Password salah' : 'Akun tidak ditemukan atau nonaktif']);
        });
    }
}
