<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\BundleRequest;
use App\Models\Bundle;
use App\Models\BundleItem;
use App\Models\ProductVariant;
use App\Services\SalesOrderService;
use App\Support\Frontend;
use App\Support\Master\Bundles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Produk paket (bundling). Paket tidak punya stok sendiri: stok tersedianya
 * dihitung dari komponen di gudang yang dipilih.
 */
class BundleController extends Controller
{
    public function index(Request $request, SalesOrderService $service): View|BinaryFileResponse
    {
        $warehouses = Bundles::warehouses();
        $warehouse = $warehouses->firstWhere('id', $request->integer('warehouse')) ?? $warehouses->first();
        $query = Bundles::query($request);

        if ($request->input('export') === 'xlsx') {
            return Bundles::export($query);
        }

        $bundles = $query->paginate(Bundles::PER_PAGE)->withQueryString();

        return view('master.bundles.index', [
            'bundles' => $bundles,
            'warehouses' => $warehouses,
            'warehouse' => $warehouse,
            'available' => $warehouse ? $service->bundleAvailability($warehouse->id, $bundles->getCollection()) : collect(),
        ]);
    }

    /**
     * Form paket baru. Dari tombol "Buat Paket" di halaman Pemetaan SKU, form
     * terisi SKU & nama listing marketplace dan isi awalnya varian yang sekarang
     * dipetakan (?sku=&name=&variant=&map=shopee:ID), lalu setelah disimpan
     * baris pemetaan itu langsung dipetakan ke paket baru.
     */
    public function create(Request $request): View
    {
        $bundle = new Bundle([
            'is_active' => true,
            'sku' => strtoupper(trim($request->string('sku')->toString())) ?: null,
            'name' => trim($request->string('name')->toString()) ?: null,
        ]);

        if ($variant = ProductVariant::find($request->integer('variant'))) {
            $bundle->setRelation('items', collect([new BundleItem(['product_variant_id' => $variant->id, 'qty' => 1])]));
        }

        return view('master.bundles.create', [...$this->formData($bundle), 'mapping' => Bundles::mappingToLink($request, $request->input('map'))]);
    }

    public function store(BundleRequest $request): RedirectResponse
    {
        $bundle = Bundles::save(new Bundle, $request->payload());

        if ($mapping = Bundles::mappingToLink($request, $request->input('map') ?? old('map'))) {
            $linked = Bundles::linkMapping($mapping, $bundle);

            return redirect()->to($linked['url'])->with('success', $linked['message']);
        }

        return redirect()->to(Frontend::url('master.bundles.index'))
            ->with('success', "Paket {$bundle->name} berhasil ditambahkan.");
    }

    public function edit(Bundle $bundle): View
    {
        $bundle->load('items');

        return view('master.bundles.edit', $this->formData($bundle));
    }

    public function update(BundleRequest $request, Bundle $bundle): RedirectResponse
    {
        Bundles::save($bundle, $request->payload());

        return redirect()->to(Frontend::url('master.bundles.index'))
            ->with('success', "Paket {$bundle->name} berhasil diperbarui.");
    }

    public function destroy(Bundle $bundle): RedirectResponse
    {
        if ($reason = Bundles::blocker($bundle)) {
            return back()->with('error', $reason);
        }

        $bundle->delete();

        return redirect()->to(Frontend::url('master.bundles.index'))
            ->with('success', "Paket {$bundle->name} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Bundle $bundle): array
    {
        return [
            'bundle' => $bundle,
            'variants' => Bundles::variantOptions($bundle),
        ];
    }
}
