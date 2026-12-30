<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseTransferItem extends Model
{
    protected $fillable = [
        'warehouse_transfer_id',
        'product_variant_id',
        'from_location_id',
        'to_location_id',
        'carton_id',
        'stock_request_item_id',
        'qty',
        'received_qty',
        'qty_putaway',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'received_qty' => 'integer',
            'qty_putaway' => 'integer',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransfer::class, 'warehouse_transfer_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** Koli utuh yang dikirim di baris ini (gudang koli); null untuk baris pcs. */
    public function carton(): BelongsTo
    {
        return $this->belongsTo(Carton::class);
    }

    /** Baris Permintaan Barang yang dipenuhi baris ini; null untuk transfer tanpa permintaan. */
    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(StockRequestItem::class, 'stock_request_item_id');
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'to_location_id');
    }

    /** Koli yang masuk gudang tujuan lewat baris ini: koli yang tiba utuh maupun koli baru dari baris pcs. */
    public function arrivedCartons(): HasMany
    {
        return $this->hasMany(Carton::class, 'warehouse_transfer_item_id')->orderBy('id');
    }
}
