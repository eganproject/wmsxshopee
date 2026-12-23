# Operasional VPS: backup offsite, Redis & batas waktu request

Pengaturan di server. Bagian 1 dan 2 hanya lewat `.env`, tanpa ubah kode.

## 1. Backup offsite (disarankan)

Backup harian (`db:backup`, jam `BACKUP_TIME`) tersimpan di `storage/app/backups`.
Bila VPS rusak, file itu ikut hilang, jadi salin juga ke penyimpanan S3-compatible.
Pilihan murah: Cloudflare R2 (gratis 10 GB) atau Backblaze B2 (gratis 10 GB).

1. Buat bucket privat, lalu buat API key yang hanya boleh baca/tulis bucket itu.
2. Isi `.env`:

   ```env
   BACKUP_OFFSITE_DISK=offsite
   BACKUP_OFFSITE_FOLDER=optima-live      # bedakan dengan sandbox, mis. optima-test
   BACKUP_OFFSITE_KEEP_DAYS=30
   BACKUP_S3_KEY=...
   BACKUP_S3_SECRET=...
   BACKUP_S3_BUCKET=nama-bucket
   BACKUP_S3_REGION=auto                  # R2: auto · B2: mis. us-west-004
   BACKUP_S3_ENDPOINT=https://<account_id>.r2.cloudflarestorage.com
   ```

3. `php artisan config:cache`, lalu coba: `sudo -u www-data php artisan db:backup`.
   Keluaran harus berisi "Disalin ke offsite". Halaman Pengaturan → Backup Database
   menampilkan status salinan terakhir; bila gagal, lonceng notifikasi memberi tahu.

## 2. Redis untuk cache & antrean (opsional)

Cache dan antrean defaultnya disimpan di MySQL. Dengan Redis, MySQL lebih ringan
dan antrean lebih cepat. Driver PHP (`predis`) sudah ikut di composer.

1. `sudo apt install redis-server` lalu `sudo systemctl enable --now redis-server`.
2. Tunggu antrean kosong (Riwayat Sinkron tidak menampilkan antrean menunggu), lalu di `.env`:

   ```env
   CACHE_STORE=redis
   QUEUE_CONNECTION=redis
   ```

   Prefix Redis otomatis memakai nama database, jadi Live (`optisync.tech`) dan
   Sandbox (`test.optisync.tech`) tidak saling mengambil job walau satu redis-server.
3. Di file Supervisor worker, ganti `queue:work database` menjadi `queue:work redis` (opsi lain biarkan),
   lalu `sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl restart all`.
4. `php artisan config:cache`.

Untuk kembali ke MySQL, kembalikan kedua nilai ke `database` dan perintah worker ke `queue:work database`.

## 3. Error 504 (Gateway Timeout) saat cetak resi / aksi lain

504 datang dari nginx: PHP masih bekerja (menunggu Shopee/TikTok) lebih lama dari
`fastcgi_read_timeout` (bawaan 60 detik). Yang menghabiskan waktu bukan CPU, jadi
`max_execution_time` PHP tidak memutusnya dan di `storage/logs/laravel.log` tidak ada error.

Cetak resi sudah dibatasi dari sisi aplikasi: label Shopee ditunggu paling lama
`SHOPEE_DOCUMENT_BUDGET_SECONDS` (bawaan 40 detik, di bawah batas nginx) lalu dibalas
"masih diproses, coba lagi"; cetak gabungan memecah label jadi bagian kecil (maks. 10
pesanan Shopee per bagian) dan bagian yang gagal bisa diulang dari halamannya.

Supaya cetak cepat, label disiapkan di latar belakang (`MARKETPLACE_LABEL_PREFETCH=true`,
bawaan): begitu pengiriman diatur, queue worker mengambil PDF label dari Shopee/TikTok dan
menyimpannya di `storage/app/private/shipping-labels/`; penjadwal `labels:prefetch` tiap 5
menit menyusul pesanan yang diatur di luar Optima atau yang resinya baru terbit. Cetak Resi
lalu tinggal membaca file itu. Butuh worker Supervisor dan cron `schedule:run` berjalan;
file dihapus `MARKETPLACE_LABEL_PREFETCH_KEEP_DAYS` (30) hari setelah pesanan dikirim.

Yang perlu dicek di server bila 504 masih muncul:

1. Batas nginx untuk site ini (`/etc/nginx/sites-available/optisync.tech`, blok `location ~ \.php$`):

   ```nginx
   fastcgi_read_timeout 120s;
   fastcgi_send_timeout 120s;
   ```

   lalu `nginx -t && systemctl reload nginx`. Lihat waktu request yang kena 504 di
   `/var/log/nginx/access.log` (status 504) dan alasannya di `/var/log/nginx/error.log`
   ("upstream timed out").
2. PHP-FPM: pastikan `request_terminate_timeout` di pool (`/etc/php/8.3/fpm/pool.d/*.conf`)
   kosong/0 atau lebih besar dari batas nginx, dan jumlah worker (`pm.max_children`) tidak
   habis dipakai request lain yang lama; `/var/log/php8.3-fpm.log` mencatat "server reached
   pm.max_children".
3. Riwayat panggilan Shopee/TikTok yang lambat atau kena batas panggilan tercatat di
   `storage/logs/laravel.log`; 429 beruntun membuat cetak resi menunggu jeda ulang.

