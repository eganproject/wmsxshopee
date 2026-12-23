<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\MobileAppRelease;
use App\Support\Admin\MobileReleases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kelola versi APK aplikasi Android: upload file APK (atau ambil dari GitHub
 * Release), catatan perubahan, dan tanda wajib update.
 */
class ReleaseController extends Controller
{
    public function create(Request $request): View
    {
        return view('mobile-app.releases.create', (new MobileReleases($request))->createViewData());
    }

    public function store(Request $request): RedirectResponse
    {
        [$type, $message] = (new MobileReleases($request))->store();

        return redirect()->route('mobile.app')->with($type, $message);
    }

    public function edit(MobileAppRelease $release): View
    {
        return view('mobile-app.releases.edit', ['release' => $release]);
    }

    /** Hanya catatan & tanda wajib yang bisa diubah; file & nomor build tetap. */
    public function update(Request $request, MobileAppRelease $release): RedirectResponse
    {
        [$type, $message] = (new MobileReleases($request))->update($release);

        return redirect()->route('mobile.app')->with($type, $message);
    }

    public function destroy(Request $request, MobileAppRelease $release): RedirectResponse
    {
        [$type, $message] = (new MobileReleases($request))->destroy($release);

        return redirect()->route('mobile.app')->with($type, $message);
    }
}
