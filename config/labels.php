<?php

/*
 * Ukuran kertas label yang bisa dipilih saat mencetak.
 *
 * - Roll thermal: satu label per halaman, ukuran halaman = ukuran label
 *   (atur ukuran kertas yang sama di driver printer thermal).
 * - Lembar A4: label disusun dalam grid kolom × baris, sesuai kertas label
 *   stiker A4 yang umum dijual (atur skala cetak 100% / "Actual size").
 * - Kertas A6 (kertas resi thermal 105 × 148 mm): beberapa label per lembar
 *   dengan garis potong putus-putus, lalu digunting per kode lokasi
 *   ('cut' => true mencetak garis bantunya).
 *
 * Semua ukuran dalam milimeter.
 */
return [
    'sizes' => [
        'thermal-50x30' => [
            'label' => 'Thermal 50 × 30 mm',
            'group' => 'Roll thermal',
            'width' => 50, 'height' => 30,
        ],
        'thermal-40x30' => [
            'label' => 'Thermal 40 × 30 mm',
            'group' => 'Roll thermal',
            'width' => 40, 'height' => 30,
        ],
        'thermal-60x40' => [
            'label' => 'Thermal 60 × 40 mm',
            'group' => 'Roll thermal',
            'width' => 60, 'height' => 40,
        ],
        'thermal-100x50' => [
            'label' => 'Thermal 100 × 50 mm',
            'group' => 'Roll thermal',
            'width' => 100, 'height' => 50,
        ],
        'a4-24' => [
            'label' => 'A4 · 24 label (70 × 37 mm)',
            'group' => 'Lembar A4',
            'width' => 70, 'height' => 37,
            'sheet' => ['paper' => 'A4', 'width' => 210, 'height' => 297, 'columns' => 3, 'rows' => 8, 'margin_top' => 0.5, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0],
        ],
        'a4-40' => [
            'label' => 'A4 · 40 label (52,5 × 29,7 mm)',
            'group' => 'Lembar A4',
            'width' => 52.5, 'height' => 29.7,
            'sheet' => ['paper' => 'A4', 'width' => 210, 'height' => 297, 'columns' => 4, 'rows' => 10, 'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0],
        ],
        'a4-65' => [
            'label' => 'A4 · 65 label (38,1 × 21,2 mm)',
            'group' => 'Lembar A4',
            'width' => 38.1, 'height' => 21.2,
            'sheet' => ['paper' => 'A4', 'width' => 210, 'height' => 297, 'columns' => 5, 'rows' => 13, 'margin_top' => 10.7, 'margin_left' => 4.7, 'gap_x' => 2.5, 'gap_y' => 0],
        ],
        'a6-2' => [
            'label' => 'A6 · 2 label (105 × 74 mm)',
            'group' => 'Kertas A6 (resi), digunting',
            'width' => 105, 'height' => 74,
            'sheet' => ['paper' => 'A6', 'cut' => true, 'width' => 105, 'height' => 148, 'columns' => 1, 'rows' => 2, 'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0],
        ],
        'a6-4' => [
            'label' => 'A6 · 4 label (52,5 × 74 mm)',
            'group' => 'Kertas A6 (resi), digunting',
            'width' => 52.5, 'height' => 74,
            'sheet' => ['paper' => 'A6', 'cut' => true, 'width' => 105, 'height' => 148, 'columns' => 2, 'rows' => 2, 'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0],
        ],
        'a6-6' => [
            'label' => 'A6 · 6 label (52,5 × 49,3 mm)',
            'group' => 'Kertas A6 (resi), digunting',
            'width' => 52.5, 'height' => 49.33,
            'sheet' => ['paper' => 'A6', 'cut' => true, 'width' => 105, 'height' => 148, 'columns' => 2, 'rows' => 3, 'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0],
        ],
        'a6-8' => [
            'label' => 'A6 · 8 label (52,5 × 37 mm)',
            'group' => 'Kertas A6 (resi), digunting',
            'width' => 52.5, 'height' => 37,
            'sheet' => ['paper' => 'A6', 'cut' => true, 'width' => 105, 'height' => 148, 'columns' => 2, 'rows' => 4, 'margin_top' => 0, 'margin_left' => 0, 'gap_x' => 0, 'gap_y' => 0],
        ],
    ],

    'default_size' => [
        'products' => 'thermal-50x30',
        'locations' => 'a6-6',
    ],

    // Pengaturan "Cetak Langsung" dari bilah pilihan di halaman Lokasi Bin:
    // tanpa mampir ke halaman pengaturan, langsung lembar A6 berisi QR + kode lokasi.
    'quick_locations' => ['size' => 'a6-6', 'symbol' => 'qr', 'show_path' => 1, 'qr_link' => 1],

    // Batas jumlah label sekali cetak, supaya browser tidak berat.
    'max_labels' => 2000,
];
