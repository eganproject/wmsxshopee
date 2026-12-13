<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penataan barang fast/slow moving: zona bisa ditandai sebagai area fast atau
 * slow moving, dan tiap SKU per gudang dicentang bila sudah dipindah ke area
 * yang sesuai kelasnya (checklist di aplikasi Android).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_zones', function (Blueprint $table) {
            // fast | slow | dead | null (zona biasa, tidak ikut penataan).
            $table->string('moving_area', 10)->nullable()->after('type');
        });

        Schema::create('moving_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            // Kelas SKU (fast/medium/slow/dead) dan area tujuan (fast/slow/dead) saat dicentang.
            $table->string('moving_class', 10);
            $table->string('area', 10);
            $table->foreignId('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('placed_at');
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['warehouse_id', 'product_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moving_placements');
        Schema::table('warehouse_zones', function (Blueprint $table) {
            $table->dropColumn('moving_area');
        });
    }
};
