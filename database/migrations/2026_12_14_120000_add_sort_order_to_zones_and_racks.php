<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Urutan jalur jalan di gudang: picking list diurutkan zona → rak → level → posisi
 * memakai nomor urut ini, bukan kode sebagai teks. Kosong = urut menurut kode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_zones', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->nullable()->after('type');
        });

        Schema::table('warehouse_racks', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->nullable()->after('levels');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_zones', fn (Blueprint $table) => $table->dropColumn('sort_order'));
        Schema::table('warehouse_racks', fn (Blueprint $table) => $table->dropColumn('sort_order'));
    }
};
