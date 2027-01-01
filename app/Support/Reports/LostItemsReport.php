<?php

namespace App\Support\Reports;

use App\Models\LostItem;
use App\Support\Frontend;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Barang hilang: kekurangan saat terima transfer antar gudang dan barang yang tidak ada di paket retur, per kejadian. */
class LostItemsReport extends Report
{
    private Carbon $from;

    private Carbon $to;

    public static function key(): string
    {
        return 'lost-items';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'source', 'from', 'to'];
    }

    public function query(): Builder
    {
        [$this->from, $this->to] = $this->range(now()->startOfMonth());

        return LostItem::query()
            ->with(['warehouse:id,code,name', 'fromWarehouse:id,code', 'variant.product.unit', 'creator:id,name'])
            ->where('lost_date', '>=', $this->from->toDateString())
            ->where('lost_date', '<', $this->to->copy()->addDay()->toDateString())
            ->when($this->warehouseId(), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when(isset(LostItem::SOURCES[$this->request->input('source')]), fn ($q) => $q->where('source', $this->request->input('source')))
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('reference', 'like', $like)
                    ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', $like)->orWhere('barcode', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like))),
                fn ($q, array $terms) => $q->whereIn('reference', $terms)
                    ->orWhereHas('variant', fn ($v) => $v->whereIn('sku', $terms)->orWhereIn('barcode', $terms)
                        ->orWhereHas('product', fn ($p) => $p->whereIn('name', $terms)))))
            ->latest('lost_date')
            ->latest('id');
    }

    private function totals(Builder $query): object
    {
        return (clone $query)->reorder()->toBase()
            ->selectRaw("COALESCE(SUM(qty), 0) as qty, COUNT(*) as events, COUNT(DISTINCT product_variant_id) as skus,
                COALESCE(SUM(CASE WHEN source = 'transfer' THEN qty ELSE 0 END), 0) as transfer_qty,
                COALESCE(SUM(CASE WHEN source = 'return' THEN qty ELSE 0 END), 0) as return_qty")
            ->first();
    }

    public function export(): BinaryFileResponse
    {
        $query = $this->query();

        return XlsxExport::download("barang-hilang-{$this->from->format('Ymd')}-{$this->to->format('Ymd')}.xlsx",
            ['Tanggal', 'Gudang', 'Dari Gudang', 'Sumber', 'Dokumen', 'SKU', 'Produk', 'Varian', 'Satuan', 'Qty Hilang', 'Keterangan', 'Dicatat Oleh'],
            $query->lazy(500)->map(fn (LostItem $row) => [
                $row->lost_date->format('d/m/Y'), $row->warehouse?->code, $row->fromWarehouse?->code ?? '', $row->sourceLabel(), $row->reference,
                $row->variant?->sku, $row->variant?->product?->name, $row->variant?->name ?? '', $row->variant?->product?->unit?->code ?? '',
                $row->qty, $row->notes ?? '', $row->creator?->name ?? '',
            ]));
    }

    public function viewData(): array
    {
        $query = $this->query();

        return [
            'rows' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'totals' => $this->totals($query),
            'from' => $this->from,
            'to' => $this->to,
            'warehouses' => $this->warehouses(),
        ];
    }

    /** Tautan ke dokumen asal (halaman Next bila sudah dipindah). */
    private function sourceUrl(LostItem $row): ?string
    {
        return match ($row->source) {
            'transfer' => $this->can('inventory.view') ? Frontend::url('inventory.transfers.show', $row->source_id) : null,
            'return' => $this->can('returns.view') ? Frontend::url('sales.returns.show', $row->source_id) : null,
            default => null,
        };
    }

    public function api(): array
    {
        $query = $this->query();
        $totals = $this->totals($query);
        $rows = $query->paginate(self::PER_PAGE)->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn (LostItem $row) => [
            'date' => self::cell($row->lost_date->format('d/m/Y')),
            'warehouse' => self::cell($row->warehouse?->code, ['prefix' => $row->fromWarehouse ? "{$row->fromWarehouse->code} →" : null]),
            'source' => self::cell($row->sourceLabel(), ['link' => ['label' => $row->reference, 'href' => $this->sourceUrl($row)]]),
            'sku' => self::cell($row->variant?->sku, ['mono' => true, 'bold' => true]),
            'product' => self::cell($row->variant?->product?->name, ['sub' => $row->variant?->name ?: null]),
            'qty' => self::cell(self::fmt($row->qty), ['bold' => true, 'tone' => 'rose', 'unit' => $row->variant?->product?->unit?->code]),
            'notes' => self::cell($row->notes ?: '', ['sub' => $row->creator ? "dicatat {$row->creator->name}" : null]),
        ]));

        $rangeText = $this->from->translatedFormat('d M Y').' – '.$this->to->translatedFormat('d M Y');

        return [
            'description' => 'Kekurangan saat terima transfer antar gudang dan barang yang tidak ada di paket retur, '.$this->from->translatedFormat('d M Y').' sampai '.$this->to->translatedFormat('d M Y').'.',
            'filters' => [
                $this->searchFilter('Cari SKU, produk, no. transfer / retur...'),
                $this->warehouseFilter(),
                $this->selectFilter('source', [['value' => '', 'text' => 'Semua sumber'], ...collect(LostItem::SOURCES)->map(fn ($m, $k) => ['value' => $k, 'text' => $m['label']])->values()->all()], 'Sumber', 'lg:w-56'),
                $this->dateFilter('from', $this->from->toDateString(), 'Dari tanggal'),
                $this->dateFilter('to', $this->to->toDateString(), 'Sampai tanggal'),
            ],
            'cards' => [
                self::card('Total hilang', self::fmt($totals->qty), ['tone' => $totals->qty > 0 ? 'rose' : null, 'sub' => self::fmt($totals->events).' kejadian · '.self::fmt($totals->skus).' SKU']),
                self::card('Kurang saat terima transfer', self::fmt($totals->transfer_qty), ['hint' => 'Selisih antara jumlah yang dikirim gudang asal dan yang benar-benar diterima gudang tujuan.']),
                self::card('Tidak ada di paket retur', self::fmt($totals->return_qty), ['hint' => 'Barang yang seharusnya kembali di paket retur tapi tidak ada saat paket dibuka.']),
                self::card('Rentang', $rangeText, ['small' => true]),
            ],
            'columns' => [
                self::column('date', 'Tanggal'), self::column('warehouse', 'Gudang'),
                self::column('source', 'Sumber', ['hint' => 'Asal kehilangan: kekurangan transfer antar gudang atau barang tidak ada di paket retur.']),
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'),
                self::column('qty', 'Hilang', ['align' => 'right', 'hint' => 'Jumlah pcs yang hilang. Stok gudang sudah tidak menghitung barang ini.']),
                self::column('notes', 'Keterangan'),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Tidak ada barang hilang', 'description' => 'Tidak ada kekurangan transfer maupun barang hilang di retur pada rentang tanggal ini.'],
            'note' => 'Barang hilang tidak mengubah stok: stoknya sudah keluar dari gudang asal saat dikirim (transfer) atau memang tidak pernah kembali (retur).',
        ];
    }
}
