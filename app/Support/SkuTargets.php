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
}
