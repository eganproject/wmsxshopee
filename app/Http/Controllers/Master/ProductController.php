<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ProductRequest;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\Master\Products;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    /** Batas gambar per produk, mengikuti batas foto produk di Shopee. */
    public const MAX_IMAGES = ProductRequest::MAX_IMAGES;

    public function index(Request $request): View|BinaryFileResponse
    {
        $query = Products::query($request);

        if ($request->input('export') === 'xlsx') {
            return Products::export($query);
        }

        return view('master.products.index', [
            'products' => $query->paginate(Products::PER_PAGE)->withQueryString(),
            'categories' => Products::categories(),
        ]);
    }

    public function create(Request $request): View
    {
        // Dari pesanan marketplace dengan SKU belum terdaftar: SKU & nama terisi,
        // supaya produk baru langsung cocok dengan SKU marketplace.
        $sku = mb_substr(mb_strtoupper(trim($request->string('sku')->toString())), 0, 50);
        $product = new Product(['is_active' => true, 'has_variants' => false, 'sku' => $sku ?: null, 'name' => mb_substr(trim($request->string('name')->toString()), 0, 255) ?: null]);
        $product->setRelation('variants', collect());
        $product->setRelation('images', collect());

        return view('master.products.create', [...$this->formData($product), 'returnOrder' => $this->returnOrder($request)]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = Products::save(new Product, $request->payload(), $request->file('images', []));

        if ($order = $this->returnOrder($request)) {
            return redirect()->to(Frontend::url('sales.orders.show', $order))
                ->with('success', "Produk {$product->name} ditambahkan. Pesanan dengan SKU yang sama dihubungkan otomatis.");
        }

        return redirect()->to(Frontend::url('master.products.index'))
            ->with('success', "Produk {$product->name} berhasil ditambahkan.");
    }

    /** Pesanan asal (bila produk dibuat dari halaman pesanan) untuk kembali setelah simpan. */
    private function returnOrder(Request $request): ?SalesOrder
    {
        $id = $request->integer('return_order');

        return $id && $request->user()->can('sales.view') ? SalesOrder::find($id) : null;
    }

    public function edit(Product $product): View
    {
        $product->load(['variants', 'images']);

        return view('master.products.edit', $this->formData($product));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        Activity::track($product, fn () => Products::save($product, $request->payload(), $request->file('images', [])));

        return redirect()->to(Frontend::url('master.products.index'))
            ->with('success', "Produk {$product->name} berhasil diperbarui.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($reason = Products::blocker($product)) {
            return back()->with('error', $reason);
        }

        Products::delete($product);

        return redirect()->to(Frontend::url('master.products.index'))
            ->with('success', "Produk {$product->name} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Product $product): array
    {
        return [
            'product' => $product,
            'units' => Products::unitOptions($product),
            'categories' => Products::categories(),
            'maxImages' => self::MAX_IMAGES,
        ];
    }
}
