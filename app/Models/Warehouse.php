<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Warehouse extends Model
{
    use LogsActivity, ScopedToWarehouse;

    /** Satuan penerimaan barang per gudang (kartu Alur Penerimaan di form Gudang). */
    public const RECEIVING_UNITS = [
        'pcs' => ['label' => 'Satuan (pcs)', 'hint' => 'Form penerimaan seperti biasa: scan SKU lalu isi jumlah baik dan rusak.'],
        'carton' => ['label' => 'Koli', 'hint' => 'Tiap baris diisi jumlah koli dan isi tiap koli (boleh berbeda) ditambah pcs lepas; total pcs dihitung otomatis.'],
    ];

    protected $fillable = [
        'code',
        'name',
        'address',
        'city',
        'province',
        'postal_code',
        'phone',
        'pic_name',
        'supply_warehouse_id',
        'supply_stock_percent',
        'receiving_unit',
        'receiving_bin_required',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'supply_stock_percent' => 'integer',
            'receiving_bin_required' => 'boolean',
        ];
    }

    public function receivesCartons(): bool
    {
        return $this->receiving_unit === 'carton';
    }

    public function receivingUnitLabel(): string
    {
        return self::RECEIVING_UNITS[$this->receiving_unit]['label'] ?? $this->receiving_unit;
    }

    /** Gudang cadangan (gudang besar) yang stoknya ikut dijual lewat gudang ini. */
    public function supplyWarehouse(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supply_warehouse_id');
    }

    /** Gudang fulfilment yang memakai gudang ini sebagai cadangan. */
    public function suppliedWarehouses(): HasMany
    {
        return $this->hasMany(self::class, 'supply_warehouse_id');
    }

    public function zones(): HasMany
    {
        return $this->hasMany(WarehouseZone::class);
    }

    public function racks(): HasManyThrough
    {
        return $this->hasManyThrough(WarehouseRack::class, WarehouseZone::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(WarehouseLocation::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @param  list<int>  $ids
     */
    public function restrictToWarehouses(Builder $query, array $ids): void
    {
        $query->whereIn($this->qualifyColumn('id'), $ids);
    }

    public function activityModule(): string
    {
        return 'warehouses';
    }

    public function activityName(): string
    {
        return 'Gudang';
    }
}
