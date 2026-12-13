<?php

namespace App\Models;

use App\Models\Concerns\ScopedToWarehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Centang penataan satu SKU di satu gudang: barang sudah dipindah ke area
 * fast atau slow moving sesuai kelasnya. Kelas & area disimpan saat dicentang,
 * sehingga bila kelas SKU berubah di periode berikutnya, centangnya tampil
 * "perlu dipindah lagi".
 */
class MovingPlacement extends Model
{
    use ScopedToWarehouse;

    protected $fillable = [
        'warehouse_id',
        'product_variant_id',
        'moving_class',
        'area',
        'placed_by',
        'placed_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'placed_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function placer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }
}
