# API antarsistem (`/api/integration/v1`)

Jalur untuk sistem lain milik sendiri, cth. sistem otomasi. Terpisah dari login pengguna
dan tidak bisa mengubah stok, pesanan atau toko. Bawaannya hanya membaca; membuat SKU harus
diizinkan per kunci.

**Hanya Optima yang memperbarui token.** Refresh token Shopee sekali pakai, jadi sistem lain
hanya menerima access token dan memintanya lagi bila hampir habis.

## Membuat kunci

```bash
php artisan migrate --force
php artisan integration:key create "Sistem Otomasi" --shop=shopee:123456
```

`123456` adalah ID toko di marketplace (tampil di halaman Toko Marketplace). `--shop` boleh diulang
untuk beberapa toko. Kunci hanya ditampilkan sekali; yang disimpan hanya hash-nya.

| Perintah | Kegunaan |
| --- | --- |
| `integration:key list` | Lihat semua kunci, tokonya dan kapan terakhir dipakai |
| `integration:key shops "Sistem Otomasi" --shop=…` | Ganti seluruh daftar toko yang diizinkan |
| `integration:key products "Sistem Otomasi"` | Izinkan kunci membuat SKU. Tambahkan `--off` untuk mencabut izinnya |
| `integration:key revoke "Sistem Otomasi"` | Cabut kunci; langsung tidak berlaku |

Setiap panggilan memakai header `Authorization: Bearer optk_…` dan wajib lewat HTTPS.
Batasnya 120 panggilan per menit per IP, khusus token 30 per menit.

## `GET /shops`

Toko yang diizinkan untuk kunci ini: `id`, `platform`, `shop_id`, `environment` (`test` / `live`,
`null` untuk TikTok), `name`, `region`, `status`, `is_active`, `stock_push`, `warehouse`.
`id` dipakai di jalur token.

## `POST /shops/{platform}/{id}/token`

| Isi (opsional) | Arti |
| --- | --- |
| `min_valid_seconds` | Sisa umur minimal token, 60 sampai 3600 (bawaan 1800) |
| `rejected_token_sha256` | SHA-256 (hex kecil) dari token yang baru ditolak marketplace. Token hanya diperbarui bila yang ditolak masih yang terbaru, dan paling sering sekali per menit |

Jawaban: `app_id` (Partner ID / App Key), `access_token`, `expires_at`, `shop_cipher` (TikTok), serta
identitas toko. Pemanggil harus mencocokkan `app_id` dan `environment` dengan miliknya sebelum memakai token.
Saat Shopee / TikTok terganggu, `expires_at` bisa lebih dekat dari yang diminta.

## `GET /stock?warehouse_id=…`

Stok jual per SKU di gudang toko, angka yang sama dengan yang dikirim Optima ke marketplace: sudah
dikurangi pesanan, termasuk gudang cadangan. Ulangi dengan `cursor` = `next_cursor` sampai `null`.
`limit` paling banyak 500.

Jangan menjumlahkan `sellable` antar gudang yang memakai gudang cadangan yang sama, karena stok
cadangannya akan terhitung dua kali.

## `POST /products`

Memastikan SKU satu produk ada di Optima. Yang belum ada dibuat, yang sudah ada tidak diubah, jadi
aman dipanggil ulang. Perlu izin `integration:key products`.

| Isi | Arti |
| --- | --- |
| `name` | Nama produk, wajib |
| `brand`, `description` | Opsional |
| `variants[]` | 1 sampai 100 varian: `sku` (huruf, angka, `-`, `_`, paling banyak 50), `name` (wajib bila lebih dari satu) dan `weight_gram` (opsional) |

SKU disimpan dengan huruf besar tanpa spasi di ujung, dan dicocokkan dengan cara yang sama. Satu
varian menjadi produk tanpa varian; beberapa varian menjadi satu produk dengan SKU induk = SKU
pertama. Bila sebagian varian sudah ada di satu produk bervarian, sisanya ditambahkan ke sana.
Satuannya PCS. Stok tidak bisa dikirim: SKU baru mulai dari 0.

Jawaban: `items[]` berisi `sku` seperti tertulis di Optima dan `created`. HTTP 201 bila ada yang
dibuat, 200 bila semuanya sudah ada.

## Kode galat

| HTTP | `code` | Yang dilakukan pemanggil |
| --- | --- | --- |
| 401 | `invalid_key` | Kunci salah atau dicabut |
| 403 | `products_not_allowed` | Jalankan `integration:key products` untuk kunci ini |
| 404 | `shop_not_found`, `warehouse_not_found` | Toko / gudang tidak diizinkan untuk kunci ini |
| 409 | `shop_not_connected` | Hubungkan ulang toko di Optima |
| 409 | `sku_taken`, `product_mismatch`, `unit_missing` | SKU tidak dibuat; baca `message` lalu bereskan di Optima |
| 422 | (validasi Laravel) | Perbaiki isi permintaan |
| 429 | | Tunggu sesuai `Retry-After` |
| 503 | `busy` | SKU lain sedang dibuat; ulangi dengan isi yang sama |
| 503 | `token_unavailable` | Coba lagi setelah `Retry-After`; jangan tandai toko putus |
