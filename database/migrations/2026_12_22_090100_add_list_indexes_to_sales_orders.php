<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks untuk filter yang paling sering dipakai daftar pesanan & dashboard:
 * rentang tanggal pesanan tanpa tab status (tab "Semua"), rekap resi harian
 * (shipped_at) dan hitungan per gudang per status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->index('order_date');
            $table->index('shipped_at');
            $table->index(['warehouse_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropIndex(['order_date']);
            $table->dropIndex(['shipped_at']);
            $table->dropIndex(['warehouse_id', 'status']);
        });
    }
};
