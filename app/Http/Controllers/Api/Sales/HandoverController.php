<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\ShipmentHandover;
use App\Services\FulfillmentScan;
use App\Support\Sales\Handovers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Serah Terima kurir untuk frontend Next.js (/app/serah-terima). */
class HandoverController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        return response()->json(Handovers::indexApi($request));
    }

    public function scan(Request $request, FulfillmentScan $scan): JsonResponse
    {
        [$type, $message, $speech] = Handovers::scan($request, $scan);

        // speech: nama ekspedisi yang diucapkan browser setelah scan berhasil (null bila gagal).
        return response()->json(['type' => $type, 'message' => $message, 'redirect' => null, 'speech' => $speech]);
    }

    public function show(Request $request, ShipmentHandover $handover): JsonResponse
    {
        return response()->json(Handovers::showApi($handover, $request->user()));
    }
}
