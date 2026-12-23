<?php

namespace App\Http\Controllers\Shopee;

use App\Http\Controllers\Controller;
use App\Models\ShopeeShop;
use App\Models\ShopeeSkuMapping;
use App\Support\Marketplace\SkuMappings;
use App\Support\SkuTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pemetaan SKU toko Shopee (Blade). Logika ada di App\Support\Marketplace\SkuMappings, dipakai juga API Next.js. */
class ShopeeSkuMappingController extends Controller
{
    public function index(Request $request, ShopeeShop $shop): View|BinaryFileResponse
    {
        $mappings = new SkuMappings($request, $shop);

        return $mappings->wantsExport() ? $mappings->export() : view('shopee.mappings.index', $mappings->viewData());
    }

    /** Tambah baris manual (sebelum bisa ditarik dari marketplace, atau untuk koreksi). */
    public function store(Request $request, ShopeeShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->store());
    }

    public function update(Request $request, ShopeeShop $shop, ShopeeSkuMapping $mapping): RedirectResponse
    {
        abort_unless($mapping->shopee_shop_id === $shop->id, 404);

        return $this->flash((new SkuMappings($request, $shop))->update($mapping));
    }

    public function destroy(Request $request, ShopeeShop $shop, ShopeeSkuMapping $mapping): RedirectResponse
    {
        abort_unless($mapping->shopee_shop_id === $shop->id, 404);

        return $this->flash((new SkuMappings($request, $shop))->destroy($mapping));
    }

    public function autoMatch(Request $request, ShopeeShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->autoMatch());
    }

    /** Tombol di card Masalah pemetaan: petakan ulang SKU yang beda dari SKU gudang. */
    public function fix(Request $request, ShopeeShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->fix());
    }

    /** Tombol di card Masalah pemetaan: kirim ulang stok toko ini sekarang. */
    public function retryStock(Request $request, ShopeeShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->retryStock());
    }

    /** Tombol "Bukan paket" di baris SKU mirip paket. */
    public function notBundle(Request $request, ShopeeShop $shop, ShopeeSkuMapping $mapping): RedirectResponse
    {
        abort_unless($mapping->shopee_shop_id === $shop->id, 404);

        return $this->flash((new SkuMappings($request, $shop))->notBundle($mapping));
    }

    /** Tarik daftar produk & variasi dari marketplace lalu cocokkan otomatis. */
    public function pull(Request $request, ShopeeShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->pull());
    }

    /** Pilihan target pemetaan untuk Tom Select: varian gudang & paket (dipakai route shopee & tiktok). */
    public function lookup(Request $request): JsonResponse
    {
        return response()->json(SkuTargets::lookup($request->string('q')->toString()));
    }

    private function flash(array $result): RedirectResponse
    {
        [$type, $message] = $result;

        return back()->with($type, $message);
    }
}
