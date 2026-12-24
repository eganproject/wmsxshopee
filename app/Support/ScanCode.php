<?php

namespace App\Support;

/**
 * Isi QR label bin adalah tautan halaman bin ({APP_URL}/b/{kode}), supaya kamera
 * HP langsung membuka stok & mutasi bin itu. Scanner gudang (aplikasi Android,
 * kolom scan web) tetap harus mengenalinya sebagai kode bin, jadi setiap kode
 * hasil scan dilewatkan ke normalize() dulu. Padanan JavaScript-nya ada di
 * resources/js/scan-code.js.
 */
class ScanCode
{
    /** Segmen path tautan bin; pendek supaya QR tetap renggang. */
    public const BIN_PATH = 'b';

    /** Segmen path tautan koli (label koli berisi tautan halaman koli). */
    public const CARTON_PATH = 'k';

    /** Tautan halaman bin yang dicetak di QR. */
    public static function binUrl(string $code): string
    {
        return route('areas.bin', ['code' => $code]);
    }

    /** Tautan halaman koli yang dicetak di QR label koli. */
    public static function cartonUrl(string $code): string
    {
        return route('cartons.qr', ['code' => $code]);
    }

    /**
     * Kode dari hasil scan: tautan bin / koli dikembalikan jadi kodenya, selain itu apa adanya (sudah di-trim).
     * Kode QR lama dari sistem lain hanya berisi teks kodenya, jadi lolos apa adanya.
     */
    public static function normalize(?string $raw): string
    {
        $raw = trim((string) $raw);

        if (preg_match('#^https?://[^/\s]+/(?:'.self::BIN_PATH.'|'.self::CARTON_PATH.')/([^/?\#\s]+)/?(?:[?\#].*)?$#i', $raw, $m)) {
            return trim(rawurldecode($m[1]));
        }

        return $raw;
    }

    /** Hasil scan adalah tautan koli (bukan bin), supaya scanner bisa langsung ke koli. */
    public static function isCartonLink(?string $raw): bool
    {
        return (bool) preg_match('#^https?://[^/\s]+/'.self::CARTON_PATH.'/[^/?\#\s]+#i', trim((string) $raw));
    }
}
