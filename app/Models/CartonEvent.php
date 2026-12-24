<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat satu koli: diterima, naik rak, diambil sebagian, dipindah, habis, dikirim. */
class CartonEvent extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'received' => ['label' => 'Diterima', 'color' => 'emerald'],
        'imported' => ['label' => 'Diimpor', 'color' => 'slate'],
        'broken_down' => ['label' => 'Dipecah ke bin', 'color' => 'sky'],
        'taken' => ['label' => 'Diambil sebagian', 'color' => 'amber'],
        'emptied' => ['label' => 'Habis', 'color' => 'slate'],
        'moved' => ['label' => 'Pindah rak', 'color' => 'sky'],
        'putaway' => ['label' => 'Putaway ke rak', 'color' => 'emerald'],
        'adjusted' => ['label' => 'Isi dikoreksi', 'color' => 'amber'],
        'shipped' => ['label' => 'Dikirim', 'color' => 'violet'],
        'arrived' => ['label' => 'Tiba di gudang', 'color' => 'emerald'],
    ];

    protected $fillable = ['carton_id', 'type', 'qty_delta', 'qty_after', 'from_location_id', 'to_location_id', 'reference', 'notes', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['qty_delta' => 'integer', 'qty_after' => 'integer', 'created_at' => 'datetime'];
    }

    public function carton(): BelongsTo
    {
        return $this->belongsTo(Carton::class);
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'to_location_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }

    public function typeColor(): string
    {
        return self::TYPES[$this->type]['color'] ?? 'slate';
    }
}
