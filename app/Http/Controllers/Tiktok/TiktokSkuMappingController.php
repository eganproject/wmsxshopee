<?php

namespace App\Http\Controllers\Tiktok;

use App\Http\Controllers\Controller;
use App\Models\TiktokShop;
use App\Models\TiktokSkuMapping;
use App\Support\Marketplace\SkuMappings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pemetaan SKU toko TikTok (Blade). Logika ada di App\Support\Marketplace\SkuMappings, dipakai juga API Next.js. */
class TiktokSkuMappingController extends Controller
{
    public function index(Request $request, TiktokShop $shop): View|BinaryFileResponse
    {
        $mappings = new SkuMappings($request, $shop);

        return $mappings->wantsExport() ? $mappings->export() : view('tiktok.mappings.index', $mappings->viewData());
    }

    /** Tambah baris manual (sebelum bisa ditarik dari marketplace, atau untuk koreksi). */
    public function store(Request $request, TiktokShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->store());
    }

    public function update(Request $request, TiktokShop $shop, TiktokSkuMapping $mapping): RedirectResponse
    {
        abort_unless($mapping->tiktok_shop_id === $shop->id, 404);

        return $this->flash((new SkuMappings($request, $shop))->update($mapping));
    }

    public function destroy(Request $request, TiktokShop $shop, TiktokSkuMapping $mapping): RedirectResponse
    {
        abort_unless($mapping->tiktok_shop_id === $shop->id, 404);

        return $this->flash((new SkuMappings($request, $shop))->destroy($mapping));
    }

    public function autoMatch(Request $request, TiktokShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->autoMatch());
    }

    /** Tombol di card Masalah pemetaan: petakan ulang SKU yang beda dari SKU gudang. */
    public function fix(Request $request, TiktokShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->fix());
    }

    /** Tombol di card Masalah pemetaan: kirim ulang stok toko ini sekarang. */
    public function retryStock(Request $request, TiktokShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->retryStock());
    }

    /** Tombol "Bukan paket" di baris SKU mirip paket. */
    public function notBundle(Request $request, TiktokShop $shop, TiktokSkuMapping $mapping): RedirectResponse
    {
        abort_unless($mapping->tiktok_shop_id === $shop->id, 404);

        return $this->flash((new SkuMappings($request, $shop))->notBundle($mapping));
    }

    /** Tarik daftar produk & variasi dari marketplace lalu cocokkan otomatis. */
    public function pull(Request $request, TiktokShop $shop): RedirectResponse
    {
        return $this->flash((new SkuMappings($request, $shop))->pull());
    }

    private function flash(array $result): RedirectResponse
    {
        [$type, $message] = $result;

        return back()->with($type, $message);
    }
}
