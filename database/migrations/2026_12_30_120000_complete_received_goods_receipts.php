<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Status akhir Penerimaan Barang disamakan jadi Selesai untuk semua gudang (keputusan Ega
 * 2026-12-30). Dokumen lama berstatus Diterima (gudang naik rak langsung) ikut jadi Selesai;
 * waktu selesai = waktu diterima karena barang langsung masuk bin.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('goods_receipts')->where('status', 'received')->update([
            'status' => 'completed',
            'completed_at' => DB::raw('received_at'),
        ]);
    }

    public function down(): void
    {
        // Dokumen gudang naik rak langsung kembali ke Diterima (yang putaway terpisah tetap Selesai).
        DB::table('goods_receipts')->where('status', 'completed')
            ->where(fn ($q) => $q->whereNull('receiving_putaway')->orWhere('receiving_putaway', '<>', 'staged'))
            ->update(['status' => 'received', 'completed_at' => null]);
    }
};
