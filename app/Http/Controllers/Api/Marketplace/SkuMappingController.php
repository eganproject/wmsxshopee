<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Api\Concerns\RespondsForNext;
use App\Http\Controllers\Controller;
use App\Support\Marketplace\ShopActions;
use App\Support\Marketplace\SkuMappings;
use App\Support\SkuTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pemetaan SKU per toko untuk frontend Next.js. Izin mengikuti route web:
 * lihat = {platform}.view, ubah = {platform}.mapping, kirim ulang stok = {platform}.sync.
 */
class SkuMappingController extends Controller
{
    use RespondsForNext;

    public function index(Request $request, string $platform, int $shop): JsonResponse
    {
        $mappings = $this->mappings($request, $platform, $shop, 'view');
        $data = $mappings->api();
        $rows = $data['rows'];

        return response()->json([...$data, 'rows' => $rows->items(), 'pagination' => $this->paginated($rows), 'query' => $this->query($request)]);
    }

    public function store(Request $request, string $platform, int $shop): JsonResponse
    {
        return $this->respond($this->mappings($request, $platform, $shop, 'mapping')->store());
    }

    public function update(Request $request, string $platform, int $shop, int $mapping): JsonResponse
    {
        $mappings = $this->mappings($request, $platform, $shop, 'mapping');

        return $this->respond($mappings->update($mappings->mapping($mapping)));
    }

    public function destroy(Request $request, string $platform, int $shop, int $mapping): JsonResponse
    {
        $mappings = $this->mappings($request, $platform, $shop, 'mapping');

        return $this->respond($mappings->destroy($mappings->mapping($mapping)));
    }

    public function autoMatch(Request $request, string $platform, int $shop): JsonResponse
    {
        return $this->respond($this->mappings($request, $platform, $shop, 'mapping')->autoMatch());
    }

    public function fix(Request $request, string $platform, int $shop): JsonResponse
    {
        return $this->respond($this->mappings($request, $platform, $shop, 'mapping')->fix());
    }

    public function retryStock(Request $request, string $platform, int $shop): JsonResponse
    {
        return $this->respond($this->mappings($request, $platform, $shop, 'sync')->retryStock());
    }

    public function notBundle(Request $request, string $platform, int $shop, int $mapping): JsonResponse
    {
        $mappings = $this->mappings($request, $platform, $shop, 'mapping');

        return $this->respond($mappings->notBundle($mappings->mapping($mapping)));
    }

    public function pull(Request $request, string $platform, int $shop): JsonResponse
    {
        return $this->respond($this->mappings($request, $platform, $shop, 'mapping')->pull());
    }

    /** Pilihan SKU Optima (varian & paket) untuk kolom target; butuh hak pemetaan salah satu platform. */
    public function lookup(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['shopee.mapping', 'tiktok.mapping']), 403);

        return response()->json(SkuTargets::lookup($request->string('q')->toString()));
    }

    private function mappings(Request $request, string $platform, int $shop, string $ability): SkuMappings
    {
        abort_unless(in_array($platform, ['shopee', 'tiktok'], true) && $request->user()->can("{$platform}.{$ability}"), 403);

        return new SkuMappings($request, ShopActions::find($platform, $shop));
    }

    private function respond(array $result): JsonResponse
    {
        [$type, $message] = $result;

        return $this->result($message, $type);
    }
}
