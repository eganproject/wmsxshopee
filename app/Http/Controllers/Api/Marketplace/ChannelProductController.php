<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Marketplace\ChannelProducts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Produk Channel untuk frontend Next.js: listing marketplace per toko dengan variasinya. */
class ChannelProductController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $data = (new ChannelProducts($request))->api();

        return response()->json([...$data, 'pagination' => $this->paginated($data['pagination']), 'query' => $this->query($request)]);
    }

    public function autoMatch(Request $request): JsonResponse
    {
        [$type, $message] = (new ChannelProducts($request))->autoMatch();

        return $this->result($message, $type);
    }
}
