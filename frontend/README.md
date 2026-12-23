# Frontend Optima (Next.js)

Tampilan baru Optima yang dibangun bertahap menggantikan halaman Blade. Dilayani di awalan URL
`/app` (basePath) oleh proses Node, sedangkan login, `/api/*`, halaman Blade yang belum pindah dan
halaman mobile `/m` tetap dilayani Laravel. Satu domain, satu cookie sesi (Laravel Sanctum mode SPA),
jadi tidak ada token yang disimpan di browser.

## Struktur

- `src/app/(app)/layout.tsx` – kerangka halaman: memanggil `/api/me` (profil, hak akses, menu) lalu
  merender sidebar + topbar (`src/components/app-shell.tsx`). Sesi habis → dialihkan ke halaman login
  Laravel dengan `?redirect=` kembali ke halaman semula.
- `src/app/(app)/page.tsx` – Dashboard (`/app`), data dari `/api/dashboard`.
- `src/app/(app)/pesanan/page.tsx` – daftar Pesanan (`/app/pesanan`), data dari `/api/sales/orders`; komponen di
  `src/components/orders/`. Aksi massal memanggil `/api/sales/...` dari browser (`src/lib/client-api.ts`,
  token CSRF dari cookie XSRF-TOKEN); form yang membuka tab baru (cetak resi, picking list) tetap POST ke route web
  Laravel dengan `_token` dari `/api/me`.
- `src/app/(app)/pesanan/[id]/page.tsx` – detail Pesanan (`/app/pesanan/{id}`), data dari `/api/sales/orders/{id}`
  (`App\Support\Sales\OrderDetail`); komponen di `src/components/order-detail/`. Aksi (konfirmasi, ke draft, batal,
  hapus, serahkan ke pembeli, kirim tanpa serah terima, tandai sudah dicek, petakan SKU) memanggil
  `/api/sales/orders/{id}/...`; halaman Picking, QC, Atur Pengiriman, Edit masih Blade. Tautan ke detail di API
  (`Frontend::url('sales.orders.show')`) mengarah ke sini saat `NEXT_FRONTEND=true`.
- `src/lib/api.ts` – pemanggil API di sisi server: meneruskan cookie sesi ke Laravel di alamat env
  `API_URL` (wajib; alamat publik instance, mis. `https://optisync.tech`). Sengaja tidak diambil dari header
  Host request supaya pengirim request tidak bisa mengarahkan server ke alamat lain.
- `src/app/globals.css` – token warna & kelas komponen disalin dari `resources/css/app.css` supaya
  tampilan dan mode gelap sama persis dengan Blade (kunci `localStorage` `theme` & `sidebar` juga sama).
- `src/components/icon.tsx` – peta nama ikon Laravel (`heroicon-o-...`) ke `@heroicons/react`.

Halaman mana yang sudah pindah diatur di Laravel (`config/frontend.php`, `pages`): menu sidebar Blade dan
`/api/me` otomatis mengarah ke `/app/...` untuk route yang terdaftar, selama `NEXT_FRONTEND=true`.

## Pengembangan lokal (Laragon)

```bash
cd frontend
npm install
echo API_URL=http://wmsxshopee.test > .env.local
npm run dev                     # http://localhost:3000/app
```

Karena cookie sesi milik domain `wmsxshopee.test`, buka lewat domain itu: tambahkan ke konfigurasi
nginx/Apache Laragon site `wmsxshopee.test` blok `location /app` dari `deploy/nginx-nextjs.conf`
(Apache: `ProxyPass /app http://127.0.0.1:3000/app`), lalu buka `http://wmsxshopee.test/app`.
Set `NEXT_FRONTEND=true` di `.env` Laravel agar menu Dashboard mengarah ke tampilan baru.

## Pemeriksaan sebelum PR

```bash
npm run lint
npx next typegen && npx tsc --noEmit   # typegen membuat tipe LayoutProps/PageProps
npm run build
```

CI (`.github/workflows/tests.yml`, job `frontend`) menjalankan ketiganya.

## Produksi (VPS)

Lihat `docs/OPERASIONAL-VPS.md` §5: Node.js 22, `npm ci && npm run build` di folder ini saat deploy,
proses `next start` dijaga Supervisor (`deploy/supervisor-optisync-web.conf`), nginx meneruskan `/app`
(`deploy/nginx-nextjs.conf`), lalu `NEXT_FRONTEND=true` di `.env` Laravel.

## Halaman QC Kemas (fase 2c)

