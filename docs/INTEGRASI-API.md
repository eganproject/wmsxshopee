# API antarsistem (`/api/integration/v1`)

Jalur baca untuk sistem lain milik sendiri, cth. sistem otomasi. Terpisah dari login pengguna
dan tidak bisa mengubah stok, pesanan atau toko.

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

## Kode galat

| HTTP | `code` | Yang dilakukan pemanggil |
| --- | --- | --- |
| 401 | `invalid_key` | Kunci salah atau dicabut |
| 404 | `shop_not_found`, `warehouse_not_found` | Toko / gudang tidak diizinkan untuk kunci ini |
| 409 | `shop_not_connected` | Hubungkan ulang toko di Optima |
| 422 | (validasi Laravel) | Perbaiki isi permintaan |
| 429 | | Tunggu sesuai `Retry-After` |
| 503 | `token_unavailable` | Coba lagi setelah `Retry-After`; jangan tandai toko putus |
