<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Models\ShopeeProductCopy;
use App\Support\Marketplace\ProductCopies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Salin Produk antar toko Shopee untuk frontend Next.js (izin shopee.copy di route). */
class ProductCopyController extends Controller
{
    use RespondsForNext;

    public function index(Request $request): JsonResponse
    {
        $data = (new ProductCopies($request))->api();
        $rows = $data['pagination'];

        return response()->json([...$data, 'pagination' => $rows ? $this->paginated($rows) : null, 'query' => $this->query($request)]);
    }

    public function store(Request $request): JsonResponse
    {
        [$type, $message, $redirect] = (new ProductCopies($request))->store();

        return $this->result($message, $type, $redirect);
    }

    public function show(ShopeeProductCopy $copy): JsonResponse
    {
        return response()->json(ProductCopies::showApi($copy));
    }

    public function retry(Request $request, ShopeeProductCopy $copy): JsonResponse
    {
        [$type, $message, $redirect] = (new ProductCopies($request))->retry($copy);

        return $this->result($message, $type, $redirect);
    }
}
