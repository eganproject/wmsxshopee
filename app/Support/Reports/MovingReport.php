<?php

namespace App\Support\Reports;

use App\Support\StockAnalytics;
use App\Support\XlsxExport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Klasifikasi fast / medium / slow moving dari qty terjual dalam rentang tanggal. */
class MovingReport extends Report
{
    private Carbon $from;

    private Carbon $to;

    private int $fast;

    private int $medium;

    /** @var Collection<int, object> */
    private Collection $all;

    public static function key(): string
    {
        return 'moving';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'class', 'from', 'to', 'fast', 'medium'];
    }

    private function load(): void
    {
        if (isset($this->all)) {
            return;
        }
        [$this->from, $this->to] = $this->range(now()->subDays(89));
        $this->fast = max(10, min(95, $this->request->integer('fast', 80) ?: 80));
        $this->medium = max($this->fast + 1, min(99, $this->request->integer('medium', 95) ?: 95));
        $this->all = StockAnalytics::movingClasses($this->from, $this->to, $this->warehouseId(), $this->fast, $this->medium, $this->request->input('search'));
    }

    /** @return Collection<int, object> */
    private function rows(): Collection
    {
        $this->load();
        $class = (string) $this->request->input('class');

        return array_key_exists($class, StockAnalytics::MOVING_CLASSES) ? $this->all->where('class', $class)->values() : $this->all;
    }

    private function summary(): Collection
    {
        return collect(StockAnalytics::MOVING_CLASSES)->map(fn ($meta, $key) => [
            'skus' => $this->all->where('class', $key)->count(),
            'sold' => $this->all->where('class', $key)->sum('sold'),
            'stock' => $this->all->where('class', $key)->sum('stock'),
        ]);
    }

    public function export(): BinaryFileResponse
    {
        $rows = $this->rows();

        return XlsxExport::download("fast-slow-moving-{$this->from->format('Ymd')}-{$this->to->format('Ymd')}.xlsx",
            ['SKU', 'Produk', 'Varian', 'Satuan', 'Kelas', 'Terjual', 'Kali Keluar', 'Rata-rata/Hari', 'Porsi (%)', 'Kumulatif (%)', 'Stok Sekarang', 'Cukup (hari)', 'Terakhir Terjual'],
            $rows->map(fn ($row) => [
                $row->sku, $row->product_name, $row->variant_name ?? '', $row->unit_code ?? '', StockAnalytics::MOVING_CLASSES[$row->class]['label'],
                $row->sold, $row->out_count, round($row->daily, 2), round($row->share, 2), round($row->cumulative, 2), $row->stock,
                $row->cover_days ?? '', $row->last_sold ? Carbon::parse($row->last_sold)->format('d/m/Y') : '',
            ]));
    }

    public function viewData(): array
    {
        $rows = $this->rows();

        return [
            'rows' => $this->paginate($rows),
            'summary' => $this->summary(),
            'totalSold' => $this->all->sum('sold'),
            'from' => $this->from,
            'to' => $this->to,
            'fast' => $this->fast,
            'medium' => $this->medium,
            'warehouses' => $this->warehouses(),
        ];
    }

    public function api(): array
    {
        $page = $this->paginate($this->rows());
        $summary = $this->summary();
        $classes = StockAnalytics::MOVING_CLASSES;
        [$fast, $medium] = [$this->fast, $this->medium];
        $hints = [
            'fast' => "SKU terlaris yang bersama-sama menyumbang {$fast}% pertama dari total terjual.",
            'medium' => "SKU yang menyumbang {$fast}% sampai {$medium}% dari total terjual.",
            'slow' => 'SKU yang terjual tapi hanya menyumbang '.(100 - $medium).'% terakhir dari total terjual.',
            'dead' => 'Masih ada stok tapi tidak terjual sama sekali dalam periode ini.',
        ];
        $current = (string) $this->request->input('class');

        $page->setCollection($page->getCollection()->map(fn ($row) => [
            'sku' => self::cell($row->sku, ['mono' => true, 'bold' => true]),
            'product' => self::product($row),
            'class' => self::cell($classes[$row->class]['label'], self::badge($classes[$row->class]['label'], $classes[$row->class]['color'])),
            'sold' => self::cell(self::fmt($row->sold), ['bold' => true, 'unit' => $row->unit_code]),
            'out_count' => self::cell(self::fmt($row->out_count)),
            'daily' => self::cell(self::dec($row->daily)),
            'share' => self::cell(self::dec($row->share).'%', ['sub' => 'kum. '.self::dec($row->cumulative).'%']),
            'stock' => self::cell(self::fmt($row->stock), ['tone' => $row->stock <= 0 ? 'rose' : null]),
            'cover_days' => self::cell($row->cover_days !== null ? self::fmt($row->cover_days).' hari' : null),
            'last_sold' => self::cell(self::date($row->last_sold, 'd M Y')),
        ]));

        return [
            'description' => 'Penggolongan SKU berdasarkan qty terjual '.$this->from->translatedFormat('d M Y').' – '.$this->to->translatedFormat('d M Y').' (total '.self::fmt($this->all->sum('sold')).' pcs).',
            'submit_label' => 'Terapkan',
            'filters' => [
                $this->searchFilter(),
                $this->warehouseFilter(),
                $this->selectFilter('class', [['value' => '', 'text' => 'Semua kelas'], ...collect($classes)->map(fn ($m, $k) => ['value' => $k, 'text' => $m['label']])->values()->all()], 'Kelas', 'lg:w-44'),
                $this->dateFilter('from', $this->from->toDateString(), 'Dari tanggal'),
                $this->dateFilter('to', $this->to->toDateString(), 'Sampai tanggal'),
                $this->numberFilter('fast', $fast, 'Fast ≤', '%', 10, 95, 'w-16'),
                $this->numberFilter('medium', $medium, 'Medium ≤', '%', 11, 99, 'w-16'),
            ],
            'cards' => collect($classes)->map(fn ($meta, $key) => self::card($meta['label'], self::fmt($summary[$key]['skus']), [
                'unit' => 'SKU', 'hint' => $hints[$key], 'tone' => $meta['color'] === 'slate' ? null : $meta['color'],
                'sub' => 'Terjual '.self::fmt($summary[$key]['sold']).' · Stok '.self::fmt($summary[$key]['stock']),
                'href' => $this->toggleUrl('class', $key), 'active' => $current === $key,
            ]))->values()->all(),
            'columns' => [
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'), self::column('class', 'Kelas'),
                self::column('sold', 'Terjual', ['align' => 'right']),
                self::column('out_count', 'Kali Keluar', ['align' => 'right', 'hint' => 'Berapa pesanan yang mengirim SKU ini dalam periode.']),
                self::column('daily', 'Rata-rata/Hari', ['align' => 'right']),
                self::column('share', 'Porsi', ['align' => 'right', 'hint' => 'Persentase SKU ini dari total qty terjual. Kumulatif = jumlah porsi dari SKU terlaris sampai baris ini.']),
                self::column('stock', 'Stok Sekarang', ['align' => 'right', 'hint' => 'Stok saat ini (bukan stok di akhir periode).']),
                self::column('cover_days', 'Cukup', ['align' => 'right', 'hint' => 'Perkiraan stok cukup untuk berapa hari lagi pada rata-rata penjualan periode ini.']),
                self::column('last_sold', 'Terakhir Terjual'),
            ],
            'rows' => $page,
            'empty' => ['title' => 'Tidak ada data', 'description' => 'Belum ada SKU yang terjual atau memiliki stok untuk filter ini.'],
            'note' => 'Penggolongan memakai metode ABC (Pareto) dari qty pesanan penjualan yang sudah dikirim (Barang Keluar Manual tidak dihitung). Kelas dihitung dari semua SKU di gudang terpilih; pencarian dan filter kelas hanya menyaring hasilnya. Batas persen Fast dan Medium bisa diubah di filter.',
        ];
    }
}