## 4. Performa halaman (Pengaturan → Performa Halaman)

Sejak Desember 2026 setiap request setelah login dicatat ringkasannya (per halaman per hari:
jumlah, rata-rata, terlama, jumlah query) dan request yang lebih lama dari `PERF_SLOW_MS`
(bawaan 800 ms) disimpan satu per satu lengkap dengan URL-nya. Pencatatan dilakukan setelah
respons terkirim ke browser, jadi tidak menambah waktu tunggu. Hak akses: `performance.view`
(Super Admin otomatis). Catatan request lambat disimpan `PERF_KEEP_DAYS` (30) hari, ringkasan
harian 60 hari; dibersihkan penjadwal tiap malam.

Setelah deploy versi ini jalankan `php artisan migrate --force` (tabel baru `page_timing_stats`,
`slow_requests` dan indeks tambahan di `sales_orders`) lalu `php artisan db:seed --class=PermissionSeeder`.
Untuk mematikan sementara: `PERF_TIMING=false` di `.env` lalu `php artisan config:cache`.

Cara membaca: urutkan **Total waktu** untuk halaman yang paling banyak memakan server (sering
dibuka walau per request cepat), **Rata-rata** untuk halaman yang memang lambat, dan buka URL di
daftar **Request lambat terakhir** untuk mengulang filter yang bermasalah. Angka ini hanya waktu
PHP + database; waktu Shopee/TikTok ikut terhitung bila request menunggu API mereka.

## 5. Frontend Next.js (`/app`)

Sejak fase 1 migrasi (Desember 2026) tampilan baru dibangun di folder `frontend/` (Next.js) dan
dilayani di `https://optisync.tech/app/...`. Laravel tetap menangani login, `/api/*`, semua halaman
Blade yang belum dipindah dan halaman mobile `/m`. Keduanya memakai cookie sesi yang sama.

Selama `NEXT_FRONTEND` belum `true`, tidak ada tautan ke `/app` dan server yang belum menjalankan
Node tidak terpengaruh. Urutan pemasangan (live dulu di sandbox `test.optisync.tech`, port 3001):

1. **Node.js 22 LTS** (sekali saja):
   ```bash
   curl -fsSL https://deb.nodesource.com/setup_22.x | bash - && apt-get install -y nodejs
   node -v && free -m   # butuh sekitar 1 GB RAM bebas saat build, 200-400 MB saat jalan
   ```
2. **Build** setelah `git pull` (tambahkan ke `deploy.sh` setelah `npm run build` Laravel):
   ```bash
   cd frontend && npm ci && npm run build && cd ..
   chown -R www-data:www-data frontend/.next
   ```
3. **Supervisor**: salin `deploy/supervisor-optisync-web.conf` ke `/etc/supervisor/conf.d/`, sesuaikan
   `directory`, `PORT` dan `API_URL` (sandbox: `optisync-test`, 3001, `https://test.optisync.tech`), lalu
   `supervisorctl reread && supervisorctl update && supervisorctl status`. Setiap deploy berikutnya:
   `supervisorctl restart optisync-web`.
4. **nginx**: tempel isi `deploy/nginx-nextjs.conf` ke blok `server` site (sebelum `location /` dan
   `location ~ \.php$`), ganti port untuk sandbox, lalu `nginx -t && systemctl reload nginx`.
   Cek: `curl -I https://optisync.tech/app` harus 307 ke `/login?redirect=%2Fapp` (belum login).
5. **Nyalakan**: di `.env` Laravel `NEXT_FRONTEND=true`, `php artisan config:cache`. Menu Dashboard
   dan tautan "Coba tampilan dashboard baru" kini mengarah ke `/app`. Untuk kembali ke Blade cukup
   `NEXT_FRONTEND=false` + `config:cache`; proses Node boleh dibiarkan.
6. **APP_URL harus sama dengan domain yang dibuka pengguna** (`https://optisync.tech`, sandbox
   `https://test.optisync.tech`). `/api/*` hanya menerima cookie sesi dari domain itu (Sanctum); bila
   pengguna juga membuka lewat `www.optisync.tech`, tambahkan `SANCTUM_STATEFUL_DOMAINS=optisync.tech,www.optisync.tech`
   di `.env` (atau alihkan `www` ke domain utama di nginx), lalu `config:cache`. Gejalanya bila salah:
   halaman `/app` terbuka tapi setiap tombol/aksi menjawab "Sesi berakhir" dan kembali ke login.

Urutan deploy rutin setelah fase ini: `git pull` → `composer install` → `php artisan migrate --force` →
`npm run build` (aset Blade) → `cd frontend && npm ci && npm run build && cd ..` →
`chown -R www-data:www-data frontend/.next` → `php artisan config:cache && php artisan route:cache && php artisan view:cache`
→ `supervisorctl restart optisync-web` → `php artisan queue:restart`. Saat `next build` berjalan, folder
`frontend/.next` ditulis ulang, jadi `/app` bisa error beberapa detik sampai proses Node di-restart.

Bila `/app` menjawab 502: proses Node mati (`supervisorctl status optisync-web`, log di
`/var/log/supervisor/optisync-web-error.log`). Halaman Blade tetap jalan. Catatan performa halaman
(§4) juga mencatat `/api/*` dengan nama route `api.*`.
