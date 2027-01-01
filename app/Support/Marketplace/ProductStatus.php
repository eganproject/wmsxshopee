<?php

namespace App\Support\Marketplace;

use App\Http\Controllers\Marketplace\MarketplaceController;
use App\Http\Controllers\Marketplace\MarketplaceProductStatusController;
use App\Models\Bundle;
use App\Models\MarketplaceStockHold;
use App\Models\ProductVariant;
use App\Models\ShopeeShop;
use App\Models\ShopeeSkuMapping;
use App\Models\TiktokShop;
use App\Models\TiktokSkuMapping;
use App\Services\WarehouseSupply;
use App\Support\Frontend;
use App\Support\SearchTerms;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Status produk Optima di semua toko marketplace (Shopee & TikTok): tiap varian /
 * paket aktif, di toko mana sudah terhubung (dipetakan), stok terakhir yang
 * dikirim, dan yang gagal dikirim. Kolom = toko; filter per platform / toko.
 * Dipakai controller Blade dan API Next.js.
 */
class ProductStatus
{
    public const PER_PAGE = 25;

    /** Relasi pemetaan & kolom toko per platform. */
    private const RELATIONS = [
        'shopee' => ['relation' => 'shopeeMappings', 'shop_column' => 'shopee_shop_id'],
        'tiktok' => ['relation' => 'tiktokMappings', 'shop_column' => 'tiktok_shop_id'],
    ];

    /** @var Collection<int, string> */
    public readonly Collection $platforms;

    public readonly ?string $platform;

    public readonly string $type;

    /** @var Collection<int, array{key: string, platform: string, shop: ShopeeShop|TiktokShop}> */
    public readonly Collection $columns;

    /** @var array{key: string, platform: string, shop: ShopeeShop|TiktokShop}|null */
    public readonly ?array $shop;

    /** @var Collection<int, array{key: string, platform: string, shop: ShopeeShop|TiktokShop}> */
    public readonly Collection $scope;

    public function __construct(private Request $request)
    {
        $user = $request->user();
        $this->platforms = collect(MarketplaceController::PLATFORMS)->filter(fn ($meta) => $user->can($meta['view']))->keys();
        $this->platform = $this->platforms->contains($request->input('platform')) ? $request->input('platform') : null;
        $this->type = $request->input('type') === 'bundle' ? 'bundle' : 'variant';

        $all = $this->shops();
        $this->columns = $this->platform ? $all->where('platform', $this->platform)->values() : $all;
        $this->shop = $this->columns->firstWhere('key', (string) $request->input('shop'));
        $this->scope = $this->shop ? collect([$this->shop]) : $this->columns;
    }

    public function wantsExport(): bool
    {
        return $this->request->input('export') === 'xlsx';
    }

    /** @return Collection<int, array{key: string, platform: string, shop: ShopeeShop|TiktokShop}> */
    private function shops(): Collection
    {
        $shopee = $this->platforms->contains('shopee')
            ? ShopeeShop::orderBy('environment')->orderBy('shop_name')->get()->map(fn ($s) => ['key' => 'shopee-'.$s->id, 'platform' => 'shopee', 'shop' => $s])
            : collect();
        $tiktok = $this->platforms->contains('tiktok')
            ? TiktokShop::orderBy('shop_name')->get()->map(fn ($s) => ['key' => 'tiktok-'.$s->id, 'platform' => 'tiktok', 'shop' => $s])
            : collect();

        return $shopee->concat($tiktok)->values();
    }

