<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Koli berlabel (tahap 2 penerimaan per gudang):
 * - warehouses.carton_label: 'none' (koli hanya dihitung), 'print' (Optima mencetak QR),
 *   'scan' (petugas scan QR yang sudah ada dari pengirim / sistem lama).
 * - warehouses.carton_storage: 'pcs' (koli dibuka, pcs ke bin) atau 'whole' (koli utuh di rak,
 *   dilacak per koli).
 * - goods_receipts: salinan kedua setelan saat dokumen dibuat.
 * - goods_receipt_items.carton_codes: kode QR tiap koli (mode scan), sejajar carton_qtys.
 * - cartons: satu baris per koli fisik (kode unik, SKU, isi awal & sekarang, gudang, bin, status).
 * - carton_events: riwayat tiap koli (diterima, naik rak, diambil sebagian, dipindah, dst.).
 * Stok tetap dihitung pcs di tabel stocks; koli hanya lapisan pelacakan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('carton_label', 10)->default('none')->after('receiving_unit');
            $table->string('carton_storage', 10)->default('pcs')->after('carton_label');
        });

        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->string('carton_label', 10)->default('none')->after('receiving_unit');
            $table->string('carton_storage', 10)->default('pcs')->after('carton_label');
        });

        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->json('carton_codes')->nullable()->after('carton_qtys');
        });

        Schema::create('cartons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_receipt_item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('qty_initial')->default(0);
            $table->unsignedInteger('qty_current')->default(0);
            $table->string('status', 20)->default('stored');
            $table->string('source', 20)->default('receipt');
            $table->string('reference', 60)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'status']);
            $table->index(['product_variant_id', 'warehouse_id']);
        });

        Schema::create('carton_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carton_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->integer('qty_delta')->default(0);
            $table->unsignedInteger('qty_after')->default(0);
            $table->foreignId('from_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->string('reference', 60)->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['carton_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carton_events');
        Schema::dropIfExists('cartons');
        Schema::table('goods_receipt_items', fn (Blueprint $table) => $table->dropColumn('carton_codes'));
        Schema::table('goods_receipts', fn (Blueprint $table) => $table->dropColumn(['carton_label', 'carton_storage']));
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropColumn(['carton_label', 'carton_storage']));
    }
};
