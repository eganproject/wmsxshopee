<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Omset dan dana diterima per varian untuk laporan stok.
 *
 * Omset = harga jual × jumlah dari pesanan penjualan yang stoknya keluar (mutasi
 * Barang Keluar dengan referensi nomor pesanan) pada periode yang diminta. Harga
 * diambil apa adanya dari baris pesanan: Shopee harga setelah diskon produk,
 * TikTok sale_price, pesanan manual harga yang diinput. Belum dipotong ongkir,
 * voucher, atau biaya marketplace. Barang Keluar Manual (kind = outbound) bukan
 * penjualan, jadi tidak dihitung.
 *
 * Varian tidak punya harga sendiri, jadi harga paket dibagi ke isi paket sebanding
 * jumlah unitnya. Dana diterima penjual (escrow Shopee) tersimpan per pesanan dan
 * dibagi ke tiap varian sebanding porsi omsetnya di pesanan itu.
 */
class SalesRevenue
{
    /**
     * Satu baris per product_variant_id: revenue (omset), received (dana diterima
     * Shopee), unsettled (omset pesanan yang belum punya angka dana diterima).
     * $start inklusif, $end eksklusif (Y-m-d).
     */
    public static function perVariant(string $start, string $end, ?int $warehouseId = null): Builder
    {
        $bundleUnits = DB::table('sales_order_items')
            ->whereNotNull('sales_order_bundle_id')
            ->groupBy('sales_order_bundle_id')
            ->selectRaw('sales_order_bundle_id, SUM(qty) as units');

        // "* 1.0" supaya SQLite tidak membagi bulat; di MySQL decimal tetap decimal.
        $lines = DB::table('sales_order_items as i')
            ->leftJoin('sales_order_bundles as b', 'b.id', '=', 'i.sales_order_bundle_id')
            ->leftJoinSub($bundleUnits, 'bu', 'bu.sales_order_bundle_id', '=', 'i.sales_order_bundle_id')
            ->selectRaw('i.sales_order_id, i.product_variant_id,
                CASE WHEN i.sales_order_bundle_id IS NULL THEN i.qty * i.price
                     ELSE i.qty * 1.0 * b.qty * b.price / NULLIF(bu.units, 0) END as amount');

        $orderTotals = DB::query()->fromSub($lines, 'l')
            ->groupBy('l.sales_order_id')
            ->selectRaw('l.sales_order_id, SUM(l.amount) as amount');

        return DB::table('stock_movements as mv')
            ->join('sales_orders as so', 'so.number', '=', 'mv.reference')
            ->joinSub($lines, 'ln', 'ln.sales_order_id', '=', 'so.id')
            ->joinSub($orderTotals, 'ot', 'ot.sales_order_id', '=', 'so.id')
            ->where('mv.type', 'out')
            ->where('mv.movement_date', '>=', $start)
            ->where('mv.movement_date', '<', $end)
            ->where(fn ($q) => $q->whereNull('so.kind')->orWhere('so.kind', '<>', 'outbound'))
            ->when($warehouseId, fn ($q) => $q->where('mv.warehouse_id', $warehouseId))
            ->groupBy('ln.product_variant_id')
            ->selectRaw('ln.product_variant_id,
                COALESCE(SUM(ln.amount), 0) as revenue,
                COALESCE(SUM(CASE WHEN so.shopee_escrow_amount IS NULL OR ot.amount <= 0 THEN 0
                    ELSE ln.amount * 1.0 * so.shopee_escrow_amount / ot.amount END), 0) as received,
                COALESCE(SUM(CASE WHEN so.shopee_escrow_amount IS NULL THEN ln.amount ELSE 0 END), 0) as unsettled');
    }
}