- `/app/qc` antrean + kolom scan resi (auto-scan tanpa Enter, `src/lib/scan.ts`), `/app/qc/[id]` scan barang per pesanan (logika sama dengan `show.blade.php`: SKU / barcode / alias / kode paket, baris tanpa scan, tahan, ganti SKU, selesai otomatis), tab `/app/qc/substitusi`, `/app/qc/hitung-manual`, `/app/qc/scan-ganda`, `/app/qc/tanpa-scan`.
- API: `App\Http\Controllers\Api\Sales\QcController` dan `QcLogController`; query bersama dengan Blade ada di `App\Support\Sales\QcQueue` dan `QcLogs`.
- Aksi yang berpindah halaman penuh (tahan, selesai QC) membawa pesan lewat query `notice` + `notice_type` ke `/app/qc`.

## Halaman Inventori (fase 3a)

- `/app/inventori/stok` (mode Per SKU / Per Lokasi / Paket, chip filter status, cari satu atau banyak kode lewat `MultiSearch`), `/app/inventori/kartu-stok` (pilih varian lewat `RemoteSelect` atau scan kode, filter gudang / bin / periode, saldo berjalan), `/app/inventori/mutasi` dan `/app/inventori/mutasi/[id]` (hanya baca).
- API: `App\Http\Controllers\Api\Inventory\{StockController,StockCardController,StockMovementController}`; query bersama dengan Blade ada di `App\Support\Inventory\{StockList,StockCard,MovementList}`, riwayat aktivitas di `App\Support\ActivityHistory`.
- Komponen tampilan yang pakai `defaultValue` / state awal dari props diberi `key={JSON.stringify(data.query)}` di page agar form ikut reset saat navigasi klien ke query lain (misalnya Reset atau scan kode).

## Halaman Master Data (fase 3b)

- Halaman: `/master/produk` (+ `paket`, `satuan`), `/master/gudang` (+ `zona`, `rak`, `lokasi`), `/master/supplier`, `/master/kurir`; masing-masing punya `baru/` dan `[id]/edit/`. Data dari `GET /api/master/{resource}`, form dari `GET /api/master/{resource}/form` dan `GET /api/master/{resource}/{id}/form` (`src/lib/master.ts`).
- Backend: `App\Http\Requests\Master\*Request` (validasi + `payload()`) dan `App\Support\Master\*` dipakai bersama controller Blade dan controller API, jadi aturan bisnis (penjaga hapus, siklus gudang cadangan, varian terkunci, batas gambar) hanya ada satu.
- Form (`src/components/master/form.tsx`): `ResourceForm` mengirim `FormData` (`_method=PUT` untuk ubah), menampilkan galat 422 per field + ringkasan, lalu mengikuti `redirect` dari API (`/app/...` = navigasi client-side, lainnya muat penuh). Nama field bersarang memakai format PHP (`variants[0][sku]`, `services[1][code]`, `items[0][qty]`), kunci galat memakai titik (`variants.0.sku`).
- Tautan dari API (`edit_url`, `urls.create`, dll.) dirender lewat `AppLink` (`src/components/ui/app-link.tsx`): awalan `/app` dilepas untuk `next/link` supaya tidak jadi `/app/app/...`; URL Blade tetap `<a href>`.
- Masih Blade: impor Excel, Update Massal produk, halaman Barcode, cetak label, isi zona/rak (`/areas/...`). Tombol-tombolnya ada di halaman Next.js sebagai tautan biasa.

## Halaman Dokumen Inventori (fase 3c-1)

- Halaman: `/inventori/penerimaan` (+ `baru/`, `[id]/`, `[id]/edit/`) dan `/inventori/transfer` (+ `baru/`, `[id]/`). Data dari `GET /api/inventory/receipts*` dan `GET /api/inventory/transfers*`; aksi lewat `POST .../receive`, `POST .../cancel`, `DELETE` dengan balasan `{type,message,redirect}`. Form edit penerimaan yang sudah diterima membalas `locked: true`, halaman langsung `redirect` ke detail.
- Backend: `App\Http\Requests\Inventory\{GoodsReceiptRequest,WarehouseTransferRequest,TransferReceiveRequest}` (validasi + `payload()`) dan `App\Support\Inventory\{GoodsReceipts,Transfers}` dipakai bersama controller Blade, controller mobile, dan controller API. Trait `Api\Concerns\RespondsForNext` menyeragamkan balasan.
- Form dokumen memakai `ResourceForm` (`src/components/forms/resource-form.tsx`, prop `footer` untuk tombol Simpan Draft / Simpan & Terima lewat `name="action"`), `LocalSelect` (combobox varian tanpa request), dan `src/lib/fixed-bins.ts` (port `fixed-bins.js`: bin utama penuh → sisa ke bin cadangan). Scan SKU / barcode, Input Banyak (pilih / tempel dari Excel), dan terima transfer dengan kekurangan (barang hilang) sudah dicoba E2E.
- Surat jalan transfer (`inventory.transfers.delivery-note`) tetap Blade (halaman cetak).

