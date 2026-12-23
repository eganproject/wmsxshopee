<?php

namespace App\Support\Marketplace;

use App\Http\Controllers\Marketplace\MarketplaceController;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\TiktokSetting;
use App\Models\TiktokShop;
use App\Support\Activity;
use App\Support\Frontend;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan Marketplace: kredensial app Shopee Open Platform dan TikTok Shop
 * Partner Center. Dipakai halaman Blade (viewData), form Blade (updateShopee /
 * updateTiktok) dan API Next.js (api + aksi yang sama).
 */
class Settings
{
    public function __construct(private Request $request) {}

    /** @return Collection<string, array{label: string, view: string, connect: string, settings: string}> */
    private function tabs(): Collection
    {
        $user = $this->request->user();

        return collect(MarketplaceController::PLATFORMS)->filter(fn ($meta) => $user->can($meta['settings']));
    }

    private function tab(Collection $tabs): ?string
    {
        return $tabs->has($this->request->input('tab')) ? $this->request->input('tab') : $tabs->keys()->first();
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        $tabs = $this->tabs();

        return [
            'tabs' => $tabs,
            'tab' => $this->tab($tabs),
            'shopee' => ShopeeSetting::current(),
            'tiktok' => TiktokSetting::current(),
            'shopeeHosts' => config('shopee.hosts'),
            'tiktokHosts' => config('tiktok.hosts'),
            'shopCounts' => ['shopee' => ShopeeShop::count(), 'tiktok' => TiktokShop::count()],
        ];
    }

    /** @return array<string, mixed> */
    public function api(): array
    {
        $tabs = $this->tabs();
        $tab = $this->tab($tabs);
        $shopee = ShopeeSetting::current();
        $tiktok = TiktokSetting::current();
        $counts = ['shopee' => ShopeeShop::count(), 'tiktok' => TiktokShop::count()];
        $hosts = config('shopee.hosts');

        return [
            'tabs' => $tabs->map(fn ($meta, $key) => [
                'value' => $key,
                'label' => $meta['label'],
                'configured' => $key === 'shopee' ? ($shopee->isConfigured('test') || $shopee->isConfigured('live')) : $tiktok->isConfigured(),
                'shops' => $counts[$key],
            ])->values()->all(),
            'tab' => $tab,
            'default_base_url' => url('/'),
            'shopee' => $tabs->has('shopee') ? [
                'environment' => $shopee->environment,
                'environments' => collect(ShopeeSetting::ENVIRONMENTS)->map(fn ($label, $value) => [
                    'value' => $value,
                    'label' => $label,
                    'hint' => $value === 'test' ? 'Toko uji dari Shopee, aman untuk mencoba. Tidak menyentuh toko asli.' : 'Toko asli. Dipakai setelah app disetujui (Go Live) di Shopee Open Platform.',
                    'host' => $hosts[$value] ?? null,
                ])->values()->all(),
                'credentials' => collect(['test' => 'Kredensial Test (Sandbox)', 'live' => 'Kredensial Live (Produksi)'])->map(fn ($title, $env) => [
                    'env' => $env,
                    'title' => $title,
                    'configured' => $shopee->isConfigured($env),
                    'partner_id' => $shopee->{$env.'_partner_id'},
                    'has_partner_key' => (bool) $shopee->{$env.'_partner_key'},
                    'has_push_key' => (bool) $shopee->{$env.'_push_key'},
                ])->values()->all(),
                'redirect_base_url' => $shopee->redirect_base_url,
                'callback_url' => $shopee->callbackUrl(),
                'webhook_url' => $shopee->webhookUrl(),
                'last_push' => $shopee->last_push_at ? [
                    'human' => $shopee->last_push_at->diffForHumans(),
                    'at' => $shopee->last_push_at->format('d/m/Y H:i'),
                    'result' => $shopee->last_push_result,
                    'ok' => str_starts_with((string) $shopee->last_push_result, 'Push diterima'),
                ] : null,
            ] : null,
            'tiktok' => $tabs->has('tiktok') ? [
                'configured' => $tiktok->isConfigured(),
                'app_key' => $tiktok->app_key,
                'has_app_secret' => (bool) $tiktok->app_secret,
                'service_id' => $tiktok->service_id,
                'redirect_base_url' => $tiktok->redirect_base_url,
                'callback_url' => $tiktok->callbackUrl(),
                'webhook_url' => $tiktok->webhookUrl(),
                'api_host' => config('tiktok.hosts.api'),
            ] : null,
            'can' => ['shops' => $this->request->user()->can('marketplace.view')],
            'urls' => [
                'shops' => Frontend::url('marketplace.shops', array_filter(['platform' => $tab])),
                'settings_home' => route('settings'),
                'shopee' => '/api/marketplace/settings/shopee',
                'tiktok' => '/api/marketplace/settings/tiktok',
            ],
        ];
    }

