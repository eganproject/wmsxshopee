<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesReturnItem extends Model
{
    protected $fillable = [
        'sales_return_id',
        'sales_order_item_id',
        'product_variant_id',
        'qty_received',
        'qty_good',
        'qty_packaging_damaged',
        'qty_damaged',
        'qty_missing',
        'warehouse_location_id',
        'reason',
        'photo_path',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_received' => 'integer',
            'qty_good' => 'integer',
            'qty_packaging_damaged' => 'integer',
            'qty_damaged' => 'integer',
            'qty_missing' => 'integer',
        ];
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class, 'sales_order_item_id');
    }

    /** Barang yang ikut di paket retur pesanan tapi bukan bagian pesanannya (kelebihan / barang lain). */
    public function isOutsideOrder(): bool
    {
        return $this->sales_order_item_id === null && $this->salesReturn?->sales_order_id !== null;
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'warehouse_location_id');
    }

    public function reasonLabel(): string
    {
        return SalesReturn::REASONS[$this->reason] ?? $this->reason;
    }

    public function qty(): int
    {
        return ($this->qty_received ?: $this->qty_good + $this->qty_packaging_damaged + $this->qty_damaged) + $this->qty_missing;
    }
}