## Halaman Penyesuaian Stok (fase 3c-2a)

- Halaman: `/inventori/penyesuaian` (+ `baru/?warehouse=&variant=`, `[id]/`, `[id]/edit/`). Data dari `GET /api/inventory/adjustments*`; aksi `POST .../submit|recall|approve|reject`, `DELETE`. Pil status di atas daftar memakai `counts` dari API.
- Backend: `App\Http\Requests\Inventory\StockAdjustmentRequest` + `App\Support\Inventory\Adjustments` dipakai controller Blade dan API; `StockAdjustmentService` tetap satu-satunya yang mengubah status / stok.
- Form memakai `ResourceForm` (tombol `action=draft|submit`), `LocalSelect`, scan SKU, dan saldo `balances` (`gudang|varian|lokasi`) untuk kolom Stok Sistem / Menjadi.

## Halaman Stok Rusak (fase 3c-2b)

- Halaman: `/inventori/stok-rusak` (saldo per gudang + ringkasan), `/kartu` (kartu stok rusak, `?variant=&warehouse=`), `/dokumen` (+ `baru/?type=&warehouse=&variant=`, `[id]/`, `[id]/edit/`). Data dari `GET /api/inventory/damaged`, `/ledger`, `/documents*`; aksi `POST .../approve`, `DELETE`.
- Lima jenis dokumen (`intake`, `supplier_return`, `disposal`, `repair`, `assembly`) memakai satu komponen form; kolom tabel mengikuti jenis dan dihitung per tabel supaya sel tetap sejajar. Rakit punya tabel Bahan (sumber stok rusak / stok baik) dan Hasil; semua baris dikirim sebagai satu `items[i]` dengan `role` + `source`.
- Tombol `Simpan & Setujui` (`action=approve`) menyimpan draft lalu menyetujui; bila stok rusak tidak cukup, API membalas `type: warning` dan mengarahkan ke form edit (draft tetap tersimpan).
- Backend: `App\Http\Requests\Inventory\DamagedDocumentRequest` + `App\Support\Inventory\DamagedStocks` dipakai controller Blade dan API; `DamagedStockService::deleteDraft` mengunci baris saat menghapus draft.
- `ResourceForm` menerima `children` berbentuk fungsi `({ errors, busy }) => ...`: error 422 per baris tabel hanya tersedia lewat jalur ini, karena `useFormErrors()` di komponen induk berada di luar provider.

## Halaman Opname, SKU per Gudang, Transfer Lokasi (fase 3c-3)

- Halaman: `/inventori/opname` (+ `baru/`, `[id]/`), `/inventori/sku-gudang` (`?warehouse=&search=&filter=`), dan `/inventori/mutasi/baru?type=transfer`. Data dari `GET /api/inventory/counts*`, `GET /api/inventory/sku-settings`, `GET /api/inventory/movements/form`; simpan lewat `POST /api/inventory/counts`, `PUT /api/inventory/counts/{id}` (JSON `{action: save|post, lines}`), `PUT /api/inventory/sku-settings` (JSON `{warehouse_id, settings}`), `POST /api/inventory/movements`.
- Lembar hitung (`src/components/inventory/counts/count-sheet.tsx`) adalah satu komponen client: scan SKU / barcode menambah 1 pada baris di lokasi terfilter, tombol Tambah Baris untuk barang yang belum ada di sistem, kolom Taruh ke Bin untuk opname Tanpa bin, filter Belum dihitung / Ada selisih, ringkasan dihitung & selisih. Error 422 per baris (`lines.{i}.*`) dari API tampil di baris yang bersangkutan; posting lewat dialog konfirmasi. Draf yang sudah diposting tampil sebagai detail baca-saja (`count-detail.tsx`).
- SKU per Gudang: filter gudang / pencarian / jenis SKU dikirim sebagai GET (select auto-submit), editor bin tetap (utama + cadangan dengan kapasitas) dan min/maks per baris; hanya baris di halaman aktif yang dikirim. Tombol Import masih memakai halaman Blade.
- Backend: `App\Http\Requests\Inventory\{StockCountRequest,StockCountLinesRequest,StockMovementRequest,SkuSettingsRequest}` + `App\Support\Inventory\{Counts,ManualMovements,SkuSettings}` dipakai controller Blade dan API. `StockMovementRequest::prepareForValidation()` menolak jenis mutasi yang bukan manual dengan 404 sebelum validasi (menjaga perilaku lama). `GlobalSearch` dan menu Catat Mutasi memakai `Frontend::url` supaya tautan ikut pindah ke Next saat flag aktif.
- Masih Blade: cetak lembar hitung (`inventory.counts.sheet`), impor SKU per Gudang, impor stok awal.

