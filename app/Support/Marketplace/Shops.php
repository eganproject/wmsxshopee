<?php

namespace App\Support\Marketplace;

use App\Http\Controllers\Marketplace\MarketplaceController;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\TiktokSetting;
use App\Models\TiktokShop;
use App\Models\Warehouse;
use App\Services\MarketplaceOrderProcessing;
use App\Services\MarketplaceProductSync;
use App\Support\Frontend;
use App\Support\StockPushError;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Daftar toko Shopee & TikTok Shop untuk halaman Toko Marketplace: dipakai
 * controller Blade (viewData) dan API Next.js (api) supaya filter dan status
 * dihitung satu kali saja.
 */
class Shops
{
    public function __construct(private Request $request) {}

    /** Platform yang boleh dilihat user ini: kunci => meta. */
    public function platforms(): Collection
    {
        $user = $this->request->user();

        return collect(MarketplaceController::PLATFORMS)->filter(fn ($meta) => $user->can($meta['view']));
    }

    public function platform(): ?string
    {
        return $this->platforms()->has($this->request->input('platform')) ? $this->request->input('platform') : null;
    }

    /**
     * Toko kedua platform dalam satu daftar: [platform, shop].
     *
     * @return Collection<int, array{platform: string, shop: ShopeeShop|TiktokShop}>
     */
    public function all(): Collection
    {
        $platforms = $this->platforms()->keys();
        // SKU yang sudah tidak ada di toko (removed_at) tidak dihitung.
        $counts = [
            'mappings' => fn ($q) => $q->whereNull('removed_at'),
            'mappings as unmapped_count' => fn ($q) => $q->whereNull('removed_at')->whereNull('product_variant_id')->whereNull('bundle_id'),
            'mappings as stock_error_count' => fn ($q) => $q->whereNull('removed_at')->whereNotNull('stock_error'),
        ];

        $shopee = $platforms->contains('shopee')
            ? ShopeeShop::with(['warehouse:id,code,name', 'failedStockMappings'])->withCount($counts)->orderBy('environment')->orderBy('shop_name')->get()
                ->map(fn ($shop) => ['platform' => 'shopee', 'shop' => $shop])
            : collect();

        $tiktok = $platforms->contains('tiktok')
            ? TiktokShop::with(['warehouse:id,code,name', 'failedStockMappings'])->withCount($counts)->orderBy('shop_name')->get()
                ->map(fn ($shop) => ['platform' => 'tiktok', 'shop' => $shop])
            : collect();

        return $shopee->concat($tiktok)->values();
    }

    /** Toko setelah filter platform / status / pencarian. */
    public function filtered(Collection $all): Collection
    {
        $platform = $this->platform();

        return $all
            ->when($platform, fn ($c) => $c->where('platform', $platform))
            ->when($this->request->filled('status'), fn ($c) => $c->filter(fn ($row) => self::matchesStatus($row['shop'], (string) $this->request->input('status'))))
            ->when($this->request->filled('search'), function ($c) {
                $needle = mb_strtolower(trim((string) $this->request->input('search')));

                return $c->filter(fn ($row) => str_contains(mb_strtolower($row['shop']->displayName().' '.$row['shop']->shop_id.' '.$row['shop']->region), $needle));
            })
            ->values();
    }

    public static function matchesStatus(ShopeeShop|TiktokShop $shop, string $status): bool
    {
        return match ($status) {
            'connected' => $shop->is_active && $shop->status === 'connected',
            'expired' => $shop->status !== 'connected',
            'inactive' => ! $shop->is_active,
            'attention' => $shop->status === 'connected' && (filled($shop->last_error) || ! $shop->warehouse_id || $shop->unmapped_count > 0 || $shop->stock_error_count > 0),
            default => true,
        };
    }

    public static function attention(Collection $all): int
    {
        return $all->filter(fn ($row) => self::matchesStatus($row['shop'], 'attention') || self::matchesStatus($row['shop'], 'expired'))->count();
    }

