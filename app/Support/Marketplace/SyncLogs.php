<?php

namespace App\Support\Marketplace;

use App\Http\Controllers\Marketplace\MarketplaceSyncLogController as Logs;
use App\Jobs\ProcessMarketplaceWebhook;
use App\Models\MarketplaceSyncLog;
use App\Models\MarketplaceWebhookEvent;
use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Services\MarketplaceShopSync;
use App\Services\Shopee\ShopeeException;
use App\Services\Shopee\ShopeeStockSync;
use App\Services\Tiktok\TiktokException;
use App\Services\Tiktok\TiktokStockSync;
use App\Support\BackgroundHealth;
use App\Support\FailedJobs;
use App\Support\Frontend;
use App\Support\ShopAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Riwayat sinkron per toko, push yang masuk dari Shopee / TikTok dan job antrean
 * gagal, plus aksi kirim ulang / proses ulang. Dipakai controller Blade dan API Next.js.
 */
class SyncLogs
{
    public const PER_PAGE = 50;

    public readonly Collection $shops;

    /** @var list<string> */
    public readonly array $platforms;

    public readonly bool $jobsVisible;

    public readonly string $tab;

    /** @var array{platform: string, shop: ShopeeShop|TiktokShop}|null */
    public readonly ?array $shop;

    public function __construct(private Request $request)
    {
        $user = $request->user();
        $this->shops = MarketplaceShopSync::shopsFor($user);
        $this->platforms = collect(['shopee', 'tiktok'])->filter(fn ($p) => $user->can("{$p}.view"))->values()->all();
        // Job gagal berisi data semua toko, jadi hanya untuk user tanpa batas gudang & toko.
        $this->jobsVisible = $user->hasUnrestrictedAccess();
        $this->tab = in_array($request->input('tab'), $this->jobsVisible ? ['push', 'jobs'] : ['push'], true) ? $request->input('tab') : 'logs';
        [$platform, $shopId] = array_pad(explode('-', (string) $request->input('shop'), 2), 2, null);
        $this->shop = $this->shops->first(fn ($row) => $row['platform'] === $platform && (string) $row['shop']->id === $shopId);
    }

