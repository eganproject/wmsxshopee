<?php

namespace App\Support\Reports;

use App\Support\StockAnalytics;
use App\Support\XlsxExport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Prakiraan stok habis per varian × gudang: stok tersedia dibagi rata-rata terjual per hari dalam N hari terakhir. */
class RunoutReport extends Report
{
    private int $lookback;

    private int $critical;

    private int $warning;

    /** @var Collection<int, object> */
    private Collection $all;

    public static function key(): string
    {
        return 'runout';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'status', 'lookback', 'critical', 'warning'];
    }

    private function load(): void
    {
        if (isset($this->all)) {
            return;
        }
        $this->lookback = max(7, min(180, $this->request->integer('lookback', 30) ?: 30));
        $this->critical = max(1, min(90, $this->request->integer('critical', 7) ?: 7));
        $this->warning = max($this->critical + 1, min(180, $this->request->integer('warning', 14) ?: 14));
        $this->all = StockAnalytics::runout($this->warehouseId(), $this->lookback, $this->critical, $this->warning, $this->request->input('search'));
    }

    /** @return Collection<int, object> */
    private function rows(): Collection
    {
        $this->load();
        $status = (string) $this->request->input('status');

        return array_key_exists($status, StockAnalytics::RUNOUT_STATUSES)
            ? $this->all->where('status', $status)->values()
            // Tanpa filter: yang tidak terjual disembunyikan supaya fokus ke yang akan habis.
            : ($status === 'all' ? $this->all : $this->all->where('status', '!=', 'idle')->values());
    }

    public function export(): BinaryFileResponse
    {
        $rows = $this->rows();
        $lookback = $this->lookback;

        return XlsxExport::download('prakiraan-stok-habis-'.now()->format('Ymd-His').'.xlsx',
            ['SKU', 'Produk', 'Varian', 'Gudang', 'Satuan', 'Stok Fisik', 'Dicadangkan', 'Tersedia', "Terjual {$lookback} Hari", 'Rata-rata/Hari',
                'Sisa Hari', 'Perkiraan Habis', 'Status', 'Dalam Draft Penerimaan', 'Terakhir Terjual'],
            $rows->map(fn ($row) => [
                $row->sku, $row->product_name, $row->variant_name ?? '', $row->warehouse_code, $row->unit_code ?? '',
                $row->on_hand, $row->reserved, $row->available, $row->sold, round($row->daily, 2),
                $row->days_left ?? '', $row->runout_date?->format('d/m/Y') ?? '', StockAnalytics::RUNOUT_STATUSES[$row->status]['label'],
                $row->incoming, $row->last_sold_at ? Carbon::parse($row->last_sold_at)->format('d/m/Y') : '',
            ]));
    }

    public function viewData(): array
    {
        $rows = $this->rows();

        return [
            'rows' => $this->paginate($rows),
            'counts' => $this->all->countBy('status'),
            'lookback' => $this->lookback,
            'critical' => $this->critical,
            'warning' => $this->warning,
            'warehouses' => $this->warehouses(),
        ];
    }

    public function api(): array
    {
        $page = $this->paginate($this->rows());
        $counts = $this->all->countBy('status');
        $statuses = StockAnalytics::RUNOUT_STATUSES;
        $lookback = $this->lookback;

        $page->setCollection($page->getCollection()->map(fn ($row) => [
            'sku' => self::cell($row->sku, ['mono' => true, 'bold' => true]),
            'product' => self::product($row),
            'warehouse' => self::cell($row->warehouse_code),
            'available' => self::cell(self::fmt($row->available), ['bold' => true, 'unit' => $row->unit_code, 'tone' => $row->available <= 0 ? 'rose' : null]),
            'sold' => self::cell(self::fmt($row->sold)),
            'daily' => self::cell(self::dec($row->daily)),
            'days_left' => self::cell($row->days_left === null ? null : (string) $row->days_left, ['bold' => true]),
            'runout_date' => self::cell($row->runout_date?->translatedFormat('d M Y')),
            'status' => self::cell($statuses[$row->status]['label'], self::badge($statuses[$row->status]['label'], $statuses[$row->status]['color'])),
            'incoming' => self::cell(self::fmt($row->incoming), ['tone' => $row->incoming ? 'emerald' : 'muted']),
        ]));

        $current = (string) $this->request->input('status');

        return [
            'description' => "Kapan stok tiap SKU per gudang habis bila penjualan seperti {$lookback} hari terakhir. Sisa hari = stok tersedia ÷ rata-rata terjual per hari.",
            'submit_label' => 'Terapkan',
            'filters' => [
                $this->searchFilter(),
                $this->warehouseFilter(),
                $this->selectFilter('status', [
                    ['value' => '', 'text' => 'Semua kecuali tidak terjual'],
                    ...collect($statuses)->map(fn ($m, $k) => ['value' => $k, 'text' => $m['label']])->values()->all(),
                    ['value' => 'all', 'text' => 'Semua'],
                ], 'Status', 'lg:w-44'),
                $this->numberFilter('lookback', $lookback, 'Hitung dari', 'hari', 7, 180),
                $this->numberFilter('critical', $this->critical, 'Kritis ≤', '', 1, 90, 'w-16'),
                $this->numberFilter('warning', $this->warning, 'Waspada ≤', 'hari', 2, 180, 'w-16'),
            ],
            'cards' => collect($statuses)->map(fn ($meta, $key) => self::card($meta['label'], self::fmt($counts[$key] ?? 0), [
                'hint' => $meta['hint'], 'tone' => $meta['color'] === 'slate' ? null : $meta['color'],
                'href' => $this->toggleUrl('status', $key), 'active' => $current === $key,
            ]))->values()->all(),
            'columns' => [
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'), self::column('warehouse', 'Gudang'),
                self::column('available', 'Tersedia', ['align' => 'right', 'hint' => 'Stok fisik dikurangi yang sudah dicadangkan pesanan.']),
                self::column('sold', "Terjual {$lookback} Hari", ['align' => 'right', 'hint' => 'Qty pesanan yang sudah dikirim dalam periode hitung.']),
                self::column('daily', 'Rata-rata/Hari', ['align' => 'right']),
                self::column('days_left', 'Sisa Hari', ['align' => 'right']),
                self::column('runout_date', 'Perkiraan Habis'),
                self::column('status', 'Status'),
                self::column('incoming', 'Akan Masuk', ['align' => 'right', 'hint' => 'Qty di draft Penerimaan Barang yang belum diterima.']),
            ],
            'rows' => $page,
            'empty' => ['title' => 'Tidak ada data', 'description' => 'Belum ada SKU yang terjual atau memiliki stok untuk filter ini.'],
            'note' => 'Perkiraan memakai rata-rata penjualan, jadi bisa meleset saat promo atau musim ramai. Stok yang akan masuk belum dihitung ke sisa hari.',
        ];
    }
}
