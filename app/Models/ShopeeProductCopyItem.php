<?php

namespace App\Models;

use App\Support\MarketplaceStorefront;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu produk Shopee yang disalin dalam batch, beserta hasilnya. */
class ShopeeProductCopyItem extends Model
{
    public const STATUSES = [
        'pending' => 'Menunggu',
        'running' => 'Menyalin',
        'success' => 'Berhasil',
        'failed' => 'Gagal',
    ];

    protected $fillable = [
        'copy_id',
        'item_id',
        'item_name',
        'item_sku',
        'status',
        'target_item_id',
        'models_count',
        'message',
    ];

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'target_item_id' => 'integer',
            'models_count' => 'integer',
        ];
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(ShopeeProductCopy::class, 'copy_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Etalase produk asli di toko sumber. */
    public function sourceUrl(): string
    {
        return MarketplaceStorefront::shopee($this->copy->sourceShop, $this->item_id);
    }

    /** Etalase produk baru di toko tujuan (bila sudah berhasil dibuat). */
    public function targetUrl(): ?string
    {
        return $this->target_item_id ? MarketplaceStorefront::shopee($this->copy->targetShop, $this->target_item_id) : null;
    }
}
