<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Toko Shopee yang sudah diotorisasi pemiliknya, terhubung ke satu gudang pengirim. */
class ShopeeShop extends Model
{
    use LogsActivity, ScopedToWarehouse;

    public const STATUSES = [
        'connected' => 'Terhubung',
        'expired' => 'Perlu otorisasi ulang',
        'disconnected' => 'Diputus',
    ];

    protected $fillable = [
        'environment',
        'shop_id',
        'shop_name',
        'region',
        'warehouse_id',
        'status',
        'access_token',
        'refresh_token',
        'access_token_expires_at',
        'refresh_token_expires_at',
        'authorization_expires_at',
        'connected_at',
        'last_refreshed_at',
        'last_synced_at',
        'last_error',
        'is_active',
        'stock_push',
        'process_orders',
        'orders_synced_until',
        'returns_synced_until',
        'stock_pushed_at',
    ];

    /** Bawaan sama dengan kolom: pesanan toko baru diproses di Optima. */
    protected $attributes = ['process_orders' => true];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'shop_id' => 'integer',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
            'authorization_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'last_refreshed_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'is_active' => 'boolean',
            'stock_push' => 'boolean',
            'process_orders' => 'boolean',
            'orders_synced_until' => 'datetime',
            'returns_synced_until' => 'datetime',
            'stock_pushed_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Hanya toko yang ditugaskan ke user (Akses Toko di form User).
     *
     * @param  array{shopee: list<int>, tiktok: list<int>}  $ids
     */
    public function restrictToShops(Builder $query, array $ids): void
    {
        $query->whereIn($this->qualifyColumn('id'), $ids['shopee']);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(ShopeeSkuMapping::class);
    }

    /** SKU yang masih ada di toko tapi kiriman stok terakhirnya gagal. */
    public function failedStockMappings(): HasMany
    {
        return $this->hasMany(ShopeeSkuMapping::class)->whereNull('removed_at')->whereNotNull('stock_error')->orderBy('id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /** Nama saluran di pesanan & retur, cth. "Shopee · Optima Official". */
    public function channelName(): string
    {
        return 'Shopee · '.$this->displayName();
    }

    /** Siap disinkron: terhubung, aktif dan sudah punya gudang pengirim. */
    public function isSyncable(): bool
    {
        return $this->is_active && $this->isConnected() && $this->warehouse_id !== null;
    }

    public function displayName(): string
    {
        return $this->shop_name ?: 'Toko #'.$this->shop_id;
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected' && filled($this->refresh_token);
    }

    /**
     * Pesanan & retur toko ini diproses di Optima. Mati selama toko masih memakai
     * sistem lain (cth. Ginee): Optima tidak menarik pesanan maupun retur toko ini.
     */
    public function processesOrders(): bool
    {
        return $this->isSyncable() && (bool) $this->process_orders;
    }

    public function accessTokenExpiresSoon(int $minutes): bool
    {
        return ! $this->access_token || ! $this->access_token_expires_at
            || $this->access_token_expires_at->lte(now()->addMinutes($minutes));
    }

    public function activityModule(): string
    {
        return 'shopee';
    }

    public function activityName(): string
    {
        return 'Toko Shopee';
    }

    public function activityLabel(): string
    {
        return $this->displayName();
    }

    /** Token & jejak waktu teknis tidak perlu masuk log aktivitas. */
    public function activityIgnored(): array
    {
        return ['access_token', 'refresh_token', 'access_token_expires_at', 'refresh_token_expires_at', 'last_refreshed_at', 'last_synced_at', 'last_error', 'orders_synced_until', 'returns_synced_until', 'stock_pushed_at'];
    }
}
