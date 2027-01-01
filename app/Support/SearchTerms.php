<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Kotak cari yang menerima banyak SKU sekaligus (gaya Ginee).
 *
 * Isi kotak dipecah per baris, koma atau titik koma. Spasi tidak memecah karena
 * nama produk memakai spasi. Satu kata → cari "mengandung" seperti biasa; banyak
 * kata → dicocokkan persis (IN) pada kolom SKU / barcode / nama supaya hasilnya
 * tepat daftar yang ditempel. Dipakai semua daftar yang berhubungan dengan produk,
 * sama seperti halaman Stok dan Pesanan.
 */
final class SearchTerms
{
    public const MAX = 500;

    /** @return list<string> */
    public static function parse(?string $raw, int $max = self::MAX): array
    {
        return collect(preg_split('/[\r\n,;]+/', (string) $raw) ?: [])
            ->map(fn ($term) => trim($term))
            ->filter(fn ($term) => $term !== '')
            ->unique()
            ->take($max)
            ->values()
            ->all();
    }

    /** @return list<string> */
    public static function fromRequest(Request $request, string $key = 'search'): array
    {
        return self::parse($request->input($key));
    }

    /** Pola LIKE "mengandung" dengan % dan _ di-escape. */
    public static function like(string $term): string
    {
        return '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';
    }

    /**
     * Terapkan pencarian ke query: $single(q, term, like) untuk satu kata,
     * $multiple(q, terms) untuk banyak kata. Keduanya sudah dibungkus where(...).
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     * @param  list<string>  $terms
     */
    public static function apply($query, array $terms, Closure $single, Closure $multiple): void
    {
        if ($terms === []) {
            return;
        }

        $query->where(fn ($q) => count($terms) > 1 ? $multiple($q, $terms) : $single($q, $terms[0], self::like($terms[0])));
    }
}
