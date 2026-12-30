<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Support\Inventory\StockList;
use App\Support\StockOverview;
use App\Support\XlsxExport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StockController extends Controller
{
    /**
     * Stok per SKU (fisik, dipesan, tersedia, tertahan), saldo per lokasi bin, atau paket virtual.
     * Halaman ini hanya membaca; query-nya di App\Support\Inventory\StockList (dipakai API juga).
     */
    public function index(Request $request): View|BinaryFileResponse
    {
        $list = new StockList($request);

        return match ($list->mode) {
            'location' => $this->byLocation($list),
            'bundle' => $this->byBundle($list),
            default => $this->byVariant($list),
        };
    }

    private function byBundle(StockList $list): View|BinaryFileResponse
    {
        $query = $list->bundleQuery();

        if ($this->exporting()) {
            $bundles = $query->get();
            $data = $list->bundleLevels($bundles);

            return XlsxExport::download('stok-paket-virtual-'.now()->format('Ymd-His').'.xlsx',
                ['SKU Paket', 'Nama Paket', 'Jenis', 'Isi Paket', 'Dipesan', 'Tersedia', ...($list->warehouseId ? ['Stok Jual'] : []), 'Status'],
                $bundles->map(fn (Bundle $b) => [
                    $b->sku, $b->name, 'Virtual',
                    $b->items->map(fn ($item) => $item->variant?->sku.' × '.$item->qty)->implode(', '),
                    (int) ($data['reserved'][$b->id] ?? 0), (int) ($data['available'][$b->id] ?? 0),
                    ...($list->warehouseId ? [(int) ($data['sellable'][$b->id] ?? 0)] : []),
                    $b->is_active ? 'Aktif' : 'Nonaktif',
                ]));
        }

        $stocks = $query->paginate($list->perPage())->withQueryString();

        return view('inventory.stocks.index', [
            'searchTerms' => count($list->terms),
            'stocks' => $stocks,
            'mode' => 'bundle',
            'warehouses' => $list->warehouses(),
            'filter' => null,
            'bundleLevels' => $list->bundleLevels($stocks->getCollection()),
            'sellable' => collect(),
            'picked' => collect(),
        ]);
    }

    private function byVariant(StockList $list): View|BinaryFileResponse
    {
        $query = $list->variantQuery();
        $totals = $this->exporting() ? null : StockOverview::totals(clone $query);

        $query->with('product.unit')->orderBy('product_variants.sku');

        if ($this->exporting()) {
            $rows = $query->get();
            $levels = $list->sellable($rows->pluck('id')->all());

            return XlsxExport::download('stok-per-sku-'.now()->format('Ymd-His').'.xlsx',
                ['SKU', 'Produk', 'Varian', 'Satuan', 'Fisik', 'Dipesan', 'Tersedia', 'Tertahan (Draft)', ...($list->warehouseId ? ['Stok Jual'] : []), 'Stok Minimum', 'Status', 'Jumlah Lokasi'],
                $rows->map(fn ($v) => [
                    $v->sku, $v->product?->name, $v->name, $v->product?->unit?->code,
                    (int) $v->on_hand, (int) $v->reserved, (int) $v->available, (int) $v->held,
                    ...($list->warehouseId ? [(int) ($levels[$v->id] ?? 0)] : []),
                    $v->minimum === null ? null : (int) $v->minimum,
                    StockOverview::STATUSES[StockOverview::status($v)]['label'],
                    (int) $v->location_count,
                ]));
        }

        $stocks = $query->paginate($list->perPage())->withQueryString();
        $cartons = $list->cartonsByVariant($stocks->pluck('id')->all());
        $canViewCartons = $list->canViewCartons();

        return view('inventory.stocks.index', [
            'searchTerms' => count($list->terms),
            'stocks' => $stocks,
            'cartonInfo' => $stocks->getCollection()->mapWithKeys(fn ($v) => [$v->id => StockList::cartonInfo($cartons[$v->id] ?? null, (int) $v->on_hand, $v->on_hand > 0 ? $v->cartonLabel((int) $v->on_hand) : null, StockList::cartonsUrl($canViewCartons, $v->id, $list->warehouseId))]),
            'mode' => 'variant',
            'warehouses' => $list->warehouses(),
            'totals' => $totals,
            'filter' => $list->filter,
            'sellable' => $list->sellable($stocks->pluck('id')->all()),
            'picked' => collect(),
        ]);
    }

    private function byLocation(StockList $list): View|BinaryFileResponse
    {
        $totalQty = $this->exporting() ? 0 : (int) $list->locationQuery()->sum('stocks.qty');
        $pickedQty = $list->pickedQty();
        $query = $list->locationOrdered();

        if ($this->exporting()) {
            return XlsxExport::download('stok-per-lokasi-'.now()->format('Ymd-His').'.xlsx',
                ['Gudang', 'Lokasi', 'SKU', 'Barcode', 'Produk', 'Varian', 'Satuan', 'Fisik', 'Sudah Diambil', 'Bebas'],
                $query->lazy(500)->map(fn ($s) => [
                    $s->warehouse?->code, $s->location?->code ?? 'Tanpa bin', $s->variant?->sku, $s->variant?->barcode, $s->variant?->product?->name,
                    $s->variant?->name, $s->variant?->product?->unit?->code, (int) $s->qty, $pickedQty($s), (int) $s->qty - $pickedQty($s),
                ]));
        }

        $stocks = $query->paginate($list->perPage())->withQueryString();
        $cartons = $list->cartonsByStock($stocks->getCollection());
        $canViewCartons = $list->canViewCartons();

        return view('inventory.stocks.index', [
            'searchTerms' => count($list->terms),
            'stocks' => $stocks,
            'cartonInfo' => $stocks->getCollection()->mapWithKeys(fn ($s) => [$s->id => StockList::cartonInfo(
                $cartons[StockList::stockKey($s->product_variant_id, $s->warehouse_id, $s->warehouse_location_id)] ?? null,
                (int) $s->qty, $s->variant->cartonLabel((int) $s->qty),
                StockList::cartonsUrl($canViewCartons, $s->product_variant_id, $s->warehouse_id, $s->warehouse_location_id),
            )]),
            'mode' => 'location',
            'warehouses' => $list->warehouses(),
            'totalQty' => $totalQty,
            'filter' => null,
            'sellable' => collect(),
            'picked' => $stocks->getCollection()->mapWithKeys(fn ($s) => [$s->id => $pickedQty($s)]),
        ]);
    }

    private function exporting(): bool
    {
        return request()->input('export') === 'xlsx';
    }
}
