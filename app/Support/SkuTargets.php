<?php

namespace App\Support;

use App\Models\Bundle;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Pilihan "variant:ID" / "bundle:ID" untuk dropdown pemetaan SKU marketplace (Blade & Next.js). */
class SkuTargets
{
    /**
     * @return Collection<int, array{value: string, text: string}>
     */
    public static function lookup(string $term): Collection
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';

        $variants = ProductVariant::with('product:id,name')
            ->where(fn (Builder $q) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhereHas('product', fn (Builder $q) => $q->where('name', 'like', $like)))
            ->orderBy('sku')->limit(20)->get()
            ->map(fn (ProductVariant $v) => ['value' => 'variant:'.$v->id, 'text' => $v->displayName()]);

        $bundles = Bundle::where(fn (Builder $q) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like))
            ->orderBy('sku')->limit(10)->get()
            ->map(fn (Bundle $b) => ['value' => 'bundle:'.$b->id, 'text' => 'Paket · '.$b->displayName()]);

        return $variants->concat($bundles)->values();
    }

    /**
     * Pilihan varian saja (id numerik) untuk form yang butuh satu varian, mis. SKU tanpa scan QC;
     * mencari di SKU, barcode utama, barcode alias, nama varian dan nama produk.
     *
     * @return Collection<int, array{value: int, text: string}>
     */
    public static function variants(string $term): Collection
    {
        $search = trim($term);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

        return ProductVariant::query()
            ->with('product:id,name')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('sku', 'like', $like)
                ->orWhere('barcode', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhereHas('aliases', fn (Builder $a) => $a->where('barcode', 'like', $like))
                ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $like))))
            ->orderBy('sku')
            ->limit(30)
            ->get()
            ->map(fn (ProductVariant $variant) => ['value' => $variant->id, 'text' => $variant->displayName()]);
    }
}
