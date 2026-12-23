<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Marketplace\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pengaturan Marketplace (kredensial Shopee & TikTok) untuk frontend Next.js. */
class SettingController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        return response()->json((new Settings($request))->api());
    }

    public function updateShopee(Request $request): JsonResponse
    {
        [$type, $message] = (new Settings($request))->updateShopee();

        return $this->result($message, $type);
    }

    public function updateTiktok(Request $request): JsonResponse
    {
        [$type, $message] = (new Settings($request))->updateTiktok();

        return $this->result($message, $type);
    }
}
