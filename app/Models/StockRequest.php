<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Permintaan Barang antar gudang (PB). Gudang peminta mencatat barang yang
 * dibutuhkan dari gudang pemasok; pemasok mengirimnya lewat Transfer Antar
 * Gudang (boleh bertahap, boleh digabung dengan permintaan lain yang tujuannya
 * sama). Jumlah dikirim/diterima dihitung dari baris transfer yang menunjuk
 * baris permintaan ini.
 */
class StockRequest extends Model
{
    use LogsActivity, ScopedToWarehouse;

    public const PREFIX = 'PB';

    public const STATUSES = [
        'requested' => ['label' => 'Diminta', 'color' => 'amber',
            'hint' => 'Permintaan sudah dicatat, belum ada barang yang dikirim gudang pemasok.'],
        'partial' => ['label' => 'Sebagian', 'color' => 'sky',
            'hint' => 'Sebagian barang sudah dikirim lewat Transfer Antar Gudang; sisanya masih menunggu, atau kiriman belum semuanya diterima.'],
        'completed' => ['label' => 'Selesai', 'color' => 'emerald',
            'hint' => 'Semua barang yang diminta sudah dikirim dan semua transfernya sudah diterima gudang peminta.'],
        'closed' => ['label' => 'Ditutup', 'color' => 'slate',
            'hint' => 'Permintaan ditutup sebelum terpenuhi semua (mis. stok pemasok habis atau tidak jadi dibutuhkan). Sisa tidak akan dikirim.'],
    ];

    /** Status yang masih boleh dikirimi barang. */
    public const OPEN_STATUSES = ['requested', 'partial'];

    protected $fillable = [
        'number',
        'status',
        'from_warehouse_id',
        'to_warehouse_id',
        'request_date',
        'needed_by',
        'reference',
        'notes',
        'created_by',
        'closed_by',
        'closed_at',
        'close_reason',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'request_date' => 'date',
            'needed_by' => 'date',
            'closed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** Terlihat bila user punya akses ke gudang pemasok atau gudang peminta. */
    public function restrictToWarehouses(Builder $query, array $ids): void
    {
        $query->where(fn ($q) => $q->whereIn($this->qualifyColumn('from_warehouse_id'), $ids)->orWhereIn($this->qualifyColumn('to_warehouse_id'), $ids));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** Belum ada barang yang dikirim: isi permintaan masih boleh diubah. */
    public function isEditable(): bool
    {
        return $this->status === 'requested' && (int) $this->items()->sum('qty_sent') === 0;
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
        return $this->hasMany(StockRequestItem::class)->orderBy('id');
    }

    /** Baris transfer yang memenuhi permintaan ini (lewat baris permintaan). */
    public function transferItems(): HasManyThrough
    {
        return $this->hasManyThrough(WarehouseTransferItem::class, StockRequestItem::class, 'stock_request_id', 'stock_request_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function activityModule(): string
    {
        return 'requests';
    }

    public function activityName(): string
    {
        return 'Permintaan Barang';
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
            'Item' => $this->items()->with('variant')->get()->map(fn ($item) => $item->variant?->sku.' × '.$item->qty_requested)->all(),
        ];
    }
}
