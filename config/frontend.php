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
        'inventory.movements.create' => '/inventori/mutasi/baru',
        'inventory.sku-settings.index' => '/inventori/sku-gudang',
        'marketplace.shops' => '/marketplace/toko',
        'marketplace.products' => '/marketplace/status-produk',
        'marketplace.sync-logs' => '/marketplace/riwayat-sinkron',
        'shopee.mappings.index' => '/marketplace/pemetaan/shopee/{shop}',
        'tiktok.mappings.index' => '/marketplace/pemetaan/tiktok/{shop}',
        'marketplace.channel-products' => '/marketplace/produk-channel',
        'marketplace.copy-products.index' => '/marketplace/salin-produk',
        'marketplace.copy-products.show' => '/marketplace/salin-produk/{copy}',
        'marketplace.settings' => '/pengaturan/marketplace',
        'settings' => '/pengaturan',
        'profile.edit' => '/pengaturan/profil',
        'admin.activity.index' => '/pengaturan/aktivitas',
        'admin.performance.index' => '/pengaturan/performa',
        'admin.backups.index' => '/pengaturan/backup',
        'admin.users.index' => '/pengaturan/pengguna',
        'admin.users.create' => '/pengaturan/pengguna/baru',
        'admin.users.edit' => '/pengaturan/pengguna/{user}/edit',
        'admin.roles.index' => '/pengaturan/role',
        'admin.roles.create' => '/pengaturan/role/baru',
        'admin.roles.edit' => '/pengaturan/role/{role}/edit',
        'reports.index' => '/laporan',
        'reports.stock-locations' => '/laporan/stok-per-lokasi',
        'reports.balance' => '/laporan/saldo-per-tanggal',
        'reports.movements' => '/laporan/pergerakan-barang',
        'reports.moving' => '/laporan/fast-slow-moving',
        'reports.min-stock' => '/laporan/stok-minimum',
        'reports.reorder' => '/laporan/saran-pembelian',
        'reports.runout' => '/laporan/prakiraan-stok-habis',
        'reports.lost-items' => '/laporan/barang-hilang',
        'inventory.counts.index' => '/inventori/opname',
        'inventory.counts.create' => '/inventori/opname/baru',
        'inventory.counts.show' => '/inventori/opname/{count}',
        'inventory.receipts.index' => '/inventori/penerimaan',
        'inventory.receipts.create' => '/inventori/penerimaan/baru',
        'inventory.receipts.show' => '/inventori/penerimaan/{receipt}',
        'inventory.receipts.edit' => '/inventori/penerimaan/{receipt}/edit',
        'inventory.transfers.index' => '/inventori/transfer',
        'inventory.transfers.create' => '/inventori/transfer/baru',
        'inventory.transfers.show' => '/inventori/transfer/{transfer}',
        'inventory.adjustments.index' => '/inventori/penyesuaian',
        'inventory.adjustments.create' => '/inventori/penyesuaian/baru',
        'inventory.adjustments.show' => '/inventori/penyesuaian/{adjustment}',
        'inventory.adjustments.edit' => '/inventori/penyesuaian/{adjustment}/edit',
        'inventory.damaged.index' => '/inventori/stok-rusak',
        'inventory.damaged.ledger' => '/inventori/stok-rusak/kartu',
        'inventory.damaged.documents.index' => '/inventori/stok-rusak/dokumen',
        'inventory.damaged.documents.create' => '/inventori/stok-rusak/dokumen/baru',
        'inventory.damaged.documents.show' => '/inventori/stok-rusak/dokumen/{document}',
        'inventory.damaged.documents.edit' => '/inventori/stok-rusak/dokumen/{document}/edit',
        'master.products.index' => '/master/produk',
        'master.products.create' => '/master/produk/baru',
        'master.products.edit' => '/master/produk/{product}/edit',
        'master.bundles.index' => '/master/produk/paket',
        'master.bundles.create' => '/master/produk/paket/baru',
        'master.bundles.edit' => '/master/produk/paket/{bundle}/edit',
        'master.units.index' => '/master/produk/satuan',
        'master.units.create' => '/master/produk/satuan/baru',
        'master.units.edit' => '/master/produk/satuan/{unit}/edit',
        'master.warehouses.index' => '/master/gudang',
        'master.warehouses.create' => '/master/gudang/baru',
        'master.warehouses.edit' => '/master/gudang/{warehouse}/edit',
        'master.zones.index' => '/master/gudang/zona',
        'master.zones.create' => '/master/gudang/zona/baru',
        'master.zones.edit' => '/master/gudang/zona/{zone}/edit',
        'master.racks.index' => '/master/gudang/rak',
        'master.racks.create' => '/master/gudang/rak/baru',
        'master.racks.edit' => '/master/gudang/rak/{rack}/edit',
        'master.locations.index' => '/master/gudang/lokasi',
        'master.locations.create' => '/master/gudang/lokasi/baru',
        'master.locations.edit' => '/master/gudang/lokasi/{location}/edit',
        'master.suppliers.index' => '/master/supplier',
        'master.suppliers.create' => '/master/supplier/baru',
        'master.suppliers.edit' => '/master/supplier/{supplier}/edit',
        'master.couriers.index' => '/master/kurir',
        'master.couriers.create' => '/master/kurir/baru',
        'master.couriers.edit' => '/master/kurir/{courier}/edit',
    ] : [],
];
