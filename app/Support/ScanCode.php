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

    /** Tautan halaman bin yang dicetak di QR. */
    public static function binUrl(string $code): string
    {
        return route('areas.bin', ['code' => $code]);
    }

    /** Kode bin dari hasil scan: tautan bin dikembalikan jadi kodenya, selain itu apa adanya (sudah di-trim). */
    public static function normalize(?string $raw): string
    {
        $raw = trim((string) $raw);

        if (preg_match('#^https?://[^/\s]+/'.self::BIN_PATH.'/([^/?\#\s]+)/?(?:[?\#].*)?$#i', $raw, $m)) {
            return trim(rawurldecode($m[1]));
        }

        return $raw;
    }
}
