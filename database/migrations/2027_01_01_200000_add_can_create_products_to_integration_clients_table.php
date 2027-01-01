<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_clients', function (Blueprint $table) {
            // Kunci yang sudah ada tetap hanya membaca sampai izinnya dinyalakan.
            $table->boolean('can_create_products')->default(false)->after('shops');
        });
    }

    public function down(): void
    {
        Schema::table('integration_clients', fn (Blueprint $table) => $table->dropColumn('can_create_products'));
    }
};
