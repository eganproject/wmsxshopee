<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Setelan "satuan penerimaan pcs/koli" per gudang dihapus: semua gudang memakai satu form,
 * dan tiap baris penerimaan bisa diisi pcs atau koli × isi. Snapshot per dokumen
 * (goods_receipts.receiving_unit, goods_receipt_items.unit) tetap ada sebagai riwayat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn('receiving_unit');
        });
    }

    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('receiving_unit', 10)->default('pcs')->after('supply_stock_percent');
        });
    }
};
