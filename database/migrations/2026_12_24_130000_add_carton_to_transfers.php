<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 4 penerimaan per gudang: koli utuh ikut Transfer Antar Gudang (kirim → Dikirim, terima → tiba di gudang tujuan). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            $table->foreignId('carton_id')->nullable()->after('to_location_id')->constrained('cartons')->nullOnDelete();
        });
        Schema::table('cartons', function (Blueprint $table) {
            // Transfer yang sedang membawa koli ini (status Dikirim); dikosongkan saat tiba / batal.
            $table->foreignId('warehouse_transfer_id')->nullable()->after('goods_receipt_item_id')->constrained('warehouse_transfers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cartons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_transfer_id');
        });
        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('carton_id');
        });
    }
};
