<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu batch salin produk dari toko Shopee sumber ke toko Shopee tujuan.
 * Barisnya (items) menyimpan hasil per produk.
 */
class ShopeeProductCopy extends Model
{
    public const STATUSES = [
        'queued' => 'Menunggu antrean',
        'running' => 'Berjalan',
        'done' => 'Selesai',
    ];

    public const ITEM_STATUSES = [
        'source' => 'Sama seperti di toko sumber',
        'UNLIST' => 'Sembunyikan dulu (tidak tayang), periksa lalu tayangkan di Seller Centre',
        'NORMAL' => 'Langsung tayang',
    ];

    public const STOCK_MODES = [
        'source' => 'Sama seperti stok di toko sumber',
        'zero' => '0, biarkan Optima mengisinya saat kirim stok (setelah SKU terpetakan)',
    ];

    protected $fillable = [
        'source_shop_id',
        'target_shop_id',
        'user_id',
        'status',
        'item_status',
        'stock_mode',
        'total',
        'succeeded',
        'failed',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'succeeded' => 'integer',
            'failed' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function sourceShop(): BelongsTo
    {
        return $this->belongsTo(ShopeeShop::class, 'source_shop_id')->withoutGlobalScope('warehouse_access');
    }

    public function targetShop(): BelongsTo
    {
        return $this->belongsTo(ShopeeShop::class, 'target_shop_id')->withoutGlobalScope('warehouse_access');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShopeeProductCopyItem::class, 'copy_id');
    }

    public function isDone(): bool
    {
        return $this->status === 'done';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Kunci tugas latar (App\Support\BackgroundTasks) untuk batch ini. */
    public function taskKey(): string
    {
        return "copy:shopee:{$this->id}";
    }
}