## Halaman Barcode Alias, Barcode Tidak Dikenali, Isi Zona/Rak/Bin (fase 5c)

- `/app/master/barcodes`: tab Barcode di Master Produk (kini halaman Next, `ProductTabs` tidak lagi menerima `barcodesUrl`). Form tambah alias di atas daftar (`src/components/master/barcodes/aliases-view.tsx`): varian lewat `RemoteSelect` ke `GET /api/master/barcodes/lookup` (`SkuTargets::variants`), barcode, catatan; 422 per kolom; hapus lewat `DeleteButton`. Sub-tab `BarcodeTabs` menampilkan jumlah barcode tidak dikenali yang belum selesai. Ekspor dan Impor tetap route web.
- `/app/master/barcodes/tidak-dikenali`: filter status (belum/sudah selesai/semua), tempat scan, cari kode; tombol Selesaikan membuka modal (`misses-view.tsx`) dengan radio penyelesaian (`BarcodeScanMiss::RESOLUTIONS`), varian (hanya untuk "Dijadikan barcode alias"), catatan; `POST /api/master/barcodes/misses/{miss}/resolve` → `{type,message}` (sudah selesai = `error`). Backend `App\Support\Master\BarcodeAliases` (`query`, `export`, `api`, `store`, `destroy`, `missesQuery`, `missesExport`, `missesApi`, `resolve`, `validated`, `ensureFree`, `closeMiss`) dipakai `Master\BarcodeController` (Blade + impor) dan `Api\Master\BarcodeController`; route API di `/api/master/barcodes*` dengan permission `products.view` / `products.edit` seperti web.
- `/app/inventori/area/zona/[id]`, `/app/inventori/area/rak/[id]`, `/app/inventori/area/bin/[code]?w=` (tujuan QR label A6 zona/rak dan label bin): kartu ringkasan, rak per zona / kartu per bin / riwayat mutasi bin (dengan bin lawan untuk transfer dan paginasi `?page`), tabel "Barang di sini" dan "Seharusnya di sini, tapi kosong" (`src/components/inventory/areas/`). Kode bin yang ada di beberapa gudang → daftar pilih gudang (`choose`). Backend `App\Support\Inventory\Areas` (`racks`, `binMatches`, `binHistory`, `counterpart`, `zoneApi`, `rackApi`, `binApi`, `classes`) dipakai `Inventory\AreaController` (Blade) dan `Api\Inventory\AreaController` (`GET /api/inventory/areas/zones/{zone}`, `racks/{rack}`, `bins/{code}`; gate `areas.view`). QR yang sudah dicetak tetap menunjuk `/areas/zones/{id}`, `/areas/racks/{id}`, `/b/{code}`: saat `NEXT_FRONTEND` aktif route web itu mengalihkan ke halaman Next (`Frontend::pathFor`). Tautan "Lihat isi zona/rak" di Master Zona/Rak (API dan Blade) memakai `Frontend::url`.

## Halaman Buat/Edit Pesanan, Picking, Atur Pengiriman (fase 5b)

