<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Support\Marketplace\ChannelProducts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Produk Channel (seperti di Ginee): semua listing marketplace per toko dengan
 * variasinya. Logikanya di App\Support\Marketplace\ChannelProducts, dipakai juga
 * oleh API Next.js.
 */
class MarketplaceChannelProductController extends Controller
{
    public function index(Request $request): View
    {
        return view('marketplace.channel-products', (new ChannelProducts($request))->viewData());
    }

    /** Tombol "Cocokkan Otomatis" di semua toko yang boleh dipetakan user ini. */
    public function autoMatch(Request $request): RedirectResponse
    {
        [$type, $message] = (new ChannelProducts($request))->autoMatch();

        return back()->with($type, $message);
    }
}
