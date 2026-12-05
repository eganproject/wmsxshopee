<?php

namespace App\Support;

use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Batas toko marketplace untuk user login. Dua lapis: toko ikut gudang
 * pengirimnya (akses gudang), dan user bisa dibatasi lagi ke toko tertentu
 * lewat "Akses Toko" di form User. Keduanya diterapkan global scope
 * ScopedToWarehouse. Kelas ini juga dipakai untuk data yang menyimpan
 * referensi toko tanpa gudang, seperti riwayat sinkron dan push marketplace.
 */
class ShopAccess
{
    /**
     * ID toko per platform yang boleh diakses user login, atau null kalau
     * tanpa batas toko (Super Admin, user "semua toko", atau console).
     *
     * @return array{shopee: list<int>, tiktok: list<int>}|null
     */
    public static function ids(): ?array
    {
        $user = Auth::user();

        return $user instanceof User ? $user->accessibleShopIds() : null;
    }

    /**
     * Batasi query (kolom platform + id toko) ke toko yang boleh dilihat.
     * Tanpa batas untuk Super Admin, user "semua gudang & semua toko" dan console.
     */
    public static function restrict(Builder $query, string $platformColumn = 'platform', string $shopColumn = 'shop_ref'): Builder
    {
        if (WarehouseAccess::ids() === null && self::ids() === null) {
            return $query;
        }

        $shopee = ShopeeShop::query()->pluck('id')->all();
        $tiktok = TiktokShop::query()->pluck('id')->all();

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where($platformColumn, 'shopee')->whereIn($shopColumn, $shopee))
            ->orWhere(fn (Builder $q) => $q->where($platformColumn, 'tiktok')->whereIn($shopColumn, $tiktok)));
    }
}
