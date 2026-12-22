<?php

namespace App\Http\Middleware;

use App\Models\PageTimingStat;
use App\Models\SlowRequest;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Mengukur lama tiap request halaman setelah login: jumlah query, waktu di
 * database dan memori. Pencatatan dilakukan di terminate(), yaitu setelah
 * respons terkirim ke browser, jadi tidak menambah waktu tunggu pengguna.
 */
class RecordRequestTiming
{
    private float $startedAt = 0;

    private int $queryCount = 0;

    private float $dbMs = 0;

    private bool $listening = false;

    /** true hanya antara handle() dan terminate() request yang sama. */
    private bool $measuring = false;

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('performance.enabled')) {
            return $next($request);
        }

        $this->startedAt = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
        $this->queryCount = 0;
        $this->dbMs = 0;
        $this->measuring = true;

        // Didaftarkan sekali per proses (middleware ini singleton, lihat AppServiceProvider).
        if (! $this->listening) {
            $this->listening = true;
            DB::listen(function (QueryExecuted $query) {
                $this->queryCount++;
                $this->dbMs += $query->time;
            });
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        // handle() tidak selalu jalan: middleware sebelumnya (CSRF 419, throttle 429, auth)
        // bisa memutus pipeline, tetapi terminate() tetap dipanggil. Tanpa titik awal, lewati.
        if (! $this->measuring) {
            return;
        }
        $this->measuring = false;

        if (! config('performance.enabled') || ! $request->user() || $request->route() === null) {
            return;
        }

        $route = $request->route()->getName();
        if ($route === null || in_array($route, config('performance.exclude', []), true)) {
            return;
        }

        $durationMs = (int) round((microtime(true) - $this->startedAt) * 1000);
        $slow = $durationMs >= (int) config('performance.slow_ms');

        try {
            $queries = max(0, $this->queryCount);
            $dbMs = (int) round($this->dbMs);
            $day = today()->toDateString();

            // Satu upsert: baris baru bila route ini belum tercatat hari ini, bila sudah ada ditambahkan.
            PageTimingStat::query()->upsert(
                [['day' => $day, 'route' => $route, 'hits' => 1, 'slow_hits' => $slow ? 1 : 0, 'total_ms' => $durationMs, 'max_ms' => $durationMs, 'total_db_ms' => $dbMs, 'total_queries' => $queries]],
                ['day', 'route'],
                [
                    'hits' => DB::raw('page_timing_stats.hits + 1'),
                    'slow_hits' => DB::raw('page_timing_stats.slow_hits + '.($slow ? 1 : 0)),
                    'total_ms' => DB::raw("page_timing_stats.total_ms + {$durationMs}"),
                    'max_ms' => DB::raw("CASE WHEN page_timing_stats.max_ms > {$durationMs} THEN page_timing_stats.max_ms ELSE {$durationMs} END"),
                    'total_db_ms' => DB::raw("page_timing_stats.total_db_ms + {$dbMs}"),
                    'total_queries' => DB::raw("page_timing_stats.total_queries + {$queries}"),
                ],
            );

            if ($slow) {
                SlowRequest::query()->create([
                    'route' => $route,
                    'method' => $request->method(),
                    'url' => self::redactedUrl($request),
                    'duration_ms' => $durationMs,
                    'db_ms' => $dbMs,
                    'query_count' => $queries,
                    'memory_mb' => (int) round(memory_get_peak_usage(true) / 1048576),
                    'status_code' => $response->getStatusCode(),
                    'user_id' => $request->user()->id,
                    'created_at' => now(),
                ]);
            }
        } catch (Throwable $e) {
            // Pengukuran tidak boleh mengganggu aplikasi (mis. tabel belum dimigrasi).
            report($e);
        }
    }

    /**
     * URL lengkap dengan filternya (supaya bisa diulang), tetapi nilai kolom pencarian bebas
     * (nama pembeli, nomor HP, nomor pesanan) disamarkan karena halaman performa bisa
     * dibuka user yang tidak berhak melihat data itu.
     */
    public static function redactedUrl(Request $request): string
    {
        $redact = config('performance.redact', []);
        $query = collect($request->query())
            ->map(fn ($value, $key) => in_array($key, $redact, true) && $value !== null && $value !== '' ? '***' : $value)
            ->all();

        $url = $request->url().($query ? '?'.http_build_query($query) : '');

        return Str::limit($url, 990, '');
    }
}
