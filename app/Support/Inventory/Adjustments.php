<?php

namespace App\Support\Inventory;

use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\StockAdjustmentService;
use App\Support\Barcodes;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Logika Penyesuaian Stok yang dipakai bersama halaman Blade dan API Next.js. */
class Adjustments
{
    public const PER_PAGE = 20;

    public static function query(Request $request): Builder
    {
        return StockAdjustment::query()
            ->with(['warehouse', 'creator', 'approver', 'rejecter'])
            ->withCount('items')
            ->withSum(['items as qty_plus' => fn ($q) => $q->where('qty', '>', 0)], 'qty')
            ->withSum(['items as qty_minus' => fn ($q) => $q->where('qty', '<', 0)], 'qty')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('reason'), fn ($query) => $query->where('reason', $request->input('reason')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('adjustment_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('adjustment_date', '<=', $request->date('to')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('number', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', "%{$search}%")));
            })
            ->latest('adjustment_date')
            ->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'reason', 'warehouse', 'from', 'to']);
    }

    /** Jumlah dokumen per status (tanpa filter), untuk pil ringkasan di atas daftar. */
    public static function counts(): Collection
    {
        return StockAdjustment::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('penyesuaian-stok-'.now()->format('Ymd-His').'.xlsx',
            ['No. Dokumen', 'Tanggal', 'Status', 'Gudang', 'Alasan', 'Referensi', 'Jumlah Baris', 'Qty Tambah', 'Qty Kurang', 'Dibuat Oleh', 'Diputuskan Oleh', 'Catatan', 'Alasan Ditolak'],
            $query->lazy(500)->map(fn ($a) => [
                $a->number, $a->adjustment_date->format('d/m/Y'), $a->statusLabel(), $a->warehouse?->code, $a->reasonLabel(), $a->reference,
                $a->items_count, (int) $a->qty_plus, (int) $a->qty_minus, $a->creator?->name, ($a->approver ?? $a->rejecter)?->name, $a->notes, $a->rejection_reason,
            ]));
    }

    /**
     * Pilihan untuk form: gudang aktif (plus yang dipakai dokumen), alasan, lokasi bin, varian aktif,
     * dan saldo per gudang|varian|lokasi untuk info "stok sistem".
     *
     * @return array<string, mixed>
     */
    public static function formData(?StockAdjustment $adjustment = null): array
    {
        $warehouses = Warehouse::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($adjustment, fn ($q) => $q->orWhere('id', $adjustment->warehouse_id)))
            ->orderBy('code')
            ->get();

        return [
            'warehouses' => $warehouses,
            'reasons' => StockAdjustment::REASONS,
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
            'balances' => Stock::query()
                ->whereIn('warehouse_id', $warehouses->pluck('id'))
                ->where('qty', '!=', 0)
                ->get(['warehouse_id', 'product_variant_id', 'warehouse_location_id', 'qty'])
                ->mapWithKeys(fn ($s) => ["{$s->warehouse_id}|{$s->product_variant_id}|".($s->warehouse_location_id ?? '') => (int) $s->qty]),
        ];
    }

    /** Baris dokumen dalam bentuk string untuk form edit. */
    public static function lines(StockAdjustment $adjustment): array
    {
        return $adjustment->items->map(fn ($item) => [
            'product_variant_id' => (string) $item->product_variant_id,
            'warehouse_location_id' => (string) ($item->warehouse_location_id ?? ''),
            'qty' => (string) $item->qty,
            'notes' => $item->notes ?? '',
        ])->all();
    }

    /** Saldo saat ini per baris untuk dokumen yang belum diputuskan, supaya penyetuju melihat hasilnya. */
    public static function currentBalances(StockAdjustment $adjustment, StockAdjustmentService $service): Collection
    {
        return in_array($adjustment->status, ['draft', 'pending'], true)
            ? $adjustment->items->mapWithKeys(fn ($item) => [$item->id => $service->currentQty($adjustment->warehouse_id, $item->product_variant_id, $item->warehouse_location_id)])
            : collect();
    }
}
