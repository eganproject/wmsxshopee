<?php

namespace App\Http\Controllers;

use App\Support\DashboardData;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Ringkasan operasional gudang. Datanya disusun App\Support\DashboardData,
 * yang juga dipakai API /api/dashboard untuk frontend Next.js.
 */
class DashboardController extends Controller
{
    public const RESI_DAYS = DashboardData::RESI_DAYS;

    public const RESI_MAX_DAYS = DashboardData::RESI_MAX_DAYS;

    public function __invoke(Request $request): View
    {
        return view('dashboard', DashboardData::for($request)->build());
    }
}
