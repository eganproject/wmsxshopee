<?php

/*
|--------------------------------------------------------------------------
| Daftar Permission Aplikasi
|--------------------------------------------------------------------------
|
| Permission dikelompokkan per modul. Format nama: "{modul}.{aksi}".
| Setelah menambah modul / aksi baru, jalankan:
|
|   php artisan db:seed --class=PermissionSeeder
|
*/

return [

    'super_admin_role' => 'Super Admin',

    'modules' => [
        'dashboard' => [
            'label' => 'Dashboard',
            'icon' => 'heroicon-o-home',
            'actions' => [
                'view' => 'Lihat statistik dashboard',
            ],
        ],

        'warehouses' => [
            'label' => 'Master Gudang',
            'icon' => 'heroicon-o-building-office-2',
            'actions' => [
                'view' => 'Lihat gudang, zona, rak & lokasi',
                'create' => 'Tambah gudang, zona, rak & lokasi',
                'edit' => 'Ubah gudang, zona, rak & lokasi',
                'delete' => 'Hapus gudang, zona, rak & lokasi',
            ],
        ],

        'products' => [
            'label' => 'Master Produk',
            'icon' => 'heroicon-o-cube',
            'actions' => [
                'view' => 'Lihat produk, varian & satuan',
                'create' => 'Tambah produk & satuan',
                'edit' => 'Ubah produk, varian, gambar & satuan',
                'delete' => 'Hapus produk & satuan',
            ],
        ],

        'inventory' => [
            'label' => 'Stok',
            'icon' => 'heroicon-o-archive-box',
            'actions' => [
                'view' => 'Lihat stok serta tab Kartu Stok & Mutasi Stok',
                'create' => 'Catat transfer lokasi & impor stok awal',
                'placement' => 'Rapikan gudang: pindah barang antar rak dengan scan & saran penataan (aplikasi Android)',
                'fixed_location' => 'Set lokasi tetap SKU dengan scan (aplikasi Android)',
            ],
        ],

        'adjustments' => [
            'label' => 'Penyesuaian Stok',
            'icon' => 'heroicon-o-adjustments-horizontal',
            'actions' => [
                'view' => 'Lihat dokumen penyesuaian stok',
                'create' => 'Buat, ubah, ajukan & hapus draft penyesuaian',
                'approve' => 'Setujui / tolak penyesuaian (stok berubah)',
            ],
        ],

        'receipts' => [
            'label' => 'Penerimaan Barang',
            'icon' => 'heroicon-o-inbox-arrow-down',
            'actions' => [
                'view' => 'Lihat penerimaan barang',
                'create' => 'Buat & ubah draft penerimaan',
                'receive' => 'Konfirmasi diterima (stok masuk)',
                'approve' => 'Setujui / tolak penerimaan di gudang yang memakai persetujuan',
                'putaway' => 'Putaway: pindahkan barang dari Area Terima ke rak',
                'delete' => 'Hapus draft penerimaan',
            ],
        ],

        'requests' => [
            'label' => 'Permintaan Barang',
            'icon' => 'heroicon-o-clipboard-document-list',
            'actions' => [
                'view' => 'Lihat permintaan barang antar gudang',
                'create' => 'Buat, ubah & tutup permintaan barang (pengiriman memakai hak Transfer: Stok > Catat transfer)',
            ],
        ],

        'cartons' => [
            'label' => 'Koli',
            'icon' => 'heroicon-o-archive-box',
            'actions' => [
                'view' => 'Lihat daftar koli & halaman QR koli (isi, lokasi, riwayat)',
                'manage' => 'Ambil sebagian isi koli, pindah rak, cetak ulang label & impor koli lama',
            ],
        ],

        'damaged' => [
            'label' => 'Stok Rusak',
            'icon' => 'heroicon-o-exclamation-triangle',
            'actions' => [
                'view' => 'Lihat stok rusak, kartu stok rusak & dokumen barang rusak',
                'move' => 'Buat draft pindah stok baik ke stok rusak',
                'return' => 'Buat draft retur barang rusak ke supplier / pihak lain',
                'dispose' => 'Buat draft pemusnahan barang rusak',
                'repair' => 'Buat draft perbaikan (barang rusak kembali ke stok baik)',
                'assemble' => 'Buat draft rework / rakit barang rusak jadi barang bagus',
                'approve' => 'Setujui dokumen barang rusak (stok berubah)',
            ],
        ],

        'opname' => [
            'label' => 'Stock Opname',
            'icon' => 'heroicon-o-clipboard-document-check',
            'actions' => [
                'view' => 'Lihat & cetak lembar opname',
                'create' => 'Buat lembar & isi hasil hitung',
                'post' => 'Posting selisih opname ke stok',
                'delete' => 'Hapus lembar opname draft',
            ],
        ],

        'mobile' => [
            'label' => 'Aplikasi Android',
            'icon' => 'heroicon-o-device-phone-mobile',
            'actions' => [
                'access' => 'Download & login aplikasi Android Optima Gudang (menu di dalamnya tetap mengikuti hak akses lain)',
                'releases' => 'Upload versi APK baru, catatan update & atur update wajib',
            ],
        ],

        'reports' => [
            'label' => 'Laporan',
            'icon' => 'heroicon-o-chart-bar',
            'actions' => [
                'view' => 'Lihat & ekspor laporan stok',
            ],
        ],

        'sales' => [
            'label' => 'Pesanan Penjualan',
            'icon' => 'heroicon-o-shopping-cart',
            'actions' => [
                'view' => 'Lihat pesanan & cetak picking list',
                'create' => 'Buat, ubah & impor draft pesanan',
                'confirm' => 'Konfirmasi pesanan (cadangkan stok)',
                'fulfill' => 'Picking, QC scan, atur pickup / drop off, cetak resi & serah terima (stok keluar)',
                'skip_scan' => 'Kirim tanpa scan serah terima & cek pesanan terlewat QC',
                'qc_substitute' => 'Ganti SKU barang saat QC kemas (substitusi, wajib alasan)',
                'qc_manual_count' => 'Hitung manual barang QC tanpa scan (tombol + / − di aplikasi, wajib alasan, tercatat)',
                'qc_settings' => 'Atur daftar SKU tanpa scan QC',
                'cancel' => 'Batalkan pesanan',
                'delete' => 'Hapus draft pesanan',
                'income' => 'Lihat rincian pendapatan Shopee & pembayaran TikTok (harga, potongan & dana diterima)',
            ],
        ],

        'returns' => [
            'label' => 'Retur Penjualan',
            'icon' => 'heroicon-o-arrow-uturn-left',
            'actions' => [
                'view' => 'Lihat retur penjualan',
                'create' => 'Catat barang retur datang & ubah draft (tahap 1)',
                'receive' => 'Inspeksi retur: isi kondisi barang layak jual / kemasan rusak / rusak / hilang (tahap 2)',
                'finalize' => 'Finalisasi retur: layak jual masuk stok, rusak masuk Stok Rusak (tahap 3)',
                'delete' => 'Hapus draft retur',
            ],
        ],

        'suppliers' => [
            'label' => 'Master Supplier',
            'icon' => 'heroicon-o-building-storefront',
            'actions' => [
                'view' => 'Lihat daftar supplier',
                'create' => 'Tambah supplier',
                'edit' => 'Ubah data supplier',
                'delete' => 'Hapus supplier',
            ],
        ],

        'couriers' => [
            'label' => 'Master Kurir',
            'icon' => 'heroicon-o-truck',
            'actions' => [
                'view' => 'Lihat daftar kurir',
                'create' => 'Tambah kurir',
                'edit' => 'Ubah data kurir',
                'delete' => 'Hapus kurir',
            ],
        ],

        'users' => [
            'label' => 'Manajemen User',
            'icon' => 'heroicon-o-users',
            'actions' => [
                'view' => 'Lihat daftar user',
                'create' => 'Buat akun user',
                'edit' => 'Ubah data & hak akses user',
                'delete' => 'Hapus user',
            ],
        ],

        'roles' => [
            'label' => 'Role & Permission',
            'icon' => 'heroicon-o-shield-check',
            'actions' => [
                'view' => 'Lihat daftar role',
                'create' => 'Buat role',
                'edit' => 'Ubah role & permission',
                'delete' => 'Hapus role',
            ],
        ],

        'activity' => [
            'label' => 'Log Aktivitas',
            'icon' => 'heroicon-o-clock',
            'actions' => [
                'view' => 'Lihat log aktivitas semua user',
            ],
        ],

        'performance' => [
            'label' => 'Performa Halaman',
            'icon' => 'heroicon-o-bolt',
            'actions' => [
                'view' => 'Lihat waktu respons halaman & daftar request lambat',
            ],
        ],

        'backups' => [
            'label' => 'Backup Database',
            'icon' => 'heroicon-o-circle-stack',
            'actions' => [
                'view' => 'Lihat & unduh backup database',
                'create' => 'Buat backup sekarang',
                'delete' => 'Hapus file backup',
            ],
        ],

        'shopee' => [
            'label' => 'Integrasi Shopee',
            'icon' => 'heroicon-o-building-storefront',
            'actions' => [
                'view' => 'Lihat toko Shopee & pemetaan SKU',
                'settings' => 'Ubah Partner ID & Partner Key Shopee',
                'connect' => 'Hubungkan, perbarui token & hapus koneksi toko',
                'mapping' => 'Tarik produk & atur pemetaan SKU',
                'sync' => 'Sinkron pesanan, resi, stok & retur sekarang',
                'copy' => 'Salin produk dari satu toko Shopee ke toko Shopee lain',
            ],
        ],

        'tiktok' => [
            'label' => 'Integrasi TikTok Shop',
            'icon' => 'heroicon-o-musical-note',
            'actions' => [
                'view' => 'Lihat toko TikTok & pemetaan SKU',
                'settings' => 'Ubah App Key & App Secret TikTok',
                'connect' => 'Hubungkan, perbarui token & hapus koneksi toko TikTok',
                'mapping' => 'Tarik produk & atur pemetaan SKU TikTok',
                'sync' => 'Sinkron pesanan, retur & stok TikTok sekarang',
            ],
        ],
    ],

];
