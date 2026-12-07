<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Jobs\CopyShopeeProducts;
use App\Models\ShopeeProductCopy;
use App\Models\ShopeeShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Salin Produk antar toko Shopee: pilih toko sumber, centang produknya (dari
 * listing yang sudah ditarik ke Produk Channel), pilih toko tujuan dan opsi
 * status tayang & stok awal, lalu produk dibuat di toko tujuan lewat antrean
 * (App\Jobs\CopyShopeeProducts). Hasil per produk dilihat di halaman batch.
 */
class ShopeeProductCopyController extends Controller
{
    public function index(Request $request): View
    {
        $shops = ShopeeShop::orderBy('environment')->orderBy('shop_name')->get();
        $source = $shops->firstWhere('id', (int) $request->input('source'));
        $target = $shops->firstWhere('id', (int) $request->input('target'));

        $listings = $source ? $this->listings($source, $request)->paginate(50)->withQueryString() : null;
        $existing = $source && $target ? $this->existingSkus($source, $target, $listings) : collect();

        return view('marketplace.copy-products.index', [
            'shops' => $shops,
            'source' => $source,
            'target' => $target,
            'targets' => $shops->filter(fn (ShopeeShop $s) => $source && $s->id !== $source->id && $s->environment === $source->environment)->values(),
            'listings' => $listings,
            'existing' => $existing,
            'variants' => $listings ? $this->variantNames($source, $listings) : collect(),
            'history' => ShopeeProductCopy::with(['sourceShop', 'targetShop', 'user'])
                ->whereIn('source_shop_id', $shops->pluck('id'))
                ->latest()->limit(10)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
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
        $back = redirect()->route('marketplace.copy-products.index', ['source' => $source->id, 'target' => $target->id]);

        if ($source->environment !== $target->environment) {
            return $back->with('error', 'Toko sumber dan tujuan harus di lingkungan Shopee yang sama (live / test).');
        }

        if (filled($source->region) && filled($target->region) && $source->region !== $target->region) {
            return $back->with('error', "Toko sumber ({$source->region}) dan tujuan ({$target->region}) berbeda negara: kategori, atribut & merek Shopee tidak sama, produk tidak bisa disalin langsung.");
        }

        if (! $target->isConnected() || ! $source->isConnected()) {
            return $back->with('error', 'Kedua toko harus terhubung ke Shopee (status Terhubung) sebelum produk bisa disalin.');
        }

        $items = $source->mappings()->active()
            ->whereIn('item_id', array_unique(array_map('intval', $data['items'])))
            ->orderBy('item_id')->orderBy('model_id')
            ->get()
            ->groupBy('item_id');

        if ($items->isEmpty()) {
            return $back->with('error', 'Produk yang dipilih tidak ditemukan di daftar produk toko sumber. Tarik produk dulu lewat Sinkron Produk.');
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

        return redirect()->route('marketplace.copy-products.show', $copy)
            ->with('success', "{$copy->total} produk sedang disalin ke {$target->displayName()} di latar belakang. Hasil tiap produk muncul di halaman ini.");
    }

    public function show(ShopeeProductCopy $copy): View
    {
        // Toko di luar gudang yang boleh diakses user tidak terlihat lewat scope ShopeeShop.
        abort_unless(ShopeeShop::whereKey($copy->source_shop_id)->exists(), 403, 'Anda tidak punya akses ke toko sumber batch ini.');

        $copy->load(['sourceShop', 'targetShop', 'user']);

        return view('marketplace.copy-products.show', [
            'copy' => $copy,
            'items' => $copy->items()->orderBy('id')->get(),
        ]);
    }

    /**
     * Salin ulang produk yang gagal dalam satu batch baru dengan opsi yang sama.
     */
    public function retry(Request $request, ShopeeProductCopy $copy): RedirectResponse
    {
        abort_unless(ShopeeShop::whereKey($copy->source_shop_id)->exists(), 403, 'Anda tidak punya akses ke toko sumber batch ini.');

        $failed = $copy->items()->where('status', 'failed')->get();

        if ($failed->isEmpty() || ! $copy->isDone()) {
            return back()->with('warning', 'Tidak ada produk gagal yang bisa disalin ulang.');
        }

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

        return redirect()->route('marketplace.copy-products.show', $retry)->with('success', "{$retry->total} produk yang gagal disalin ulang di latar belakang.");
    }

    /** Satu baris per produk (item) di toko sumber, dari tabel pemetaan yang sudah ditarik. */
    private function listings(ShopeeShop $source, Request $request)
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($request->string('search')->toString())).'%';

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
            ->when($request->filled('search'), fn ($q) => $q->whereIn('item_id', fn ($sub) => $sub->select('item_id')->from('shopee_sku_mappings')
                ->where('shopee_shop_id', $source->id)
                ->where(fn ($w) => $w->where('item_name', 'like', $like)->orWhere('shopee_sku', 'like', $like)->orWhere('model_name', 'like', $like)->orWhere('item_id', 'like', $like))))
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
    private function existingSkus(ShopeeShop $source, ShopeeShop $target, $listings): Collection
    {
        $itemIds = collect($listings->items())->pluck('item_id')->all();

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
    private function variantNames(ShopeeShop $source, $listings): Collection
    {
        $itemIds = collect($listings->items())->pluck('item_id')->all();

        return $source->mappings()->active()->whereIn('item_id', $itemIds)->where('model_id', '>', 0)
            ->orderBy('id')->get(['item_id', 'model_name', 'shopee_sku'])
            ->groupBy('item_id')
            ->map(fn (Collection $rows) => $rows->map(fn ($r) => $r->model_name ?: $r->shopee_sku)->filter()->values());
    }
}
