<?php

namespace App\Support\Marketplace;

use App\Http\Controllers\Concerns\ResolvesSkuTarget;
use App\Jobs\RunMarketplaceTask;
use App\Models\MarketplaceSyncLog;
use App\Models\ShopeeShop;
use App\Models\ShopeeSkuMapping;
use App\Models\TiktokShop;
use App\Models\TiktokSkuMapping;
use App\Services\MarketplaceShopSync;
use App\Services\Shopee\ShopeeCatalog;
use App\Services\Shopee\ShopeeException;
use App\Services\Shopee\ShopeeStockSync;
use App\Services\Tiktok\TiktokCatalog;
use App\Services\Tiktok\TiktokException;
use App\Services\Tiktok\TiktokStockSync;
use App\Support\Frontend;
use App\Support\SearchTerms;
use App\Support\SkuLookup;
use App\Support\SkuMappingExport;
use App\Support\SkuMappingProblems;
use App\Support\StockPushError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Halaman Pemetaan SKU satu toko (Shopee / TikTok): daftar SKU toko ↔ SKU Optima,
 * ringkasan, card masalah, ekspor, dan semua aksinya. Dipakai controller Blade
 * (shopee.mappings.* / tiktok.mappings.*) dan API Next.js; aksi mengembalikan
 * [jenis pesan, teks].
 */
class SkuMappings
{
    use ResolvesSkuTarget;

    public const PER_PAGE = 25;

    public const STATUSES = [
        'unmapped' => 'Belum dipetakan',
        'mapped' => 'Sudah dipetakan',
        'failed' => 'Gagal kirim stok',
        'bundle_like' => 'Mirip paket, dipetakan ke produk',
        'sku_conflict' => 'Beda dari SKU gudang yang sama',
        'inactive_target' => 'Dipetakan ke produk/paket nonaktif',
        'removed' => 'Tidak ada di toko',
    ];

    public readonly string $platform;

    public function __construct(private Request $request, public readonly ShopeeShop|TiktokShop $shop)
    {
        $this->platform = $shop instanceof ShopeeShop ? 'shopee' : 'tiktok';
    }

    public static function platformName(string $platform): string
    {
        return $platform === 'shopee' ? 'Shopee' : 'TikTok';
    }

    public function wantsExport(): bool
    {
        return $this->request->input('export') === 'xlsx';
    }

    public function query(): HasMany|Builder
    {
        $request = $this->request;
        $shopee = $this->platform === 'shopee';

        return $this->shop->mappings()
            ->with(['variant.product:id,name', 'bundle:id,sku,name'])
            // Banyak SKU ditempel sekaligus: cocok persis SKU channel, ID produk, SKU Optima yang dipetakan, atau nama.
            ->tap(fn (Builder $query) => SearchTerms::apply($query, SearchTerms::fromRequest($request),
                fn ($q, string $search, string $like) => $shopee
                    ? $q->where('shopee_sku', 'like', $like)->orWhere('item_name', 'like', $like)->orWhere('model_name', 'like', $like)->orWhere('item_id', 'like', $like)
                    : $q->where('seller_sku', 'like', $like)->orWhere('product_name', 'like', $like)->orWhere('sku_name', 'like', $like)->orWhere('product_id', 'like', $like)->orWhere('sku_id', 'like', $like),
                fn ($q, array $terms) => ($shopee
                    ? $q->whereIn('shopee_sku', $terms)->orWhereIn('item_name', $terms)->orWhereIn('model_name', $terms)->orWhereIn('item_id', $terms)
                    : $q->whereIn('seller_sku', $terms)->orWhereIn('product_name', $terms)->orWhereIn('sku_name', $terms)->orWhereIn('product_id', $terms)->orWhereIn('sku_id', $terms))
                    ->orWhereHas('variant', fn ($v) => $v->whereIn('sku', $terms))
                    ->orWhereHas('bundle', fn ($b) => $b->whereIn('sku', $terms))))
            // SKU yang sudah tidak ada di toko hanya tampil di filter "Tidak ada di toko".
            ->when($request->input('status') === 'removed', fn ($q) => $q->whereNotNull('removed_at'), fn ($q) => $q->whereNull('removed_at'))
            ->when($request->input('status') === 'mapped', fn ($q) => $q->where(fn ($q) => $q->whereNotNull('product_variant_id')->orWhereNotNull('bundle_id')))
            // Filter masalah (belum dipetakan, gagal kirim, mirip paket, beda SKU, nonaktif) = card Masalah pemetaan.
            ->when(in_array($request->input('status'), SkuMappingProblems::KEYS, true), fn ($q) => SkuMappingProblems::scope($q, $request->input('status'), $this->platform))
            ->when($shopee, fn ($q) => $q->orderBy('item_name')->orderBy('model_name'), fn ($q) => $q->orderBy('product_name')->orderBy('sku_name'));
    }

