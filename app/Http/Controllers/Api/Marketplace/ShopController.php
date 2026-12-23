<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Marketplace\ShopActions;
use App\Support\Marketplace\Shops;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Toko Marketplace untuk frontend Next.js: daftar + aksi per toko (izin per platform dicek di tiap aksi). */
class ShopController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        return response()->json([...(new Shops($request))->api(), 'query' => $this->query($request)]);
    }

    public function update(Request $request, string $platform, int $shop): JsonResponse
    {
        abort_unless($request->user()->can("{$platform}.connect"), 403);
        [$type, $message] = ShopActions::update($request, ShopActions::find($platform, $shop));

        return $this->result($message, $type);
    }

    public function refresh(Request $request, string $platform, int $shop): JsonResponse
    {
        abort_unless($request->user()->can("{$platform}.connect"), 403);
        [$type, $message] = ShopActions::refresh(ShopActions::find($platform, $shop));

        return $this->result($message, $type);
    }

    public function sync(Request $request, string $platform, int $shop): JsonResponse
    {
        abort_unless($request->user()->can("{$platform}.sync"), 403);
        [$type, $message] = ShopActions::sync($request, ShopActions::find($platform, $shop));

        return $this->result($message, $type);
    }

    public function destroy(Request $request, string $platform, int $shop): JsonResponse
    {
        abort_unless($request->user()->can("{$platform}.connect"), 403);
        [$type, $message] = ShopActions::destroy(ShopActions::find($platform, $shop));

        return $this->result($message, $type);
    }

    public function orderProcessing(Request $request, string $platform, int $shop): JsonResponse
    {
        ShopActions::guardOrderProcessing($request);
        [$type, $message] = ShopActions::orderProcessing($request, $platform, ShopActions::find($platform, $shop, withoutScope: true));

        return $this->result($message ?? 'Tidak ada perubahan.', $type ?? 'info');
    }

    public function syncProducts(Request $request): JsonResponse
    {
        [$type, $message] = ShopActions::syncProducts($request);

        return $this->result($message, $type);
    }
}
