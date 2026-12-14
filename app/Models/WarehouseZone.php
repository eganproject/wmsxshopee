<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseZone extends Model
{
    use LogsActivity, ScopedToWarehouse;

    /** Jenis zona beserta labelnya. */
    public const TYPES = [
        'receiving' => 'Penerimaan (Inbound)',
        'storage' => 'Penyimpanan',
        'picking' => 'Picking',
        'packing' => 'Packing',
        'shipping' => 'Pengiriman (Outbound)',
        'quarantine' => 'Karantina / Rusak',
        'return' => 'Retur',
    ];

    /** Area penataan fast/slow moving; zona tanpa tanda tidak ikut checklist penataan. */
    public const MOVING_AREAS = [
        'fast' => 'Area Fast Moving',
        'slow' => 'Area Slow Moving',
        'dead' => 'Area Dead Stock',
    ];

    protected $fillable = [
        'warehouse_id',
        'code',
        'name',
        'type',
        'sort_order',
        'moving_area',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function racks(): HasMany
    {
        return $this->hasMany(WarehouseRack::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function movingAreaLabel(): ?string
    {
        return $this->moving_area ? (self::MOVING_AREAS[$this->moving_area] ?? $this->moving_area) : null;
    }

    public function activityModule(): string
    {
        return 'warehouses';
    }

    public function activityName(): string
    {
        return 'Zona';
    }
}
