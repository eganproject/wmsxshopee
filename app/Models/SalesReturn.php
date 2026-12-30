<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedToWarehouse;
use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends Model
{
    use LogsActivity, ScopedToWarehouse;

    public const PREFIX = 'RT';

    /**
     * Tiga tahap retur (alur operasional gudang): barang datang → inspeksi kondisi → finalisasi.
     * Kunci 'draft' dan 'received' dipertahankan untuk kompatibilitas (sinkron marketplace, Android, Blade).
     */
    public const STATUSES = [
        'draft' => ['label' => 'Barang Datang', 'color' => 'amber',
            'hint' => 'Paket retur dicatat dan jumlah barang yang datang diisi (scan). Barang di meja retur menunggu inspeksi. Stok belum berubah, dokumen masih bisa diubah.'],
        'inspected' => ['label' => 'Sudah Dicek', 'color' => 'sky',
            'hint' => 'Kondisi tiap barang sudah diisi (layak jual / kemasan rusak / rusak / hilang) dan barang disimpan di rak retur. Stok belum berubah sampai difinalisasi.'],
        'received' => ['label' => 'Selesai', 'color' => 'emerald',
            'hint' => 'Sudah difinalisasi: barang layak jual masuk stok di bin, barang rusak & kemasan rusak masuk Stok Rusak, barang hilang dicatat. Dokumen terkunci.'],
    ];

    /** Urutan tahap untuk penunjuk langkah di halaman detail. */
    public const STAGES = ['draft' => 1, 'inspected' => 2, 'received' => 3];

    public const SOURCES = [
        'order' => 'Dari pesanan',
        'manual' => 'Tanpa pesanan',
    ];

    /** Alasan retur per barang. */
    public const REASONS = [
        'damaged' => 'Barang rusak / cacat',
        'wrong_item' => 'Salah kirim barang',
        'not_as_described' => 'Tidak sesuai deskripsi',
        'wrong_size' => 'Ukuran / varian tidak cocok',
        'changed_mind' => 'Pembeli berubah pikiran',
        'failed_delivery' => 'Gagal kirim / ditolak',
        'missing' => 'Tidak ada di paket (hilang)',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'number',
        'status',
        'source',
        'sales_order_id',
        'warehouse_id',
        'return_date',
        'tracking_number',
        'sender_name',
        'sender_phone',
        'channel_name',
        'external_number',
        'external_return_number',
        'shopee_shop_id',
        'shopee_return_status',
        'tiktok_shop_id',
        'tiktok_return_status',
        'notes',
        'stock_movement_id',
        'created_by',
        'received_by',
        'received_at',
        'inspected_by',
        'inspected_at',
    ];

    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'received_at' => 'datetime',
            'inspected_at' => 'datetime',
        ];
    }

    /**
     * Retur marketplace hanya terlihat bila tokonya termasuk toko yang
     * ditugaskan ke user (Akses Toko). Retur tanpa toko ikut gudang saja.
     *
     * @param  array{shopee: list<int>, tiktok: list<int>}  $ids
     */
    public function restrictToShops(Builder $query, array $ids): void
    {
        $query
            ->where(fn (Builder $q) => $q->whereNull($this->qualifyColumn('shopee_shop_id'))->orWhereIn($this->qualifyColumn('shopee_shop_id'), $ids['shopee']))
            ->where(fn (Builder $q) => $q->whereNull($this->qualifyColumn('tiktok_shop_id'))->orWhereIn($this->qualifyColumn('tiktok_shop_id'), $ids['tiktok']));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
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

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesReturnItem::class)->orderBy('id');
    }

    /** Tahap 1: barang datang, belum diinspeksi. */
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** Tahap 2: kondisi sudah diisi, menunggu finalisasi. */
    public function isInspected(): bool
    {
        return $this->status === 'inspected';
    }

    /** Tahap 3: sudah difinalisasi (stok berubah, dokumen terkunci). */
    public function isFinal(): bool
    {
        return $this->status === 'received';
    }

    /** Masih bisa diinspeksi / diubah kondisinya (belum final). */
    public function isOpen(): bool
    {
        return ! $this->isFinal();
    }

    public function stage(): int
    {
        return self::STAGES[$this->status] ?? 0;
    }

    public function isFromOrder(): bool
    {
        return $this->source === 'order';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    /**
     * Nomor pendek berurutan per bulan, cth. RT2610-001. Lewat 999 urutan
     * tetap jalan jadi 4 digit (RT2610-1000). Panggil di dalam transaksi.
     */
    public static function nextNumber(): string
    {
        return DocumentNumber::nextMonthly(self::withoutGlobalScope('warehouse_access'), self::PREFIX);
    }

    /**
     * Jumlah yang sudah diretur per baris pesanan (draft & diterima), supaya satu
     * barang tidak diretur melebihi jumlah yang dikirim.
     *
     * @param  array<int, int>  $orderItemIds
     * @return array<int, int> [sales_order_item_id => qty]
     */
    public static function returnedQty(array $orderItemIds, ?int $exceptReturnId = null, bool $receivedOnly = false): array
    {
        if (! $orderItemIds) {
            return [];
        }

        return SalesReturnItem::query()
            ->whereIn('sales_order_item_id', $orderItemIds)
            ->when($exceptReturnId, fn ($q) => $q->where('sales_return_id', '!=', $exceptReturnId))
            ->when($receivedOnly, fn ($q) => $q->whereHas('salesReturn', fn ($r) => $r->withoutGlobalScopes()->where('status', 'received')))
            ->groupBy('sales_order_item_id')
            // Baris lama (sebelum ada tahap Barang Datang) tidak punya jumlah datang: pakai jumlah kondisinya.
            ->selectRaw('sales_order_item_id, SUM(CASE WHEN qty_received > 0 THEN qty_received ELSE qty_good + qty_packaging_damaged + qty_damaged END + qty_missing) as total')
            ->pluck('total', 'sales_order_item_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Baris pesanan untuk barang marketplace yang diretur (varian $variantId sebanyak $qty).
     * Bila varian itu diganti saat QC (Ganti SKU), baris penggantinya ikut dicari, karena
     * barang yang benar-benar dikirim ke pembeli adalah barang pengganti. Barang biasa
     * didahulukan, baru isi paket. Pesanan perlu relasi items dan qcSubstitutions.
     *
     * @return list<array{sales_order_item_id: int, product_variant_id: int, qty_good: int, reason: string}>
     */
    public static function linesForVariant(SalesOrder $order, int $variantId, int $qty, string $reason): array
    {
        $replacedBy = $order->qcSubstitutions->where('from_variant_id', $variantId)->pluck('to_variant_id')->unique()->all();
        $candidates = $order->items
            ->filter(fn ($item) => $item->product_variant_id === $variantId || in_array($item->product_variant_id, $replacedBy, true))
            ->sortBy(fn ($item) => [$item->sales_order_bundle_id === null ? 0 : 1, $item->product_variant_id === $variantId ? 0 : 1, $item->id])
            ->values();

        $rows = [];
        foreach ($candidates as $item) {
            if ($qty <= 0) {
                break;
            }
            $take = min($qty, (int) $item->qty);
            $rows[] = ['sales_order_item_id' => $item->id, 'product_variant_id' => $item->product_variant_id, 'qty_received' => $take, 'reason' => $reason];
            $qty -= $take;
        }

        return $rows;
    }

    /**
     * Baris retur untuk $qty paket dari satu baris paket pesanan, dipecah ke barang isinya.
     * Jatah barang = isi per paket x jumlah paket; bila isi paket sudah diganti sebagian saat
     * QC (Ganti SKU, bundle_component_qty kosong), sisa jatah dibagi ke baris-baris itu tanpa
     * melebihi total isi $qty paket, supaya retur tidak menambah stok lebih dari yang dikirim.
     *
     * @return list<array{sales_order_item_id: int, product_variant_id: int, qty_good: int, reason: string}>
     */
    public static function linesForBundle(SalesOrder $order, SalesOrderBundle $line, int $qty, string $reason): array
    {
        $components = $order->items->where('sales_order_bundle_id', $line->id)->sortBy('id')->values();
        if ($qty < 1 || $line->qty < 1 || $components->isEmpty()) {
            return [];
        }

        // Total barang untuk $qty paket, dari isi pesanan (bukan master paket yang bisa berubah).
        $budget = (int) floor((int) $components->sum('qty') * min($qty, (int) $line->qty) / (int) $line->qty);
        $rows = [];
        $take = function (SalesOrderItem $item, int $units) use (&$rows, &$budget, $reason) {
            $units = min($units, (int) $item->qty, $budget);
            if ($units > 0) {
                $rows[] = ['sales_order_item_id' => $item->id, 'product_variant_id' => $item->product_variant_id, 'qty_received' => $units, 'reason' => $reason];
                $budget -= $units;
            }
        };

        // Baris yang isi per paketnya jelas dulu, lalu baris hasil Ganti SKU sebagian.
        foreach ($components->whereNotNull('bundle_component_qty') as $item) {
            $take($item, $qty * (int) $item->bundle_component_qty);
        }
        foreach ($components->whereNull('bundle_component_qty') as $item) {
            $take($item, (int) $item->qty);
        }

        return $rows;
    }

    /**
     * Batasi baris retur otomatis (Shopee/TikTok) ke sisa yang belum diretur, supaya
     * barang yang sudah pernah diretur tidak menambah stok lagi. Baris yang sisanya 0 dibuang.
     *
     * @param  list<array<string, mixed>>  $rows  berisi sales_order_item_id, qty_good
     * @param  array<int, int>  $orderedQty  sales_order_item_id => qty dikirim
     * @return list<array<string, mixed>>
     */
    public static function capToRemaining(array $rows, array $orderedQty): array
    {
        $returned = self::returnedQty(array_keys($orderedQty));
        $result = [];

        foreach ($rows as $row) {
            $id = $row['sales_order_item_id'];
            $left = ($orderedQty[$id] ?? 0) - ($returned[$id] ?? 0);
            // Draft otomatis marketplace: jumlah yang diharapkan datang (tahap Barang Datang); kondisi diisi saat inspeksi.
            $qty = min((int) ($row['qty_received'] ?? $row['qty_good'] ?? 0), max($left, 0));

            if ($qty > 0) {
                $returned[$id] = ($returned[$id] ?? 0) + $qty;
                $result[] = [...$row, 'qty_received' => $qty, 'qty_good' => 0];
            }
        }

        return $result;
    }

    public function activityModule(): string
    {
        return 'returns';
    }

    public function activityName(): string
    {
        return 'Retur Penjualan';
    }

    /**
     * @return array<string, mixed>
     */
    public function activityRelations(): array
    {
        return [
            'Item' => $this->items()->with(['variant', 'location'])->get()->map(fn ($item) => trim(
                $item->variant?->sku
                .($item->qty_good ? ' · layak jual '.$item->qty_good.' ('.($item->location?->code ?? 'tanpa bin').')' : '')
                .($item->qty_damaged ? ' · rusak '.$item->qty_damaged : '')
                .($item->qty_missing ? ' · hilang '.$item->qty_missing : '')
                .' · '.(self::REASONS[$item->reason] ?? $item->reason)
                .($item->notes ? ' · '.$item->notes : '')
            ))->all(),
        ];
    }
}