- `/app/pesanan/baru` (+ `?kind=outbound` untuk Barang Keluar Manual) dan `/app/pesanan/[id]/edit`: satu form (`src/components/sales/orders/order-form.tsx`, port `_form.blade.php`) untuk penjualan dan BKM (tanpa harga, saluran, pembayaran). Baris barang/paket memakai `ref` gabungan `v:<id>` / `b:<id>` yang dipecah ke hidden `items[i][product_variant_id]` / `[bundle_id]` seperti Blade; scan SKU/barcode/alias menambah baris atau jumlah; harga paket terisi otomatis; saluran = input dengan `datalist`. Tombol Simpan Draft / Simpan & Konfirmasi mengirim `action` lewat FormData `ResourceForm`. Backend `App\Support\Sales\Orders` (`formData`, `formApi`, `validated`, `store`, `update`, `afterSave` → `{type,message,errors}`; gagal konfirmasi = `warning`, draft tetap tersimpan) dipakai `SalesOrderController` dan `Api\Sales\OrderController` (`GET /api/sales/orders/form`, `GET {order}/form` → `{locked,redirect}` bila bukan draft, `POST /api/sales/orders`, `PUT {order}`).
- `/app/pesanan/[id]/picking`: usulan bin otomatis per baris, pilihan bin dengan stok bebas, "Ambil dari bin lain", banner kekurangan stok dari gudang cadangan. Backend `App\Support\Sales\Picking` (`blocked`, `viewData`, `api`, `pick`); API `GET {order}/picking` → `{blocked,message,redirect}` bila bukan Dikonfirmasi / pembeli minta batal (halaman Next mengalihkan ke detail dengan `?notice=`), `POST {order}/pick` (422 per item `picks.{id}` atau `stock.{variant}`).
- `/app/pesanan/[id]/pengiriman`: pickup / drop off; pesanan Shopee (alamat + jadwal, cabang, kurir, nama pengantar, resi sendiri sesuai `info_needed`) dan TikTok (slot pickup, tautan drop off) lewat API logistik platform, pesanan manual dicatat saja; panel diagnosa JSON untuk Super Admin. Kolom yang tidak berlaku untuk cara kirim terpilih `disabled` sehingga tidak ikut FormData (sama dengan Blade). Backend `App\Support\Sales\Shipments` (`blocked`, `options`, `methods`, `api`, `store` → `{type,message}`; error marketplace = `type: error` tanpa redirect); API `Api\Sales\ShipmentController` (`GET/POST {order}/shipment`).
- `NoticeBanner`/`noticeFrom` (`src/components/ui/notice.tsx`) menampilkan `?notice=&notice_type=` di detail pesanan. Tautan Edit / Atur Pengiriman / Picking / Pesanan Baru di daftar & detail (API dan Blade), pencarian global, dan redirect Ke Draft memakai `Frontend::url`. Riwayat dan Catatan Pembeli sudah ada di Next sejak fase 2a (drawer/modal). Masih Blade di modul Penjualan: impor Excel, cetak picking list / label / manifest.

## Halaman Retur Penjualan dan Serah Terima (fase 5a)

- `/app/retur` (+ `baru?order=|source=manual`, `[id]`, `[id]/edit`): daftar dengan filter (status, sumber, gudang, tanggal, ada rusak/hilang, ekspor), form retur dari pesanan (cari lewat resi / no. SO / no. pesanan di `GET /api/sales/returns/lookup`, baris per barang pesanan + barang di luar pesanan, scan SKU, foto bukti per baris) dan retur tanpa pesanan, detail dengan Terima / Hapus. Backend `App\Support\Sales\Returns` dipakai Blade (`SalesReturnController` tipis; `Mobile\ReturnController` masih mewarisi pembungkus `validated/fillItems/post/receivedMessage`) dan `Api\Sales\ReturnController` (`/api/sales/returns*`). "Simpan & Terima" yang gagal diposting membalas `type: warning` + redirect ke form edit (draft tetap tersimpan).
- `/app/serah-terima` (+ `[id]`): kolom scan resi dengan `useAutoScan` + bunyi, umpan balik di bawah kolom (bukan toast), scan terakhir, siap diserahkan per kurir, tabel manifest; detail manifest + tanda tangan kurir. Backend `App\Support\Sales\Handovers` + `Api\Sales\HandoverController` (`/api/sales/handovers`, `POST scan` membalas `{type,message}` 200 juga saat gagal). Cetak manifest tetap route web.
- `SalesPageHead` (`src/components/sales/sales-page.tsx`): remah "Penjualan" + tombol Ekspor. Tautan Retur / Serah Terima di detail pesanan (API & Blade), pencarian global, laporan Barang Hilang dan Stok Rusak memakai `Frontend::url`. Buat/Edit Pesanan, Picking, Atur Pengiriman dipindah di fase 5b.

## Halaman Notifikasi dan Aplikasi Android (fase 4c-3)

- `/app/notifikasi`: kartu per grup peringatan + bagian per grup aktif (contoh baris, tautan aksi, tandai dibaca per baris/grup/semua). Data dari `GET /api/notifications` (`App\Support\Notifications::page`), bentuk baris generik `{title,subtitle,lines[],right,action}` supaya satu komponen melayani 15 jenis peringatan; `POST /api/notifications/read` memakai `AlertService` yang sama dengan Blade.
- Lonceng di topbar (`src/components/notifications/bell.tsx`): memuat `GET /api/notifications/summary` saat pindah halaman dan saat halaman Notifikasi memancarkan event `optima:notifications-changed`; dropdown per grup → `/notifikasi#grup`, tombol "Tandai semua dibaca". Tautan Notifikasi di `/api/me` (`links.notifications`) mengikuti `Frontend::url('notifications.index')`.
- `/app/pengaturan/aplikasi-android` (+ `versi/baru`, `versi/[id]/edit`): kartu unduh APK, QR (SVG dibuat server), cara pasang, tabel versi (hanya `mobile.releases`). Backend `App\Support\Admin\MobileReleases` dipakai Blade (`Mobile\AppController`, `Mobile\ReleaseController`) dan `Api\Admin\MobileAppController` (`/api/admin/mobile-app`, `/releases/form`, `/releases/{release}/form`, POST/PUT/DELETE). Form upload memakai `ResourceForm` FormData (file `apk` hanya dikirim saat sumber "upload"); unduh APK tetap route web.
- Ikon peringatan ditambahkan ke `src/components/icon.tsx` (gift, hand-raised, archive-box-x-mark, signal-slash, document, link, shield-exclamation). Halaman Blade `/notifications` dan `/mobile-app` tetap ada sebagai fallback saat `NEXT_FRONTEND` mati.

