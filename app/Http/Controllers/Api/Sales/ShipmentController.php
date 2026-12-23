<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\Shopee\ShopeeLogistics;
use App\Services\Tiktok\TiktokLogistics;
use App\Support\Frontend;
use App\Support\Sales\Shipments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Atur Pengiriman satu pesanan untuk halaman Next.js (/app/pesanan/{order}/pengiriman). */
class ShipmentController extends Controller
{
    use RespondsForNext;

    /** Tidak bisa diatur → {blocked, message, redirect}; selain itu pilihan kirim + nilai pesanan. */
    public function show(Request $request, SalesOrder $order, ShopeeLogistics $logistics, TiktokLogistics $tiktok): JsonResponse
    {
        if ($blocked = Shipments::blocked($order)) {
            return response()->json(['blocked' => true, 'message' => $blocked, 'redirect' => Frontend::url('sales.orders.show', $order)]);
        }

        return response()->json(['blocked' => false, ...Shipments::api($order, $logistics, $tiktok, $request->user())]);
    }

    public function store(Request $request, SalesOrder $order, ShopeeLogistics $logistics, TiktokLogistics $tiktok): JsonResponse
    {
        $result = Shipments::store($request, $order, $logistics, $tiktok);

        return $this->result($result['message'], $result['type'], $result['type'] === 'error' ? null : Frontend::url('sales.orders.show', $order));
    }
}
