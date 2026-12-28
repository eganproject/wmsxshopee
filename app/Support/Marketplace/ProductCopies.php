<?php

namespace App\Support\Marketplace;

use App\Jobs\CopyShopeeProducts;
use App\Models\ShopeeProductCopy;
use App\Models\ShopeeShop;
use App\Support\Frontend;
use App\Support\MarketplaceStorefront;
use App\Support\SearchTerms;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Salin Produk antar toko Shopee: pilih toko sumber, centang produknya (dari
 * listing yang sudah ditarik ke Produk Channel), pilih toko tujuan dan opsi
 * status tayang & stok awal, lalu produk dibuat di toko tujuan lewat antrean
 * (App\Jobs\CopyShopeeProducts). Dipakai controller Blade dan API Next.js.
 */
class ProductCopies
{
    public const PER_PAGE = 50;

    /** @var Collection<int, ShopeeShop> */
    private Collection $shops;

    private ?ShopeeShop $source;

    private ?ShopeeShop $target;

    public function __construct(private Request $request)
    {
        $this->shops = ShopeeShop::orderBy('environment')->orderBy('shop_name')->get();
        $this->source = $this->shops->firstWhere('id', (int) $request->input('source'));
        $this->target = $this->shops->firstWhere('id', (int) $request->input('target'));
    }

    /** @return Collection<int, ShopeeShop> toko tujuan yang mungkin: beda toko, lingkungan sama */
    private function targets(): Collection
    {
        $source = $this->source;

        return $this->shops->filter(fn (ShopeeShop $s) => $source && $s->id !== $source->id && $s->environment === $source->environment)->values();
    }

    /** @return Collection<int, ShopeeProductCopy> */
    private function history(): Collection
    {
        return ShopeeProductCopy::with(['sourceShop', 'targetShop', 'user'])
            ->whereIn('source_shop_id', $this->shops->pluck('id'))
            ->latest()->limit(10)->get();
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        $listings = $this->source ? $this->listings($this->source, $this->request)->paginate(self::PER_PAGE)->withQueryString() : null;

        return [
            'shops' => $this->shops,
            'source' => $this->source,
            'target' => $this->target,
            'targets' => $this->targets(),
            'listings' => $listings,
            'existing' => $this->source && $this->target ? $this->existingSkus($this->source, $this->target, $listings) : collect(),
            'variants' => $listings ? $this->variantNames($this->source, $listings) : collect(),
            'history' => $this->history(),
        ];
    }

