<?php

namespace App\Http\Controllers\Api\Master;

use App\Models\BarcodeScanMiss;
use App\Models\ProductBarcode;
use App\Support\Master\BarcodeAliases;
use App\Support\SkuTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Barcode alias & barcode tidak dikenali untuk halaman Next.js; aturan sama dengan Master\BarcodeController. */
class BarcodeController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $aliases = BarcodeAliases::query($request)->paginate(BarcodeAliases::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => $this->query($request),
            ...BarcodeAliases::api($request, $aliases),
            'pagination' => $this->paginated($aliases),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->result(BarcodeAliases::store($request));
    }

    public function destroy(ProductBarcode $barcode): JsonResponse
    {
        return $this->result(BarcodeAliases::destroy($barcode));
    }

    /** Pilihan varian (RemoteSelect): SKU, barcode, alias atau nama. */
    public function lookup(Request $request): JsonResponse
    {
        return response()->json(SkuTargets::variants($request->string('q')->toString()));
    }

    public function misses(Request $request): JsonResponse
    {
        $misses = BarcodeAliases::missesQuery($request)->paginate(BarcodeAliases::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => $this->query($request),
            ...BarcodeAliases::missesApi($request, $misses),
            'pagination' => $this->paginated($misses),
        ]);
    }

    public function resolve(Request $request, BarcodeScanMiss $miss): JsonResponse
    {
        $result = BarcodeAliases::resolve($request, $miss);

        return $this->result($result['message'], $result['type']);
    }
}
