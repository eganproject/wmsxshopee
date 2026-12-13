<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Checklist Penataan Fast/Slow (centang per SKU) diganti menu Rapikan Gudang yang
 * membaca posisi stok sebenarnya, jadi tabel centangnya tidak dipakai lagi.
 * Tanda area zona (warehouse_zones.moving_area) tetap dipakai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('moving_placements');
    }

    public function down(): void
    {
        // Tabel lama tidak dibuat ulang; centang bisa dibuat lagi lewat migrasi 2026_12_13_090000 bila perlu.
    }
};
