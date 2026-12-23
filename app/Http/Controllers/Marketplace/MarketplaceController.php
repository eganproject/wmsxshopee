<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\TiktokSetting;
use App\Models\TiktokShop;
use App\Support\BackgroundTasks;
use App\Support\Marketplace\ShopActions;
use App\Support\Marketplace\Shops;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Satu halaman untuk semua toko marketplace (Shopee & TikTok Shop) dan satu
 * halaman pengaturan kredensial dengan tab per platform. Aksi per toko tetap
 * memakai route masing-masing platform (shopee.* / tiktok.*).
 */
class MarketplaceController extends Controller
{
    public const PLATFORMS = [
        'shopee' => ['label' => 'Shopee', 'view' => 'shopee.view', 'connect' => 'shopee.connect', 'settings' => 'shopee.settings'],
        'tiktok' => ['label' => 'TikTok Shop', 'view' => 'tiktok.view', 'connect' => 'tiktok.connect', 'settings' => 'tiktok.settings'],
    ];

    public const STATUSES = [
        'connected' => 'Terhubung',
        'attention' => 'Perlu perhatian',
        'expired' => 'Perlu otorisasi ulang',
        'inactive' => 'Nonaktif',
    ];

    public function shops(Request $request): View
    {
        return view('marketplace.shops', (new Shops($request))->viewData());
    }

    /** Tombol "Sinkron Produk" (lihat ShopActions::syncProducts). */
    public function syncProducts(Request $request): RedirectResponse
    {
        [$type, $message] = ShopActions::syncProducts($request);

        return back()->with($type, $message);
    }

    /** Tombol "Sinkron Semua" di panel Toko Terhubung (topbar). */
    public function syncAll(Request $request): RedirectResponse
    {
        [$type, $message] = ShopActions::syncAll($request);

        return back()->with($type, $message);
    }

    /** Tombol sinkron satu toko di panel Toko Terhubung (topbar). */
    public function syncShop(Request $request, string $platform, int $shop): RedirectResponse
    {
        [$type, $message] = ShopActions::syncShop($request, $platform, ShopActions::find($platform, $shop));

        return back()->with($type, $message);
    }

    /** Saklar "Proses pesanan di Optima" (hanya Super Admin). */
    public function orderProcessing(Request $request, string $platform, int $shop): RedirectResponse
    {
        ShopActions::guardOrderProcessing($request);
        [$type, $message] = ShopActions::orderProcessing($request, $platform, ShopActions::find($platform, $shop, withoutScope: true));

        return $type ? back()->with($type, $message) : back();
    }

    /** Status sinkron latar belakang milik user ini, dipantau halaman tiap beberapa detik. */
    public function backgroundTasks(Request $request): JsonResponse
    {
        return response()->json(BackgroundTasks::poll($request->user()->id));
    }

    public function settings(Request $request): View
    {
        $user = $request->user();
        $tabs = collect(self::PLATFORMS)->filter(fn ($meta) => $user->can($meta['settings']));
        $tab = $tabs->has($request->input('tab')) ? $request->input('tab') : $tabs->keys()->first();

        return view('marketplace.settings', [
            'tabs' => $tabs,
            'tab' => $tab,
            'shopee' => ShopeeSetting::current(),
            'tiktok' => TiktokSetting::current(),
            'shopeeHosts' => config('shopee.hosts'),
            'tiktokHosts' => config('tiktok.hosts'),
            'shopCounts' => ['shopee' => ShopeeShop::count(), 'tiktok' => TiktokShop::count()],
        ]);
    }
}
