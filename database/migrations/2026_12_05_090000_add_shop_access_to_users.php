<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Akses toko marketplace per user, melengkapi akses gudang. User lama
     * otomatis tetap melihat semua toko (all_shops = true) agar tidak ada
     * yang kehilangan akses setelah update.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('all_shops')->default(true)->after('all_warehouses');
        });

        Schema::create('user_shops', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 20);
            $table->unsignedBigInteger('shop_id');
            $table->primary(['user_id', 'platform', 'shop_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_shops');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('all_shops');
        });
    }
};
