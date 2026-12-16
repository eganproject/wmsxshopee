<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu barang yang dihitung manual (tanpa scan barcode) saat QC kemas, dengan alasan. */
class QcManualCount extends Model
{
    public const SOURCES = ['mobile' => 'Aplikasi Android', 'web' => 'Web'];

    protected $fillable = [
        'sales_order_id',
        'product_variant_id',
        'qty',
        'reason',
        'source',
        'user_id',
    ];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }
}
