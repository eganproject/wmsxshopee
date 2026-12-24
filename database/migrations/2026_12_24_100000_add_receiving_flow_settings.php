<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alur penerimaan per gudang (tahap 1):
 * - warehouses.receiving_unit: 'pcs' (satuan, seperti sekarang) atau 'carton' (per koli).
 * - warehouses.receiving_bin_required: baris penerimaan wajib punya lokasi bin.
 * - goods_receipts.receiving_unit: salinan setelan gudang saat dokumen dibuat.
 * - goods_receipt_items.unit / carton_qtys / loose_qty: rincian koli per baris;
 *   qty_received tetap total pcs (isi semua koli + pcs lepas).
 * Nilai bawaan = perilaku lama, jadi gudang yang ada tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('receiving_unit', 10)->default('pcs')->after('supply_stock_percent');
            $table->boolean('receiving_bin_required')->default(false)->after('receiving_unit');
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->string('receiving_unit', 10)->default('pcs')->after('warehouse_id');
        });

        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->string('unit', 10)->default('pcs')->after('warehouse_location_id');
            $table->json('carton_qtys')->nullable()->after('unit');
            $table->unsignedInteger('loose_qty')->default(0)->after('carton_qtys');
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipt_items', fn (Blueprint $table) => $table->dropColumn(['unit', 'carton_qtys', 'loose_qty']));
        Schema::table('goods_receipts', fn (Blueprint $table) => $table->dropColumn('receiving_unit'));
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropColumn(['receiving_unit', 'receiving_bin_required']));
    }
};
