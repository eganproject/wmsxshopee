<?php

namespace App\Support\Reports;

use App\Support\Frontend;
use App\Support\ReorderSuggestions;
use App\Support\XlsxExport;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Saran jumlah pembelian ulang per varian dari stok minimum, rata-rata penjualan harian dan qty di draft penerimaan. */
class ReorderReport extends Report
{
    private ReorderSuggestions $suggestions;

    /** @var Collection<int, object> */
    private Collection $all;

    public static function key(): string
    {
        return 'reorder';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'show', 'lookback', 'cover'];
    }

    private function load(): void
    {
        if (isset($this->all)) {
            return;
        }
        $this->suggestions = ReorderSuggestions::fromConfig(
            $this->request->filled('lookback') ? $this->request->integer('lookback') : null,
            $this->request->filled('cover') ? $this->request->integer('cover') : null,
        );
        $this->all = $this->suggestions->rows($this->warehouseId(), $this->request->input('search'));
    }

    /** @return Collection<int, object> */
    private function rows(): Collection
    {
        $this->load();

        return $this->request->input('show') === 'all' ? $this->all : $this->all->where('suggested', '>', 0)->values();
    }

    private function summary(): array
    {
        $this->load();

        return [
            'skus' => $this->all->where('suggested', '>', 0)->count(),
            'qty' => $this->all->sum('suggested'),
            'below' => $this->all->where('below_min', true)->count(),
        ];
    }

    public function export(): BinaryFileResponse
    {
        $rows = $this->rows();
        $suppliers = ReorderSuggestions::lastSuppliers($rows->pluck('id')->all());
        $s = $this->suggestions;

        return XlsxExport::download('saran-pembelian-'.now()->format('Ymd-His').'.xlsx',
            ['SKU', 'Produk', 'Varian', 'Gudang', 'Satuan', 'Stok Minimum', 'Tersedia', 'Dalam Draft Penerimaan',
                "Terjual {$s->lookbackDays} Hari", 'Rata-rata/Hari', 'Perkiraan Habis (hari)', 'Stok Target', 'Saran Beli', 'Supplier Terakhir'],
            $rows->map(fn ($row) => [
                $row->sku, $row->product_name, $row->variant_name ?? '', $row->warehouse_code, $row->unit_code ?? '',
                $row->min_stock ?? '', $row->available, $row->incoming, $row->sold, round($row->daily, 2),
                $row->days_left ?? '', $row->target, $row->suggested, $suppliers[$row->id] ?? '',
            ]));
    }

    public function viewData(): array
    {
        $page = $this->paginate($this->rows());

        return [
            'rows' => $page,
            'suppliers' => ReorderSuggestions::lastSuppliers($page->getCollection()->pluck('id')->all()),
            'suggestions' => $this->suggestions,
            'summary' => $this->summary(),
            'warehouses' => $this->warehouses(),
        ];
    }

    public function api(): array
    {
        $page = $this->paginate($this->rows());
        $suppliers = ReorderSuggestions::lastSuppliers($page->getCollection()->pluck('id')->all());
        $summary = $this->summary();
        $s = $this->suggestions;
        $canStock = $this->can('inventory.view');

        $page->setCollection($page->getCollection()->map(fn ($row) => [
            'sku' => self::cell($row->sku, ['mono' => true, 'bold' => true, 'title' => 'Lihat stok per lokasi', 'href' => $canStock ? Frontend::url('inventory.stocks.index', ['view' => 'location', 'search' => $row->sku, 'warehouse' => $row->warehouse_id]) : null]),
            'product' => self::product($row),
            'warehouse' => self::cell($row->warehouse_code, ['bold' => true, 'sub' => $row->supply_code ? "isi ulang dari {$row->supply_code}" : null, 'title' => $row->supply_code ? 'Gudang ini biasanya diisi ulang lewat transfer dari gudang cadangan' : null]),
            'min' => self::cell($row->min_stock === null ? null : self::fmt($row->min_stock)),
            'available' => self::cell(self::fmt($row->available), ['bold' => true, 'unit' => $row->unit_code, 'tone' => $row->available <= 0 ? 'rose' : ($row->below_min ? 'amber' : null)]),
            'incoming' => self::cell($row->incoming ? self::fmt($row->incoming) : null),
            'daily' => self::cell($row->daily > 0 ? self::dec($row->daily) : null),
            'days_left' => self::cell($row->days_left === null ? null : self::fmt($row->days_left).' hari', ['tone' => $row->days_left !== null && $row->days_left <= 7 ? 'rose' : null]),
            'target' => self::cell(self::fmt($row->target)),
            'suggested' => $row->suggested > 0 ? self::cell(self::fmt($row->suggested), self::badge(self::fmt($row->suggested), 'brand')) : self::cell(null),
            'supplier' => self::cell($suppliers[$row->id] ?? null, ['truncate' => true]),
        ]));

        return [
            'description' => 'Jumlah yang disarankan untuk dibeli ulang berdasarkan stok minimum dan rata-rata penjualan.',
            'filters' => [
                $this->searchFilter(),
                $this->warehouseFilter(),
                $this->numberFilter('lookback', $s->lookbackDays, 'Penjualan', 'hari', 1, 365),
                $this->numberFilter('cover', $s->coverDays, 'Stok untuk', 'hari', 0, 365),
                $this->selectFilter('show', [['value' => '', 'text' => 'Hanya yang perlu dibeli'], ['value' => 'all', 'text' => 'Semua SKU dipantau']], 'Tampilkan', 'lg:w-56'),
            ],
            'cards' => [
                self::card('SKU Perlu Dibeli', self::fmt($summary['skus']).' SKU', ['hint' => 'Jumlah baris SKU per gudang yang saran belinya lebih dari nol.', 'tone' => $summary['skus'] > 0 ? 'rose' : null, 'sub' => self::fmt($summary['below']).' sudah di bawah stok minimum']),
                self::card('Total Saran Beli', self::fmt($summary['qty']), ['hint' => 'Total pcs yang disarankan untuk dibeli dari semua SKU.', 'sub' => 'unit, semua SKU']),
                self::card('', "Dihitung per gudang. Stok target = stok minimum gudang + rata-rata terjual per hari × {$s->coverDays} hari. Saran beli = stok target − tersedia − qty di draft penerimaan. Penjualan paket ikut dihitung ke komponennya.", ['info' => true]),
            ],
            'columns' => [
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'), self::column('warehouse', 'Gudang'),
                self::column('min', 'Stok Min.', ['align' => 'right', 'hint' => 'Stok minimum gudang ini dari halaman SKU per Gudang. Kosong di sana = memakai stok minimum Master Produk.']),
                self::column('available', 'Tersedia', ['align' => 'right', 'hint' => 'Stok fisik dikurangi yang sudah dicadangkan pesanan.']),
                self::column('incoming', 'Draft Terima', ['align' => 'right', 'hint' => 'Barang yang sudah dicatat di Penerimaan Barang tapi belum dikonfirmasi diterima. Dianggap akan datang, jadi mengurangi saran beli.']),
                self::column('daily', 'Terjual/Hari', ['align' => 'right', 'hint' => "Rata-rata terjual per hari dalam {$s->lookbackDays} hari terakhir."]),
                self::column('days_left', 'Habis Dalam', ['align' => 'right', 'hint' => 'Perkiraan berapa hari lagi stok tersedia habis dengan kecepatan jual saat ini.']),
                self::column('target', 'Target', ['align' => 'right', 'hint' => 'Stok minimum + rata-rata terjual per hari × jumlah hari stok.']),
                self::column('suggested', 'Saran Beli', ['align' => 'right', 'hint' => 'Target dikurangi Tersedia dan Draft Terima. Jumlah yang disarankan untuk dipesan ke supplier.']),
                self::column('supplier', 'Supplier Terakhir', ['hint' => 'Supplier dari penerimaan barang terakhir untuk SKU ini, sebagai acuan pemesanan.']),
            ],
            'rows' => $page,
            'empty' => ['title' => 'Belum ada yang perlu dibeli', 'description' => "Saran muncul untuk varian yang punya stok minimum atau terjual dalam {$s->lookbackDays} hari terakhir."],
        ];
    }
}
