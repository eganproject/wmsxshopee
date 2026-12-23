<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Admin\SettingsHub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Halaman Pengaturan (hub) untuk frontend Next.js. */
class SettingsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(SettingsHub::api($request->user()));
    }
}
