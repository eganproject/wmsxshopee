<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Retur 3 tahap: Barang Datang (qty_received dicatat saat scan) → Sudah Dicek (kondisi per barang:
     * layak jual / kemasan rusak / rusak / hilang, inspected_by) → Selesai (finalisasi: stok berubah, received_by).
     * Kemasan rusak ikut masuk Stok Rusak saat finalisasi (keputusan Ega 2026-12-30).
     */
    public function up(): void
    {
        Schema::table('sales_return_items', function (Blueprint $table) {
            $table->unsignedInteger('qty_received')->default(0)->after('product_variant_id');
            $table->unsignedInteger('qty_packaging_damaged')->default(0)->after('qty_good');
            // Alasan baru wajib saat inspeksi; saat barang datang (tahap 1) boleh kosong dulu.
            $table->string('reason', 30)->nullable()->change();
        });

        Schema::table('sales_returns', function (Blueprint $table) {
            $table->foreignId('inspected_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
            $table->timestamp('inspected_at')->nullable()->after('inspected_by');
        });

        // Baris lama: jumlah yang datang = layak jual + rusak (hilang memang tidak datang).
        DB::table('sales_return_items')->update(['qty_received' => DB::raw('qty_good + qty_damaged')]);
        // Retur yang sudah diterima sebelum tahap inspeksi ada dianggap sudah dicek saat diterima.
        DB::table('sales_returns')->where('status', 'received')->update(['inspected_by' => DB::raw('received_by'), 'inspected_at' => DB::raw('received_at')]);
    }

    public function down(): void
    {
        Schema::table('sales_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inspected_by');
            $table->dropColumn('inspected_at');
        });

        Schema::table('sales_return_items', function (Blueprint $table) {
            $table->dropColumn(['qty_received', 'qty_packaging_damaged']);
            $table->string('reason', 30)->nullable(false)->change();
        });
    }
};
