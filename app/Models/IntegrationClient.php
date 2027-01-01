<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sistem lain yang boleh membaca lewat /api/integration/v1 (cth. sistem otomasi),
 * dan membuat SKU bila izinnya dinyalakan.
 * Dibuat & dicabut dengan `php artisan integration:key`.
 */
class IntegrationClient extends Model
{
    public const PLATFORMS = ['shopee' => ShopeeShop::class, 'tiktok' => TiktokShop::class];

    protected $fillable = ['name', 'shops', 'can_create_products'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'shops' => 'array',
            'can_create_products' => 'boolean',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @param  list<string>  $shops
     * @return array{0: self, 1: string} klien & kunci aslinya (hanya tersedia saat dibuat)
     */
    public static function issue(string $name, array $shops): array
    {
        $key = 'optk_'.Str::random(48);
        $client = new self(['name' => $name, 'shops' => $shops]);
        $client->key_hash = hash('sha256', $key);
        $client->key_prefix = substr($key, 0, 10);
        $client->save();

        return [$client, $key];
    }

    public static function findByKey(string $key): ?self
    {
        return $key === '' ? null : self::query()->where('key_hash', hash('sha256', $key))->whereNull('revoked_at')->first();
    }

    /** @return Collection<int, ShopeeShop|TiktokShop> toko yang diizinkan & sudah ada di Optima */
    public function allowedShops(string $platform): Collection
    {
        $ids = collect($this->shops)->filter(fn (string $ref) => str_starts_with($ref, "{$platform}:"))
            ->map(fn (string $ref) => Str::after($ref, ':'))->values()->all();

        return self::PLATFORMS[$platform]::withoutGlobalScope('warehouse_access')
            ->with(['warehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access')])
            ->whereIn('shop_id', $ids)->orderBy('id')->get();
    }
}
