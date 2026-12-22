<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\ProductRequest;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\Master\Products;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends MasterController
{
    public function index(Request $request): JsonResponse
    {
        $products = Products::query($request)->paginate(Products::PER_PAGE)->withQueryString();
        $filters = array_filter($request->only(['search', 'category', 'status']), 'filled');
        $can = $this->can($request, 'products');

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'category', 'status']),
            'options' => ['categories' => Products::categories()->all(), 'statuses' => $this->statusOptions()],
            'rows' => $products->getCollection()->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'image' => $p->primaryImage?->url(),
                'category' => $p->category,
                'brand' => $p->brand,
                'has_variants' => $p->has_variants,
                'variants_count' => $p->variants_count,
                'unit' => $p->unit?->code,
                'is_active' => $p->is_active,
                'label_url' => route('labels.products', ['products' => [$p->id]]),
                'edit_url' => Frontend::url('master.products.edit', $p),
            ])->all(),
            'pagination' => $this->paginated($products),
            'urls' => [
                'create' => Frontend::url('master.products.create'),
                'export' => route('master.products.index', [...$request->except('page'), 'export' => 'xlsx']),
                'labels' => route('labels.products'),
                'bulk_update' => $can['edit'] ? route('master.products.bulk-update', $filters) : null,
                'import' => $can['create'] ? route('master.products.import') : null,
                'barcodes' => route('master.barcodes.index'),
            ],
            'can' => $can,
        ]);
    }

    public function form(Request $request, ?Product $product = null): JsonResponse
    {
        if (! $product) {
            // Dari pesanan marketplace dengan SKU belum terdaftar: SKU & nama terisi.
            $sku = mb_substr(mb_strtoupper(trim($request->string('sku')->toString())), 0, 50);
            $product = new Product(['is_active' => true, 'has_variants' => false, 'sku' => $sku ?: null, 'name' => mb_substr(trim($request->string('name')->toString()), 0, 255) ?: null]);
            $product->setRelation('variants', collect());
            $product->setRelation('images', collect());
        } else {
            $product->load(['variants', 'images']);
        }

        $decimal = fn ($value) => $value === null ? null : rtrim(rtrim((string) $value, '0'), '.');
        $returnOrder = $this->returnOrder($request);

        return response()->json([
            'record' => [
                ...$product->only(['id', 'sku', 'name', 'category', 'brand', 'unit_id', 'description', 'notes']),
                'has_variants' => (bool) $product->has_variants,
                'is_active' => (bool) $product->is_active,
                'variants' => $product->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'sku' => $v->sku,
                    'name' => $v->name,
                    'barcode' => $v->barcode,
                    'weight_gram' => $v->weight_gram,
                    'length_cm' => $decimal($v->length_cm),
                    'width_cm' => $decimal($v->width_cm),
                    'height_cm' => $decimal($v->height_cm),
                    'min_stock' => $v->min_stock,
                    'pcs_per_carton' => $v->pcs_per_carton,
                    'is_active' => (bool) $v->is_active,
                ])->values()->all(),
                'images' => $product->images->sortBy('sort_order')->map(fn ($i) => ['id' => $i->id, 'url' => $i->url(), 'is_primary' => (bool) $i->is_primary])->values()->all(),
            ],
            'options' => [
                'units' => Products::unitOptions($product)->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->code} · {$u->name}"])->all(),
                'categories' => Products::categories()->all(),
                'max_images' => ProductRequest::MAX_IMAGES,
            ],
            'return_order' => $returnOrder ? ['id' => $returnOrder->id, 'number' => $returnOrder->number] : null,
            'urls' => ['back' => $returnOrder ? Frontend::url('sales.orders.show', $returnOrder) : Frontend::url('master.products.index')],
        ]);
    }

    /** Pesanan asal (bila produk dibuat dari halaman pesanan) untuk kembali setelah simpan. */
    private function returnOrder(Request $request): ?SalesOrder
    {
        $id = $request->integer('return_order');

        return $id && $request->user()->can('sales.view') ? SalesOrder::find($id) : null;
    }

    public function store(ProductRequest $request): JsonResponse
    {
        $product = Products::save(new Product, $request->payload(), $request->file('images', []));

        if ($order = $this->returnOrder($request)) {
            return $this->result("Produk {$product->name} ditambahkan. Pesanan dengan SKU yang sama dihubungkan otomatis.", redirect: Frontend::url('sales.orders.show', $order));
        }

        return $this->result("Produk {$product->name} berhasil ditambahkan.", redirect: Frontend::url('master.products.index'));
    }

    public function update(ProductRequest $request, Product $product): JsonResponse
    {
        Activity::track($product, fn () => Products::save($product, $request->payload(), $request->file('images', [])));

        return $this->result("Produk {$product->name} berhasil diperbarui.", redirect: Frontend::url('master.products.index'));
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($reason = Products::blocker($product)) {
            return $this->result($reason, 'error');
        }

        Products::delete($product);

        return $this->result("Produk {$product->name} berhasil dihapus.");
    }
}
