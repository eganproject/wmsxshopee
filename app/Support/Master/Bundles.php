<?php

namespace App\Support\Master;

use App\Models\Bundle;
use App\Models\ProductVariant;
use App\Models\ShopeeSkuMapping;
use App\Models\TiktokSkuMapping;
use App\Models\Warehouse;
use App\Services\BundleImporter;
use App\Services\MarketplaceOrderRelink;
use App\Support\SearchTerms;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Query daftar, ekspor, pilihan varian, simpan & aturan hapus Produk Paket, dipakai halaman Blade dan API Next.js.
 * Paket tidak punya stok sendiri: stok tersedianya dihitung dari komponen di gudang yang dipilih.
 */
class Bundles
{
    public const PER_PAGE = 15;

    public static function query(Request $request): Builder
    {
        return Bundle::query()
            ->with('items.variant.product')
            ->tap(fn ($query) => SearchTerms::apply($query, SearchTerms::fromRequest($request),
                fn ($q, string $search, string $like) => $q
                    ->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', $search)
                    ->orWhereHas('items.variant', fn ($q) => $q->where('sku', 'like', $like)),
                // Banyak SKU sekaligus: cocok persis SKU / barcode / nama paket, atau SKU barang isi.
                fn ($q, array $terms) => $q
                    ->whereIn('name', $terms)
                    ->orWhereIn('sku', $terms)
                    ->orWhereIn('barcode', $terms)
                    ->orWhereHas('items.variant', fn ($q) => $q->whereIn('sku', $terms))))
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->orderBy('sku');
    }

    /** Gudang aktif untuk menghitung stok paket; yang dipilih dari ?warehouse= atau gudang pertama. */
    public static function warehouses(): Collection
    {
        return Warehouse::where('is_active', true)->orderBy('code')->get();
    }

    /** Kolom sama dengan template impor (satu baris per barang isi), jadi file ini bisa diedit lalu diimpor ulang. */
    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('produk-paket-'.now()->format('Ymd-His').'.xlsx', array_keys(BundleImporter::COLUMNS),
            $query->lazy(200)->flatMap(fn (Bundle $b) => ($b->items->isEmpty() ? collect([null]) : $b->items)->map(fn ($item) => [
                $b->sku, $b->name, $b->barcode, (float) $b->price, $item?->variant?->sku, $item?->qty,
                $b->is_active ? 'Ya' : 'Tidak', $b->description,
            ])));
    }

    /**
     * Pilihan barang isi: varian aktif dari produk aktif, plus varian yang sedang dipakai paket ini.
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, label: string}>
     */
    public static function variantOptions(Bundle $bundle)
    {
        $current = $bundle->relationLoaded('items') ? $bundle->items->pluck('product_variant_id')->all() : [];

        return ProductVariant::query()
            ->with('product:id,name,is_active')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('is_active', true)->whereHas('product', fn ($q) => $q->where('is_active', true)))
                ->orWhereIn('id', $current))
            ->orderBy('sku')
            ->get()
            ->map(fn ($variant) => ['id' => $variant->id, 'label' => $variant->displayName()])
            ->values();
    }

    /**
     * Simpan paket beserta isinya. Isi paket di pesanan lama tersimpan sendiri, jadi aman diganti seluruhnya.
     *
     * @param  array{bundle: array<string, mixed>, items: array<int, array<string, mixed>>}  $data
     */
    public static function save(Bundle $bundle, array $data): Bundle
    {
        return DB::transaction(function () use ($bundle, $data) {
            $bundle->fill($data['bundle'])->save();
            $bundle->items()->delete();
            $bundle->items()->createMany($data['items']);

            return $bundle;
        });
    }

    /**
     * Baris pemetaan marketplace ("shopee:ID" / "tiktok:ID") yang akan dipetakan ke paket baru;
     * null bila tidak ada atau user tak punya izin pemetaannya.
     */
    public static function mappingToLink(Request $request, ?string $map): ShopeeSkuMapping|TiktokSkuMapping|null
    {
        [$platform, $id] = array_pad(explode(':', (string) $map, 2), 2, null);

        if (! in_array($platform, ['shopee', 'tiktok'], true) || ! ctype_digit((string) $id) || ! $request->user()->can("{$platform}.mapping")) {
            return null;
        }

        return $platform === 'shopee' ? ShopeeSkuMapping::find($id) : TiktokSkuMapping::find($id);
    }

    /**
     * Petakan baris pemetaan marketplace ke paket yang baru dibuat, lalu hubungkan ulang pesanan yang tertahan.
     *
     * @return array{url: string, message: string}
     */
    public static function linkMapping(ShopeeSkuMapping|TiktokSkuMapping $mapping, Bundle $bundle): array
    {
        $mapping->update(['product_variant_id' => null, 'bundle_id' => $bundle->id, 'match_type' => 'manual', 'stock_error' => null]);
        $linked = app(MarketplaceOrderRelink::class)->relinkAll();
        $platform = $mapping instanceof ShopeeSkuMapping ? 'shopee' : 'tiktok';

        return [
            'url' => route("{$platform}.mappings.index", $mapping->shop),
            'message' => "Paket {$bundle->name} dibuat dan SKU ".($mapping->shopee_sku ?? $mapping->seller_sku).' dipetakan ke paket itu.'
                .($linked ? " {$linked} pesanan yang tertahan kini terhubung dan diproses." : ''),
        ];
    }

    /** Alasan paket tidak bisa dihapus, atau null bila boleh. */
    public static function blocker(Bundle $bundle): ?string
    {
        return $bundle->orderLines()->exists()
            ? "Paket {$bundle->name} sudah dipakai di pesanan sehingga tidak bisa dihapus. Nonaktifkan paket ini sebagai gantinya."
            : null;
    }
}