    /**
     * Query SKU aktif sesuai tipe, cakupan toko dan status. Kartu ringkasan memakai
     * status sendiri tanpa kata kunci pencarian ($withSearch = false) agar angkanya
     * tetap total seluruh cakupan, seperti halaman Blade semula.
     */
    public function query(?string $status = null, bool $useRequestStatus = true, bool $withSearch = true): Builder
    {
        $request = $this->request;
        $status = $useRequestStatus ? $request->input('status') : $status;
        $terms = $withSearch ? SearchTerms::fromRequest($request) : [];

        // Banyak SKU ditempel sekaligus: cocok persis SKU / nama.
        $query = $this->type === 'bundle'
            ? Bundle::query()->where('is_active', true)
                ->tap(fn ($query) => SearchTerms::apply($query, $terms,
                    fn ($q, string $search, string $like) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like),
                    fn ($q, array $terms) => $q->whereIn('sku', $terms)->orWhereIn('name', $terms)))
            : ProductVariant::query()->with('product:id,name')->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->tap(fn ($query) => SearchTerms::apply($query, $terms,
                    fn ($q, string $search, string $like) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like)
                        ->orWhereHas('product', fn ($q) => $q->where('name', 'like', $like)),
                    fn ($q, array $terms) => $q->whereIn('sku', $terms)->orWhereIn('barcode', $terms)
                        ->orWhereHas('product', fn ($q) => $q->whereIn('name', $terms))));

        $scope = $this->scope;
        // Ada pemetaan di salah satu toko dalam cakupan (opsional: yang gagal kirim stok).
        $hasMapping = function (Builder $q, bool $errorsOnly = false) use ($scope) {
            $q->where(function (Builder $q) use ($scope, $errorsOnly) {
                $q->whereRaw('1 = 0');

                foreach ($scope->groupBy('platform') as $platform => $shops) {
                    $meta = self::RELATIONS[$platform];
                    $q->orWhereHas($meta['relation'], fn ($m) => $m->whereIn($meta['shop_column'], $shops->pluck('shop.id'))
                        ->when($errorsOnly, fn ($m) => $m->whereNotNull('stock_error')));
                }
            });

            return $q;
        };

        return (match ($status) {
            'unlinked' => $query->whereNot(fn ($q) => $hasMapping($q)),
            'linked' => $hasMapping($query),
            'error' => $hasMapping($query, true),
            default => $query,
        })->orderBy('sku');
    }

    /**
     * Baris pemetaan per SKU Optima, dikelompokkan per kunci toko (shopee-1, tiktok-2).
     *
     * @return Collection<int, Collection<string, Collection<int, Model>>>
     */
    public function mappingsFor(Collection $rows): Collection
    {
        $column = $this->type === 'bundle' ? 'bundle_id' : 'product_variant_id';
        $ids = $rows->pluck('id');
        $grouped = [];

        foreach ($this->columns->pluck('platform')->unique() as $platform) {
            $shopColumn = self::RELATIONS[$platform]['shop_column'];
            $model = $platform === 'shopee' ? ShopeeSkuMapping::class : TiktokSkuMapping::class;

            foreach ($model::whereIn($column, $ids)->whereNull('removed_at')->get() as $mapping) {
                $grouped[$mapping->{$column}][$platform.'-'.$mapping->{$shopColumn}][] = $mapping;
            }
        }

        return collect($grouped)->map(fn ($byShop) => collect($byShop)->map(fn ($list) => collect($list)));
    }

    /**
     * Rincian stok jual saat ini untuk toko yang gudangnya punya gudang cadangan
     * atau stok yang ditahan pesanan belum bayar, per gudang toko lalu per varian.
     *
     * @return Collection<int, Collection<int, array<string, int|bool>>>
     */
    public function breakdowns(Collection $rows): Collection
    {
        if ($this->type !== 'variant') {
            return collect();
        }
        $supply = app(WarehouseSupply::class);

        return $this->columns->pluck('shop.warehouse_id')->filter()->unique()
            ->filter(fn ($warehouseId) => $supply->supplyOf($warehouseId) || MarketplaceStockHold::active()->where('warehouse_id', $warehouseId)->exists())
            ->mapWithKeys(fn ($warehouseId) => [$warehouseId => $supply->sellable($warehouseId, $rows->pluck('id')->all())
                ->map(fn ($split) => [...$split, 'has_supply' => (bool) $supply->supplyOf($warehouseId)])]);
    }

    /** @return array{total: int, linked: int, unlinked: int, error: int} */
    public function summary(): array
    {
        $count = fn (?string $status) => $this->query($status, useRequestStatus: false, withSearch: false)->count();

        return ['total' => $count(null), 'linked' => $count('linked'), 'unlinked' => $count('unlinked'), 'error' => $count('error')];
    }

    public function export(): BinaryFileResponse
    {
        $columns = $this->columns;
        $type = $this->type;
        $relations = $columns->pluck('platform')->unique()->map(fn ($p) => self::RELATIONS[$p]['relation'])->values()->all();

        return XlsxExport::download('status-produk-marketplace-'.now()->format('Ymd-His').'.xlsx',
            ['SKU', 'Nama', ...$columns->map(fn ($c) => ($c['platform'] === 'shopee' ? 'Shopee · ' : 'TikTok · ').$c['shop']->displayName())->all()],
            $this->query()->with($relations)->lazy(500)->map(function ($row) use ($columns, $type) {
                return [
                    $row->sku,
                    $type === 'bundle' ? $row->name : trim(($row->product?->name ?? '').' '.$row->name),
                    ...$columns->map(function ($column) use ($row) {
                        $meta = self::RELATIONS[$column['platform']];
                        $mappings = $row->{$meta['relation']}->where($meta['shop_column'], $column['shop']->id);

                        return match (true) {
                            $mappings->isEmpty() => 'Belum terhubung',
                            $mappings->whereNotNull('stock_error')->isNotEmpty() => 'Gagal: '.$mappings->whereNotNull('stock_error')->first()->stock_error,
                            default => 'Terhubung'.($mappings->first()->stock_pushed_at ? ' · stok '.$mappings->first()->stock_pushed : ''),
                        };
                    })->all(),
                ];
            }));
    }

    public function viewData(): array
    {
        $rows = $this->query()->paginate(self::PER_PAGE)->withQueryString();

        return [
            'type' => $this->type,
            'rows' => $rows,
            'platforms' => $this->platforms,
            'platform' => $this->platform,
            'columns' => $this->columns,
            'shop' => $this->shop,
            'mappings' => $this->mappingsFor($rows->getCollection()),
            'summary' => $this->summary(),
            'breakdowns' => $this->breakdowns($rows->getCollection()),
        ];
    }

    /** Isi halaman Status Produk untuk Next.js. */
    public function api(): array
    {
        $rows = $this->query()->paginate(self::PER_PAGE)->withQueryString();
        $mappings = $this->mappingsFor($rows->getCollection());
        $breakdowns = $this->breakdowns($rows->getCollection());
        $type = $this->type;
        $columns = $this->columns;

        $rows->setCollection($rows->getCollection()->map(function ($row) use ($mappings, $breakdowns, $type, $columns) {
            $byShop = $mappings[$row->id] ?? collect();
            $cells = [];
            foreach ($columns as $column) {
                $cell = $byShop[$column['key']] ?? collect();
                $failed = $cell->whereNotNull('stock_error')->first();
                $pushed = $cell->sortByDesc('stock_pushed_at')->first();
                $split = $cell->isNotEmpty() ? ($breakdowns[$column['shop']->warehouse_id][$row->id] ?? null) : null;

                $cells[$column['key']] = [
                    'state' => $cell->isEmpty() ? 'none' : ($failed ? 'error' : 'ok'),
                    'error' => $failed?->stock_error,
                    'pushed' => $pushed?->stock_pushed_at ? (int) $pushed->stock_pushed : null,
                    'pushed_human' => $pushed?->stock_pushed_at?->diffForHumans(),
                    'breakdown' => $split && ($split['has_supply'] || $split['held']) ? $split : null,
                    'listings' => $cell->count(),
                ];
            }

            return [
                'id' => $row->id,
                'sku' => $row->sku,
                'name' => $type === 'bundle' ? $row->name : trim(($row->product?->name ?? '').' · '.$row->name, ' ·'),
                'cells' => $cells,
            ];
        }));

        return [
            'type' => $type,
            'platforms' => $this->platforms->values()->all(),
            'platform' => $this->platform,
            'shop_key' => $this->shop['key'] ?? null,
            'columns' => $columns->map(fn ($c) => [
                'key' => $c['key'],
                'platform' => $c['platform'],
                'name' => $c['shop']->displayName(),
                'test' => ($c['shop']->environment ?? null) === 'test',
                'mappings_url' => Frontend::url($c['platform'].'.mappings.index', ['shop' => $c['shop']]),
            ])->values()->all(),
            'summary' => $this->summary(),
            'statuses' => collect(MarketplaceProductStatusController::STATUSES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'rows' => $rows,
            'urls' => [
                'export' => route('marketplace.products', [...$this->request->except(['export', 'page']), 'export' => 'xlsx']),
            ],
            'sync_products' => Shops::syncProductsButton($this->request),
            'filtered' => $this->request->hasAny(['search', 'status', 'shop']),
        ];
    }
}
