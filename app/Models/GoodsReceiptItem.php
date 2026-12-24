<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceiptItem extends Model
{
    protected $fillable = [
        'goods_receipt_id',
        'product_variant_id',
        'warehouse_location_id',
        'unit',
        'carton_qtys',
        'carton_codes',
        'loose_qty',
        'qty_putaway',
        'qty_ordered',
        'qty_received',
        'qty_damaged',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_ordered' => 'integer',
            'qty_received' => 'integer',
            'qty_damaged' => 'integer',
            'carton_qtys' => 'array',
            'carton_codes' => 'array',
            'loose_qty' => 'integer',
            'qty_putaway' => 'integer',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'warehouse_location_id');
    }

    public function cartons(): HasMany
    {
        return $this->hasMany(Carton::class)->orderBy('id');
    }

    public function isCarton(): bool
    {
        return $this->unit === 'carton';
    }

    /** Jumlah koli di baris ini (0 untuk baris satuan). */
    public function cartonCount(): int
    {
        return $this->isCarton() ? count($this->carton_qtys ?? []) : 0;
    }

    /**
     * Ringkasan koli, cth. "3 koli (24, 24, 18) + 2 pcs", atau null untuk baris satuan.
     * Isi yang seragam diringkas: "3 koli × 24".
     */
    public function cartonLabel(): ?string
    {
        if (! $this->isCarton()) {
            return null;
        }

        $qtys = array_map('intval', $this->carton_qtys ?? []);
        $parts = [];

        if ($qtys) {
            $parts[] = count(array_unique($qtys)) === 1
                ? count($qtys).' koli × '.$qtys[0]
                : count($qtys).' koli ('.implode(', ', $qtys).')';
        }
        if ($this->loose_qty > 0 || ! $qtys) {
            $parts[] = (int) $this->loose_qty.' pcs lepas';
        }

        return implode(' + ', $parts);
    }

    /** Selisih terhadap jumlah dipesan: negatif = kurang kirim, positif = lebih. */
    public function variance(): ?int
    {
        return $this->qty_ordered === null ? null : $this->qty_received + $this->qty_damaged - $this->qty_ordered;
    }
}
