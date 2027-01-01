<?php

namespace App\Support\Inventory;

use App\Models\DamagedDocument;
use App\Models\DamagedStock;
use App\Models\DamagedStockLedger;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\SalesReturn;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Support\Barcodes;
use App\Support\Frontend;
use App\Support\SearchTerms;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Logika Stok Rusak (saldo, kartu, dokumen) yang dipakai bersama halaman Blade dan API Next.js. */
class DamagedStocks
{
    public const PER_PAGE = 30;

    public const DOCS_PER_PAGE = 20;

    /** Dampak tiap jenis dokumen saat disetujui, untuk konfirmasi dan catatan kaki. */
    public const EFFECTS = [
        'intake' => 'Stok baik berkurang dari lokasi asal, stok rusak gudang bertambah.',
        'supplier_return' => 'Stok rusak gudang berkurang. Barang dikirim ke penerima.',
        'disposal' => 'Stok rusak gudang berkurang. Barang dimusnahkan.',
        'repair' => 'Stok rusak gudang berkurang, stok baik bertambah di lokasi tujuan.',
        'assembly' => 'Bahan dari stok rusak / stok baik berkurang, barang hasil masuk stok baik; sisa yang disimpan kembali ke stok rusak.',
    ];

    // ---- Saldo ----

    public static function balanceQuery(Request $request): Builder
    {
        return DamagedStock::query()
            ->with(['variant.product.unit', 'warehouse'])
            ->join('product_variants', 'product_variants.id', '=', 'damaged_stocks.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->select('damaged_stocks.*')
            ->when(! $request->boolean('zero'), fn ($query) => $query->where('damaged_stocks.qty', '>', 0))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('damaged_stocks.warehouse_id', $request->integer('warehouse')))
            // Banyak SKU ditempel sekaligus: cocok persis SKU / barcode / nama produk.
            ->tap(fn ($query) => SearchTerms::apply($query, SearchTerms::fromRequest($request),
                fn ($q, string $search, string $like) => $q->where('product_variants.sku', 'like', $like)
                    ->orWhere('product_variants.barcode', 'like', $like)
                    ->orWhere('products.name', 'like', $like),
                fn ($q, array $terms) => $q->whereIn('product_variants.sku', $terms)
                    ->orWhereIn('product_variants.barcode', $terms)
                    ->orWhereIn('products.name', $terms)))
            ->orderBy('product_variants.sku')
            ->orderBy('damaged_stocks.warehouse_id');
    }

    public static function balanceFiltered(Request $request): bool
    {
        return $request->hasAny(['search', 'warehouse', 'zero']);
    }

    public static function exportBalances(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('stok-rusak-'.now()->format('Ymd-His').'.xlsx',
            ['SKU', 'Produk', 'Varian', 'Gudang', 'Qty Rusak', 'Satuan'],
            $query->lazy(500)->map(fn ($row) => [
                $row->variant->sku, $row->variant->product->name, $row->variant->name ?? '', $row->warehouse->code, $row->qty, $row->variant->product->unit?->code,
            ]));
    }

    /** @return array{qty: int, skus: int, in: int, out: int} */
    public static function summary(Request $request): array
    {
        $warehouseFilter = fn ($query) => $query->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse')));
        $month = DamagedStockLedger::query()->tap($warehouseFilter)->where('movement_date', '>=', now()->startOfMonth()->toDateString());

        return [
            'qty' => (int) DamagedStock::query()->tap($warehouseFilter)->sum('qty'),
            'skus' => DamagedStock::query()->tap($warehouseFilter)->where('qty', '>', 0)->distinct()->count('product_variant_id'),
            'in' => (int) (clone $month)->sum('qty_in'),
            'out' => (int) (clone $month)->sum('qty_out'),
        ];
    }

    public static function draftCount(Request $request): int
    {
        return DamagedDocument::query()
            ->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse')))
            ->where('status', 'draft')
            ->count();
    }

    /**
     * Jenis dokumen yang boleh dibuat user ini.
     *
     * @return array<string, array<string, string>>
     */
    public static function allowedTypes(User $user): array
    {
        return collect(DamagedDocument::TYPES)->filter(fn ($meta) => $user->can($meta['permission']))->all();
    }

    // ---- Kartu stok rusak ----