## Halaman Manajemen User dan Role & Permission (fase 4c-2)

- `/app/pengaturan/pengguna` (+`/baru`, `/{user}/edit`) dan `/app/pengaturan/role` (+`/baru`, `/{role}/edit`). Backend: `App\Support\Admin\{Users,Roles}` memegang query, validasi dan aksi (store/update/toggleStatus/destroy mengembalikan `[type, message, redirect]`) untuk controller Blade `Admin\{UserController,RoleController}` (kini tipis) dan `Api\Admin\{UserController,RoleController}`: `GET /api/admin/users`, `GET users/form`, `GET users/{user}/form`, `POST users`, `PUT users/{user}`, `PATCH users/{user}/status`, `DELETE users/{user}`; `GET /api/admin/roles`, `GET roles/form`, `GET roles/{role}/form`, `POST roles`, `PUT roles/{role}`, `DELETE roles/{role}` — izin `users.*` / `roles.*` sama dengan route web.
- Form memakai `ResourceForm` (FormData dengan nama bracket `roles[]`, `permissions[]`, `warehouses[]`, `shops[]`, hidden 0 + checkbox 1 untuk `is_active` / `all_warehouses` / `all_shops`) sehingga validasi di `Users::validated()` identik dengan Blade. `PermissionMatrix` (`src/components/settings/permission-matrix.tsx`) adalah padanan `x-permission-matrix`: permission yang sudah didapat dari role terkunci (disabled → tidak terkirim), tombol Pilih semua per modul; `CheckCard` dan `Switch` dipakai untuk role, gudang dan toko (toko difilter mengikuti gudang yang dipilih). Akun sendiri hanya bisa ubah data & password (status/role/akses disembunyikan, server tetap mengabaikan).
- Form role Super Admin: API `roles/{role}/form` membalas `{locked: true, redirect}` dan `page.tsx` mengarahkan kembali ke daftar. Hapus role yang masih dipakai membalas `type: error`. `Roles::rolesWithCounts()` menghitung user per role dari tabel `model_has_roles` karena relasi `Role::users()` Spatie memakai guard default, yang di request API adalah `sanctum`.
- `PageHead` menerima `crumbs` tambahan untuk remah roti bertingkat (Pengaturan › Manajemen User › Buat Akun). `ConfirmDialog` punya varian `warning` (nonaktifkan akun). Aplikasi Android dan Notifikasi menyusul di fase 4c-3.

## Halaman Pengaturan, Profil, Log Aktivitas, Performa, Backup (fase 4c-1)

- `/app/pengaturan` (hub Pengaturan: kartu menu dari `App\Support\SettingsMenu::visibleGroups`, hanya yang boleh dibuka user), `/app/pengaturan/profil` (Profil Saya), `/app/pengaturan/aktivitas` (Log Aktivitas), `/app/pengaturan/performa` (Performa Halaman), `/app/pengaturan/backup` (Backup Database). Backend: `App\Support\Admin\{SettingsHub,ActivityLogs,Performance,Backups}` dan `App\Support\Profile` dipakai controller Blade (`ProfileController`, `Admin\{ActivityLogController,PerformanceController,BackupController}` kini tipis) dan `Api\SettingsController`, `Api\ProfileController`, `Api\Admin\{ActivityLogController,PerformanceController,BackupController}`: `GET /api/settings`, `GET|PUT /api/profile`, `PUT /api/profile/password` (tanpa izin khusus, ada di `OPEN_ROUTES`), `GET /api/admin/activity` (`can:activity.view`), `GET /api/admin/performance` (`can:performance.view`), `GET|POST /api/admin/backups`, `DELETE /api/admin/backups/{name}` (`can:backups.view|create|delete`).
- Profil: dua form (`PUT /api/profile`, `PUT /api/profile/password`) dengan galat 422 per kolom; form password di-remount setelah sukses. Log Aktivitas: filter user/modul/aktivitas/tanggal/cari di URL, baris bisa dibuka untuk melihat nilai sebelum/sesudah (`Changes` dari `src/components/activity/changes.tsx`, kini menerima `Pick<HistoryLog, "event" | "changes">`); tautan subjek memakai `ActivityLog::subjectUrl()` → `Frontend::url`. Performa: tombol periode (`days`), urutan (`sort`), filter route, tabel per halaman dan request lambat berhalaman `slow_page`. Backup: tombol Backup sekarang (POST), unduh lewat route web `admin.backups.download` (tetap Laravel), hapus dengan `ConfirmDialog`.
- `src/components/ui/page-head.tsx` (`PageHead`): kepala halaman generik dengan remah roti; `MarketplacePageHead` kini membungkusnya. `SettingsPageHead` (`src/components/settings/settings-shared.tsx`) menambahkan remah "Pengaturan" → `/pengaturan`. Tautan Pengaturan di sidebar, menu akun, hub Blade, dan breadcrumb halaman admin Blade memakai `Frontend::url('settings')` / `Frontend::url('profile.edit')`. Manajemen User dan Role & Permission menyusul di fase 4c-2.