    /** @return array{total: int, unmapped: int, failed: int, removed: int, bundleLike: int} */
    public function summary(): array
    {
        $m = fn () => $this->shop->mappings();

        return [
            'total' => $m()->whereNull('removed_at')->count(),
            'unmapped' => $m()->whereNull('removed_at')->whereNull('product_variant_id')->whereNull('bundle_id')->count(),
            'failed' => $m()->whereNull('removed_at')->whereNotNull('stock_error')->count(),
            'removed' => $m()->whereNotNull('removed_at')->count(),
            'bundleLike' => $m()->whereNull('removed_at')->bundleLike()->count(),
        ];
    }

    public function export(): BinaryFileResponse
    {
        return SkuMappingExport::download($this->request, $this->shop, $this->query(), $this->summary());
    }

    public function viewData(): array
    {
        return [
            'shop' => $this->shop,
            'mappings' => $this->query()->paginate(self::PER_PAGE)->withQueryString(),
            'problems' => SkuMappingProblems::for($this->platform, $this->shop)->all($this->request->user()),
            ...$this->summary(),
        ];
    }

    /** Isi halaman Pemetaan SKU untuk Next.js. */
    public function api(): array
    {
        $user = $this->request->user();
        $p = $this->platform;
        $name = self::platformName($p);
        $shop = $this->shop;
        $shopee = $p === 'shopee';
        $canMap = $user->can("{$p}.mapping");
        $summary = $this->summary();
        $rows = $this->query()->paginate(self::PER_PAGE)->withQueryString();
        $base = "/api/marketplace/shops/{$p}/{$shop->id}/mappings";

        $rows->setCollection($rows->getCollection()->map(function (ShopeeSkuMapping|TiktokSkuMapping $m) use ($shopee, $p, $base, $canMap) {
            $sku = $shopee ? $m->shopee_sku : $m->seller_sku;
            $why = $m->stock_error ? StockPushError::explain($p, $m->stock_error) : null;

            return [
                'id' => $m->id,
                'name' => $shopee ? ($m->item_name ?? 'Item '.$m->item_id) : ($m->product_name ?? 'Produk '.$m->product_id),
                'variation' => $shopee ? $m->model_name : $m->sku_name,
                'ids' => $shopee ? $m->item_id.($m->model_id ? '/'.$m->model_id : '') : $m->product_id.'/'.$m->sku_id,
                'sku' => $sku,
                'removed_since' => $m->removed_at?->format('d/m/Y'),
                'bundle_like' => $m->looksLikeBundle(),
                'target' => $m->targetKey() ? ['value' => $m->targetKey(), 'text' => $m->variant ? $m->variant->displayName() : 'Paket · '.$m->bundle->displayName()] : null,
                'auto' => $m->match_type === 'auto',
                'stock_pushed' => $m->stock_pushed,
                'stock_pushed_human' => $m->stock_pushed_at?->diffForHumans(),
                'stock_error' => $m->stock_error ? ['title' => $why['title'], 'detail' => $m->stock_error, 'fix' => $why['fix']] : null,
                'create_bundle_url' => $canMap && $m->looksLikeBundle()
                    ? Frontend::url('master.bundles.create', ['sku' => $sku, 'name' => $shopee ? $m->item_name : $m->product_name, 'variant' => $m->product_variant_id, 'map' => "{$p}:{$m->id}"])
                    : null,
                'urls' => ['update' => "{$base}/{$m->id}", 'destroy' => "{$base}/{$m->id}", 'not_bundle' => "{$base}/{$m->id}/not-bundle"],
            ];
        }));

        return [
            'platform' => $p,
            'platform_name' => $name,
            'shop' => ['id' => $shop->id, 'name' => $shop->displayName(), 'connected' => $shop->isConnected()],
            'summary' => [...$summary, 'mapped' => $summary['total'] - $summary['unmapped']],
            'problems' => array_map(fn ($problem) => [...$problem, 'actions' => array_map(fn ($a) => [...$a, 'href' => self::rewriteActionUrl($a['href'], $a['method'], $base)], $problem['actions'])],
                SkuMappingProblems::for($p, $shop)->all($user)),
            'statuses' => collect(self::STATUSES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label.match ($key) {
                'failed' => " ({$summary['failed']})",
                'bundle_like' => " ({$summary['bundleLike']})",
                'removed' => " ({$summary['removed']})",
                default => '',
            }])->values()->all(),
            'rows' => $rows,
            'can' => ['map' => $canMap],
            'fields' => $shopee
                ? [
                    ['name' => 'item_id', 'label' => 'Item ID', 'type' => 'number', 'required' => true, 'min' => 1, 'tip' => 'ID produk di Shopee, terlihat di URL produk Seller Centre.'],
                    ['name' => 'model_id', 'label' => 'Model ID', 'type' => 'number', 'min' => 0, 'hint' => '0 / kosong untuk produk tanpa variasi.', 'tip' => 'ID variasi di Shopee. Isi 0 untuk produk tanpa variasi.'],
                    ['name' => 'shopee_sku', 'label' => 'SKU Shopee', 'hint' => 'Dicocokkan otomatis ke SKU varian / paket.'],
                    ['name' => 'item_name', 'label' => 'Nama produk'],
                    ['name' => 'model_name', 'label' => 'Nama variasi'],
                ]
                : [
                    ['name' => 'product_id', 'label' => 'Product ID', 'inputmode' => 'numeric', 'required' => true, 'tip' => 'ID produk di TikTok Shop, terlihat di Seller Center.'],
                    ['name' => 'sku_id', 'label' => 'SKU ID', 'inputmode' => 'numeric', 'required' => true, 'hint' => 'ID SKU di TikTok (bukan Seller SKU).'],
                    ['name' => 'seller_sku', 'label' => 'Seller SKU', 'hint' => 'Dicocokkan otomatis ke SKU varian / paket.'],
                    ['name' => 'product_name', 'label' => 'Nama produk'],
                    ['name' => 'sku_name', 'label' => 'Nama variasi'],
                ],
            'urls' => [
                'shops' => Frontend::url('marketplace.shops', ['platform' => $p]),
                'export' => route("{$p}.mappings.index", [$shop, ...$this->request->except(['export', 'page']), 'export' => 'xlsx']),
                'lookup' => '/api/marketplace/mapping-targets',
                'store' => $base,
                'auto_match' => "{$base}/auto-match",
                'pull' => "{$base}/pull",
            ],
            'filtered' => $this->request->hasAny(['search', 'status']),
        ];
    }

    /** Aksi POST di card masalah (route web shopee.mappings.*) → endpoint API; tautan GET dibiarkan (sudah Frontend::url). */
    private static function rewriteActionUrl(string $href, string $method, string $base): string
    {
        if ($method !== 'POST') {
            return $href;
        }
        $path = parse_url($href, PHP_URL_PATH) ?? '';
        $query = parse_url($href, PHP_URL_QUERY);

        return match (true) {
            str_ends_with($path, '/mappings/fix') => "{$base}/fix".($query ? "?{$query}" : ''),
            str_ends_with($path, '/mappings/retry-stock') => "{$base}/retry-stock",
            str_ends_with($path, '/mappings/auto-match') => "{$base}/auto-match",
            default => $href,
        };
    }

    /* ---------- Aksi ---------- */

    /** Tambah baris manual (sebelum bisa ditarik dari marketplace, atau untuk koreksi). */
    public function store(): array
    {
        $request = $this->request;
        $shop = $this->shop;

        if ($shop instanceof ShopeeShop) {
            $data = $request->validate([
                'item_id' => ['required', 'integer', 'min:1'],
                'model_id' => ['nullable', 'integer', 'min:0'],
                'shopee_sku' => ['nullable', 'string', 'max:100'],
                'item_name' => ['nullable', 'string', 'max:255'],
                'model_name' => ['nullable', 'string', 'max:255'],
                'target' => ['nullable', 'string'],
            ], [], ['item_id' => 'Item ID', 'model_id' => 'Model ID', 'shopee_sku' => 'SKU Shopee', 'item_name' => 'nama produk', 'model_name' => 'nama variasi']);

            $data['model_id'] = (int) ($data['model_id'] ?? 0);

            $request->validate([
                'item_id' => [Rule::unique('shopee_sku_mappings')->where('shopee_shop_id', $shop->id)->where('model_id', $data['model_id'])],
            ], ['item_id.unique' => 'Item ID & Model ID ini sudah ada di daftar pemetaan toko.']);
        } else {
            $data = $request->validate([
                'product_id' => ['required', 'string', 'max:40', 'regex:/^\d+$/'],
                'sku_id' => ['required', 'string', 'max:40', 'regex:/^\d+$/', Rule::unique('tiktok_sku_mappings')->where('tiktok_shop_id', $shop->id)],
                'seller_sku' => ['nullable', 'string', 'max:100'],
                'product_name' => ['nullable', 'string', 'max:255'],
                'sku_name' => ['nullable', 'string', 'max:255'],
                'target' => ['nullable', 'string'],
            ], ['sku_id.unique' => 'SKU ID ini sudah ada di daftar pemetaan toko.'], [
                'product_id' => 'Product ID', 'sku_id' => 'SKU ID', 'seller_sku' => 'Seller SKU', 'product_name' => 'nama produk', 'sku_name' => 'nama variasi',
            ]);
        }

        $mapping = $shop->mappings()->create([...collect($data)->except('target')->all(), ...$this->target($request->input('target'))]);

        if (! $mapping->isMapped()) {
            $this->catalog()->autoMatch($shop);
        }

        return ['success', 'Baris pemetaan ditambahkan.'.$this->relinkOrders()];
    }

    public function mapping(int $id): ShopeeSkuMapping|TiktokSkuMapping
    {
        return $this->shop->mappings()->findOrFail($id);
    }

    public function update(ShopeeSkuMapping|TiktokSkuMapping $mapping): array
    {
        $mapping->update($this->target($this->request->input('target')));

        return ['success', $mapping->isMapped() ? 'Pemetaan SKU disimpan.'.$this->relinkOrders() : 'Pemetaan SKU dikosongkan.'];
    }

    public function destroy(ShopeeSkuMapping|TiktokSkuMapping $mapping): array
    {
        $mapping->delete();

        return ['success', 'Baris pemetaan dihapus.'];
    }

    public function autoMatch(): array
    {
        $matched = $this->catalog()->autoMatch($this->shop);

        return ['success', ($matched ? "{$matched} baris cocok otomatis berdasarkan SKU." : 'Tidak ada SKU baru yang cocok. Petakan sisanya secara manual.').$this->relinkOrders()];
    }

    /**
     * Tombol di card Masalah pemetaan: petakan ulang SKU yang dipetakan ke SKU Optima
     * berbeda padahal ada varian/paket dengan SKU persis sama (aturan Cocokkan Otomatis).
     */
    public function fix(): array
    {
        $this->request->validate(['problem' => ['required', Rule::in(['sku_conflict'])]]);

        $column = SkuMappingProblems::skuColumn($this->platform);
        $lookup = new SkuLookup;
        $fixed = 0;

        SkuMappingProblems::scope($this->shop->mappings()->getQuery(), 'sku_conflict', $this->platform)->get()
            ->each(function (ShopeeSkuMapping|TiktokSkuMapping $mapping) use ($lookup, $column, &$fixed) {
                [$variantId, $bundleId] = $lookup->find($mapping->{$column});

                if ($variantId || $bundleId) {
                    $mapping->update(['product_variant_id' => $variantId, 'bundle_id' => $bundleId, 'match_type' => 'auto', 'stock_error' => null]);
                    $fixed++;
                }
            });

        return ['success', $fixed
            ? "{$fixed} SKU dipetakan ulang mengikuti SKU yang sama di gudang. Stok terbarunya dikirim pada kiriman stok berikutnya.".$this->relinkOrders()
            : 'Tidak ada SKU yang perlu dipetakan ulang.'];
    }

    /** Kirim ulang stok toko ini sekarang, untuk SKU yang gagal kirim. */
    public function retryStock(): array
    {
        $p = $this->platform;
        $shop = $this->shop;
        abort_unless(MarketplaceShopSync::canSync($this->request->user(), $p, $shop), 403, 'Anda tidak punya izin menyinkron toko ini.');

        if (! $shop->isSyncable()) {
            return ['error', 'Toko belum bisa disinkron: pastikan toko aktif, terhubung, dan gudang pengirimnya sudah dipilih.'];
        }

        if (! $shop->stock_push) {
            return ['error', 'Kirim stok untuk toko ini sedang dimatikan. Nyalakan dulu di daftar toko.'];
        }

        @set_time_limit(600);

        try {
            $result = MarketplaceSyncLog::track($p, $shop, 'stock',
                fn () => $shop instanceof ShopeeShop ? app(ShopeeStockSync::class)->push($shop) : app(TiktokStockSync::class)->push($shop),
                fn (array $r) => [$r['failed'] ? 'failed' : 'success', 'Kirim ulang: '.($r['models'] ?? $r['skus']).' SKU dikirim'.($r['failed'] ? ', '.count($r['failed']).' gagal' : '')]);
        } catch (ShopeeException|TiktokException $e) {
            return ['error', 'Kirim ulang stok gagal: '.$e->getMessage()];
        }

        $left = count($result['failed']);

        if ($left === 0) {
            return ['success', 'Stok dikirim ulang dan semua SKU diterima '.self::platformName($p).'.'];
        }

        $why = StockPushError::summary($p, SkuMappingProblems::scope($shop->mappings()->getQuery(), 'failed', $p)->get());

        return ['error', "Stok dikirim ulang, {$left} SKU masih ditolak. {$why['next']}"];
    }

    /** SKU mirip paket yang memang bukan paket: jangan dihitung masalah lagi. */
    public function notBundle(ShopeeSkuMapping|TiktokSkuMapping $mapping): array
    {
        $mapping->update(['bundle_like_ignored_at' => now()]);

        return ['success', 'SKU '.$mapping->{SkuMappingProblems::skuColumn($this->platform)}.' ditandai bukan paket dan tidak dihitung masalah lagi.'];
    }

    /** Tarik daftar produk & variasi dari marketplace lalu cocokkan otomatis (lewat antrean, hindari 504). */
    public function pull(): array
    {
        if (! $this->shop->isConnected()) {
            return ['error', 'Toko perlu diotorisasi ulang sebelum produk bisa ditarik.'];
        }

        return RunMarketplaceTask::start('pull', $this->platform, $this->shop, $this->request->user()->id)
            ? ['success', RunMarketplaceTask::queuedMessage()]
            : ['warning', RunMarketplaceTask::busyMessage()];
    }

    private function catalog(): ShopeeCatalog|TiktokCatalog
    {
        return $this->platform === 'shopee' ? app(ShopeeCatalog::class) : app(TiktokCatalog::class);
    }
}
