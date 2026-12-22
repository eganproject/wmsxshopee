<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Requests\Master\BundleRequest;
use App\Models\Bundle;
use App\Models\BundleItem;
use App\Models\ProductVariant;
use App\Services\SalesOrderService;
use App\Support\Frontend;
use App\Support\Master\Bundles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BundleController extends MasterController
{
    public function index(Request $request, SalesOrderService $service): JsonResponse
    {
        $warehouses = Bundles::warehouses();
        $warehouse = $warehouses->firstWhere('id', $request->integer('warehouse')) ?? $warehouses->first();
        $bundles = Bundles::query($request)->paginate(Bundles::PER_PAGE)->withQueryString();
        $available = $warehouse ? $service->bundleAvailability($warehouse->id, $bundles->getCollection()) : collect();
        $can = $this->can($request, 'products');

        return response()->json([
            'query' => $this->query($request),
            'filtered' => $request->hasAny(['search', 'status', 'warehouse']),
            'warehouse' => $warehouse ? ['id' => $warehouse->id, 'code' => $warehouse->code] : null,
            'options' => [
                'warehouses' => $warehouses->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->all(),
                'statuses' => $this->statusOptions(),
            ],
            'rows' => $bundles->getCollection()->map(fn (Bundle $b) => [
                'id' => $b->id,
                'sku' => $b->sku,
                'name' => $b->name,
                'barcode' => $b->barcode,
                'items' => $b->items->map(fn ($item) => [
                    'qty' => $item->qty,
                    'sku' => $item->variant?->sku,
                    'name' => $item->variant ? $item->variant->product->name.($item->variant->name ? ' / '.$item->variant->name : '') : null,
                ])->all(),
                'price' => (float) $b->price,
                'available' => (int) ($available[$b->id] ?? 0),
                'is_active' => $b->is_active,
                'label_url' => route('labels.products', ['bundles' => [$b->id]]),
                'edit_url' => Frontend::url('master.bundles.edit', $b),
            ])->all(),
            'pagination' => $this->paginated($bundles),
            'urls' => [
                'create' => Frontend::url('master.bundles.create'),
                'export' => route('master.bundles.index', [...$request->except('page'), 'export' => 'xlsx']),
                'labels' => route('labels.products'),
                'import' => $can['create'] ? route('master.bundles.import') : null,
            ],
            'can' => $can,
        ]);
    }

    public function form(Request $request, ?Bundle $bundle = null): JsonResponse
    {
        $mapping = null;

        if (! $bundle) {
            $bundle = new Bundle([
                'is_active' => true,
                'sku' => strtoupper(trim($request->string('sku')->toString())) ?: null,
                'name' => trim($request->string('name')->toString()) ?: null,
            ]);
            $bundle->setRelation('items', collect());

            if ($variant = ProductVariant::find($request->integer('variant'))) {
                $bundle->setRelation('items', collect([new BundleItem(['product_variant_id' => $variant->id, 'qty' => 1])]));
            }

            $mapping = Bundles::mappingToLink($request, $request->input('map'));
        } else {
            $bundle->load('items');
        }

        return response()->json([
            'record' => [
                ...$bundle->only(['id', 'sku', 'name', 'barcode', 'description']),
                'price' => $bundle->price !== null ? (float) $bundle->price : null,
                'is_active' => (bool) $bundle->is_active,
                'items' => $bundle->items->map(fn ($i) => ['product_variant_id' => $i->product_variant_id, 'qty' => $i->qty])->values()->all(),
            ],
            'options' => ['variants' => Bundles::variantOptions($bundle)->all()],
            // Pemetaan marketplace yang akan dipetakan ke paket baru (dari tombol Buat Paket di Pemetaan SKU).
            'map' => $mapping ? $request->input('map') : null,
            'urls' => ['back' => Frontend::url('master.bundles.index')],
        ]);
    }

    public function store(BundleRequest $request): JsonResponse
    {
        $bundle = Bundles::save(new Bundle, $request->payload());

        if ($mapping = Bundles::mappingToLink($request, $request->input('map'))) {
            $linked = Bundles::linkMapping($mapping, $bundle);

            return $this->result($linked['message'], redirect: $linked['url']);
        }

        return $this->result("Paket {$bundle->name} berhasil ditambahkan.", redirect: Frontend::url('master.bundles.index'));
    }

    public function update(BundleRequest $request, Bundle $bundle): JsonResponse
    {
        Bundles::save($bundle, $request->payload());

        return $this->result("Paket {$bundle->name} berhasil diperbarui.", redirect: Frontend::url('master.bundles.index'));
    }

    public function destroy(Bundle $bundle): JsonResponse
    {
        if ($reason = Bundles::blocker($bundle)) {
            return $this->result($reason, 'error');
        }

        $bundle->delete();

        return $this->result("Paket {$bundle->name} berhasil dihapus.");
    }
}
