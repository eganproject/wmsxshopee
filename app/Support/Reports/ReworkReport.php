<?php

namespace App\Support\Reports;

use App\Models\DamagedDocument;
use App\Support\Frontend;
use App\Support\Inventory\DamagedStocks;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Hasil rework barang rusak: per dokumen Rework / Rakit yang disetujui, berapa bahan rusak
 * yang diolah, barang bagus yang dihasilkan, sisa yang disimpan sebagai part, dan yang dibuang.
 */
class ReworkReport extends Report
{
    private Carbon $from;

    private Carbon $to;

    public static function key(): string
    {
        return 'rework';
    }

    public function viewName(): string
    {
        return 'reports.declarative';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'from', 'to'];
    }

    public function query(): Builder
    {
        [$this->from, $this->to] = $this->range(now()->startOfMonth()->subMonths(2));

        return DamagedDocument::query()
            ->where('type', 'assembly')->where('status', 'approved')
            ->where('document_date', '>=', $this->from->toDateString())
            ->where('document_date', '<', $this->to->copy()->addDay()->toDateString())
            ->when($this->warehouseId(), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('number', 'like', $like)->orWhere('reference', 'like', $like)
                    ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', $like)->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like))),
                fn ($q, array $terms) => $q->whereIn('number', $terms)->orWhereIn('reference', $terms)
                    ->orWhereHas('items.variant', fn ($v) => $v->whereIn('sku', $terms)->orWhereIn('barcode', $terms)->orWhereHas('product', fn ($p) => $p->whereIn('name', $terms)))))
            ->with(['warehouse:id,code,name', 'approver:id,name', 'items.variant.product'])
            ->latest('document_date')->latest('id');
    }

    /** Neraca per dokumen + daftar SKU bahan & hasil. */
    private static function summarize(DamagedDocument $doc): array
    {
        $summary = DamagedStocks::reworkSummary($doc);
        $skus = fn (callable $filter) => $doc->items->filter($filter)->groupBy('product_variant_id')
            ->map(fn (Collection $g) => ($g->first()->variant?->sku ?? '?').' ×'.$g->sum('qty'))->values()->implode(', ');

        return [
            ...$summary,
            'yield' => $summary['damaged_in'] > 0 ? round($summary['output'] / $summary['damaged_in'] * 100) : null,
            'input_skus' => $skus(fn ($i) => $i->role === 'input' && $i->source === 'damaged'),
            'good_skus' => $skus(fn ($i) => $i->fromGoodStock()),
            'output_skus' => $skus(fn ($i) => $i->isOutput()),
        ];
    }

    /** @param  Collection<int, DamagedDocument>  $docs */
    private function totals(Collection $docs): object
    {
        $sums = $docs->map(fn ($d) => DamagedStocks::reworkSummary($d));

        return (object) [
            'docs' => $docs->count(),
            'damaged_in' => (int) $sums->sum('damaged_in'),
            'good_in' => (int) $sums->sum('good_in'),
            'output' => (int) $sums->sum('output'),
            'kept' => (int) $sums->sum('kept'),
            'scrap' => (int) $sums->sum('scrap'),
            'unaccounted' => (int) $sums->sum('unaccounted'),
        ];
    }

    private function documentUrl(DamagedDocument $doc): ?string
    {
        return $this->can('damaged.view') ? Frontend::url('inventory.damaged.documents.show', $doc) : null;
    }

    public function export(): BinaryFileResponse
    {
        $query = $this->query();

        return XlsxExport::download("hasil-rework-{$this->from->format('Ymd')}-{$this->to->format('Ymd')}.xlsx",
            ['Tanggal', 'No. Dokumen', 'Gudang', 'Referensi', 'Bahan Rusak', 'SKU Bahan Rusak', 'Bahan Stok Baik', 'SKU Bahan Baik', 'Hasil Bagus', 'SKU Hasil', 'Sisa Disimpan', 'Dibuang', 'Terpakai Habis', 'Rasio Hasil (%)', 'Disetujui Oleh', 'Catatan'],
            $query->lazy(200)->map(function (DamagedDocument $doc) {
                $s = self::summarize($doc);

                return [
                    $doc->document_date->format('d/m/Y'), $doc->number, $doc->warehouse?->code, $doc->reference ?? '',
                    $s['damaged_in'], $s['input_skus'], $s['good_in'], $s['good_skus'], $s['output'], $s['output_skus'],
                    $s['kept'], $s['scrap'], $s['unaccounted'], $s['yield'] ?? '', $doc->approver?->name ?? '', $doc->notes ?? '',
                ];
            }));
    }

    public function viewData(): array
    {
        return $this->declarativeViewData();
    }

    public function api(): array
    {
        $query = $this->query();
        $totals = $this->totals((clone $query)->get());
        $rows = $query->paginate(self::PER_PAGE)->withQueryString();
        $rows->setCollection($rows->getCollection()->map(function (DamagedDocument $doc) {
            $s = self::summarize($doc);

            return [
                'date' => self::cell($doc->document_date->format('d/m/Y')),
                'number' => self::cell($doc->number, ['mono' => true, 'bold' => true, 'href' => $this->documentUrl($doc), 'sub' => $doc->reference ?: null]),
                'warehouse' => self::cell($doc->warehouse?->code, ['title' => $doc->warehouse?->name]),
                'damaged_in' => self::cell(self::fmt($s['damaged_in']), ['tone' => 'rose', 'bold' => true, 'sub' => $s['input_skus'] ?: null]),
                'good_in' => self::cell($s['good_in'] > 0 ? self::fmt($s['good_in']) : '—', ['tone' => $s['good_in'] > 0 ? null : 'muted', 'sub' => $s['good_skus'] ?: null]),
                'output' => self::cell(self::fmt($s['output']), ['tone' => 'emerald', 'bold' => true, 'sub' => $s['output_skus'] ?: null]),
                'kept' => self::cell($s['kept'] > 0 ? self::fmt($s['kept']) : '—', ['tone' => $s['kept'] > 0 ? 'amber' : 'muted']),
                'scrap' => self::cell($s['scrap'] > 0 ? self::fmt($s['scrap']) : '—', ['tone' => $s['scrap'] > 0 ? null : 'muted']),
                'unaccounted' => self::cell($s['unaccounted'] > 0 ? self::fmt($s['unaccounted']) : '—', ['tone' => 'muted']),
                'yield' => self::cell($s['yield'] === null ? null : $s['yield'].'%', ['bold' => true, 'tone' => $s['yield'] === null ? 'muted' : ($s['yield'] >= 50 ? 'emerald' : 'amber')]),
                'approver' => self::cell($doc->approver?->name, ['sub' => $doc->approved_at?->format('d/m/Y H:i'), 'truncate' => true]),
            ];
        }));

        $yield = $totals->damaged_in > 0 ? round($totals->output / $totals->damaged_in * 100) : null;
        $rangeText = $this->from->translatedFormat('d M Y').' – '.$this->to->translatedFormat('d M Y');

        return [
            'description' => 'Dokumen Rework / Rakit yang disetujui, '.$rangeText.': bahan rusak yang diolah, barang bagus yang kembali ke stok, sisa yang disimpan sebagai part, dan yang dibuang.',
            'filters' => [
                $this->searchFilter('Cari no. dokumen, referensi, SKU, produk...'),
                $this->warehouseFilter(),
                $this->dateFilter('from', $this->from->toDateString(), 'Dari tanggal'),
                $this->dateFilter('to', $this->to->toDateString(), 'Sampai tanggal'),
            ],
            'cards' => [
                self::card('Dokumen rework', self::fmt($totals->docs), ['sub' => $rangeText]),
                self::card('Bahan rusak diolah', self::fmt($totals->damaged_in), ['tone' => $totals->damaged_in > 0 ? 'rose' : null, 'unit' => 'pcs', 'sub' => $totals->good_in > 0 ? '+ '.self::fmt($totals->good_in).' pcs dari stok baik' : null,
                    'hint' => 'Pcs stok rusak yang keluar sebagai bahan rework. Bila ada tambahan bahan dari stok baik, ditampilkan di bawahnya.']),
                self::card('Hasil bagus', self::fmt($totals->output), ['tone' => $totals->output > 0 ? 'emerald' : null, 'unit' => 'pcs',
                    'hint' => 'Barang bagus yang masuk kembali ke stok jual dari rework.']),
                self::card('Rasio hasil', $yield === null ? '—' : $yield.'%', ['tone' => $yield === null ? null : ($yield >= 50 ? 'emerald' : 'amber'),
                    'hint' => 'Hasil bagus dibagi bahan rusak. Misal 2 rusak jadi 1 bagus = 50%.']),
                self::card('Sisa & dibuang', self::fmt($totals->kept).' / '.self::fmt($totals->scrap), ['sub' => self::fmt($totals->unaccounted).' pcs terpakai habis',
                    'hint' => 'Sisa yang disimpan kembali ke stok rusak sebagai part / yang dibuang. Terpakai habis = bahan rusak yang tidak dicatat sebagai sisa (dianggap menyatu dalam hasil).']),
            ],
            'columns' => [
                self::column('date', 'Tanggal'), self::column('number', 'No. Dokumen'), self::column('warehouse', 'Gudang'),
                self::column('damaged_in', 'Bahan Rusak', ['align' => 'right', 'hint' => 'Pcs dari stok rusak yang dibongkar / diolah.']),
                self::column('good_in', 'Bahan Baik', ['align' => 'right', 'hint' => 'Tambahan bahan dari stok baik (opsional).']),
                self::column('output', 'Hasil Bagus', ['align' => 'right', 'hint' => 'Barang bagus yang masuk stok jual.']),
                self::column('kept', 'Sisa Disimpan', ['align' => 'right', 'hint' => 'Sisa bahan yang kembali ke stok rusak sebagai part.']),
                self::column('scrap', 'Dibuang', ['align' => 'right']),
                self::column('unaccounted', 'Terpakai Habis', ['align' => 'right', 'hint' => 'Bahan rusak − sisa disimpan − dibuang.']),
                self::column('yield', 'Rasio', ['align' => 'right', 'hint' => 'Hasil bagus ÷ bahan rusak.']),
                self::column('approver', 'Disetujui'),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Belum ada rework', 'description' => 'Tidak ada dokumen Rework / Rakit yang disetujui pada rentang tanggal ini. Dokumen draft tidak dihitung karena stoknya belum berubah.'],
            'note' => 'Rework dicatat di Stok Rusak › Dokumen › Rework / Rakit. Hanya dokumen yang sudah disetujui yang mengubah stok dan masuk laporan ini.',
        ];
    }
}
