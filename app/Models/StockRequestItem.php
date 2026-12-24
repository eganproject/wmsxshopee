<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu SKU di Permintaan Barang: diminta, sudah dikirim, sudah diterima, sisa. */
class StockRequestItem extends Model
{
    protected $fillable = [
        'stock_request_id',
        'product_variant_id',
        'qty_requested',
        'qty_sent',
        'qty_received',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_requested' => 'integer',
            'qty_sent' => 'integer',
            'qty_received' => 'integer',
        ];
    }

    /** Sisa yang belum dikirim (tidak pernah negatif). */
    public function remaining(): int
    {
        return max(0, $this->qty_requested - $this->qty_sent);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(StockRequest::class, 'stock_request_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** Baris transfer yang memenuhi baris ini (termasuk transfer yang dibatalkan). */
    public function transferItems(): HasMany
    {
        return $this->hasMany(WarehouseTransferItem::class, 'stock_request_item_id');
    }
}
