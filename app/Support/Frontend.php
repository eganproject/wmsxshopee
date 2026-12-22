<?php

namespace App\Support;

/**
 * Tautan ke frontend Next.js (config/frontend.php). Selama NEXT_FRONTEND=false
 * semua tautan tetap ke halaman Blade.
 */
class Frontend
{
    public static function enabled(): bool
    {
        return (bool) config('frontend.enabled');
    }

    /** Path halaman Next.js untuk route Blade ini, atau null bila belum dipindah. */
    public static function pathFor(string $route): ?string
    {
        $pages = config('frontend.pages', []);

        return self::enabled() && array_key_exists($route, $pages) ? config('frontend.path').$pages[$route] : null;
    }

    /** URL menu: versi Next.js bila sudah ada, kalau tidak route Blade seperti biasa. */
    public static function url(string $route): string
    {
        return self::pathFor($route) ?? route($route);
    }
}
