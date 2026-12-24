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

    /** Label koli di gudang bermode koli. */
    public const CARTON_LABELS = [
        'none' => ['label' => 'Tidak ada, koli hanya dihitung', 'hint' => 'Jumlah koli dan isinya dicatat di dokumen, tanpa kode per koli.'],
        'print' => ['label' => 'Cetak QR dari Optima', 'hint' => 'Setiap koli diberi kode (nomor penerimaan + urutan) dan labelnya dicetak setelah Terima.'],
        'scan' => ['label' => 'Scan QR yang sudah ada', 'hint' => 'Petugas scan QR dari pengirim / sistem lama untuk tiap koli; kode dipakai apa adanya.'],
    ];

    /** Cara simpan isi koli setelah diterima. */
    public const CARTON_STORAGES = [
        'pcs' => ['label' => 'Pcs di bin, koli dibuka', 'hint' => 'Kardus dibuang; koli tercatat Dipecah dan isinya jadi stok pcs biasa.'],
        'whole' => ['label' => 'Koli utuh di rak, dilacak per koli', 'hint' => 'Koli disimpan utuh; isi sekarang per koli dicatat saat diambil sebagian. Perlu label koli.'],
    ];

    /** Cara barang naik rak setelah diterima. */
    public const PUTAWAY_MODES = [
        'direct' => ['label' => 'Langsung saat Terima', 'hint' => 'Bin diisi di dokumen; stok langsung masuk bin saat Terima.'],
        'staged' => ['label' => 'Tahap terpisah (scan koli/SKU lalu scan rak)', 'hint' => 'Saat Terima stok masuk Area Terima (tidak dipakai picking); petugas memindahkannya ke rak lewat menu Putaway di Android.'],
    ];

    /** Aturan scan rak saat putaway terpisah. */
    public const RACK_SCANS = [
        'required' => ['label' => 'Wajib scan label rak', 'hint' => 'Pilih rak dari daftar ditolak; rak harus discan.'],
        'list' => ['label' => 'Boleh pilih rak dari daftar', 'hint' => 'Scan atau pilih rak dari daftar.'],
        'optional' => ['label' => 'Boleh dilewati, stok masuk Tanpa bin', 'hint' => 'Rak boleh dikosongkan; barang tercatat sebagai stok Tanpa bin.'],
    ];

    /** Kode lokasi sistem Area Terima (zona, rak, bin) yang dibuat otomatis per gudang. */
    public const RECEIVING_AREA_CODE = 'AREA-TERIMA';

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
        'carton_label',
        'carton_storage',
        'receiving_putaway',
        'receiving_approval',
        'putaway_rack_scan',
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
            'receiving_approval' => 'boolean',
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

    /** Koli diberi kode (dicetak Optima atau discan dari label yang ada), jadi tercatat di tabel koli. */
    public function labelsCartons(): bool
    {
        return $this->receivesCartons() && in_array($this->carton_label, ['print', 'scan'], true);
    }

    /** Koli disimpan utuh di rak dan dilacak isinya per koli. */
    public function storesWholeCartons(): bool
    {
        return $this->labelsCartons() && $this->carton_storage === 'whole';
    }

    /** Putaway terpisah: stok masuk Area Terima dulu, lalu dipindah ke rak lewat scan. */
    public function stagesPutaway(): bool
    {
        return $this->receiving_putaway === 'staged';
    }

    public function requiresApproval(): bool
    {
        return (bool) $this->receiving_approval;
    }

    /**
     * Lokasi sistem Area Terima gudang ini (zona TERIMA → rak TERIMA → bin AREA-TERIMA),
     * dibuat saat pertama dibutuhkan. Stok di sini tidak dihitung tersedia untuk picking.
     */
    public function receivingArea(): WarehouseLocation
    {
        $existing = WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $this->id)->where('is_receiving', true)->first();
        if ($existing) {
            return $existing;
        }

        $zone = WarehouseZone::withoutGlobalScope('warehouse_access')->firstOrCreate(
            ['warehouse_id' => $this->id, 'code' => 'TERIMA'],
            ['name' => 'Area Terima', 'type' => 'receiving', 'is_active' => true],
        );
        $rack = WarehouseRack::withoutGlobalScope('warehouse_access')->firstOrCreate(
            ['warehouse_zone_id' => $zone->id, 'code' => 'TERIMA'],
            ['name' => 'Area Terima', 'levels' => 1, 'is_active' => true],
        );
        $location = WarehouseLocation::withoutGlobalScope('warehouse_access')->firstOrCreate(
            ['warehouse_id' => $this->id, 'code' => self::RECEIVING_AREA_CODE],
            ['warehouse_rack_id' => $rack->id, 'type' => 'floor', 'is_active' => true],
        );
        if (! $location->is_receiving) {
            $location->forceFill(['is_receiving' => true])->save();
        }

        return $location;
    }

    /** Ringkasan mode penerimaan untuk daftar gudang, null bila sama dengan bawaan. */
    public function receivingSummary(): ?string
    {
        $parts = [];
        if ($this->receivesCartons()) {
            $parts[] = 'Koli'.match ($this->carton_label) {
                'print' => ' QR Optima', 'scan' => ' QR scan', default => ''
            }.($this->labelsCartons() && $this->storesWholeCartons() ? ' utuh' : '');
        }
        if ($this->receiving_bin_required && ! $this->stagesPutaway()) {
            $parts[] = 'bin wajib';
        }
        if ($this->stagesPutaway()) {
            $parts[] = 'putaway scan';
        }
        if ($this->requiresApproval()) {
            $parts[] = 'persetujuan';
        }

        return $parts ? implode(' · ', $parts) : null;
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
