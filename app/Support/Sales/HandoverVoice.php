<?php

namespace App\Support\Sales;

use App\Models\SalesOrder;

/**
 * Kalimat yang diucapkan HP / browser setelah scan serah terima berhasil, supaya petugas tahu
 * paket itu milik ekspedisi mana tanpa melihat layar: nama ekspedisi pendek + kecepatan layanan
 * (Instan / Same Day / Instan Prioritas) bila ada. Contoh: "Shopee", "Shopee Instan", "J N T", "Si Cepat".
 */
class HandoverVoice
{
    /**
     * Nama pendek yang enak diucapkan, dicocokkan ke kode + nama kurir (huruf kecil).
     * Singkatan ditulis berjeda ("J N T") supaya mesin suara mengejanya per huruf, bukan membaca sebagai kata.
     */
    public const SPOKEN_NAMES = [
        'spx' => 'Shopee', 'shopee' => 'Shopee',
        'j&t' => 'J N T', 'jnt' => 'J N T', 'j n t' => 'J N T',
        'jne' => 'J N E',
        'sicepat' => 'Si Cepat', 'si cepat' => 'Si Cepat',
        'anteraja' => 'Anteraja',
        'ninja' => 'Ninja',
        'id express' => 'I D Express', 'idexpress' => 'I D Express', 'ide' => 'I D Express',
        'lion' => 'Lion Parcel',
        'tiki' => 'Tiki',
        'wahana' => 'Wahana',
        'pos' => 'Pos Indonesia',
        'gosend' => 'Gosend', 'go-send' => 'Gosend', 'go send' => 'Gosend', 'gojek' => 'Gosend',
        'grab' => 'Grab',
        'lalamove' => 'Lalamove',
        'borzo' => 'Borzo',
        'paxel' => 'Paxel',
        'sap' => 'S A P',
        'lex' => 'Lazada', 'lazada' => 'Lazada',
        'tiktok' => 'TikTok',
        'kurir toko' => 'Kurir Toko', 'kurir sendiri' => 'Kurir Toko',
    ];

    /** Ucapan kecepatan layanan, dari SalesOrder::deliverySpeed(). */
    public const SPOKEN_SPEEDS = [
        'instant_priority' => 'Instan Prioritas',
        'same_day' => 'Same Day',
        'instant' => 'Instan',
    ];

    public static function for(SalesOrder $order): string
    {
        if (! $order->relationLoaded('courier')) {
            $order->load('courier');
        }
        $name = self::courierName($order->courier?->code, $order->courier?->name);
        $speed = self::SPOKEN_SPEEDS[$order->deliverySpeed() ?? ''] ?? null;

        return trim(($name ?? '').' '.($speed ?? '')) ?: 'Tanpa kurir';
    }

    /** Nama pendek untuk kurir ini; kurir yang tidak dikenali diucapkan apa adanya (nama lengkap). */
    public static function courierName(?string $code, ?string $name): ?string
    {
        $haystack = mb_strtolower(trim(($code ?? '').' '.($name ?? '')));
        if ($haystack === '') {
            return null;
        }

        // Kata kunci terpanjang dicek dulu supaya "id express" menang atas "ide", "j&t" atas "jnt".
        $keywords = array_keys(self::SPOKEN_NAMES);
        usort($keywords, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($keywords as $keyword) {
            // Kata pendek (≤ 3 huruf) harus berdiri sendiri supaya "pos" tidak cocok dengan "Posisi", "ide" dengan "provider".
            $matched = mb_strlen($keyword) <= 3
                ? preg_match('/(?<![a-z0-9])'.preg_quote($keyword, '/').'(?![a-z0-9])/u', $haystack) === 1
                : str_contains($haystack, $keyword);
            if ($matched) {
                return self::SPOKEN_NAMES[$keyword];
            }
        }

        return trim((string) $name) !== '' ? trim((string) $name) : strtoupper(trim((string) $code));
    }
}
