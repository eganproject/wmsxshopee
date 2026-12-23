<?php

namespace App\Http\Controllers\Tiktok;

use App\Http\Controllers\Controller;
use App\Support\Frontend;
use App\Support\Marketplace\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TiktokSettingController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        [$type, $message] = (new Settings($request))->updateTiktok();

        return redirect(Frontend::url('marketplace.settings', ['tab' => 'tiktok']))->with($type, $message);
    }
}
