<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\Performance;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Performa halaman: logikanya di App\Support\Admin\Performance (dipakai juga API Next.js). */
class PerformanceController extends Controller
{
    public const PERIODS = Performance::PERIODS;

    public function index(Request $request): View
    {
        return view('admin.performance.index', (new Performance($request))->viewData());
    }
}