    /**
     * Simpan kredensial Shopee. Kosong pada kolom rahasia berarti tetap pakai yang tersimpan.
     *
     * @return array{0: string, 1: string}
     */
    public function updateShopee(): array
    {
        $request = $this->request;
        $data = $request->validate([
            'environment' => ['required', Rule::in(array_keys(ShopeeSetting::ENVIRONMENTS))],
            'test_partner_id' => ['nullable', 'integer', 'min:1'],
            'test_partner_key' => ['nullable', 'string', 'max:255'],
            'live_partner_id' => ['nullable', 'integer', 'min:1'],
            'live_partner_key' => ['nullable', 'string', 'max:255'],
            'test_push_key' => ['nullable', 'string', 'max:255'],
            'live_push_key' => ['nullable', 'string', 'max:255'],
            'redirect_base_url' => ['nullable', 'url:http,https', 'max:255'],
        ], [], [
            'environment' => 'mode',
            'test_partner_id' => 'Partner ID test',
            'test_partner_key' => 'Partner Key test',
            'live_partner_id' => 'Partner ID live',
            'live_partner_key' => 'Partner Key live',
            'test_push_key' => 'Live Push Partner Key test',
            'live_push_key' => 'Live Push Partner Key live',
            'redirect_base_url' => 'domain redirect',
        ]);

        $setting = ShopeeSetting::current();

        // Partner key & push key tidak pernah ditampilkan lagi: kosong berarti tetap pakai yang tersimpan.
        foreach (['test_partner_key', 'live_partner_key', 'test_push_key', 'live_push_key'] as $key) {
            if (blank($data[$key] ?? null) && ! $request->boolean("clear_{$key}")) {
                unset($data[$key]);
            } elseif (blank($data[$key] ?? null)) {
                $data[$key] = null;
            }
        }

        $setting->fill($data);

        if (! $setting->isConfigured($setting->environment)) {
            throw ValidationException::withMessages([
                $setting->environment.'_partner_id' => 'Isi Partner ID & Partner Key untuk mode yang dipilih.',
            ]);
        }

        $changed = array_keys($setting->getDirty());
        $setting->save();

        if ($changed) {
            // Hanya nama field yang dicatat, bukan nilainya (partner key rahasia).
            Activity::record('updated', 'shopee', 'Pengaturan Shopee diubah', $setting, [], ['field' => implode(', ', $changed)]);
        }

        return ['success', 'Pengaturan Shopee disimpan.'];
    }

    /**
     * Simpan kredensial TikTok. App secret kosong berarti tetap pakai yang tersimpan.
     *
     * @return array{0: string, 1: string}
     */
    public function updateTiktok(): array
    {
        $data = $this->request->validate([
            'app_key' => ['required', 'string', 'max:100'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'service_id' => ['nullable', 'string', 'max:100'],
            'redirect_base_url' => ['nullable', 'url:http,https', 'max:255'],
        ], [], [
            'app_key' => 'App Key',
            'app_secret' => 'App Secret',
            'service_id' => 'Service ID',
            'redirect_base_url' => 'domain redirect',
        ]);

        $setting = TiktokSetting::current();

        if (blank($data['app_secret'] ?? null)) {
            unset($data['app_secret']);
        }

        $setting->fill($data);

        if (! $setting->isConfigured()) {
            throw ValidationException::withMessages(['app_secret' => 'Isi App Secret dari Partner Center.']);
        }

        $changed = array_keys($setting->getDirty());
        $setting->save();

        if ($changed) {
            // Hanya nama field yang dicatat, bukan nilainya (app secret rahasia).
            Activity::record('updated', 'tiktok', 'Pengaturan TikTok diubah', $setting, [], ['field' => implode(', ', $changed)]);
        }

        return ['success', 'Pengaturan TikTok disimpan.'];
    }
}
