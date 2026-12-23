<?php

namespace App\Support\Admin;

use App\Models\PageTimingStat;
use App\Models\SlowRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Performa halaman: ringkasan waktu respons per route (dicatat RecordRequestTiming)
 * dan daftar request yang lebih lama dari batas performance.slow_ms. Dipakai Blade & API.
 */
class Performance
{
    public const PERIODS = [7, 30, 60];

    public const SORTS = ['total' => 'Total waktu', 'avg' => 'Rata-rata', 'max' => 'Terlama', 'hits' => 'Jumlah', 'slow' => 'Lambat'];

    public function __construct(private Request $request) {}

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        $request = $this->request;
        $days = in_array($request->integer('days'), self::PERIODS, true) ? $request->integer('days') : self::PERIODS[0];
        $since = today()->subDays($days - 1);
        $route = $request->string('route')->trim()->toString();
        $sort = array_key_exists((string) $request->input('sort'), self::SORTS) ? $request->input('sort') : 'total';

        $stats = PageTimingStat::query()
            ->where('day', '>=', $since->toDateString())
            ->when($route !== '', fn ($q) => $q->where('route', 'like', "%{$route}%"))
            ->groupBy('route')
            ->selectRaw('route, SUM(hits) as hits, SUM(slow_hits) as slow_hits, SUM(total_ms) as total_ms, MAX(max_ms) as max_ms, SUM(total_db_ms) as total_db_ms, SUM(total_queries) as total_queries')
            ->get()
            ->map(fn (PageTimingStat $row) => [
                'route' => $row->route,
                'uri' => Route::getRoutes()->getByName($row->route)?->uri(),
                'hits' => (int) $row->hits,
                'slow_hits' => (int) $row->slow_hits,
                'avg_ms' => $row->hits ? (int) round($row->total_ms / $row->hits) : 0,
                'max_ms' => (int) $row->max_ms,
                'total_ms' => (int) $row->total_ms,
                'avg_db_ms' => $row->hits ? (int) round($row->total_db_ms / $row->hits) : 0,
                'avg_queries' => $row->hits ? (int) round($row->total_queries / $row->hits) : 0,
            ])
            ->sortByDesc(match ($sort) {
                'avg' => 'avg_ms',
                'max' => 'max_ms',
                'hits' => 'hits',
                'slow' => 'slow_hits',
                default => 'total_ms',
            })
            ->values();

        $slow = SlowRequest::query()
            ->with('user:id,name')
            ->where('created_at', '>=', $since->startOfDay())
            ->when($route !== '', fn ($q) => $q->where('route', 'like', "%{$route}%"))
            ->latest('id')
            ->paginate(25, ['*'], 'slow_page')
            ->withQueryString();

        return [
            'days' => $days,
            'periods' => self::PERIODS,
            'sort' => $sort,
            'route' => $route,
            'stats' => $stats,
            'slow' => $slow,
            'summary' => [
                'hits' => $stats->sum('hits'),
                'slow_hits' => $stats->sum('slow_hits'),
                'avg_ms' => $stats->sum('hits') ? (int) round($stats->sum('total_ms') / $stats->sum('hits')) : 0,
                'slow_ms' => (int) config('performance.slow_ms'),
                'enabled' => (bool) config('performance.enabled'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function api(): array
    {
        $data = $this->viewData();
        $slow = $data['slow'];

        return [
            ...$data,
            'sorts' => collect(self::SORTS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'stats' => $data['stats']->all(),
            'slow' => collect($slow->items())->map(fn (SlowRequest $item) => [
                'id' => $item->id,
                'date' => $item->created_at->format('d/m/Y'),
                'time' => $item->created_at->format('H:i:s'),
                'method' => $item->method,
                'route' => $item->route,
                'url' => $item->url,
                'user' => $item->user?->name,
                'duration_ms' => (int) $item->duration_ms,
                'query_count' => (int) $item->query_count,
                'db_ms' => (int) $item->db_ms,
                'memory_mb' => $item->memory_mb,
                'status_code' => (int) $item->status_code,
            ])->values()->all(),
            'slow_pagination' => $slow,
        ];
    }
}
