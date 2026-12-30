<?php

namespace App\Models;

use App\Models\Concerns\ScopedToWarehouse;
use App\Support\ScanCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu koli fisik berlabel: kode QR, SKU, isi awal & isi sekarang, gudang dan
 * rak tempatnya berada. Stok tetap dihitung pcs di tabel stocks; koli hanya
 * lapisan pelacakan (isi koli mana yang masih utuh, sudah dibuka, atau habis).
 */
class Carton extends Model
{
    use ScopedToWarehouse;

    public const STATUSES = [
        'pending' => ['label' => 'Menunggu putaway', 'color' => 'amber', 'hint' => 'Koli masih di Area Terima; scan koli lalu scan rak di menu Putaway untuk menaruhnya.'],
        'stored' => ['label' => 'Di rak', 'color' => 'emerald', 'hint' => 'Koli utuh, isinya tersimpan di rak / bin yang tercatat.'],
        'opened' => ['label' => 'Dibuka', 'color' => 'amber', 'hint' => 'Sebagian isi sudah diambil; isi sekarang lebih kecil dari isi awal.'],
        'empty' => ['label' => 'Habis', 'color' => 'slate', 'hint' => 'Seluruh isi sudah diambil. Kardusnya boleh dibuang.'],
        'broken_down' => ['label' => 'Dipecah', 'color' => 'sky', 'hint' => 'Koli dibuka saat masuk dan isinya jadi stok pcs di bin (gudang simpan pcs).'],
        'shipped' => ['label' => 'Dikirim', 'color' => 'violet', 'hint' => 'Koli utuh dikirim ke gudang lain lewat Transfer Antar Gudang.'],
    ];

    /** Status yang masih punya isi di gudang ini. */
    public const ACTIVE_STATUSES = ['pending', 'stored', 'opened'];

    public const SOURCES = ['receipt' => 'Penerimaan', 'import' => 'Impor koli lama', 'transfer' => 'Transfer antar gudang'];

    protected $fillable = [
        'code',
        'warehouse_id',
        'product_variant_id',
        'warehouse_location_id',
        'goods_receipt_id',
        'goods_receipt_item_id',
        'warehouse_transfer_id',
        'warehouse_transfer_item_id',
        'qty_initial',
        'qty_current',
        'status',
        'source',
        'reference',
        'received_at',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_initial' => 'integer',
            'qty_current' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(WarehouseLocation::class, 'warehouse_location_id');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /** Transfer antar gudang yang sedang membawa koli ini (status Dikirim). */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransfer::class, 'warehouse_transfer_id');
    }

    public function receiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptItem::class, 'goods_receipt_item_id');
    }

    /** Baris transfer yang membawa / membuat koli ini di gudang tujuan. */
    public function transferItem(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransferItem::class, 'warehouse_transfer_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CartonEvent::class)->orderByDesc('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /** Masih punya isi yang bisa diambil / dipindah. */
    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status]['color'] ?? 'slate';
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    /** Tautan halaman koli yang dicetak di QR label. */
    public function qrUrl(): string
    {
        return ScanCode::cartonUrl($this->code);
    }

    /** Kode koli buatan Optima: nomor dokumen (penerimaan / transfer) + urutan, cth. GR-202612-0012-K03 atau TAG-202612-0005-K01. */
    public static function makeCode(string $receiptNumber, int $sequence): string
    {
        return sprintf('%s-K%02d', $receiptNumber, $sequence);
    }

    /** Koli dengan kode ini (huruf besar / kecil tidak dibedakan), tanpa batasan akses gudang. */
    public static function findByCode(string $code): ?self
    {
        $code = trim($code);

        return $code === '' ? null : self::withoutGlobalScope('warehouse_access')->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first();
    }
}