## Halaman Produk Channel, Salin Produk, Pengaturan Marketplace (fase 4b-2b)

- `/app/marketplace/produk-channel` (Produk Channel), `/app/marketplace/salin-produk` + `/app/marketplace/salin-produk/{copy}` (Salin Produk antar toko Shopee dan hasil batch), `/app/pengaturan/marketplace?tab=shopee|tiktok` (Pengaturan Marketplace). Backend: `App\Support\Marketplace\{ChannelProducts,ProductCopies,Settings}` dipakai controller Blade (`MarketplaceChannelProductController`, `ShopeeProductCopyController`, `MarketplaceController::settings`, `ShopeeSettingController`, `TiktokSettingController`) dan `Api\Marketplace\{ChannelProductController,ProductCopyController,SettingController}`: `GET /api/marketplace/channel-products` + `POST .../auto-match` (di balik `can:marketplace.view`), `GET|POST /api/marketplace/copy-products`, `GET {copy}`, `POST {copy}/retry` (`can:shopee.copy`), `GET /api/marketplace/settings` (`can:marketplace.settings`), `PUT .../settings/shopee|tiktok` (`can:shopee.settings` / `can:tiktok.settings`).
- Produk Channel memetakan variasi langsung lewat `TargetSearch` yang mem-PUT ke endpoint pemetaan per toko (`/api/marketplace/shops/{platform}/{shop}/mappings/{id}`, izin `{platform}.mapping` dicek di sana). Salin Produk: pilihan toko sumber/tujuan dan filter ada di URL, centang produk di state klien, konfirmasi `ConfirmDialog`, hasil `redirect` ke halaman batch; halaman batch memanggil `router.refresh()` tiap 5 detik selama batch belum selesai. Pengaturan: kolom rahasia tidak pernah dikirim balik (`has_partner_key`, `has_app_secret`), kosong = pakai yang tersimpan, centang `clear_*` menghapus; galat 422 tampil per kolom; validasi "mode dipilih belum lengkap" dilempar sebagai `ValidationException` dari `Settings::updateShopee()` sehingga Blade dan API berperilaku sama.
- Tautan ke tiga halaman ini (Toko Marketplace, card kredensial, redirect dari Hubungkan Toko, riwayat batch, catatan hasil batch) memakai `Frontend::url` sehingga ikut pindah saat flag menyala. Breadcrumb Pengaturan Marketplace menunjuk ke hub Pengaturan lewat `Frontend::url('settings')` (sejak fase 4c-1).

## Halaman Pemetaan SKU per toko (fase 4b-2a)

- `/app/marketplace/pemetaan/{shopee|tiktok}/{shop}` menggantikan `shopee/mappings/index` dan `tiktok/mappings/index` (satu komponen untuk dua platform; kolom isian baris manual dikirim API lewat `fields`). Backend: `App\Support\Marketplace\SkuMappings` (query, ringkasan, ekspor, dan aksi store/update/destroy/autoMatch/fix/retryStock/notBundle/pull yang mengembalikan `[type, message]`) dipakai controller Blade `ShopeeSkuMappingController`/`TiktokSkuMappingController` dan `Api\Marketplace\SkuMappingController` di `/api/marketplace/shops/{platform}/{shop}/mappings*` + `/api/marketplace/mapping-targets`. Trait `ResolvesSkuMappingProblems` dihapus (logikanya pindah ke kelas ini).
- Semua tautan ke halaman pemetaan memakai `Frontend::url('{platform}.mappings.index', ['shop' => ...])` (card masalah, Toko Marketplace, Status Produk, Produk Channel, detail pesanan) sehingga ikut pindah ke Next saat flag menyala. Aksi POST di card masalah (`fix`, `retry-stock`, `auto-match`) dipetakan ke endpoint API oleh `SkuMappings::rewriteActionUrl()`.
- `src/components/ui/target-search.tsx`: pencarian SKU Optima bernilai string (`variant:ID` / `bundle:ID`) dengan tombol Ganti / Lepas, pengganti Tom Select `data-remote`. Tombol Buat Paket membawa `?map=shopee:ID` ke form Produk Paket Next (sudah didukung sejak fase 3b).

