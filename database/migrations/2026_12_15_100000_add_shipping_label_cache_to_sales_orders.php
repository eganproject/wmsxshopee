<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            // Label resi yang sudah disiapkan di latar belakang (PDF di disk lokal), supaya
            // Cetak Resi tinggal menggabungkan file tanpa menunggu Shopee/TikTok.
            $table->string('shipping_label_path')->nullable()->after('shipping_label_print_count');
            $table->timestamp('shipping_label_cached_at')->nullable()->after('shipping_label_path');
            // Nomor resi saat label disimpan; bila resi berubah, simpanan dianggap kedaluwarsa.
            $table->string('shipping_label_cached_for', 100)->nullable()->after('shipping_label_cached_at');
            $table->timestamp('shipping_label_queued_at')->nullable()->after('shipping_label_cached_for');
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn(['shipping_label_path', 'shipping_label_cached_at', 'shipping_label_cached_for', 'shipping_label_queued_at']);
        });
    }
};
