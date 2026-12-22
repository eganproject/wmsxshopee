<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Frontend;
use App\Support\Reports\Reports;
use App\Support\ReportsMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Laporan stok untuk frontend Next.js: menu laporan dan isi satu laporan (deklaratif). */
class ReportController extends Controller
{
    use RespondsForNext;

    public function index(): JsonResponse
    {
        return response()->json(['groups' => Reports::groups()]);
    }

    public function show(Request $request, string $report): JsonResponse
    {
        $key = Reports::keyForSlug($report) ?? $report;
        $instance = Reports::make($key, $request);
        $menu = collect(ReportsMenu::items())->firstWhere('route', 'reports.'.$key);
        $data = $instance->api();
        $rows = $data['rows'];

        return response()->json([
            'report' => [
                'key' => $key,
                'title' => $menu['label'],
                'icon' => substr($menu['icon'], strlen('heroicon-o-')),
                'description' => $data['description'],
                'note' => $data['note'] ?? null,
                'submit_label' => $data['submit_label'] ?? 'Filter',
            ],
            'tabs' => Reports::tabs(),
            'actions' => $data['actions'] ?? [],
            'filters' => $data['filters'],
            'filtered' => $instance->filtered(),
            'cards' => $data['cards'],
            'columns' => $data['columns'],
            'rows' => $rows->items(),
            'pagination' => $this->paginated($rows),
            'empty' => $data['empty'],
            'query' => $this->query($request),
            'urls' => ['export' => $instance->exportUrl(), 'index' => Frontend::url('reports.index')],
        ]);
    }
}
