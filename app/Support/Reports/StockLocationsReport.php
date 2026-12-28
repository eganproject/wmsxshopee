<?php

namespace App\Support\Reports;

use App\Models\Stock;
use App\Models\WarehouseZone;
use App\Support\Frontend;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Stok per lokasi, termasuk stok "Tanpa bin" di level gudang. */
class StockLocationsReport extends Report
{
    public static function key(): string
    {
        return 'stock-locations';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'zone', 'zero'];
    }

    public function query(): Builder
    {
        $zone = $this->request->input('zone');

        return Stock::query()
            ->join('warehouses', 'warehouses.id', '=', 'stocks.warehouse_id')
            ->join('product_variants', 'product_variants.id', '=', 'stocks.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->leftJoin('warehouse_locations', 'warehouse_locations.id', '=', 'stocks.warehouse_location_id')
            ->leftJoin('warehouse_racks', 'warehouse_racks.id', '=', 'warehouse_locations.warehouse_rack_id')
            ->leftJoin('warehouse_zones', 'warehouse_zones.id', '=', 'warehouse_racks.warehouse_zone_id')
            ->when(! $this->request->boolean('zero'), fn ($q) => $q->where('stocks.qty', '!=', 0))
            ->when($this->warehouseId(), fn ($q, $id) => $q->where('stocks.warehouse_id', $id))
            ->when($zone === 'none', fn ($q) => $q->whereNull('stocks.warehouse_location_id'))
            ->when(filled($zone) && $zone !== 'none', fn ($q) => $q->where('warehouse_zones.id', (int) $zone))
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('product_variants.sku', 'like', $like)
                    ->orWhere('product_variants.barcode', 'like', $like)
                    ->orWhere('products.name', 'like', $like)
                    ->orWhere('warehouse_locations.code', 'like', $like),
                fn ($q, array $terms) => $q->whereIn('product_variants.sku', $terms)
                    ->orWhereIn('product_variants.barcode', $terms)
                    ->orWhereIn('products.name', $terms)
                    ->orWhereIn('warehouse_locations.code', $terms)))
            ->orderBy('warehouses.code')
            ->orderByRaw('stocks.warehouse_location_id IS NULL')
            ->orderBy('warehouse_zones.code')
            ->orderBy('warehouse_locations.code')
            ->orderBy('product_variants.sku')
            ->select([
                'stocks.product_variant_id', 'stocks.warehouse_id', 'stocks.warehouse_location_id', 'stocks.qty',
                'warehouses.code as warehouse_code', 'warehouse_zones.code as zone_code', 'warehouse_racks.code as rack_code',
                'warehouse_locations.code as location_code', 'product_variants.sku', 'product_variants.name as variant_name',
                'products.name as product_name', 'units.code as unit_code',
            ]);
    }

    public function summary(): object
    {
        return (clone $this->query())->reorder()->toBase()->select(DB::raw(
            'COALESCE(SUM(stocks.qty), 0) as qty, COUNT(DISTINCT stocks.product_variant_id) as skus, '.
            'COUNT(DISTINCT stocks.warehouse_location_id) as bins, '.
            'COALESCE(SUM(CASE WHEN stocks.warehouse_location_id IS NULL THEN stocks.qty ELSE 0 END), 0) as unbinned'
        ))->first();
    }

    private function zones()
    {
        return WarehouseZone::with('warehouse:id,code')
            ->when($this->warehouseId(), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->orderBy('warehouse_id')->orderBy('code')->get();
    }

    public function export(): BinaryFileResponse
    {
        return XlsxExport::download('stok-per-lokasi-'.now()->format('Ymd-His').'.xlsx',
            ['Gudang', 'Zona', 'Rak', 'Lokasi', 'SKU', 'Produk', 'Varian', 'Satuan', 'Stok'],
            $this->query()->cursor()->map(fn ($row) => [
                $row->warehouse_code, $row->zone_code ?? '', $row->rack_code ?? '', $row->location_code ?? 'Tanpa bin',
                $row->sku, $row->product_name, $row->variant_name ?? '', $row->unit_code ?? '', (int) $row->qty,
            ]));
    }

    public function viewData(): array
    {
        return [
            'rows' => $this->query()->paginate(self::PER_PAGE)->withQueryString(),
            'summary' => $this->summary(),
            'warehouses' => $this->warehouses(),
            'zones' => $this->zones(),
        ];
    }

    public function api(): array
    {
        $summary = $this->summary();
        $canCard = $this->can('inventory.view');
        $rows = $this->query()->paginate(self::PER_PAGE)->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($row) => [
            'warehouse' => self::cell($row->warehouse_code),
            'zone' => self::cell($row->zone_code),
            'rack' => self::cell($row->rack_code),
            'location' => $row->location_code ? self::cell($row->location_code, ['mono' => true]) : self::cell('Tanpa bin', ['tone' => 'amber']),
            'sku' => self::cell($row->sku, ['mono' => true, 'bold' => true, 'href' => $canCard ? self::stockCardUrl(['variant' => $row->product_variant_id, 'warehouse' => $row->warehouse_id, 'location' => $row->warehouse_location_id ?? 'none']) : null, 'title' => 'Kartu stok']),
            'product' => self::product($row),
            'qty' => self::cell(self::fmt($row->qty), ['bold' => true, 'unit' => $row->unit_code, 'tone' => $row->qty < 0 ? 'rose' : ($row->qty == 0 ? 'muted' : null)]),
        ]));

        return [
            'description' => 'Saldo stok per gudang, zona, rak dan bin, termasuk stok yang belum punya bin.',
            'filters' => [
                $this->searchFilter('Cari SKU, barcode, nama produk atau kode lokasi...'),
                $this->warehouseFilter(clears: ['zone']),
                $this->selectFilter('zone', [
                    ['value' => '', 'text' => 'Semua zona'], ['value' => 'none', 'text' => 'Tanpa bin'],
                    ...$this->zones()->map(fn ($z) => ['value' => (string) $z->id, 'text' => trim("{$z->warehouse->code} · {$z->code} {$z->name}")])->all(),
                ], 'Zona'),
                $this->checkFilter('zero', 'Tampilkan stok 0'),
            ],
            'cards' => [
                self::card('Total Stok', self::fmt($summary->qty)),
                self::card('Jumlah SKU', self::fmt($summary->skus)),
                self::card('Bin Terisi', self::fmt($summary->bins), ['hint' => 'Jumlah lokasi bin yang saat ini berisi barang.']),
                self::card('Stok Tanpa Bin', self::fmt($summary->unbinned), [
                    'hint' => 'Stok yang sudah tercatat di gudang tapi belum ditaruh di rak. Pindahkan ke bin lewat Transfer Lokasi supaya mudah diambil.',
                    'tone' => $summary->unbinned > 0 ? 'amber' : null,
                    'link' => $summary->unbinned > 0 && $this->can('opname.create') ? ['label' => 'Taruh ke bin lewat opname', 'href' => Frontend::url('inventory.counts.create')] : null,
                ]),
            ],
            'columns' => [
                self::column('warehouse', 'Gudang'), self::column('zone', 'Zona'), self::column('rack', 'Rak'), self::column('location', 'Lokasi'),
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'),
                self::column('qty', 'Stok', ['align' => 'right', 'hint' => 'Jumlah barang di lokasi ini, termasuk yang sudah diambil untuk pesanan tapi belum dikirim.']),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Tidak ada stok', 'description' => 'Ubah filter, atau terima barang lewat Penerimaan Barang dulu.'],
        ];
    }
}
