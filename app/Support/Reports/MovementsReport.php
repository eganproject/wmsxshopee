<?php

namespace App\Support\Reports;

use App\Models\StockLedger;
use App\Support\SalesRevenue;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pergerakan barang per varian dalam rentang tanggal: saldo awal, masuk,
 * keluar, penyesuaian dan saldo akhir. Transfer antar lokasi di satu gudang
 * tidak mengubah saldo gudang sehingga tidak ditampilkan terpisah.
 */
class MovementsReport extends Report
{
    private Carbon $from;

    private Carbon $to;

    private bool $income;

    public static function key(): string
    {
        return 'movements';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'from', 'to', 'all'];
    }

    public function query(): Builder
    {
        [$this->from, $this->to] = $this->range(now()->startOfMonth());
        // Rentang setengah terbuka [from, to+1) supaya benar untuk kolom date maupun datetime.
        $start = $this->from->toDateString();
        $end = $this->to->copy()->addDay()->toDateString();
        $inRange = "stock_ledgers.movement_date >= '{$start}'";
        $warehouseId = $this->warehouseId();
        // Dana diterima penjual (escrow Shopee) hanya untuk user yang boleh melihat pendapatan.
        $this->income = $this->can('sales.income');

        return StockLedger::query()
            ->join('product_variants', 'product_variants.id', '=', 'stock_ledgers.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            // Omset per varian dari pesanan yang keluar pada periode ini (satu baris per varian, jadi MAX aman).
            ->leftJoinSub(SalesRevenue::perVariant($start, $end, $warehouseId), 'rev', 'rev.product_variant_id', '=', 'stock_ledgers.product_variant_id')
            ->where('stock_ledgers.movement_date', '<', $end)
            ->when($warehouseId, fn ($q) => $q->where('stock_ledgers.warehouse_id', $warehouseId))
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('product_variants.sku', 'like', $like)->orWhere('products.name', 'like', $like),
                fn ($q, array $terms) => $q->whereIn('product_variants.sku', $terms)->orWhereIn('product_variants.barcode', $terms)->orWhereIn('products.name', $terms)))
            ->groupBy('stock_ledgers.product_variant_id', 'product_variants.sku', 'product_variants.name', 'products.name', 'units.code')
            ->when(! $this->request->boolean('all'), fn ($q) => $q->havingRaw("SUM(CASE WHEN {$inRange} THEN 1 ELSE 0 END) > 0"))
            ->orderBy('product_variants.sku')
            // qty_in/qty_out unsigned: di MySQL "qty_in - qty_out" per baris ditolak bila
            // hasilnya minus, jadi masuk dan keluar dijumlahkan dulu baru dikurangkan.
            ->selectRaw("stock_ledgers.product_variant_id, product_variants.sku, product_variants.name as variant_name,
                products.name as product_name, units.code as unit_code,
                SUM(CASE WHEN {$inRange} THEN 0 ELSE stock_ledgers.qty_in END) - SUM(CASE WHEN {$inRange} THEN 0 ELSE stock_ledgers.qty_out END) as opening,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type IN ('in', 'repair', 'assembly') THEN stock_ledgers.qty_in ELSE 0 END) as qty_in,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type IN ('out', 'damage', 'assembly') THEN stock_ledgers.qty_out ELSE 0 END) as qty_out,
                SUM(CASE WHEN {$inRange} AND stock_ledgers.type = 'adjustment' THEN stock_ledgers.qty_in ELSE 0 END)
                    - SUM(CASE WHEN {$inRange} AND stock_ledgers.type = 'adjustment' THEN stock_ledgers.qty_out ELSE 0 END) as adjusted,
                SUM(stock_ledgers.qty_in) - SUM(stock_ledgers.qty_out) as closing,
                COALESCE(MAX(rev.revenue), 0) as revenue, COALESCE(MAX(rev.received), 0) as received, COALESCE(MAX(rev.unsettled), 0) as unsettled");
    }

    private function totals(Builder $query): object
    {
        return DB::query()->fromSub((clone $query)->reorder(), 'rows')
            ->selectRaw('COALESCE(SUM(opening), 0) as opening, COALESCE(SUM(qty_in), 0) as qty_in, COALESCE(SUM(qty_out), 0) as qty_out,
                COALESCE(SUM(adjusted), 0) as adjusted, COALESCE(SUM(closing), 0) as closing,
                COALESCE(SUM(revenue), 0) as revenue, COALESCE(SUM(received), 0) as received, COALESCE(SUM(unsettled), 0) as unsettled')
            ->first();
    }

    public function export(): BinaryFileResponse
    {
        $query = $this->query();
        $income = $this->income;

        return XlsxExport::download("pergerakan-barang-{$this->from->format('Ymd')}-{$this->to->format('Ymd')}.xlsx",
            ['SKU', 'Produk', 'Varian', 'Satuan', 'Saldo Awal', 'Masuk', 'Keluar', 'Penyesuaian', 'Saldo Akhir', 'Omset', ...($income ? ['Dana Diterima'] : [])],
            $query->cursor()->map(fn ($row) => [
                $row->sku, $row->product_name, $row->variant_name ?? '', $row->unit_code ?? '',
                (int) $row->opening, (int) $row->qty_in, (int) $row->qty_out, (int) $row->adjusted, (int) $row->closing,
                round((float) $row->revenue), ...($income ? [round((float) $row->received)] : []),
            ]));
    }

    public function viewData(): array
    {
        $query = $this->query();

        return [
            'rows' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'totals' => $this->totals($query),
            'income' => $this->income,
            'from' => $this->from,
            'to' => $this->to,
            'warehouses' => $this->warehouses(),
        ];
    }

    public function api(): array
    {
        $query = $this->query();
        $totals = $this->totals($query);
        $income = $this->income;
        $canCard = $this->can('inventory.view');
        $rows = $query->paginate(self::PER_PAGE)->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($row) => [
            'sku' => self::cell($row->sku, ['mono' => true, 'bold' => true]),
            'product' => self::product($row),
            'opening' => self::cell(self::fmt($row->opening)),
            'qty_in' => self::cell(self::fmt($row->qty_in), ['tone' => $row->qty_in ? 'emerald' : 'muted']),
            'qty_out' => self::cell(self::fmt($row->qty_out), ['tone' => $row->qty_out ? 'rose' : 'muted']),
            'adjusted' => self::cell(self::signed($row->adjusted), ['tone' => $row->adjusted ? 'amber' : 'muted']),
            'closing' => self::cell(self::fmt($row->closing), ['bold' => true, 'unit' => $row->unit_code]),
            'revenue' => self::cell(self::money($row->revenue), ['tone' => (float) $row->revenue > 0 ? null : 'muted']),
            ...($income ? ['received' => self::cell(self::money($row->received), ['tone' => (float) $row->received > 0 ? 'emerald' : 'muted'])] : []),
            'action' => self::cell(null, ['action' => $canCard ? ['href' => self::stockCardUrl(['variant' => $row->product_variant_id, 'warehouse' => $this->request->input('warehouse'), 'from' => $this->from->toDateString(), 'to' => $this->to->toDateString()]), 'title' => 'Kartu stok'] : null]),
        ]));

        $cards = [
            self::card('Saldo Awal', self::fmt($totals->opening)),
            self::card('Masuk', self::fmt($totals->qty_in), ['tone' => 'emerald']),
            self::card('Keluar', self::fmt($totals->qty_out), ['tone' => 'rose']),
            self::card('Penyesuaian', self::signed($totals->adjusted), ['tone' => $totals->adjusted != 0 ? 'amber' : null]),
            self::card('Saldo Akhir', self::fmt($totals->closing)),
            self::card('Omset', self::money($totals->revenue)),
        ];
        if ($income) {
            $cards[] = self::card('Dana Diterima (Shopee)', self::money($totals->received), ['tone' => 'emerald', 'sub' => (float) $totals->unsettled > 0 ? 'Omset '.self::money($totals->unsettled).' belum ada data dana diterima.' : null]);
        }

        return [
            'description' => 'Saldo awal, masuk, keluar dan penyesuaian per barang, '.$this->from->translatedFormat('d M Y').' sampai '.$this->to->translatedFormat('d M Y').'.',
            'filters' => [
                $this->searchFilter(),
                $this->warehouseFilter(),
                $this->dateFilter('from', $this->from->toDateString(), 'Dari tanggal'),
                $this->dateFilter('to', $this->to->toDateString(), 'Sampai tanggal'),
                $this->checkFilter('all', 'Termasuk yang tidak bergerak'),
            ],
            'cards' => $cards,
            'columns' => [
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'),
                self::column('opening', 'Saldo Awal', ['align' => 'right', 'hint' => 'Stok di awal rentang tanggal yang dipilih.']),
                self::column('qty_in', 'Masuk', ['align' => 'right', 'hint' => 'Barang Masuk (penerimaan, retur penjualan, stok awal), hasil perbaikan dan hasil rakitan.']),
                self::column('qty_out', 'Keluar', ['align' => 'right', 'hint' => 'Pesanan dikirim, barang pindah ke rusak, dan bahan yang dipakai untuk rakitan.']),
                self::column('adjusted', 'Penyesuaian', ['align' => 'right', 'hint' => 'Koreksi stok dari penyesuaian manual dan hasil stock opname (bisa plus atau minus).']),
                self::column('closing', 'Saldo Akhir', ['align' => 'right', 'hint' => 'Stok di akhir rentang tanggal. Selain kolom di kiri, ikut menghitung transfer antar gudang yang masuk / keluar.']),
                self::column('revenue', 'Omset', ['align' => 'right', 'hint' => 'Harga jual × jumlah dari pesanan yang dikirim pada periode ini (Shopee: harga setelah diskon produk, TikTok: harga jual, manual: harga di pesanan). Belum dipotong ongkir, voucher dan biaya marketplace. Barang Keluar Manual tidak dihitung. Harga paket dibagi ke isi paket sebanding jumlah unitnya.']),
                ...($income ? [self::column('received', 'Dana Diterima', ['align' => 'right', 'hint' => 'Dana diterima penjual (escrow) dari Shopee, dibagi ke tiap SKU sebanding porsi omsetnya di pesanan. Pesanan TikTok dan manual belum punya angka ini, jadi tidak ikut dihitung.'])] : []),
                self::column('action', 'Aksi', ['align' => 'right']),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Tidak ada pergerakan', 'description' => 'Tidak ada mutasi stok pada rentang tanggal ini.'],
            'note' => 'Transfer antar lokasi di gudang yang sama tidak mengubah saldo, jadi tidak dihitung sebagai masuk atau keluar. Omset dihitung dari pesanan penjualan yang stoknya keluar pada periode ini; retur tidak dikurangkan.',
        ];
    }
}