    public function rows(): LengthAwarePaginator
    {
        $request = $this->request;
        $shop = $this->shop;

        if ($this->tab === 'logs') {
            return ShopAccess::restrict(MarketplaceSyncLog::query())
                ->whereIn('platform', $this->platforms)
                ->when($shop, fn ($q) => $q->where('platform', $shop['platform'])->where('shop_ref', $shop['shop']->id))
                ->when(isset(Logs::STATUSES[$request->input('status')]), fn ($q) => $q->where('status', $request->input('status')))
                ->when(isset(MarketplaceSyncLog::PARTS[$request->input('part')]), fn ($q) => $q->where('part', 'like', '%'.$request->input('part').'%'))
                ->latest('started_at')->latest('id')
                ->paginate(self::PER_PAGE)->withQueryString();
        }
        if ($this->tab === 'jobs') {
            return FailedJobs::paginate();
        }

        return ShopAccess::restrict(MarketplaceWebhookEvent::query())
            ->whereIn('platform', $this->platforms)
            ->when($shop, fn ($q) => $q->where('platform', $shop['platform'])->where('shop_ref', $shop['shop']->id))
            ->when(isset(Logs::PUSH_STATUSES[$request->input('status')]), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), fn ($q) => $q->where('order_id', 'like', '%'.trim((string) $request->input('search')).'%'))
            ->latest('id')
            ->paginate(self::PER_PAGE)->withQueryString();
    }

    public function summary(): array
    {
        return [
            'failed_today' => ShopAccess::restrict(MarketplaceSyncLog::query())->whereIn('platform', $this->platforms)->failed()->where('started_at', '>=', now()->startOfDay())->count(),
            'failed_stock' => $this->shops->sum(fn ($row) => $row['shop']->mappings()->whereNotNull('stock_error')->count()),
            'failed_push' => ShopAccess::restrict(MarketplaceWebhookEvent::query())->whereIn('platform', $this->platforms)->where('status', 'failed')->count(),
            'last_push' => ShopAccess::restrict(MarketplaceWebhookEvent::query())->whereIn('platform', $this->platforms)->max('created_at'),
            'failed_jobs' => $this->jobsVisible ? FailedJobs::count() : 0,
        ];
    }

    public function shopNames(): Collection
    {
        return $this->shops->mapWithKeys(fn ($row) => [$row['platform'].'-'.$row['shop']->id => $row['shop']->displayName()]);
    }

    public function viewData(): array
    {
        return [
            'tab' => $this->tab,
            'jobsVisible' => $this->jobsVisible,
            'health' => BackgroundHealth::problems(),
            'rows' => $this->rows(),
            'shops' => $this->shops,
            'shop' => $this->shop,
            'shopNames' => $this->shopNames(),
            'summary' => $this->summary(),
        ];
    }

    public static function duration(int $ms): string
    {
        return $ms >= 60000 ? round($ms / 60000, 1).' mnt' : ($ms >= 1000 ? round($ms / 1000, 1).' dtk' : $ms.' ms');
    }

    /** Isi halaman Riwayat Sinkron untuk Next.js. */
    public function api(): array
    {
        $user = $this->request->user();
        $rows = $this->rows();
        $names = $this->shopNames();
        $summary = $this->summary();
        $tab = $this->tab;
        $time = fn (Carbon $at) => ['text' => $at->translatedFormat('d M H:i'), 'title' => $at->translatedFormat('d M Y H:i:s'), 'human' => $at->diffForHumans()];

        $rows->setCollection($rows->getCollection()->map(fn ($row) => match ($tab) {
            'logs' => [
                'id' => $row->id,
                'time' => $time($row->started_at),
                'platform' => $row->platform,
                'shop' => $names[$row->platform.'-'.$row->shop_ref] ?? $row->shop_name,
                'part' => $row->partLabel(),
                'trigger' => MarketplaceSyncLog::TRIGGERS[$row->trigger] ?? $row->trigger,
                'ok' => $row->status === 'success',
                'summary' => $row->summary,
                'error' => $row->error,
                'duration' => self::duration((int) $row->duration_ms),
            ],
            'jobs' => [
                'id' => $row->id,
                'time' => $time($row->failed_at),
                'label' => $row->label,
                'error' => $row->error,
                'detail' => $row->detail,
            ],
            default => [
                'id' => $row->id,
                'time' => $time($row->created_at),
                'platform' => $row->platform,
                'shop' => $names[$row->platform.'-'.$row->shop_ref] ?? ($row->shop_id ?: 'Semua toko'),
                'type' => MarketplaceWebhookEvent::label($row->platform, (int) $row->event_type),
                'order_id' => $row->order_id,
                'status' => ['key' => $row->status, 'label' => Logs::PUSH_STATUSES[$row->status] ?? $row->status],
                'error' => $row->error,
                'attempts' => (int) $row->attempts,
            ],
        }));

        $lastPush = $summary['last_push'] ? Carbon::parse($summary['last_push']) : null;
        $canRetry = $user->canAny(['shopee.sync', 'tiktok.sync']);

        return [
            'tab' => $tab,
            'jobs_visible' => $this->jobsVisible,
            'health' => BackgroundHealth::problems(),
            'summary' => [
                ...$summary,
                'last_push' => $lastPush ? ['human' => $lastPush->diffForHumans(), 'title' => $lastPush->translatedFormat('d M Y H:i')] : null,
            ],
            'options' => [
                'shops' => $this->shops->map(fn ($row) => ['value' => $row['platform'].'-'.$row['shop']->id, 'label' => ($row['platform'] === 'shopee' ? 'Shopee' : 'TikTok').' · '.$row['shop']->displayName()])->values()->all(),
                'parts' => collect(MarketplaceSyncLog::PARTS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
                'statuses' => collect($tab === 'push' ? Logs::PUSH_STATUSES : Logs::STATUSES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            ],
            'rows' => $rows,
            'can' => ['retry' => $canRetry],
            'urls' => [
                'products_error' => Frontend::url('marketplace.products', ['status' => 'error']),
                'retry_stock' => '/api/marketplace/sync-logs/retry-stock',
                'retry_push' => '/api/marketplace/sync-logs/retry-push',
                'retry_job' => '/api/marketplace/sync-logs/failed-jobs/retry',
                'forget_job' => '/api/marketplace/sync-logs/failed-jobs',
            ],
            'filtered' => $this->request->hasAny(['search', 'status', 'shop', 'part']),
        ];
    }

    /* ---------- Aksi ---------- */

    /**
     * Kirim ulang semua stok ke toko yang punya SKU gagal kirim (dan boleh disinkron user ini).
     *
     * @return array{0: string, 1: string}
     */
    public static function retryStock(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->canAny(['shopee.sync', 'tiktok.sync']), 403, 'Anda tidak punya izin menyinkron toko marketplace.');

        $targets = MarketplaceShopSync::shopsFor($user)
            ->filter(fn ($row) => $row['shop']->isSyncable() && MarketplaceShopSync::canSync($user, $row['platform'], $row['shop']))
            ->filter(fn ($row) => $row['shop']->mappings()->whereNotNull('stock_error')->exists());

        if ($targets->isEmpty()) {
            return ['success', 'Tidak ada stok gagal yang perlu dikirim ulang.'];
        }

        @set_time_limit(600);
        $shopee = app(ShopeeStockSync::class);
        $tiktok = app(TiktokStockSync::class);
        $messages = [];
        $failed = false;

        foreach ($targets as ['platform' => $platform, 'shop' => $shop]) {
            try {
                $result = MarketplaceSyncLog::track($platform, $shop, 'stock', fn () => $shop instanceof ShopeeShop ? $shopee->push($shop) : $tiktok->push($shop),
                    fn (array $r) => [$r['failed'] ? 'failed' : 'success', 'Kirim ulang: '.($r['models'] ?? $r['skus']).' SKU dikirim'.($r['failed'] ? ', '.count($r['failed']).' gagal' : '')]);
                $left = count($result['failed']);
                $failed = $failed || $left > 0;
                $messages[] = $shop->displayName().': '.($left ? "{$left} masih gagal" : 'berhasil');
            } catch (ShopeeException|TiktokException $e) {
                $failed = true;
                $messages[] = $shop->displayName().': '.$e->getMessage();
            }
        }

        return [$failed ? 'error' : 'success', 'Kirim ulang stok. '.implode(' | ', $messages)];
    }

    /**
     * Proses ulang push yang gagal (dalam 7 hari terakhir).
     *
     * @return array{0: string, 1: string}
     */
    public static function retryPush(Request $request): array
    {
        $platforms = collect(['shopee', 'tiktok'])->filter(fn ($p) => $request->user()->can("{$p}.sync"))->values()->all();
        abort_if($platforms === [], 403, 'Anda tidak punya izin menyinkron toko marketplace.');

        $events = ShopAccess::restrict(MarketplaceWebhookEvent::query())->whereIn('platform', $platforms)->where('status', 'failed')
            ->where('created_at', '>=', now()->subDays(7))->get();

        foreach ($events as $event) {
            $event->update(['status' => 'pending', 'attempts' => 0, 'error' => null]);
            ProcessMarketplaceWebhook::dispatch($event->id);
        }

        return ['success', $events->isEmpty() ? 'Tidak ada push gagal yang perlu diproses ulang.' : "{$events->count()} push dimasukkan ke antrean untuk diproses ulang."];
    }

    /** @return array{0: string, 1: string} */
    public static function retryJob(Request $request, ?string $job = null): array
    {
        self::guardJobs($request);
        $count = FailedJobs::retry($job);

        return ['success', $count ? "{$count} job dimasukkan lagi ke antrean." : 'Tidak ada job gagal yang perlu diulang.'];
    }

    /** @return array{0: string, 1: string} */
    public static function forgetJob(Request $request, ?string $job = null): array
    {
        self::guardJobs($request);
        $count = FailedJobs::forget($job);

        return ['success', "{$count} job gagal dihapus dari daftar."];
    }

    private static function guardJobs(Request $request): void
    {
        abort_unless($request->user()->canAny(['shopee.sync', 'tiktok.sync']), 403, 'Anda tidak punya izin menyinkron toko marketplace.');
        abort_unless($request->user()->hasUnrestrictedAccess(), 403, 'Job gagal hanya bisa dikelola user dengan akses semua gudang dan semua toko.');
    }
}
