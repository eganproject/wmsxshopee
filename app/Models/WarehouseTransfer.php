<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transfer antar gudang (cth. gudang besar -> gudang kecil).
 * Dikirim: stok keluar dari gudang asal dan berstatus dalam perjalanan.
 * Diterima: stok masuk ke bin gudang tujuan. Dibatalkan: stok kembali ke asal.
 */
class WarehouseTransfer extends Model
{
    use LogsActivity, ScopedToWarehouse;

    public const STATUSES = [
        'sent' => ['label' => 'Dalam Perjalanan', 'color' => 'amber',
            'hint' => 'Barang sudah keluar dari gudang asal dan belum diterima gudang tujuan. Jumlahnya tetap dihitung di stok jual gudang tujuan.'],
        'received' => ['label' => 'Diterima', 'color' => 'emerald',
            'hint' => 'Gudang tujuan sudah menerima barang dan stoknya masuk ke bin. Kekurangan saat terima dicatat di Barang Hilang.'],
        'cancelled' => ['label' => 'Dibatalkan', 'color' => 'slate',
            'hint' => 'Transfer dibatalkan dan barang dikembalikan ke stok gudang asal.'],
    ];

    public const PREFIX = 'TAG';

    /** Awalan nomor surat jalan; urutannya sama dengan nomor transfer (TAG-202612-0005 → SJ-202612-0005). */
    public const DELIVERY_NOTE_PREFIX = 'SJ';

    protected $fillable = [
        'number',
        'status',
        'from_warehouse_id',
        'to_warehouse_id',
        'transfer_date',
        'reference',
        'notes',
        'out_movement_id',
        'in_movement_id',
        'return_movement_id',
        'created_by',
        'received_by',
        'received_at',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Terlihat bila user punya akses ke gudang asal atau gudang tujuan. */
    public function restrictToWarehouses(Builder $query, array $ids): void
    {
        $query->where(fn ($q) => $q->whereIn($this->qualifyColumn('from_warehouse_id'), $ids)->orWhereIn($this->qualifyColumn('to_warehouse_id'), $ids));
    }

    /**
     * Nomor surat jalan dibuat otomatis dari nomor transfer: awalan TAG diganti SJ,
     * jadi satu transfer selalu punya tepat satu surat jalan tanpa penomoran terpisah.
     */
    public function deliveryNoteNumber(): string
    {
        return self::DELIVERY_NOTE_PREFIX.substr($this->number, strlen(self::PREFIX));
    }

    /** Ubah pencarian nomor surat jalan (SJ-…) menjadi pola nomor transfer (TAG-…). */
    public static function numberFromDeliveryNote(string $search): string
    {
        return preg_replace('/^'.self::DELIVERY_NOTE_PREFIX.'(?=-)/i', self::PREFIX, trim($search)) ?? $search;
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status]['color'] ?? 'slate';
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WarehouseTransferItem::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function outMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'out_movement_id');
    }

    public function inMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'in_movement_id');
    }

    public function returnMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'return_movement_id');
    }

    public function activityModule(): string
    {
        return 'inventory';
    }

    public function activityName(): string
    {
        return 'Transfer Antar Gudang';
    }

    public function activityLabel(): string
    {
        return $this->number;
    }

    /**
     * @return array<string, mixed>
     */
    public function activityRelations(): array
    {
        return [
            'Item' => $this->items()->with('variant')->get()->map(fn ($item) => $item->variant?->sku.' × '.$item->qty
                .($item->received_qty !== null ? ' (diterima '.$item->received_qty.')' : ''))->all(),
        ];
    }
}
