<?php

namespace App\Support;

use App\Models\User;

/**
 * Daftar laporan yang dikumpulkan di halaman Laporan (satu menu di sidebar).
 * Dipakai oleh halaman Laporan, tab antar laporan (x-reports.tabs) dan pencarian global.
 * Semua laporan memakai permission reports.view (middleware grup route).
 */
class ReportsMenu
{
    /**
     * @return array<int, array{heading: string, items: array<int, array<string, mixed>>}>
     */
    public static function groups(): array
    {
        return [
            [
                'heading' => 'Posisi Stok',
                'items' => [
                    ['label' => 'Stok per Lokasi', 'description' => 'Saldo stok per gudang, zona, rak dan bin, termasuk stok yang belum punya bin.', 'route' => 'reports.stock-locations', 'slug' => 'stok-per-lokasi', 'icon' => 'heroicon-o-map-pin', 'keywords' => 'bin rak zona'],
                    ['label' => 'Saldo per Tanggal', 'description' => 'Saldo stok tiap SKU pada tanggal tertentu, dihitung mundur dari kartu stok.', 'route' => 'reports.balance', 'slug' => 'saldo-per-tanggal', 'icon' => 'heroicon-o-calendar-days', 'keywords' => 'histori mundur'],
                ],
            ],
            [
                'heading' => 'Pergerakan',
                'items' => [
                    ['label' => 'Pergerakan Barang', 'description' => 'Barang masuk, keluar dan transfer per periode.', 'route' => 'reports.movements', 'slug' => 'pergerakan-barang', 'icon' => 'heroicon-o-presentation-chart-line', 'keywords' => 'masuk keluar periode'],
                    ['label' => 'Fast / Slow Moving', 'description' => 'Peringkat SKU berdasarkan kecepatan perputaran penjualan.', 'route' => 'reports.moving', 'slug' => 'fast-slow-moving', 'icon' => 'heroicon-o-bolt', 'keywords' => 'laris lambat perputaran'],
                ],
            ],
            [
                'heading' => 'Perencanaan',
                'items' => [
                    ['label' => 'Stok Minimum', 'description' => 'SKU yang stok tersedianya sudah di bawah stok minimum gudang.', 'route' => 'reports.min-stock', 'slug' => 'stok-minimum', 'icon' => 'heroicon-o-bell-alert', 'keywords' => 'menipis reorder'],
                    ['label' => 'Saran Pembelian', 'description' => 'Usulan jumlah pembelian ke supplier berdasarkan laju penjualan dan stok minimum.', 'route' => 'reports.reorder', 'slug' => 'saran-pembelian', 'icon' => 'heroicon-o-shopping-bag', 'keywords' => 'po supplier restock'],
                    ['label' => 'Prakiraan Stok Habis', 'description' => 'Perkiraan tanggal stok habis dari rata-rata penjualan harian.', 'route' => 'reports.runout', 'slug' => 'prakiraan-stok-habis', 'icon' => 'heroicon-o-clock', 'keywords' => 'forecast habis'],
                    ['label' => 'Barang Hilang', 'description' => 'Selisih minus dari opname dan penyesuaian stok yang dicatat sebagai barang hilang.', 'route' => 'reports.lost-items', 'slug' => 'barang-hilang', 'icon' => 'heroicon-o-question-mark-circle', 'keywords' => 'selisih opname'],
                ],
            ],
            [
                'heading' => 'Operasional Gudang',
                'items' => [
                    ['label' => 'Pemenuhan Permintaan Barang', 'description' => 'Permintaan Barang antar gudang per SKU: diminta, dikirim, diterima, sisa, keterlambatan dan lama pemenuhan.', 'route' => 'reports.request-fulfillment', 'slug' => 'pemenuhan-permintaan', 'icon' => 'heroicon-o-clipboard-document-list', 'keywords' => 'pb permintaan transfer terlambat sisa'],
                    ['label' => 'Antrean Penerimaan', 'description' => 'Penerimaan yang menunggu persetujuan atau putaway dari Area Terima, lama menunggu, dan rata-rata lama putaway.', 'route' => 'reports.receiving-queue', 'slug' => 'antrean-penerimaan', 'icon' => 'heroicon-o-inbox-stack', 'keywords' => 'putaway area terima persetujuan gr'],
                    ['label' => 'Koli per SKU', 'description' => 'Koli utuh, dibuka dan menunggu putaway per SKU & gudang, pcs dalam koli dibanding stok fisik.', 'route' => 'reports.cartons', 'slug' => 'koli-per-sku', 'icon' => 'heroicon-o-archive-box', 'keywords' => 'koli karton dus utuh dibuka'],
                    ['label' => 'Hasil Rework', 'description' => 'Dokumen Rework / Rakit yang disetujui: bahan rusak diolah, hasil bagus, sisa disimpan, dibuang dan rasio hasil.', 'route' => 'reports.rework', 'slug' => 'hasil-rework', 'icon' => 'heroicon-o-puzzle-piece', 'keywords' => 'rework rakit rusak sisa bahan'],
                ],
            ],
        ];
    }

    /**
     * Semua laporan rata, urut sesuai grup (untuk tab antar laporan).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(): array
    {
        return collect(self::groups())->flatMap(fn ($group) => $group['items'])->values()->all();
    }

    /**
     * Grup yang boleh dilihat user (semua laporan memakai reports.view).
     */
    public static function visibleGroups(?User $user): array
    {
        return $user?->can('reports.view') ? self::groups() : [];
    }
}
