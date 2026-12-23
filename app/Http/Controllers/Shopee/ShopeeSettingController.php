<?php

namespace App\Http\Controllers\Shopee;

use App\Http\Controllers\Controller;
use App\Support\Frontend;
use App\Support\Marketplace\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShopeeSettingController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        [$type, $message] = (new Settings($request))->updateShopee();

        return redirect(Frontend::url('marketplace.settings', ['tab' => 'shopee']))->with($type, $message);
    }
}