    /** @return array<string, mixed> */
    public function api(): array
    {
        $source = $this->source;
        $target = $this->target;
        $listings = $source ? $this->listings($source, $this->request)->paginate(self::PER_PAGE)->withQueryString() : null;
        $existing = $source && $target ? $this->existingSkus($source, $target, $listings) : collect();
        $variants = $listings ? $this->variantNames($source, $listings) : collect();
        $shopLabel = fn (ShopeeShop $shop) => $shop->displayName().($shop->environment === 'test' ? ' (test)' : '').(filled($shop->region) ? ' · '.$shop->region : '');

        $rows = $listings ? collect($listings->items())->map(function (object $listing) use ($source, $existing, $variants) {
            $names = $variants[$listing->item_id] ?? collect();

            return [
                'item_id' => (int) $listing->item_id,
                'name' => $listing->item_name ?: 'Produk #'.$listing->item_id,
                'image_url' => $listing->image_url,
                'storefront_url' => MarketplaceStorefront::shopee($source, (int) $listing->item_id),
                'existing' => (int) ($existing[$listing->item_id] ?? 0),
                'sku_count' => (int) $listing->sku_count,
                'has_variants' => (int) $listing->max_model_id > 0,
                'variant_names' => $names->values()->all(),
                'first_sku' => $listing->first_sku,
                'min_price' => $listing->min_price !== null ? (float) $listing->min_price : null,
                'max_price' => $listing->max_price !== null ? (float) $listing->max_price : null,
                'total_stock' => $listing->total_stock !== null ? (int) $listing->total_stock : null,
                'channel_status' => $listing->channel_status,
                'live' => $listing->channel_status === 'NORMAL',
            ];
        })->values()->all() : [];

        $regionMismatch = $source && $target && filled($source->region) && filled($target->region) && $source->region !== $target->region;

        return [
            'shops' => $this->shops->map(fn (ShopeeShop $s) => ['value' => (string) $s->id, 'label' => $shopLabel($s)])->values()->all(),
            'targets' => $this->targets()->map(fn (ShopeeShop $s) => ['value' => (string) $s->id, 'label' => $shopLabel($s)])->values()->all(),
            'source' => $source ? ['id' => $source->id, 'name' => $source->displayName(), 'region' => $source->region] : null,
            'target' => $target ? [
                'id' => $target->id,
                'name' => $target->displayName(),
                'region' => $target->region,
                'connected' => $target->isConnected(),
                'status_label' => ShopeeShop::STATUSES[$target->status] ?? $target->status,
            ] : null,
            'region_mismatch' => $regionMismatch,
            'ready' => (bool) ($source && $target && $target->isConnected() && ! $regionMismatch),
            'item_statuses' => collect(ShopeeProductCopy::ITEM_STATUSES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'stock_modes' => collect(ShopeeProductCopy::STOCK_MODES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'rows' => $rows,
            'pagination' => $listings,
            'history' => $this->history()->map(fn (ShopeeProductCopy $batch) => [
                'id' => $batch->id,
                'created_at' => $batch->created_at->translatedFormat('d M Y H:i'),
                'from' => $batch->sourceShop?->displayName() ?? '-',
                'to' => $batch->targetShop?->displayName() ?? '-',
                'total' => $batch->total,
                'succeeded' => $batch->succeeded,
                'failed' => $batch->failed,
                'done' => $batch->isDone(),
                'status_label' => $batch->statusLabel(),
                'user' => $batch->user?->name ?? '-',
                'url' => Frontend::url('marketplace.copy-products.show', ['copy' => $batch]),
            ])->values()->all(),
            'can' => ['connect' => $this->request->user()->can('shopee.connect')],
            'sync_products' => Shops::syncProductsButton($this->request),
            'urls' => [
                'shops' => Frontend::url('marketplace.shops', ['platform' => 'shopee']),
                'store' => '/api/marketplace/copy-products',
            ],
            'filtered' => $this->request->hasAny(['search', 'listing']),
        ];
    }

    /**
     * Buat batch salin produk dan jalankan di latar belakang.
     *
     * @return array{0: string, 1: string, 2: string} [type, message, redirect]
     */
    public function store(): array
    {
        $request = $this->request;
        $shopIds = ShopeeShop::pluck('id')->all();

        $data = $request->validate([
            'source' => ['required', 'integer', Rule::in($shopIds)],
            'target' => ['required', 'integer', Rule::in($shopIds), 'different:source'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*' => ['integer'],
            'item_status' => ['required', Rule::in(array_keys(ShopeeProductCopy::ITEM_STATUSES))],
            'stock_mode' => ['required', Rule::in(array_keys(ShopeeProductCopy::STOCK_MODES))],
        ], [
            'items.required' => 'Centang minimal satu produk yang akan disalin.',
            'items.max' => 'Maksimal 200 produk per batch. Salin sisanya di batch berikutnya.',
            'target.different' => 'Toko tujuan harus berbeda dari toko sumber.',
        ]);

        $source = ShopeeShop::findOrFail($data['source']);
        $target = ShopeeShop::findOrFail($data['target']);
        $back = Frontend::url('marketplace.copy-products.index', ['source' => $source->id, 'target' => $target->id]);

        if ($source->environment !== $target->environment) {
            return ['error', 'Toko sumber dan tujuan harus di lingkungan Shopee yang sama (live / test).', $back];
        }

        if (filled($source->region) && filled($target->region) && $source->region !== $target->region) {
            return ['error', "Toko sumber ({$source->region}) dan tujuan ({$target->region}) berbeda negara: kategori, atribut & merek Shopee tidak sama, produk tidak bisa disalin langsung.", $back];
        }

        if (! $target->isConnected() || ! $source->isConnected()) {
            return ['error', 'Kedua toko harus terhubung ke Shopee (status Terhubung) sebelum produk bisa disalin.', $back];
        }

        $items = $source->mappings()->active()
            ->whereIn('item_id', array_unique(array_map('intval', $data['items'])))
            ->orderBy('item_id')->orderBy('model_id')
            ->get()
            ->groupBy('item_id');

        if ($items->isEmpty()) {
            return ['error', 'Produk yang dipilih tidak ditemukan di daftar produk toko sumber. Tarik produk dulu lewat Sinkron Produk.', $back];
        }

        $copy = DB::transaction(function () use ($source, $target, $request, $data, $items) {
            $copy = ShopeeProductCopy::create([
                'source_shop_id' => $source->id,
                'target_shop_id' => $target->id,
                'user_id' => $request->user()->id,
                'item_status' => $data['item_status'],
                'stock_mode' => $data['stock_mode'],
                'total' => $items->count(),
            ]);

            $copy->items()->createMany($items->map(fn (Collection $rows, int $itemId) => [
                'item_id' => $itemId,
                'item_name' => $rows->first()->item_name,
                'item_sku' => $rows->count() === 1 && $rows->first()->model_id === 0 ? $rows->first()->shopee_sku : null,
            ])->values()->all());

            return $copy;
        });

        CopyShopeeProducts::start($copy, $request->user()->id);

        return ['success', "{$copy->total} produk sedang disalin ke {$target->displayName()} di latar belakang. Hasil tiap produk muncul di halaman ini.", Frontend::url('marketplace.copy-products.show', ['copy' => $copy])];
    }

    /** Toko di luar gudang yang boleh diakses user tidak terlihat lewat scope ShopeeShop. */
    public static function guard(ShopeeProductCopy $copy): void
    {
        abort_unless(ShopeeShop::whereKey($copy->source_shop_id)->exists(), 403, 'Anda tidak punya akses ke toko sumber batch ini.');
    }

    /** @return array<string, mixed> */
    public static function showData(ShopeeProductCopy $copy): array
    {
        self::guard($copy);
        $copy->load(['sourceShop', 'targetShop', 'user']);

        return ['copy' => $copy, 'items' => $copy->items()->orderBy('id')->get()];
    }

    /** @return array<string, mixed> */
    public static function showApi(ShopeeProductCopy $copy): array
    {
        ['copy' => $copy, 'items' => $items] = self::showData($copy);

        return [
            'id' => $copy->id,
            'source' => ['id' => $copy->source_shop_id, 'name' => $copy->sourceShop->displayName()],
            'target' => ['id' => $copy->target_shop_id, 'name' => $copy->targetShop->displayName()],
            'created_at' => $copy->created_at->translatedFormat('d M Y H:i'),
            'user' => $copy->user?->name,
            'item_status_label' => ShopeeProductCopy::ITEM_STATUSES[$copy->item_status] ?? $copy->item_status,
            'stock_mode_label' => ShopeeProductCopy::STOCK_MODES[$copy->stock_mode] ?? $copy->stock_mode,
            'done' => $copy->isDone(),
            'status_label' => $copy->statusLabel(),
            'total' => $copy->total,
            'succeeded' => $items->where('status', 'success')->count(),
            'failed' => $items->where('status', 'failed')->count(),
            'pending' => $items->whereIn('status', ['pending', 'running'])->count(),
            'items' => $items->map(fn ($item) => [
                'id' => $item->id,
                'item_id' => $item->item_id,
                'name' => $item->item_name ?: 'Produk #'.$item->item_id,
                'sku' => $item->item_sku,
                'source_url' => $item->sourceUrl(),
                'status' => $item->status,
                'status_label' => $item->statusLabel(),
                'target_item_id' => $item->target_item_id,
                'target_url' => $item->targetUrl(),
                'models_count' => $item->models_count,
                'message' => $item->message,
            ])->values()->all(),
            'can_retry' => $copy->isDone() && $copy->failed > 0,
            'urls' => [
                'index' => Frontend::url('marketplace.copy-products.index', ['source' => $copy->source_shop_id, 'target' => $copy->target_shop_id]),
                'retry' => "/api/marketplace/copy-products/{$copy->id}/retry",
                'channel_products' => Frontend::url('marketplace.channel-products', ['platform' => 'shopee', 'shop' => 'shopee-'.$copy->target_shop_id]),
            ],
        ];
    }

    /**
     * Salin ulang produk yang gagal dalam satu batch baru dengan opsi yang sama.
     *
     * @return array{0: string, 1: string, 2: string|null} [type, message, redirect]
     */
    public function retry(ShopeeProductCopy $copy): array
    {
        self::guard($copy);

        $failed = $copy->items()->where('status', 'failed')->get();

        if ($failed->isEmpty() || ! $copy->isDone()) {
            return ['warning', 'Tidak ada produk gagal yang bisa disalin ulang.', null];
        }

        $request = $this->request;
        $retry = DB::transaction(function () use ($copy, $failed, $request) {
            $retry = ShopeeProductCopy::create([
                ...$copy->only(['source_shop_id', 'target_shop_id', 'item_status', 'stock_mode']),
                'user_id' => $request->user()->id,
                'total' => $failed->count(),
            ]);
            $retry->items()->createMany($failed->map(fn ($row) => $row->only(['item_id', 'item_name', 'item_sku']))->all());

            return $retry;
        });

        CopyShopeeProducts::start($retry, $request->user()->id);

        return ['success', "{$retry->total} produk yang gagal disalin ulang di latar belakang.", Frontend::url('marketplace.copy-products.show', ['copy' => $retry])];
    }

    /** Satu baris per produk (item) di toko sumber, dari tabel pemetaan yang sudah ditarik. */
    private function listings(ShopeeShop $source, Request $request): Builder
    {
        $terms = SearchTerms::fromRequest($request);

        return DB::table('shopee_sku_mappings')
            ->selectRaw('item_id')
            ->selectRaw('MIN(item_name) as item_name')
            ->selectRaw('MIN(image_url) as image_url')
            ->selectRaw('MIN(channel_status) as channel_status')
            ->selectRaw('MIN(channel_price) as min_price')
            ->selectRaw('MAX(channel_price) as max_price')
            ->selectRaw('SUM(channel_stock) as total_stock')
            ->selectRaw('COUNT(*) as sku_count')
            ->selectRaw('MAX(model_id) as max_model_id')
            ->selectRaw('MIN(shopee_sku) as first_sku')
            ->where('shopee_shop_id', $source->id)
            ->whereNull('removed_at')
            // Banyak SKU ditempel sekaligus: cocok persis SKU channel, item ID, atau nama.
            ->when($terms !== [], fn ($q) => $q->whereIn('item_id', fn ($sub) => $sub->select('item_id')->from('shopee_sku_mappings')
                ->where('shopee_shop_id', $source->id)
                ->tap(fn ($sub) => SearchTerms::apply($sub, $terms,
                    fn ($w, string $search, string $like) => $w->where('item_name', 'like', $like)->orWhere('shopee_sku', 'like', $like)->orWhere('model_name', 'like', $like)->orWhere('item_id', 'like', $like),
                    fn ($w, array $terms) => $w->whereIn('shopee_sku', $terms)->orWhereIn('item_id', $terms)->orWhereIn('item_name', $terms)->orWhereIn('model_name', $terms)))))
            ->when($request->input('listing') === 'live', fn ($q) => $q->where('channel_status', 'NORMAL'))
            ->when($request->input('listing') === 'hidden', fn ($q) => $q->whereNotNull('channel_status')->where('channel_status', '!=', 'NORMAL'))
            ->groupBy('item_id')
            ->orderBy('item_name')->orderBy('item_id');
    }

    /**
     * Produk sumber yang salah satu SKU-nya sudah ada di toko tujuan (SKU sama persis,
     * tanpa beda huruf besar/kecil), supaya tidak dibuat dobel tanpa sengaja.
     *
     * @return Collection<int, int> item_id sumber -> jumlah SKU yang sudah ada di tujuan
     */
    private function existingSkus(ShopeeShop $source, ShopeeShop $target, ?LengthAwarePaginator $listings): Collection
    {
        $itemIds = $listings ? collect($listings->items())->pluck('item_id')->all() : [];

        if ($itemIds === []) {
            return collect();
        }

        $targetSkus = $target->mappings()->active()->whereNotNull('shopee_sku')->pluck('shopee_sku')
            ->map(fn ($sku) => mb_strtoupper(trim($sku)))->flip();

        return $source->mappings()->active()->whereIn('item_id', $itemIds)->whereNotNull('shopee_sku')
            ->get(['item_id', 'shopee_sku'])
            ->filter(fn ($row) => $targetSkus->has(mb_strtoupper(trim($row->shopee_sku))))
            ->groupBy('item_id')->map->count();
    }

    /**
     * Nama variasi per produk di halaman ini (maksimal beberapa, untuk ringkasan).
     *
     * @return Collection<int, Collection<int, string>>
     */
    private function variantNames(ShopeeShop $source, LengthAwarePaginator $listings): Collection
    {
        $itemIds = collect($listings->items())->pluck('item_id')->all();

        return $source->mappings()->active()->whereIn('item_id', $itemIds)->where('model_id', '>', 0)
            ->orderBy('id')->get(['item_id', 'model_name', 'shopee_sku'])
            ->groupBy('item_id')
            ->map(fn (Collection $rows) => $rows->map(fn ($r) => $r->model_name ?: $r->shopee_sku)->filter()->values());
    }
}
