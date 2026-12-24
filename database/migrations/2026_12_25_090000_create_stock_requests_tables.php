<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan Barang antar gudang (PB): gudang peminta mencatat SKU + jumlah yang
 * dibutuhkan dari gudang pemasok. Pengiriman tetap memakai Transfer Antar Gudang:
 * tiap baris transfer boleh menunjuk baris permintaan yang dipenuhinya, jadi satu
 * permintaan bisa dikirim bertahap dan satu transfer bisa memenuhi beberapa permintaan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('status', 20)->default('requested');
            // Gudang pemasok (yang mengirim) dan gudang peminta (yang menerima).
            $table->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->date('request_date');
            $table->date('needed_by')->nullable();
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'from_warehouse_id']);
            $table->index(['status', 'to_warehouse_id']);
        });

        Schema::create('stock_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty_requested');
            // Ringkasan dari baris transfer yang menunjuk baris ini (transfer batal tidak dihitung).
            $table->unsignedInteger('qty_sent')->default(0);
            $table->unsignedInteger('qty_received')->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            $table->foreignId('stock_request_item_id')->nullable()->after('carton_id')->constrained('stock_request_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_request_item_id');
        });
        Schema::dropIfExists('stock_request_items');
        Schema::dropIfExists('stock_requests');
    }
};
