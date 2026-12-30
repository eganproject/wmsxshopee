<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transfer ke gudang dengan putaway terpisah lewat Area Terima: baris transfer menghitung
 * pcs yang sudah naik rak (qty_putaway), transfer berstatus Menunggu Putaway lalu Selesai,
 * dan koli yang dibuat / tiba lewat transfer menunjuk baris transfernya.
 * Status lama "Diterima" disamakan jadi "Selesai" (satu status akhir, seperti Penerimaan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            $table->unsignedInteger('qty_putaway')->default(0)->after('received_qty');
        });
        Schema::table('warehouse_transfers', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('received_at');
        });
        Schema::table('cartons', function (Blueprint $table) {
            $table->foreignId('warehouse_transfer_item_id')->nullable()->after('warehouse_transfer_id')->constrained('warehouse_transfer_items')->nullOnDelete();
        });

        DB::table('warehouse_transfers')->where('status', 'received')->update(['status' => 'completed', 'completed_at' => DB::raw('received_at')]);
    }

    public function down(): void
    {
        DB::table('warehouse_transfers')->where('status', 'completed')->update(['status' => 'received']);

        Schema::table('cartons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_transfer_item_id');
        });
        Schema::table('warehouse_transfers', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            $table->dropColumn('qty_putaway');
        });
    }
};
