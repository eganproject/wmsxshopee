<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 3 penerimaan per gudang: putaway terpisah lewat Area Terima, persetujuan
 * sebelum stok masuk, dan setelan scan rak saat putaway. Semua kolom bernilai
 * bawaan = alur lama, jadi gudang yang ada tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('receiving_putaway', 10)->default('direct')->after('carton_storage');
            $table->boolean('receiving_approval')->default(false)->after('receiving_putaway');
            $table->string('putaway_rack_scan', 10)->default('optional')->after('receiving_approval');
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->string('receiving_putaway', 10)->default('direct')->after('carton_storage');
            $table->boolean('receiving_approval')->default(false)->after('receiving_putaway');
            $table->string('putaway_rack_scan', 10)->default('optional')->after('receiving_approval');
            $table->foreignId('submitted_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('submitted_by');
            $table->foreignId('approved_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('approval_note', 500)->nullable()->after('approved_at');
            $table->timestamp('completed_at')->nullable()->after('approval_note');
        });

        Schema::table('goods_receipt_items', function (Blueprint $table) {
            // Pcs yang sudah dipindah dari Area Terima ke rak (hanya gudang putaway terpisah).
            $table->unsignedInteger('qty_putaway')->default(0)->after('loose_qty');
        });

        Schema::table('warehouse_locations', function (Blueprint $table) {
            // Area Terima: lokasi sistem per gudang; stoknya tidak dipakai picking.
            $table->boolean('is_receiving')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_locations', fn (Blueprint $table) => $table->dropColumn('is_receiving'));
        Schema::table('goods_receipt_items', fn (Blueprint $table) => $table->dropColumn('qty_putaway'));
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['receiving_putaway', 'receiving_approval', 'putaway_rack_scan', 'submitted_at', 'approved_at', 'approval_note', 'completed_at']);
        });
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropColumn(['receiving_putaway', 'receiving_approval', 'putaway_rack_scan']));
    }
};
