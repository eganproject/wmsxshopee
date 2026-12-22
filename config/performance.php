<?php

/*
|--------------------------------------------------------------------------
| Pengukuran performa halaman
|--------------------------------------------------------------------------
|
| Setiap request halaman (setelah login) dicatat ringkasannya per route per
| hari: jumlah, rata-rata, maksimum, jumlah query. Request yang lebih lama
| dari batas "slow_ms" juga dicatat satu per satu lengkap dengan URL-nya,
| supaya halaman yang lambat ketahuan sebelum memutuskan apa yang diubah.
|
*/

return [

    // Matikan sementara dengan PERF_TIMING=false (misalnya saat migrasi besar).
    'enabled' => env('PERF_TIMING', true),

    // Request lebih lama dari ini (milidetik) dicatat sebagai request lambat.
    'slow_ms' => (int) env('PERF_SLOW_MS', 800),

    // Lama simpan catatan request lambat (hari); ringkasan harian disimpan 2x lebih lama.
    'keep_days' => (int) env('PERF_KEEP_DAYS', 30),

    // Parameter URL yang nilainya disamarkan di daftar request lambat (isi pencarian bebas).
    'redact' => ['q', 'search', 'keyword', 'customer', 'phone', 'login', 'email'],

    // Route yang tidak dicatat: polling ringan yang jumlahnya besar dan tidak menarik.
    'exclude' => [
        'notifications.read',
        'scan-misses.store',
        'mobile.session',
        'mobile.version',
        'api.session',
    ],
];
