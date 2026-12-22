<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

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

    /**
     * Path halaman Next.js untuk route Blade ini, atau null bila belum dipindah.
     * Placeholder {nama} di peta halaman diisi dari $parameters (model → kuncinya),
     * mis. 'sales.orders.show' => '/pesanan/{order}' dengan ['order' => $order].
     *
     * @param  array<string, mixed>|Model|int|string|null  $parameters
     */
    public static function pathFor(string $route, array|Model|int|string|null $parameters = []): ?string
    {
        $pages = config('frontend.pages', []);

        if (! self::enabled() || ! array_key_exists($route, $pages)) {
            return null;
        }

        $path = config('frontend.path').$pages[$route];

        if (! is_array($parameters)) {
            // Satu nilai tanpa nama: isi placeholder pertama.
            $parameters = preg_match('/\{(\w+)\}/', $path, $m) ? [$m[1] => $parameters] : [];
        }

        $query = [];
        foreach ($parameters as $key => $value) {
            $value = $value instanceof Model ? $value->getRouteKey() : $value;
            if (str_contains($path, '{'.$key.'}')) {
                $path = str_replace('{'.$key.'}', rawurlencode((string) $value), $path);
            } elseif ($value !== null && $value !== '') {
                // Parameter yang bukan placeholder jadi query string, seperti route().
                $query[$key] = $value;
            }
        }

        return $path.($query ? '?'.http_build_query($query) : '');
    }

    /**
     * URL halaman: versi Next.js bila sudah ada, kalau tidak route Blade seperti biasa.
     *
     * @param  array<string, mixed>|Model|int|string|null  $parameters
     */
    public static function url(string $route, array|Model|int|string|null $parameters = []): string
    {
        return self::pathFor($route, $parameters) ?? route($route, $parameters);
    }
}
