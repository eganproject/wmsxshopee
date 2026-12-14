<?php

namespace App\Support;

use App\Models\WarehouseZone;
use Illuminate\Support\Facades\DB;

/**
 * Aturan hapus zona: zona boleh dihapus beserta rak dan bin kosong di dalamnya,
 * selama tidak ada bin yang berisi stok / punya riwayat stok, dipakai sebagai
 * lokasi tetap SKU, atau dirujuk dokumen. Tanpa pemeriksaan ini penghapusan
 * berhenti di error foreign key yang tidak bisa dibaca pengguna.
 */
class ZoneDeletion
{
    /** Tabel dokumen yang merujuk bin, beserta kolom dan nama yang dipahami pengguna. */
    private const DOCUMENT_REFERENCES = [
        'goods_receipt_items' => [['warehouse_location_id'], 'Penerimaan Barang'],
        'sales_order_picks' => [['warehouse_location_id'], 'pesanan'],
        'sales_return_items' => [['warehouse_location_id'], 'Retur Penjualan'],
        'stock_movement_items' => [['from_location_id', 'to_location_id'], 'Mutasi Stok'],
        'stock_adjustment_items' => [['warehouse_location_id'], 'Penyesuaian Stok'],
        'stock_count_items' => [['warehouse_location_id', 'target_location_id'], 'Stock Opname'],
        'warehouse_transfer_items' => [['from_location_id', 'to_location_id'], 'Transfer Gudang'],
        'damaged_document_items' => [['from_location_id', 'to_location_id'], 'Barang Rusak'],
    ];

    /** Alasan zona tidak bisa dihapus, atau null bila aman dihapus. */
    public static function blocker(WarehouseZone $zone): ?string
    {
        $counts = DB::table('stock_counts')->where('warehouse_zone_id', $zone->id)->count();
        if ($counts > 0) {
            return "dipakai {$counts} dokumen Stock Opname";
        }

        $binIds = DB::table('warehouse_locations')
            ->whereIn('warehouse_rack_id', fn ($q) => $q->select('id')->from('warehouse_racks')->where('warehouse_zone_id', $zone->id))
            ->pluck('id');

        if ($binIds->isEmpty()) {
            return null;
        }

        if ($n = DB::table('stocks')->whereIn('warehouse_location_id', $binIds)->where('qty', '!=', 0)->distinct()->count('warehouse_location_id')) {
            return "{$n} bin masih berisi stok";
        }

        if ($n = DB::table('stock_ledgers')->whereIn('warehouse_location_id', $binIds)->distinct()->count('warehouse_location_id')) {
            return "{$n} bin sudah punya riwayat stok (nonaktifkan saja)";
        }

        $fixed = DB::table('warehouse_variant_locations')->whereIn('warehouse_location_id', $binIds)->distinct()->count('warehouse_location_id')
            + DB::table('warehouse_variant_settings')->whereIn('default_location_id', $binIds)->distinct()->count('default_location_id');
        if ($fixed > 0) {
            return "{$fixed} bin dipakai sebagai lokasi tetap SKU";
        }

        foreach (self::DOCUMENT_REFERENCES as $table => [$columns, $label]) {
            $query = DB::table($table)->where(function ($q) use ($columns, $binIds) {
                foreach ($columns as $column) {
                    $q->orWhereIn($column, $binIds);
                }
            });

            if ($n = $query->count()) {
                return "bin-nya dipakai {$n} baris dokumen {$label}";
            }
        }

        return null;
    }

    /**
     * Menghapus zona beserta rak dan bin kosongnya. Panggil blocker() dulu;
     * mengembalikan jumlah rak dan bin yang ikut terhapus.
     *
     * @return array{racks: int, bins: int}
     */
    public static function delete(WarehouseZone $zone): array
    {
        return DB::transaction(function () use ($zone) {
            $rackIds = DB::table('warehouse_racks')->where('warehouse_zone_id', $zone->id)->pluck('id');
            $binIds = DB::table('warehouse_locations')->whereIn('warehouse_rack_id', $rackIds)->pluck('id');

            // Baris stok bersaldo nol tanpa riwayat tidak berarti apa-apa; ikut dibersihkan.
            DB::table('stocks')->whereIn('warehouse_location_id', $binIds)->delete();
            DB::table('warehouse_locations')->whereIn('id', $binIds)->delete();
            DB::table('warehouse_racks')->whereIn('id', $rackIds)->delete();

            $zone->delete();

            return ['racks' => $rackIds->count(), 'bins' => $binIds->count()];
        });
    }

    /** Keterangan singkat isi zona yang ikut terhapus, misalnya "beserta 2 rak dan 12 bin kosong". */
    public static function describe(array $deleted): string
    {
        $parts = array_filter([
            $deleted['racks'] ? "{$deleted['racks']} rak" : null,
            $deleted['bins'] ? "{$deleted['bins']} bin kosong" : null,
        ]);

        return $parts ? ' beserta '.implode(' dan ', $parts) : '';
    }
}
