<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            // Kunci asli tidak disimpan: hanya sha256 untuk mencocokkan & awalannya untuk dikenali.
            $table->string('key_hash', 64)->unique();
            $table->string('key_prefix', 16);
            // Toko yang boleh diakses, cth. ["shopee:123456", "tiktok:7495..."] (ID toko di marketplace).
            $table->json('shops');
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_clients');
    }
};