## Halaman Marketplace (fase 4b-1)

- `/app/marketplace/toko` (Toko Marketplace), `/app/marketplace/status-produk` (Status Produk), `/app/marketplace/riwayat-sinkron` (Riwayat Sinkron). Backend: `App\Support\Marketplace\{Shops,ShopActions,ProductStatus,SyncLogs}` dipakai controller Blade dan `Api\Marketplace\*` (`GET /api/marketplace/shops|products|sync-logs`, aksi per toko `PUT/DELETE /api/marketplace/shops/{platform}/{shop}` + `/refresh`, `/sync`, `/order-processing`, `POST /api/marketplace/sync-products`, aksi riwayat `retry-stock`, `retry-push`, `failed-jobs/retry/{job?}`, `DELETE failed-jobs/{job?}`). Semua di balik `can:marketplace.view`; izin per platform (`shopee.connect`, `tiktok.sync`, dst.) dicek di tiap aksi.
- Hubungkan toko (OAuth) tetap lewat Laravel: form di `ConnectCard` mem-POST ke `/shopee/shops/connect` atau `/tiktok/shops/connect` dengan `_token` dari `useMe().csrf_token`, lalu pengguna diarahkan ke Shopee / TikTok. Pemetaan SKU, Produk Channel, Salin Produk dan Pengaturan Marketplace masih Blade (fase 4b-2).
- Aksi per baris (ganti gudang, Kirim stok, Proses pesanan di Optima, sinkron, perbarui token, hapus) memanggil API lalu `router.refresh()`; dialog konfirmasi memakai `ConfirmDialog`. `page.tsx` memberi `key` dari query + status tiap baris agar `value` select/checkbox ikut data terbaru.
- Komponen: `src/components/marketplace/{marketplace-page (MarketplacePageHead, PlatformBadge), sync-products-button, shops-view, product-status-view, sync-logs-view}.tsx`. Tautan filter selalu diawali konstanta path halaman (`SHOPS_PATH` dll.) karena `withQuery()` hanya mengembalikan query string.

## Halaman Laporan (fase 4a)

- Halaman: `/laporan` (kartu semua laporan) dan `/laporan/[laporan]` dengan slug `stok-per-lokasi`, `saldo-per-tanggal`, `pergerakan-barang`, `fast-slow-moving`, `stok-minimum`, `saran-pembelian`, `prakiraan-stok-habis`, `barang-hilang` (slug ada di `App\Support\ReportsMenu`). Data dari `GET /api/reports` dan `GET /api/reports/{slug}?...` dengan query string yang sama persis seperti halaman Blade.
- Satu komponen `ReportView` (`src/components/reports/report-view.tsx`) menampilkan semua laporan: isi datang dari API dalam bentuk deklaratif — `filters` (search / select auto-submit dengan `clears` / date / number / check), `cards` (kartu ringkasan; yang punya `href` jadi filter yang bisa diklik, `info` jadi kartu teks), `columns`, dan `rows` berupa sel `{text, sub, tone, mono, bold, href, unit, badge, link, action}`. Menambah laporan baru = menulis satu kelas `App\Support\Reports\*Report` dan mendaftarkannya di `Reports::CLASSES` + `ReportsMenu`, tanpa komponen baru.
- Backend: kelas `App\Support\Reports\*Report` memegang query, ringkasan, ekspor Excel dan `viewData()` untuk Blade, sehingga `ReportController` web tinggal memanggilnya; `Api\ReportController` memanggil `api()` dari kelas yang sama. Tautan di sel (kartu stok, stok per lokasi, SKU per Gudang, dokumen transfer/retur) memakai `Frontend::url` supaya mengarah ke halaman Next bila sudah ada.
- Ekspor Excel tetap memakai route Blade `?export=xlsx` (unduhan). Laporan di aplikasi Android (`Mobile\ReportController`) tidak diubah.
