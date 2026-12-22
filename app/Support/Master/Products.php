<?php

namespace App\Support\Master;

use App\Models\BundleItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockLedger;
use App\Models\Unit;
use App\Services\ProductImporter;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Query daftar, ekspor, pilihan form, simpan (varian + gambar) & aturan hapus Produk, dipakai halaman Blade dan API Next.js. */
class Products
{
    public const PER_PAGE = 15;

    public static function query(Request $request): Builder
    {
        return Product::query()
            ->with(['unit', 'primaryImage'])
            ->withCount('variants')
            ->filter($request->only(['search', 'category', 'status']))
            ->orderBy('name');
    }

    /** Kolom sama dengan template impor, jadi file ini bisa diedit lalu diimpor ulang. */
    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('produk-'.now()->format('Ymd-His').'.xlsx', array_keys(ProductImporter::COLUMNS),
            $query->with('variants')->lazy(200)->flatMap(fn (Product $product) => $product->variants->map(fn ($variant) => [
                $product->sku, $product->name, $product->category, $product->brand, $product->unit?->code,
                $product->has_variants ? $variant->name : null, $product->has_variants ? $variant->sku : null, $variant->barcode,
                $variant->weight_gram, ...array_map(fn ($cm) => $cm === null ? null : (float) $cm, [$variant->length_cm, $variant->width_cm, $variant->height_cm]), $variant->min_stock,
                ($product->has_variants ? $variant->is_active : $product->is_active) ? 'Ya' : 'Tidak', $product->description,
            ])));
    }

    /** @return \Illuminate\Support\Collection<int, string> */
    public static function categories()
    {
        return Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
    }

    /** Satuan aktif plus satuan yang sedang dipakai produk ini (walau nonaktif). */
    public static function unitOptions(Product $product): Collection
    {
        return Unit::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $product->unit_id))
            ->orderBy('code')
            ->get();
    }

    /**
     * Simpan produk, sinkron varian dan gambar dalam satu transaksi.
     *
     * @param  array{product: array<string, mixed>, variants: array<int, array<string, mixed>>, remove_images: array<int, int>, primary_image: ?string}  $data
     * @param  array<int, UploadedFile>  $uploads
     */
    public static function save(Product $product, array $data, array $uploads): Product
    {
        return DB::transaction(function () use ($product, $data, $uploads) {
            $product->fill($data['product'])->save();

            self::syncVariants($product, $data['variants']);
            self::syncImages($product, $data, $uploads);

            return $product;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private static function syncVariants(Product $product, array $rows): void
    {
        $keep = collect($rows)->pluck('id')->filter()->all();

        // Hapus varian yang dibuang dulu, supaya SKU/barcode-nya bisa dipakai ulang.
        ProductVariant::where('product_id', $product->id)->whereNotIn('id', $keep)->delete();

        foreach ($rows as $index => $row) {
            $attributes = [...collect($row)->except('id')->all(), 'sort_order' => $index];

            if ($row['id']) {
                ProductVariant::whereKey($row['id'])->update($attributes);
            } else {
                $product->variants()->create($attributes);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $uploads
     */
    private static function syncImages(Product $product, array $data, array $uploads): void
    {
        $removed = ProductImage::where('product_id', $product->id)->whereIn('id', $data['remove_images'])->get();
        $removed->each->delete();

        $primaryId = null;
        $nextOrder = (int) ProductImage::where('product_id', $product->id)->max('sort_order') + 1;

        foreach ($uploads as $index => $file) {
            $image = $product->images()->create([
                'path' => $file->store("products/{$product->id}", 'public'),
                'sort_order' => $nextOrder++,
            ]);

            if ($data['primary_image'] === "new-{$index}") {
                $primaryId = $image->id;
            }
        }

        $images = $product->images()->get();

        if ($primaryId === null && is_numeric($data['primary_image'])) {
            $primaryId = $images->firstWhere('id', (int) $data['primary_image'])?->id;
        }

        $primaryId ??= $images->firstWhere('is_primary', true)?->id ?? $images->sortBy('sort_order')->first()?->id;

        if ($primaryId !== null) {
            ProductImage::where('product_id', $product->id)->update(['is_primary' => DB::raw("CASE WHEN id = {$primaryId} THEN 1 ELSE 0 END")]);
        }

        // File dihapus terakhir: kalau transaksi gagal di atas, gambar lama masih utuh.
        DB::afterCommit(fn () => Storage::disk('public')->delete($removed->pluck('path')->all()));
    }

    /** Alasan produk tidak bisa dihapus, atau null bila boleh. */
    public static function blocker(Product $product): ?string
    {
        if (StockLedger::whereIn('product_variant_id', $product->variants()->select('id'))->exists()) {
            return "Produk {$product->name} sudah punya riwayat stok sehingga tidak bisa dihapus. Nonaktifkan produk ini sebagai gantinya.";
        }

        if (BundleItem::whereIn('product_variant_id', $product->variants()->select('id'))->exists()) {
            return "Produk {$product->name} masih menjadi isi produk paket. Keluarkan dari paket dulu atau nonaktifkan produk ini.";
        }

        return null;
    }

    /** Hapus produk beserta varian dan file gambarnya. */
    public static function delete(Product $product): void
    {
        $paths = $product->images()->pluck('path')->all();

        $product->delete();
        Storage::disk('public')->delete($paths);
    }
}