    public function warehouses(): Collection
    {
        return Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);
    }

    public function viewData(): array
    {
        $all = $this->all();
        $shopee = ShopeeSetting::current();

        return [
            'platforms' => $this->platforms(),
            'platform' => $this->platform(),
            'shops' => $this->filtered($all),
            'counts' => $all->countBy('platform'),
            'attention' => self::attention($all),
            'configured' => ['shopee' => $shopee->isConfigured(), 'tiktok' => TiktokSetting::current()->isConfigured()],
            'shopeeEnvironment' => $shopee->environment,
            'warehouses' => $this->warehouses(),
        ];
    }

    /** Tombol Sinkron Produk (judul berisi waktu terakhir), null bila user tak boleh memetakan. */
    public static function syncProductsButton(Request $request): ?array
    {
        $user = $request->user();
        if (! $user->can('shopee.mapping') && ! $user->can('tiktok.mapping')) {
            return null;
        }
        $lastRun = MarketplaceProductSync::lastRunAt();

        return [
            'url' => '/api/marketplace/sync-products',
            'title' => 'Tarik produk dari semua toko Shopee & TikTok, cocokkan SKU otomatis, lalu kirim stok. Otomatis tiap jam'.($lastRun ? ' · terakhir '.$lastRun->diffForHumans() : '').'.',
        ];
    }

    public function api(): array
    {
        $user = $this->request->user();
        $all = $this->all();
        $platforms = $this->platforms();
        $platform = $this->platform();
        $shopee = ShopeeSetting::current();
        $configured = ['shopee' => $shopee->isConfigured(), 'tiktok' => TiktokSetting::current()->isConfigured()];
        $connectable = $platforms->filter(fn ($meta) => $user->can($meta['connect']));
        $counts = $all->countBy('platform');
        $warehouses = $this->warehouses();
        $superAdmin = $user->isSuperAdmin();

        $rows = $this->filtered($all)->map(function ($row) use ($user, $superAdmin, $warehouses) {
            /** @var ShopeeShop|TiktokShop $shop */
            ['platform' => $p, 'shop' => $shop] = $row;
            $name = $p === 'shopee' ? 'Shopee' : 'TikTok';
            $base = "/api/marketplace/shops/{$p}/{$shop->id}";

            return [
                'key' => "{$p}-{$shop->id}",
                'id' => $shop->id,
                'platform' => $p,
                'platform_name' => $name,
                'seller_center' => $p === 'shopee' ? 'Shopee Seller Centre' : 'TikTok Shop Seller Center',
                'name' => $shop->displayName(),
                'meta' => $p === 'shopee'
                    ? collect([$shop->shop_id, $shop->region])->filter()->implode(' · ')
                    : collect([$shop->shop_id, $shop->region, $shop->shop_code])->filter()->implode(' · '),
                'environment' => $p === 'shopee' ? ($shop->environment === 'test' ? 'Test' : 'Live') : null,
                'status' => ['key' => $shop->status, 'label' => ShopeeShop::STATUSES[$shop->status] ?? $shop->status],
                'is_active' => (bool) $shop->is_active,
                'warehouse_id' => $shop->warehouse_id,
                'warehouse_label' => $shop->warehouse?->name,
                'warehouse_missing' => $shop->warehouse_id && ! $warehouses->contains('id', $shop->warehouse_id) ? "{$shop->warehouse->code} · {$shop->warehouse->name}" : null,
                'stock_push' => (bool) $shop->stock_push,
                'process_orders' => (bool) $shop->process_orders,
                'open_orders' => $superAdmin && $shop->process_orders ? MarketplaceOrderProcessing::openOrders($p, $shop)->count() : 0,
                'authorization_until' => $p === 'shopee' && $shop->authorization_expires_at ? $shop->authorization_expires_at->format('d/m/Y') : null,
                'authorization_warn' => $p === 'shopee' && $shop->authorization_expires_at?->lte(now()->addDays(14)),
                'last_error' => $shop->last_error,
                'access_until' => $shop->access_token_expires_at?->format('d/m H:i'),
                'refresh_until' => $shop->refresh_token_expires_at?->format('d/m/Y'),
                'refresh_warn' => (bool) $shop->refresh_token_expires_at?->lte(now()->addDays(7)),
                'synced_human' => $shop->last_synced_at?->diffForHumans(),
                'mappings_count' => (int) $shop->mappings_count,
                'unmapped_count' => (int) $shop->unmapped_count,
                'stock_error_count' => (int) $shop->stock_error_count,
                'stock_error_hint' => $shop->stock_error_count ? StockPushError::summary($p, $shop->failedStockMappings) : null,
                'syncable' => $shop->isSyncable(),
                'can' => ['connect' => $user->can("{$p}.connect"), 'sync' => $user->can("{$p}.sync")],
                'urls' => [
                    'mappings' => Frontend::url("{$p}.mappings.index", ['shop' => $shop]),
                    'failed_mappings' => Frontend::url("{$p}.mappings.index", ['shop' => $shop, 'status' => 'failed']),
                    'update' => $base,
                    'refresh' => "{$base}/refresh",
                    'sync' => "{$base}/sync",
                    'destroy' => $base,
                    'order_processing' => "{$base}/order-processing",
                ],
            ];
        })->values()->all();

        return [
            'platforms' => $platforms->map(fn ($meta, $key) => ['key' => $key, 'label' => $meta['label'], 'can_connect' => $connectable->has($key), 'count' => $counts[$key] ?? 0])->values()->all(),
            'platform' => $platform,
            'total' => $all->count(),
            'attention' => self::attention($all),
            'statuses' => collect(MarketplaceController::STATUSES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'connect' => $connectable->isEmpty() ? null : [
                'default' => $platform && $connectable->has($platform) ? $platform : $connectable->keys()->first(),
                'configured' => $configured,
                'actions' => $connectable->keys()->mapWithKeys(fn ($p) => [$p => route("{$p}.shops.connect")])->all(),
                'shopee_environment' => ShopeeSetting::ENVIRONMENTS[$shopee->environment] ?? $shopee->environment,
                'settings_url' => $user->can('marketplace.settings') ? Frontend::url('marketplace.settings') : null,
            ],
            'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'label' => "{$w->code} · {$w->name}"])->values()->all(),
            'rows' => $rows,
            'can' => ['settings' => $user->can('marketplace.settings'), 'super_admin' => $superAdmin],
            'sync_products' => self::syncProductsButton($this->request),
            'urls' => [
                'products' => Frontend::url('marketplace.products', array_filter(['platform' => $platform])),
                'settings' => Frontend::url('marketplace.settings', array_filter(['tab' => $platform])),
            ],
            'filtered' => $this->request->hasAny(['search', 'status']),
        ];
    }
}
