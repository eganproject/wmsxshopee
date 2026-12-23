<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\MobileAppRelease;
use App\Support\Admin\MobileReleases;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Halaman Aplikasi Android & versi APK untuk frontend Next.js. */
class MobileAppController extends Controller
{
    use RespondsForNext;

    public function page(Request $request): JsonResponse
    {
        return response()->json((new MobileReleases($request))->pageApi());
    }

    public function form(Request $request, ?MobileAppRelease $release = null): JsonResponse
    {
        return response()->json((new MobileReleases($request))->formApi($release));
    }

    public function store(Request $request): JsonResponse
    {
        [$type, $message, $redirect] = (new MobileReleases($request))->store();

        return $this->result($message, $type, $redirect);
    }

    public function update(Request $request, MobileAppRelease $release): JsonResponse
    {
        [$type, $message, $redirect] = (new MobileReleases($request))->update($release);

        return $this->result($message, $type, $redirect);
    }

    public function destroy(Request $request, MobileAppRelease $release): JsonResponse
    {
        [$type, $message] = (new MobileReleases($request))->destroy($release);

        return $this->result($message, $type);
    }
}
