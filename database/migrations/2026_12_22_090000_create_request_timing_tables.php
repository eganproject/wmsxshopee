<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ringkasan per route per hari; satu baris di-upsert tiap request.
        Schema::create('page_timing_stats', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('route', 120);
            $table->unsignedInteger('hits')->default(0);
            $table->unsignedInteger('slow_hits')->default(0);
            $table->unsignedBigInteger('total_ms')->default(0);
            $table->unsignedInteger('max_ms')->default(0);
            $table->unsignedBigInteger('total_db_ms')->default(0);
            $table->unsignedBigInteger('total_queries')->default(0);
            $table->unique(['day', 'route']);
        });

        // Request yang melewati batas lambat, lengkap dengan URL-nya.
        Schema::create('slow_requests', function (Blueprint $table) {
            $table->id();
            $table->string('route', 120)->index();
            $table->string('method', 10);
            $table->string('url', 1000);
            $table->unsignedInteger('duration_ms');
            $table->unsignedInteger('db_ms')->default(0);
            $table->unsignedInteger('query_count')->default(0);
            $table->unsignedSmallInteger('memory_mb')->default(0);
            $table->unsignedSmallInteger('status_code')->default(200);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slow_requests');
        Schema::dropIfExists('page_timing_stats');
    }
};
