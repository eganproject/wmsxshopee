<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceipt extends Model
{
    use LogsActivity, ScopedToWarehouse;

    public const PREFIX = 'GR';

    public const STATUSES = [
        'draft' => ['label' => 'Draft', 'color' => 'slate',
            'hint' => 'Barang sudah dicatat tapi belum dikonfirmasi diterima. Stok belum bertambah dan dokumen masih bisa diubah.'],
        'pending_approval' => ['label' => 'Menunggu Persetujuan', 'color' => 'amber',
            'hint' => 'Petugas sudah mengajukan Terima. Stok belum bertambah sampai kepala gudang menyetujui; bila ditolak kembali jadi Draft.'],
        'received' => ['label' => 'Diterima', 'color' => 'emerald',
            'hint' => 'Penerimaan sudah dikonfirmasi: barang baik masuk stok bin, barang rusak masuk Stok Rusak. Dokumen terkunci.'],
        'putaway' => ['label' => 'Menunggu Putaway', 'color' => 'sky',
            'hint' => 'Stok sudah masuk ke Area Terima (tidak dipakai picking). Petugas memindahkannya ke rak lewat menu Putaway: scan koli / SKU lalu scan rak.'],
        'completed' => ['label' => 'Selesai', 'color' => 'emerald',
            'hint' => 'Semua barang penerimaan ini sudah dipindah dari Area Terima ke rak.'],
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

    /** Stok sudah masuk (diterima, menunggu putaway, atau selesai). */
    public function isPosted(): bool
    {
        return in_array($this->status, ['received', 'putaway', 'completed'], true);
    }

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
     * Nomor pendek berurutan per bulan, cth. GR2610-001. Lewat 999 urutan
     * tetap jalan jadi 4 digit (GR2610-1000). Panggil di dalam transaksi.
     */
    public static function nextNumber(): string
    {
        $prefix = self::PREFIX.now()->format('ym').'-';

        return DocumentNumber::next(self::withoutGlobalScope('warehouse_access'), $prefix, 3);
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
}
