<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Marketplace\ProductStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Status Produk Marketplace untuk frontend Next.js. */
class ProductStatusController extends Controller
{
    use RespondsForNext;

    public function __invoke(Request $request): JsonResponse
    {
        $data = (new ProductStatus($request))->api();
        $rows = $data['rows'];

        return response()->json([...$data, 'rows' => $rows->items(), 'pagination' => $this->paginated($rows), 'query' => $this->query($request)]);
    }
}
