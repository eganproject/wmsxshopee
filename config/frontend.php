<?php

/*
|--------------------------------------------------------------------------
| Frontend Next.js (migrasi bertahap)
|--------------------------------------------------------------------------
|
| Halaman baru dilayani aplikasi Next.js di folder frontend/ lewat awalan URL
| "path" (nginx meneruskan /app/* ke proses Node). Selama "enabled" false,
| menu tetap mengarah ke halaman Blade dan tidak ada tautan ke /app, jadi
| server yang belum menjalankan Node tidak terpengaruh.
|
*/

return [

    'enabled' => (bool) env('NEXT_FRONTEND', false),

    // Awalan URL yang diteruskan nginx ke Next.js (basePath di frontend/next.config.ts).
    'path' => rtrim(env('NEXT_FRONTEND_PATH', '/app'), '/'),

    // Route Blade yang sudah punya versi Next.js: nama route => path di bawah "path".
    // Hanya dipakai bila enabled; menu, /api/me dan tautan di API mengarahkan ke sini.
    // Placeholder {nama} diisi dari parameter route (App\Support\Frontend::url).
    'pages' => env('NEXT_FRONTEND', false) ? [
        'dashboard' => '',
        'sales.orders.index' => '/pesanan',
        'sales.orders.show' => '/pesanan/{order}',
        'sales.qc.index' => '/qc',
        'sales.qc.show' => '/qc/{order}',
        'sales.qc.substitutions' => '/qc/substitusi',
        'sales.qc.manual' => '/qc/hitung-manual',
        'sales.qc.duplicates' => '/qc/scan-ganda',
        'sales.qc.exempt' => '/qc/tanpa-scan',
        'inventory.stocks.index' => '/inventori/stok',
        'inventory.stock-card.index' => '/inventori/kartu-stok',
        'inventory.movements.index' => '/inventori/mutasi',
        'inventory.movements.show' => '/inventori/mutasi/{movement}',
    ] : [],
];
