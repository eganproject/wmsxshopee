<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Support\Inventory\Areas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Isi zona / rak / bin untuk halaman Next.js (tujuan QR label). */
class AreaController extends Controller
{
    public function zone(Request $request, WarehouseZone $zone): JsonResponse
    {
        return response()->json(Areas::zoneApi($zone, $request->user()));
    }

    public function rack(Request $request, WarehouseRack $rack): JsonResponse
    {
        return response()->json(Areas::rackApi($rack, $request->user()));
    }

    public function bin(Request $request, string $code): JsonResponse
    {
        $matches = Areas::binMatches($request, $code);

        abort_if($matches->isEmpty(), 404);

        return response()->json(Areas::binApi($request, $matches, $request->user()));
    }
}