    public static function ledgerQuery(Request $request): Builder
    {
        return DamagedStockLedger::query()
            ->with(['variant.product', 'warehouse', 'creator'])
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('variant'), fn ($query) => $query->where('product_variant_id', $request->integer('variant')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('movement_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('movement_date', '<=', $request->date('to')))
            ->tap(fn ($query) => SearchTerms::apply($query, SearchTerms::fromRequest($request),
                fn ($q, string $search, string $like) => $q->where('reference', 'like', $like)
                    ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', $like)->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like))),
                fn ($q, array $terms) => $q->whereIn('reference', $terms)
                    ->orWhereHas('variant', fn ($v) => $v->whereIn('sku', $terms)->orWhereIn('barcode', $terms)
                        ->orWhereHas('product', fn ($p) => $p->whereIn('name', $terms)))))
            ->latest('movement_date')
            ->latest('id');
    }

    public static function ledgerFiltered(Request $request): bool
    {
        return $request->hasAny(['search', 'type', 'warehouse', 'from', 'to', 'variant']);
    }

    public static function exportLedger(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('kartu-stok-rusak-'.now()->format('Ymd-His').'.xlsx',
            ['Tanggal', 'Jenis', 'Referensi', 'SKU', 'Produk', 'Gudang', 'Masuk', 'Keluar', 'Keterangan', 'Oleh'],
            $query->lazy(500)->map(fn ($row) => [
                $row->movement_date->format('d/m/Y'), $row->typeLabel(), $row->reference, $row->variant->sku, $row->variant->product->name,
                $row->warehouse->code, $row->qty_in, $row->qty_out, $row->notes, $row->creator?->name,
            ]));
    }

    /** Tautan dokumen sumber baris kartu, mengikuti halaman Next.js bila sudah dipindah. */
    public static function ledgerSourceUrl(DamagedStockLedger $ledger, User $user): ?string
    {
        return match ($ledger->source_type) {
            GoodsReceipt::class => $user->can('receipts.view') ? Frontend::url('inventory.receipts.show', $ledger->source_id) : null,
            SalesReturn::class => $user->can('returns.view') ? Frontend::url('sales.returns.show', $ledger->source_id) : null,
            DamagedDocument::class => $user->can('damaged.view') ? Frontend::url('inventory.damaged.documents.show', $ledger->source_id) : null,
            default => null,
        };
    }

    // ---- Dokumen ----

    public static function documentQuery(Request $request): Builder
    {
        return DamagedDocument::query()
            ->with(['warehouse', 'creator', 'supplier'])
            ->withCount('items')
            ->withSum('items', 'qty')
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('document_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('document_date', '<=', $request->date('to')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('number', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('recipient', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%")));
            })
            ->latest('document_date')
            ->latest('id');
    }

    public static function documentFiltered(Request $request): bool
    {
        return $request->hasAny(['search', 'type', 'status', 'warehouse', 'from', 'to']);
    }

    public static function exportDocuments(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('dokumen-barang-rusak-'.now()->format('Ymd-His').'.xlsx',
            ['No. Dokumen', 'Tanggal', 'Jenis', 'Status', 'Gudang', 'Penerima', 'Referensi', 'Jumlah Baris', 'Total Qty', 'Dibuat Oleh', 'Catatan'],
            $query->lazy(500)->map(fn ($d) => [
                $d->number, $d->document_date->format('d/m/Y'), $d->typeLabel(), DamagedDocument::STATUSES[$d->status]['label'] ?? $d->status, $d->warehouse?->code, $d->recipientName(), $d->reference,
                $d->items_count, (int) $d->items_sum_qty, $d->creator?->name, $d->notes,
            ]));
    }

    /**
     * Pilihan untuk form: gudang aktif (plus yang dipakai dokumen), supplier (retur), lokasi bin,
     * varian aktif, dan saldo rusak per gudang per varian.
     *
     * @return array<string, mixed>
     */
    public static function formData(string $type, ?DamagedDocument $document = null): array
    {
        $warehouses = Warehouse::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($document, fn ($q) => $q->orWhere('id', $document->warehouse_id)))
            ->orderBy('code')
            ->get();

        return [
            'type' => $type,
            'meta' => DamagedDocument::TYPES[$type],
            'warehouses' => $warehouses,
            'suppliers' => $type === 'supplier_return' ? Supplier::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'locations' => WarehouseLocation::query()
                ->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->orderBy('code')
                ->get(['id', 'warehouse_id', 'code', 'is_active'])
                ->map(fn ($location) => ['id' => $location->id, 'warehouse_id' => $location->warehouse_id, 'code' => $location->code, 'active' => $location->is_active])
                ->values(),
            'variants' => ProductVariant::query()
                ->with('product:id,name')
                ->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->orderBy('sku')
                ->get()
                ->map(fn ($variant) => ['id' => $variant->id, 'sku' => $variant->sku, 'barcode' => $variant->barcode, 'aliases' => Barcodes::aliasesOf($variant->id), 'label' => $variant->displayName()])
                ->values(),
            'damaged' => DamagedStock::query()
                ->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->where('qty', '>', 0)
                ->get(['warehouse_id', 'product_variant_id', 'qty'])
                ->groupBy('warehouse_id')
                ->map(fn ($rows) => $rows->pluck('qty', 'product_variant_id')),
        ];
    }

    /** Baris dokumen dalam bentuk string untuk form edit. */
    public static function lines(DamagedDocument $document): Collection
    {
        return $document->items->map(fn ($item) => [
            'role' => $item->role,
            'source' => $item->source,
            'product_variant_id' => (string) $item->product_variant_id,
            'from_location_id' => (string) ($item->from_location_id ?? ''),
            'to_location_id' => (string) ($item->to_location_id ?? ''),
            'qty' => (string) $item->qty,
            'notes' => $item->notes ?? '',
        ])->values();
    }

    /**
     * Neraca dokumen rework: bahan yang dibongkar vs hasil, sisa yang disimpan, dan yang dibuang.
     *
     * @return array{damaged_in: int, good_in: int, output: int, kept: int, scrap: int, unaccounted: int}
     */
    public static function reworkSummary(DamagedDocument $document): array
    {
        $sum = fn (callable $filter) => (int) $document->items->filter($filter)->sum('qty');
        $damagedIn = $sum(fn ($i) => $i->role === 'input' && $i->source === 'damaged');
        $kept = $sum(fn ($i) => $i->leftoverToDamaged());
        $scrap = $sum(fn ($i) => $i->isScrap());

        return [
            'damaged_in' => $damagedIn,
            'good_in' => $sum(fn ($i) => $i->fromGoodStock()),
            'output' => $sum(fn ($i) => $i->isOutput()),
            'kept' => $kept,
            'scrap' => $scrap,
            // Bahan rusak yang tidak tercatat sebagai sisa: dianggap habis terpakai dalam hasil.
            'unaccounted' => max($damagedIn - $kept - $scrap, 0),
        ];
    }

    public static function approvedMessage(DamagedDocument $document): string
    {
        return "{$document->typeLabel()} {$document->number} disetujui. Stok sudah diperbarui"
            .($document->movement ? " (mutasi stok baik {$document->movement->number})." : '.');
    }
}
