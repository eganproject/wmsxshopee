<?php

namespace App\Support\Reports;

use App\Support\Frontend;
use App\Support\StockLevels;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Varian yang stok tersedianya (fisik dikurangi cadangan pesanan) sudah mencapai atau di bawah stok minimum. */
class MinStockReport extends Report
{
    public static function key(): string
    {
        return 'min-stock';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'show'];
    }

    public function query(): Builder
    {
        return StockLevels::minStockQuery($this->warehouseId())
            ->when($this->request->input('show') !== 'all', fn ($q) => StockLevels::belowMinimum($q))
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('product_variants.sku', 'like', $like)->orWhere('products.name', 'like', $like),
                fn ($q, array $terms) => $q->whereIn('product_variants.sku', $terms)->orWhereIn('product_variants.barcode', $terms)->orWhereIn('products.name', $terms)));
    }

    private function belowCount(): int
    {
        return StockLevels::belowMinimum((clone $this->query())->reorder())->count();
    }

    private function withMinCount(): int
    {
        return StockLevels::minStockQuery($this->warehouseId())->reorder()->count();
    }

    public function export(): BinaryFileResponse
    {
        return XlsxExport::download('stok-minimum-'.now()->format('Ymd-His').'.xlsx',
            ['SKU', 'Produk', 'Varian', 'Gudang', 'Satuan', 'Stok Minimum', 'Sumber Minimum', 'Stok Fisik', 'Dicadangkan', 'Tersedia', 'Kekurangan'],
            $this->query()->toBase()->cursor()->map(fn ($row) => [
                $row->sku, $row->product_name, $row->variant_name ?? '', $row->warehouse_code, $row->unit_code ?? '',
                (int) $row->min_stock, $row->min_from_master ? 'Master Produk' : 'SKU per Gudang', (int) $row->on_hand, (int) $row->reserved, (int) $row->available,
                max((int) $row->min_stock - (int) $row->available, 0),
            ]));
    }

    public function viewData(): array
    {
        return [
            'rows' => $this->query()->toBase()->paginate(self::PER_PAGE)->withQueryString(),
            'belowCount' => $this->belowCount(),
            'withMinCount' => $this->withMinCount(),
            'warehouses' => $this->warehouses(),
        ];
    }

    public function api(): array
    {
        $below = $this->belowCount();
        $withMin = $this->withMinCount();
        $canStock = $this->can('inventory.view');
        $rows = $this->query()->toBase()->paginate(self::PER_PAGE)->withQueryString();
        $rows->setCollection($rows->getCollection()->map(function ($row) use ($canStock) {
            $isBelow = $row->available <= $row->min_stock;

            return [
                'sku' => self::cell($row->sku, ['mono' => true, 'bold' => true, 'title' => 'Lihat stok per lokasi', 'href' => $canStock ? Frontend::url('inventory.stocks.index', ['view' => 'location', 'search' => $row->sku, 'warehouse' => $row->warehouse_id]) : null]),
                'product' => self::product($row),
                'warehouse' => self::cell($row->warehouse_code, ['title' => $row->warehouse_name]),
                'min' => self::cell(self::fmt($row->min_stock).($row->min_from_master ? '*' : ''), ['title' => $row->min_from_master ? 'Belum diatur per gudang, memakai stok minimum Master Produk' : null]),
                'on_hand' => self::cell(self::fmt($row->on_hand)),
                'reserved' => self::cell(self::fmt($row->reserved)),
                'available' => self::cell(self::fmt($row->available), ['bold' => true, 'unit' => $row->unit_code, 'tone' => $isBelow ? 'rose' : null]),
                'shortage' => self::cell($isBelow ? self::fmt($row->min_stock - $row->available) : null),
                'status' => $row->available <= 0 ? self::cell('Habis', self::badge('Habis', 'rose')) : ($isBelow ? self::cell('Menipis', self::badge('Menipis', 'amber')) : self::cell('Aman', self::badge('Aman', 'emerald'))),
            ];
        }));

        return [
            'description' => 'Barang yang stok tersedianya (fisik dikurangi cadangan pesanan) di suatu gudang sudah di bawah atau sama dengan stok minimum gudang itu.',
            'actions' => $canStock ? [['label' => 'Atur stok minimum', 'icon' => 'adjustments-horizontal', 'href' => Frontend::url('inventory.sku-settings.index', ['warehouse' => $this->request->input('warehouse')])]] : [],
            'filters' => [
                $this->searchFilter(),
                $this->warehouseFilter(),
                $this->selectFilter('show', [['value' => '', 'text' => 'Hanya di bawah minimum'], ['value' => 'all', 'text' => 'Semua yang punya stok minimum']], 'Tampilkan', 'lg:w-56'),
            ],
            'cards' => [
                self::card('Perlu Diisi Ulang', self::fmt($below).' SKU', ['hint' => 'Baris SKU per gudang yang stok tersedianya sudah sama atau di bawah stok minimum gudang itu.', 'tone' => $below > 0 ? 'rose' : null]),
                self::card('SKU dengan Stok Minimum', self::fmt($withMin), ['hint' => 'Jumlah baris SKU per gudang yang punya batas stok minimum (dari SKU per Gudang atau Master Produk).']),
                self::card('', 'Stok minimum dihitung per gudang dan diatur di Inventori › SKU per Gudang. Kalau kosong, dipakai stok minimum Master Produk untuk gudang yang menyimpan SKU itu.', ['info' => true]),
            ],
            'columns' => [
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'), self::column('warehouse', 'Gudang'),
                self::column('min', 'Stok Min.', ['align' => 'right', 'hint' => 'Batas peringatan gudang ini dari SKU per Gudang. Tanda * = belum diatur per gudang, memakai angka Master Produk.']),
                self::column('on_hand', 'Fisik', ['align' => 'right', 'hint' => 'Barang yang secara fisik ada di gudang.']),
                self::column('reserved', 'Dicadangkan', ['align' => 'right', 'hint' => 'Stok yang sudah dicadangkan untuk pesanan yang belum dikirim.']),
                self::column('available', 'Tersedia', ['align' => 'right', 'hint' => 'Fisik dikurangi Dicadangkan.']),
                self::column('shortage', 'Kekurangan', ['align' => 'right', 'hint' => 'Stok Min. dikurangi Tersedia. Minimal sebanyak ini yang perlu diisi agar kembali di atas batas.']),
                self::column('status', 'Status'),
            ],
            'rows' => $rows,
            'empty' => $withMin
                ? ['title' => 'Semua stok aman', 'description' => 'Tidak ada barang di bawah stok minimum.']
                : ['title' => 'Belum ada stok minimum', 'description' => 'Isi kolom Min di Inventori › SKU per Gudang, atau Stok Minimum di Master Produk.'],
        ];
    }
}
