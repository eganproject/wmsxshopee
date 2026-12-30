<?php

namespace App\Models;

use App\Contracts\PutawayDocument;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use App\Services\FixedBins;
use App\Support\Frontend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Transfer antar gudang (cth. gudang besar -> gudang kecil).
 * Dalam Perjalanan: stok keluar dari gudang asal. Terima: stok masuk gudang tujuan;
 * gudang dengan putaway terpisah menaruhnya di Area Terima dulu (Menunggu Putaway),
 * gudang lain langsung ke bin (Selesai). Dibatalkan: stok kembali ke asal.
 */
class WarehouseTransfer extends Model implements PutawayDocument
{
    use LogsActivity, ScopedToWarehouse;

    public const STATUSES = [
        'sent' => ['label' => 'Dalam Perjalanan', 'color' => 'amber',
            'hint' => 'Barang sudah keluar dari gudang asal dan belum diterima gudang tujuan. Jumlahnya tetap dihitung di stok jual gudang tujuan.'],
        'putaway' => ['label' => 'Menunggu Putaway', 'color' => 'sky',
            'hint' => 'Gudang tujuan sudah menerima barang; stoknya ada di Area Terima dan belum bisa dipakai picking sampai dinaikkan ke rak lewat menu Putaway.'],
        'completed' => ['label' => 'Selesai', 'color' => 'emerald',
            'hint' => 'Gudang tujuan sudah menerima barang dan stoknya ada di bin / rak. Kekurangan saat terima dicatat di Barang Hilang.'],
        'cancelled' => ['label' => 'Dibatalkan', 'color' => 'slate',
            'hint' => 'Transfer dibatalkan dan barang dikembalikan ke stok gudang asal.'],
    ];

    /** Status yang menandakan barang sudah diterima gudang tujuan (status lama 'received' dimigrasi jadi 'completed'). */
    public const RECEIVED_STATUSES = ['putaway', 'completed'];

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
        'completed_at',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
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

    /** Barang sudah diterima gudang tujuan (menunggu putaway atau selesai). */
    public function isReceived(): bool
    {
        return in_array($this->status, self::RECEIVED_STATUSES, true);
    }

    /** Transfer dari nomor TAG atau nomor surat jalan SJ (hasil scan QR surat jalan), dalam gudang yang bisa diakses. */
    public static function findByNumber(string $code): ?self
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        return self::query()->where(fn ($q) => $q->where('number', $code)->orWhere('number', self::numberFromDeliveryNote($code)))->first();
    }

    public function awaitsPutaway(): bool
    {
        return $this->status === 'putaway';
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

    // ---- Kontrak PutawayDocument: transfer ke gudang berputaway terpisah menunggu di Area Terima ----

    public function putawayWarehouse(): Warehouse
    {
        return $this->toWarehouse()->withoutGlobalScope('warehouse_access')->firstOrFail();
    }

    /** Setelan alur dibaca dari gudang tujuan saat ini (operasional), bukan snapshot dokumen. */
    public function stagesPutaway(): bool
    {
        return $this->putawayWarehouse()->stagesPutaway();
    }

    public function storesWholeCartons(): bool
    {
        return $this->putawayWarehouse()->storesWholeCartons();
    }

    public function rackScanMode(): string
    {
        return $this->putawayWarehouse()->putaway_rack_scan ?? 'optional';
    }

    /**
     * Baris yang sampai (received_qty > 0). Saran rak = bin tujuan yang dipilih saat kirim / terima,
     * kalau kosong lokasi tetap utama SKU di gudang tujuan.
     */
    public function putawayLines(): Collection
    {
        $this->loadMissing(['items.variant.product', 'items.toLocation' => fn ($q) => $q->withoutGlobalScope('warehouse_access')]);
        $items = $this->items->where('received_qty', '>', 0)->values();
        $fixed = app(FixedBins::class)->for([(int) $this->to_warehouse_id], $items->pluck('product_variant_id')->unique()->values()->all());
        $locations = WarehouseLocation::withoutGlobalScope('warehouse_access')
            ->whereIn('id', $fixed->flatMap(fn ($bins) => $bins->pluck('location_id'))->unique()->all())
            ->get()->keyBy('id');

        return $items->map(function (WarehouseTransferItem $item) use ($fixed, $locations) {
            $primary = $fixed->get($this->to_warehouse_id.':'.$item->product_variant_id)?->first()['location_id'] ?? null;
            $suggested = $item->toLocation && ! $item->toLocation->is_receiving ? $item->toLocation : ($primary ? $locations->get($primary) : null);

            return [
                'id' => $item->id,
                'variant' => $item->variant,
                'qty' => (int) $item->received_qty,
                'qty_putaway' => (int) $item->qty_putaway,
                'suggested' => $suggested,
            ];
        });
    }

    public function putawayCartons(): Builder
    {
        return Carton::withoutGlobalScope('warehouse_access')->where('warehouse_transfer_id', $this->id)->where('warehouse_id', $this->to_warehouse_id)->orderBy('id');
    }

    public function putawayCartonItemColumn(): string
    {
        return 'warehouse_transfer_item_id';
    }

    public function putawayLineModel(): string
    {
        return WarehouseTransferItem::class;
    }

    public function finishPutaway(): void
    {
        $this->update(['status' => 'completed', 'completed_at' => now()]);
    }

    public function putawayMeta(?User $user = null): array
    {
        return [
            'type' => 'transfer',
            'subtitle' => 'Dari '.($this->fromWarehouse()->withoutGlobalScope('warehouse_access')->value('code') ?? '-'),
            'received_at' => $this->received_at,
            'url' => $user?->can('inventory.view') ? Frontend::url('inventory.transfers.show', $this) : null,
            'mobile_url' => route('mobile.putaway.transfer', $this),
        ];
    }
}
