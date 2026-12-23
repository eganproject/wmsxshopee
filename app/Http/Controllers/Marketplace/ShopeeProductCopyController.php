<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\ShopeeProductCopy;
use App\Support\Marketplace\ProductCopies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Salin Produk antar toko Shopee. Logikanya di App\Support\Marketplace\ProductCopies,
 * dipakai juga oleh API Next.js.
 */
class ShopeeProductCopyController extends Controller
{
    public function index(Request $request): View
    {
        return view('marketplace.copy-products.index', (new ProductCopies($request))->viewData());
    }

    public function store(Request $request): RedirectResponse
    {
        [$type, $message, $redirect] = (new ProductCopies($request))->store();

        return redirect($redirect)->with($type, $message);
    }

    public function show(ShopeeProductCopy $copy): View
    {
        return view('marketplace.copy-products.show', ProductCopies::showData($copy));
    }

    /** Salin ulang produk yang gagal dalam satu batch baru dengan opsi yang sama. */
    public function retry(Request $request, ShopeeProductCopy $copy): RedirectResponse
    {
        [$type, $message, $redirect] = (new ProductCopies($request))->retry($copy);

        return ($redirect ? redirect($redirect) : back())->with($type, $message);
    }
}
