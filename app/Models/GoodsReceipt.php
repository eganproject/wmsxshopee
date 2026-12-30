<?php

namespace App\Models;

use App\Contracts\PutawayDocument;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use App\Support\DocumentNumber;
use App\Support\Frontend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class GoodsReceipt extends Model implements PutawayDocument
{
    use LogsActivity, ScopedToWarehouse;

    public const PREFIX = 'GR';

    public const STATUSES = [
        'draft' => ['label' => 'Draft', 'color' => 'slate',
            'hint' => 'Barang sudah dicatat tapi belum dikonfirmasi diterima. Stok belum bertambah dan dokumen masih bisa diubah.'],
        'pending_approval' => ['label' => 'Menunggu Persetujuan', 'color' => 'amber',
            'hint' => 'Petugas sudah mengajukan Terima. Stok belum bertambah sampai kepala gudang menyetujui; bila ditolak kembali jadi Draft.'],
        'putaway' => ['label' => 'Menunggu Putaway', 'color' => 'sky',
            'hint' => 'Stok sudah masuk ke Area Terima (tidak dipakai picking). Petugas memindahkannya ke rak lewat menu Putaway: scan koli / SKU lalu scan rak.'],
        'completed' => ['label' => 'Selesai', 'color' => 'emerald',
            'hint' => 'Penerimaan tuntas: barang baik sudah masuk stok bin / rak, barang rusak masuk Stok Rusak. Dokumen terkunci. Gudang putaway terpisah: semua barang sudah naik rak dari Area Terima.'],
    ];

    protected $fillable = [
        'number',
        'status',
        'supplier_id',
        'warehouse_id',
        'receiving_unit',
        'carton_label',
        'carton_storage',
        'receiving_putaway',
        'receiving_approval',
        'putaway_rack_scan',
        'receipt_date',
        'supplier_reference',
        'attachment_path',
        'notes',
        'stock_movement_id',
        'created_by',
        'received_by',
        'received_at',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'approval_note',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'received_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
            'receiving_approval' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class)->orderBy('id');
    }

    public function cartons(): HasMany
    {
        return $this->hasMany(Carton::class)->orderBy('id');
    }

    /** Koli dokumen ini diberi kode dan tercatat di tabel koli (salinan setelan gudang). */
    public function labelsCartons(): bool
    {
        return $this->receivesCartons() && in_array($this->carton_label, ['print', 'scan'], true);
    }

    /** Petugas harus scan QR koli yang sudah ada untuk tiap koli. */
    public function scansCartons(): bool
    {
        return $this->receivesCartons() && $this->carton_label === 'scan';
    }

    public function storesWholeCartons(): bool
    {
        return $this->labelsCartons() && $this->carton_storage === 'whole';
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPendingApproval(): bool
    {
        return $this->status === 'pending_approval';
    }

    /** Stok sudah masuk (menunggu putaway atau selesai). 'received' = dokumen lama sebelum status disamakan. */
    public function isPosted(): bool
    {
        return in_array($this->status, ['received', 'putaway', 'completed'], true);
    }

    /** Status yang menandakan stok sudah masuk, untuk query laporan. */
    public const POSTED_STATUSES = ['received', 'putaway', 'completed'];

    public function awaitsPutaway(): bool
    {
        return $this->status === 'putaway';
    }

    /** Salinan setelan gudang: stok masuk Area Terima dulu, lalu putaway lewat scan. */
    public function stagesPutaway(): bool
    {
        return $this->receiving_putaway === 'staged';
    }

    /** Setelan scan rak dibaca dari gudang saat putaway (operasional), bukan snapshot saat dokumen dibuat. */
    public function rackScanMode(): string
    {
        return $this->warehouse?->putaway_rack_scan ?? $this->putaway_rack_scan ?? 'optional';
    }

    public function requiresApproval(): bool
    {
        return (bool) $this->receiving_approval;
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Dokumen ini memakai baris koli (koli × isi); 'pcs' bila semua baris diisi jumlah pcs saja. */
    public function receivesCartons(): bool
    {
        return $this->receiving_unit === 'carton';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function attachmentIsImage(): bool
    {
        return $this->attachment_path !== null
            && in_array(strtolower(pathinfo($this->attachment_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    /**
     * Nomor berurutan per bulan berpola seragam, cth. GR-202612-0001 (dokumen lama
     * GR2610-001 tetap berlaku). Panggil di dalam transaksi.
     */
    public static function nextNumber(): string
    {
        return DocumentNumber::nextMonthly(self::withoutGlobalScope('warehouse_access'), self::PREFIX);
    }

    public function activityModule(): string
    {
        return 'receipts';
    }

    public function activityName(): string
    {
        return 'Penerimaan Barang';
    }

    /**
     * @return array<string, mixed>
     */
    public function activityRelations(): array
    {
        return [
            'Item' => $this->items()->with(['variant', 'location'])->get()->map(fn ($item) => trim(
                $item->variant?->sku.' · terima '.$item->qty_received.($item->cartonLabel() ? ' ('.$item->cartonLabel().')' : '')
                .($item->qty_damaged ? ', rusak '.$item->qty_damaged : '')
                .($item->qty_ordered !== null ? ', pesan '.$item->qty_ordered : '')
                .' · '.($item->location?->code ?? 'tanpa bin')
                .($item->notes ? ' · '.$item->notes : '')
            ))->all(),
        ];
    }
    // ---- Kontrak PutawayDocument (barang menunggu di Area Terima lalu naik rak) ----

    public function putawayWarehouse(): Warehouse
    {
        return $this->warehouse()->withoutGlobalScope('warehouse_access')->firstOrFail();
    }

    public function putawayLines(): Collection
    {
        $this->loadMissing(['items.variant.product', 'items.location']);

        return $this->items->where('qty_received', '>', 0)->values()->map(fn (GoodsReceiptItem $item) => [
            'id' => $item->id,
            'variant' => $item->variant,
            'qty' => (int) $item->qty_received,
            'qty_putaway' => (int) $item->qty_putaway,
            'suggested' => $item->location,
        ]);
    }

    public function putawayCartons(): Builder
    {
        return Carton::withoutGlobalScope('warehouse_access')->where('goods_receipt_id', $this->id)->orderBy('id');
    }

    public function putawayCartonItemColumn(): string
    {
        return 'goods_receipt_item_id';
    }

    public function putawayLineModel(): string
    {
        return GoodsReceiptItem::class;
    }

    public function finishPutaway(): void
    {
        $this->update(['status' => 'completed', 'completed_at' => now()]);
    }

    public function putawayMeta(?User $user = null): array
    {
        return [
            'type' => 'receipt',
            'subtitle' => $this->supplier?->name,
            'received_at' => $this->received_at,
            'url' => $user?->can('receipts.view') ? Frontend::url('inventory.receipts.show', $this) : null,
            'mobile_url' => route('mobile.putaway.show', $this),
        ];
    }
}
