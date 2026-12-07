<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salin produk antar toko Shopee: satu batch per permintaan (toko sumber, toko
 * tujuan, pilihan status tayang & stok awal) dan satu baris per produk yang
 * disalin beserta hasilnya (item_id baru di toko tujuan atau pesan gagal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shopee_product_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_shop_id')->constrained('shopee_shops')->cascadeOnDelete();
            $table->foreignId('target_shop_id')->constrained('shopee_shops')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('queued');
            // source = ikut status di toko sumber; NORMAL / UNLIST = paksa status itu.
            $table->string('item_status', 10)->default('source');
            // source = ikut stok toko sumber; zero = 0 (diisi Optima saat kirim stok).
            $table->string('stock_mode', 10)->default('source');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('succeeded')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shopee_product_copy_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('copy_id')->constrained('shopee_product_copies')->cascadeOnDelete();
            $table->unsignedBigInteger('item_id');
            $table->string('item_name')->nullable();
            $table->string('item_sku', 100)->nullable();
            $table->string('status', 10)->default('pending');
            $table->unsignedBigInteger('target_item_id')->nullable();
            $table->unsignedInteger('models_count')->default(0);
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['copy_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopee_product_copy_items');
        Schema::dropIfExists('shopee_product_copies');
    }
};
