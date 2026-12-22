<?php

namespace App\Support\Reports;

use App\Support\StockAnalytics;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Saldo stok di akhir tanggal tertentu, dihitung dari kartu stok. */
class BalanceReport extends Report
{
    private Carbon $date;

    private bool $perWarehouse;

    public static function key(): string
    {
        return 'balance';
    }

    protected function filterNames(): array
    {
        return ['search', 'date', 'warehouse', 'group', 'zero'];
    }

    public function query(): Builder
    {
        $this->date = ($this->request->date('date') ?? now())->startOfDay();
        if ($this->date->isFuture()) {
            $this->date = now()->startOfDay();
        }
        $this->perWarehouse = $this->request->input('group', 'warehouse') === 'warehouse';

        return StockAnalytics::balanceAsOf($this->date, $this->warehouseId(), $this->perWarehouse, $this->request->input('search'), $this->request->boolean('zero'));
    }

    private function totals(Builder $query): object
    {
        // "lines" dan "rows" kata kunci MySQL/MariaDB; alias COUNT dipakai tanpa kurung terbalik, jadi jangan pakai kata kunci.
        return DB::query()->fromSub((clone $query)->reorder()->toBase(), 'rows')
            ->selectRaw('COALESCE(SUM(balance), 0) as qty, COUNT(*) as row_count, COUNT(DISTINCT product_variant_id) as skus')
            ->first();
    }

    public function export(): BinaryFileResponse
    {
        $query = $this->query();
        $perWarehouse = $this->perWarehouse;
        $header = ['SKU', 'Produk', 'Varian', ...($perWarehouse ? ['Gudang'] : []), 'Satuan', 'Saldo '.$this->date->format('d/m/Y'), 'Mutasi Terakhir'];

        return XlsxExport::download("saldo-stok-{$this->date->format('Ymd')}.xlsx", $header,
            $query->toBase()->cursor()->map(fn ($row) => [
                $row->sku, $row->product_name, $row->variant_name ?? '', ...($perWarehouse ? [$row->warehouse_code] : []),
                $row->unit_code ?? '', (int) $row->balance, $row->last_movement ? Carbon::parse($row->last_movement)->format('d/m/Y') : '',
            ]));
    }

    public function viewData(): array
    {
        $query = $this->query();

        return [
            'rows' => $query->toBase()->paginate(self::PER_PAGE)->withQueryString(),
            'totals' => $this->totals($query),
            'date' => $this->date,
            'perWarehouse' => $this->perWarehouse,
            'warehouses' => $this->warehouses(),
        ];
    }

    public function api(): array
    {
        $query = $this->query();
        $totals = $this->totals($query);
        $perWarehouse = $this->perWarehouse;
        $date = $this->date;
        $canCard = $this->can('inventory.view');
        $rows = $query->toBase()->paginate(self::PER_PAGE)->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($row) => [
            'sku' => self::cell($row->sku, ['mono' => true, 'bold' => true]),
            'product' => self::product($row),
            ...($perWarehouse ? ['warehouse' => self::cell($row->warehouse_code)] : []),
            'balance' => self::cell(self::fmt($row->balance), ['bold' => true, 'unit' => $row->unit_code, 'tone' => (int) $row->balance < 0 ? 'rose' : null]),
            'last_movement' => self::cell(self::date($row->last_movement)),
            'action' => self::cell(null, ['action' => $canCard ? ['href' => self::stockCardUrl(['variant' => $row->product_variant_id, 'warehouse' => $perWarehouse ? $row->warehouse_id : $this->request->input('warehouse'), 'to' => $date->toDateString()]), 'title' => 'Kartu stok'] : null]),
        ]));

        return [
            'description' => 'Stok tiap barang di akhir '.$date->translatedFormat('d F Y').', dihitung dari semua mutasi di kartu stok sampai tanggal itu.',
            'filters' => [
                $this->searchFilter(),
                $this->dateFilter('date', $date->toDateString(), 'Saldo per tanggal', now()->toDateString()),
                $this->warehouseFilter(),
                $this->selectFilter('group', [['value' => 'warehouse', 'text' => 'Per SKU per gudang'], ['value' => 'sku', 'text' => 'Per SKU (total gudang)']], 'Tampilan'),
                $this->checkFilter('zero', 'Termasuk saldo 0'),
            ],
            'cards' => [
                self::card('Total Saldo', self::fmt($totals->qty ?? 0)),
                self::card('Jumlah SKU', self::fmt($totals->skus ?? 0)),
                self::card('Baris', self::fmt($totals->row_count ?? 0)),
            ],
            'columns' => [
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'),
                ...($perWarehouse ? [self::column('warehouse', 'Gudang')] : []),
                self::column('balance', 'Saldo '.$date->format('d/m/Y'), ['align' => 'right']),
                self::column('last_movement', 'Mutasi Terakhir', ['hint' => 'Tanggal mutasi terakhir sampai tanggal saldo.']),
                self::column('action', 'Aksi', ['align' => 'right']),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Tidak ada saldo', 'description' => 'Belum ada stok pada tanggal ini untuk filter yang dipilih.'],
            'note' => 'Stok rusak dicatat terpisah dan tidak termasuk di saldo ini.',
        ];
    }
}
