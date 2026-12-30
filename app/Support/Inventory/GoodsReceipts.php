<?php

namespace App\Support\Inventory;

use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\DamagedStockService;
use App\Services\FixedBins;
use App\Services\StockService;
use App\Support\Barcodes;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Logika Penerimaan Barang yang dipakai bersama halaman Blade dan API Next.js. */
class GoodsReceipts
{
    public const PER_PAGE = 20;

    public static function query(Request $request): Builder
    {
        return GoodsReceipt::query()
            ->with(['supplier', 'warehouse'])
            ->withCount('items')
            ->withSum('items', 'qty_received')
            ->withSum('items', 'qty_damaged')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('supplier'), fn ($query) => $query->where('supplier_id', $request->integer('supplier')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('receipt_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('receipt_date', '<=', $request->date('to')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('number', 'like', "%{$search}%")->orWhere('supplier_reference', 'like', "%{$search}%"));
            })
            ->latest('receipt_date')
            ->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'supplier', 'warehouse', 'from', 'to']);
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('penerimaan-'.now()->format('Ymd-His').'.xlsx',
            ['No. Dokumen', 'Tanggal', 'Status', 'Supplier', 'No. Ref Supplier', 'Gudang', 'Jumlah Item', 'Qty Diterima', 'Qty Rusak', 'Catatan'],
            $query->lazy(500)->map(fn ($r) => [
                $r->number, $r->receipt_date->format('d/m/Y'), $r->statusLabel(), $r->supplier?->name, $r->supplier_reference, $r->warehouse?->code,
                $r->items_count, (int) $r->items_sum_qty_received, (int) $r->items_sum_qty_damaged, $r->notes,
            ]));
    }

    /**
     * Pilihan untuk form: supplier & gudang aktif (plus yang sedang dipakai dokumen), lokasi bin,
     * varian aktif, dan lokasi tetap SKU per gudang.
     *
     * @return array<string, mixed>
     */
    public static function formData(?GoodsReceipt $receipt = null): array
    {
        $warehouses = Warehouse::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($receipt, fn ($q) => $q->orWhere('id', $receipt->warehouse_id)))
            ->orderBy('code')
            ->get();

        return [
            'suppliers' => Supplier::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($receipt, fn ($q) => $q->orWhere('id', $receipt->supplier_id)))
                ->orderBy('name')
                ->get(),
            'warehouses' => $warehouses,
            // Lokasi tetap SKU per gudang: [gudang, varian, [[lokasi, sisa ruang], ...]] urut prioritas;
            // bin utama diisi otomatis saat memilih barang, kelebihan dibagi ke bin cadangan.
            'defaults' => app(FixedBins::class)->forForm($warehouses->pluck('id')->all()),
            // Hanya bin simpan: Area Terima diisi sistem saat posting (gudang putaway terpisah), bukan dipilih petugas.
            'locations' => WarehouseLocation::query()
                ->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->storable()
                ->orderBy('code')
                ->get(['id', 'warehouse_id', 'code'])
                ->map(fn ($location) => ['id' => $location->id, 'warehouse_id' => $location->warehouse_id, 'code' => $location->code])
                ->values(),
            'variants' => self::variantOptions(withCarton: true),
        ];
    }

    /** Varian aktif untuk pilihan barang + pencocokan scan (SKU, barcode, alias). */
    public static function variantOptions(bool $withCarton = false)
    {
        return ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->orderBy('sku')
            ->get()
            ->map(fn ($variant) => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'aliases' => Barcodes::aliasesOf($variant->id),
                'label' => $variant->displayName(),
                ...($withCarton ? ['per' => $variant->pcs_per_carton] : []),
            ])
            ->values();
    }

    /**
     * @param  array{header: array<string, mixed>, items: list<array<string, mixed>>}  $data
     */
    public static function create(Request $request, array $data): GoodsReceipt
    {
        return DB::transaction(function () use ($request, $data) {
            $receipt = GoodsReceipt::create([
                ...$data['header'],
                'number' => GoodsReceipt::nextNumber(),
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            $receipt->items()->createMany($data['items']);
            self::storeAttachment($request, $receipt);

            return $receipt;
        });
    }

    /**
     * @param  array{header: array<string, mixed>, items: list<array<string, mixed>>}  $data
     *
     * @throws ValidationException
     */
    public static function update(Request $request, GoodsReceipt $receipt, array $data): void
    {
        DB::transaction(function () use ($request, $receipt, $data) {
            // Kunci & cek ulang: orang lain bisa memposting draft ini bersamaan.
            if (! GoodsReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail()->isDraft()) {
                throw ValidationException::withMessages(['receipt' => "{$receipt->number} baru saja diterima orang lain, jadi tidak bisa diubah lagi."]);
            }

            $receipt->update($data['header']);
            $receipt->items()->delete();
            $receipt->items()->createMany($data['items']);

            if ($request->boolean('remove_attachment') || $request->hasFile('attachment')) {
                $old = $receipt->attachment_path;
                $receipt->update(['attachment_path' => null]);
                DB::afterCommit(fn () => $old && Storage::disk('public')->delete($old));
            }

            self::storeAttachment($request, $receipt);
        });
    }

    /** Hapus draft beserta lampirannya. */
    public static function delete(GoodsReceipt $receipt): void
    {
        $receipt->delete();

        if ($receipt->attachment_path) {
            Storage::disk('public')->delete($receipt->attachment_path);
        }
    }

    /**
     * Tombol Terima: gudang yang memakai persetujuan hanya mengajukan (Menunggu
     * Persetujuan, stok belum masuk); gudang lain langsung memposting stok.
     * Mengembalikan true bila stok sudah masuk.
     *
     * @throws ValidationException
     */
    public static function submit(GoodsReceipt $receipt, int $userId, ?StockService $stock = null): bool
    {
        if (! $receipt->requiresApproval()) {
            self::post($receipt, $userId, $stock);

            return true;
        }

        DB::transaction(function () use ($receipt, $userId) {
            $locked = GoodsReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                throw ValidationException::withMessages(['receipt' => "{$receipt->number} sudah diajukan atau diterima sebelumnya."]);
            }
            self::assertPostable($locked);
            $locked->update(['status' => 'pending_approval', 'submitted_by' => $userId, 'submitted_at' => now(), 'approval_note' => null]);
        });
        $receipt->refresh();

        return false;
    }

    /** Kepala gudang menyetujui: stok masuk seperti Terima biasa. */
    public static function approve(GoodsReceipt $receipt, int $userId, ?string $note = null, ?StockService $stock = null): void
    {
        if (! $receipt->isPendingApproval()) {
            throw ValidationException::withMessages(['receipt' => "{$receipt->number} tidak sedang menunggu persetujuan."]);
        }
        $receipt->forceFill(['approved_by' => $userId, 'approved_at' => now(), 'approval_note' => $note])->save();
        self::post($receipt, $userId, $stock);
    }

    /** Ditolak: kembali jadi Draft supaya petugas memperbaiki, catatan penolakan tersimpan. */
    public static function reject(GoodsReceipt $receipt, int $userId, string $note): void
    {
        DB::transaction(function () use ($receipt, $userId, $note) {
            $locked = GoodsReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPendingApproval()) {
                throw ValidationException::withMessages(['receipt' => "{$receipt->number} tidak sedang menunggu persetujuan."]);
            }
            $locked->update(['status' => 'draft', 'approved_by' => $userId, 'approved_at' => now(), 'approval_note' => $note]);
        });
        $receipt->refresh();
    }

    /**
     * Syarat dokumen bisa diposting: ada barang, lokasi bin aktif dan di gudang ini.
     *
     * @throws ValidationException
     */
    protected static function assertPostable(GoodsReceipt $receipt): void
    {
        $receipt->load(['items.location']);
        $lines = $receipt->items->where('qty_received', '>', 0);
        $damaged = $receipt->items->where('qty_damaged', '>', 0);

        if ($lines->isEmpty() && $damaged->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Belum ada barang dengan jumlah diterima atau rusak lebih dari 0.']);
        }

        $inactive = $lines->first(fn ($item) => $item->location && (! $item->location->is_active || $item->location->warehouse_id !== $receipt->warehouse_id));
        if ($inactive) {
            throw ValidationException::withMessages(['items' => "Lokasi {$inactive->location->code} sudah nonaktif atau bukan di gudang ini. Ubah lokasinya dulu."]);
        }
    }

    /**
     * Catat Barang Masuk untuk qty kondisi baik (barang rusak masuk Stok Rusak gudang)
     * dan tandai dokumen Selesai. Gudang putaway terpisah: stok masuk Area Terima dan
     * status jadi Menunggu Putaway dulu; Selesai setelah semua naik rak.
     *
     * @throws ValidationException
     */
    public static function post(GoodsReceipt $receipt, int $userId, ?StockService $stock = null): void
    {
        $stock ??= app(StockService::class);

        DB::transaction(function () use ($receipt, $userId, $stock) {
            $receipt = GoodsReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($receipt->isPosted()) {
                throw ValidationException::withMessages(['receipt' => "{$receipt->number} sudah diterima sebelumnya."]);
            }
            if ($receipt->requiresApproval() && ! $receipt->isPendingApproval()) {
                throw ValidationException::withMessages(['receipt' => "{$receipt->number} harus diajukan dan disetujui dulu sebelum stok masuk."]);
            }

            self::assertPostable($receipt);
            $receipt->load(['supplier', 'warehouse']);
            $lines = $receipt->items->where('qty_received', '>', 0);
            $damaged = $receipt->items->where('qty_damaged', '>', 0);
            // Putaway terpisah: semua barang baik masuk Area Terima dulu; bin di baris jadi saran tujuan putaway.
            $area = $receipt->stagesPutaway() ? $receipt->warehouse->receivingArea() : null;

            $movement = null;

            if ($lines->isNotEmpty()) {
                $movement = $stock->record([
                    'type' => 'in',
                    'warehouse_id' => $receipt->warehouse_id,
                    'movement_date' => $receipt->receipt_date->toDateString(),
                    'reference' => $receipt->number,
                    'notes' => trim("Penerimaan dari {$receipt->supplier->name}".($receipt->supplier_reference ? " · {$receipt->supplier_reference}" : '')),
                    'created_by' => $userId,
                ], $lines->map(fn ($item) => [
                    'product_variant_id' => $item->product_variant_id,
                    'to_location_id' => $area?->id ?? $item->warehouse_location_id,
                    'qty' => $item->qty_received,
                    'notes' => $item->notes,
                ])->values()->all());
            }

            // Barang rusak masuk stok rusak gudang (terpisah dari stok jual), siap diretur ke supplier.
            app(DamagedStockService::class)->receive($receipt, 'receipt', $receipt->warehouse_id, $receipt->receipt_date->toDateString(), $receipt->number,
                $damaged->map(fn ($item) => [
                    'product_variant_id' => $item->product_variant_id,
                    'qty' => $item->qty_damaged,
                    'notes' => "Rusak saat diterima dari {$receipt->supplier->name}",
                ])->values()->all(), $userId);

            // Satu status akhir untuk semua gudang: Selesai. Gudang naik rak langsung selesai saat
            // diterima; gudang putaway terpisah lewat Menunggu Putaway dulu sampai semua naik rak.
            $staged = $area && $lines->isNotEmpty();
            $receipt->update([
                'status' => $staged ? 'putaway' : 'completed',
                'stock_movement_id' => $movement?->id,
                'received_by' => $userId,
                'received_at' => now(),
                'completed_at' => $staged ? null : now(),
            ]);

            // Gudang koli berlabel: satu baris koli per koli fisik (kode QR, isi, rak).
            Cartons::createForReceipt($receipt, $userId);
        });

        $receipt->refresh()->load('movement');
    }

    public static function submittedMessage(GoodsReceipt $receipt): string
    {
        return "Penerimaan {$receipt->number} diajukan, menunggu persetujuan kepala gudang. Stok belum bertambah.";
    }

    public static function receivedMessage(GoodsReceipt $receipt): string
    {
        $damaged = (int) $receipt->items()->sum('qty_damaged');

        $cartons = $receipt->labelsCartons() ? $receipt->cartons()->count() : 0;

        return "Penerimaan {$receipt->number} diterima."
            .($receipt->movement ? " Stok masuk lewat {$receipt->movement->number}".($receipt->awaitsPutaway() ? ' ke Area Terima, menunggu putaway.' : '.') : '')
            .($damaged ? " {$damaged} barang rusak masuk Stok Rusak." : '')
            .($cartons ? " {$cartons} koli tercatat".($receipt->carton_label === 'print' ? ', label siap dicetak.' : '.') : '');
    }

    protected static function storeAttachment(Request $request, GoodsReceipt $receipt): void
    {
        if ($request->hasFile('attachment')) {
            $receipt->update(['attachment_path' => $request->file('attachment')->store("receipts/{$receipt->id}", 'public')]);
        }
    }
}
