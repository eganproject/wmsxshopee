<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageTimingStat;
use App\Models\SlowRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * Performa halaman: ringkasan waktu respons per route (dicatat RecordRequestTiming)
 * dan daftar request yang lebih lama dari batas performance.slow_ms.
 */
class PerformanceController extends Controller
{
    public const PERIODS = [7, 30, 60];

    public function index(Request $request): View
    {
        $days = in_array($request->integer('days'), self::PERIODS, true) ? $request->integer('days') : self::PERIODS[0];
        $since = today()->subDays($days - 1);
        $route = $request->string('route')->trim()->toString();
        $sort = in_array($request->input('sort'), ['avg', 'max', 'hits', 'slow', 'total'], true) ? $request->input('sort') : 'total';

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

        return view('admin.performance.index', [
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
        ]);
    }
}
