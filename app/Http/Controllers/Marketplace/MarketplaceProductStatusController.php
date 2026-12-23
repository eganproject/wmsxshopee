<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Support\Marketplace\ProductStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Status produk Optima di semua toko marketplace (Shopee & TikTok). Query,
 * ringkasan dan ekspor ada di App\Support\Marketplace\ProductStatus (dipakai
 * juga oleh API Next.js).
 */
class MarketplaceProductStatusController extends Controller
{
    public const STATUSES = [
        'unlinked' => 'Belum terhubung',
        'linked' => 'Sudah terhubung',
        'error' => 'Gagal kirim stok',
    ];

    public function __invoke(Request $request): View|BinaryFileResponse
    {
        $status = new ProductStatus($request);

        return $status->wantsExport() ? $status->export() : view('marketplace.products', $status->viewData());
    }
}
