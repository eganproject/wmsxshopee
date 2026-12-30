<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\Carton;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Stock;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Support\Barcodes;
use App\Support\ScanCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tombol Scan di tengah menu bawah: satu scan, aplikasi menebak maksudnya.
 * Resi / no. pesanan -> ringkasan pesanan & aksi berikutnya, kode rak -> isi rak,
 * SKU / barcode -> stok barang di gudang aktif.
 */
class ScanController extends Controller
{
    use MobileContext;

    public function __invoke(Request $request): View|RedirectResponse
    {
        $code = ScanCode::normalize($request->query('code'));
        if ($code === '') {
            return redirect()->route('mobile.home');
        }

        $user = $request->user();
        $warehouseId = $this->mobileWarehouseId($request);

        if ($user->canAny(['sales.view', 'sales.fulfill', 'returns.create']) && ($order = SalesOrder::findByScan($code))) {
            return view('mobile.scan-order', ['order' => $order->load(['courier', 'warehouse', 'items.variant.product'])]);
        }

        // QR surat jalan (tautan /t/{nomor}) atau nomor TAG / SJ → layar Transfer Masuk (terima / putaway / lihat).
        if ($user->can('inventory.view') && preg_match('/^(?:'.WarehouseTransfer::PREFIX.'|'.WarehouseTransfer::DELIVERY_NOTE_PREFIX.')-/i', $code) && ($transfer = WarehouseTransfer::findByNumber($code))) {
            return redirect()->route('mobile.transfers.show', $transfer);
        }

        // QR label koli (atau kode koli lama yang diimpor) → halaman koli di aplikasi.
        if ($user->can('cartons.view') && ($carton = Carton::findByCode($code)) && Carton::whereKey($carton->id)->exists()) {
            return redirect()->route('mobile.cartons', ['code' => $carton->code]);
        }

        $location = WarehouseLocation::query()->where('warehouse_id', $warehouseId)->where('code', $code)->first();
        if ($location) {
            return view('mobile.scan-location', [
                'location' => $location,
                'stocks' => Stock::query()->with('variant.product')->where('warehouse_location_id', $location->id)->where('qty', '!=', 0)->get(),
            ]);
        }

        $variant = ProductVariant::findByCode($code)?->load('product');
        if ($variant) {
            return view('mobile.scan-variant', [
                'variant' => $variant,
                'stocks' => Stock::query()->with('location')->where('warehouse_id', $warehouseId)->where('product_variant_id', $variant->id)->where('qty', '!=', 0)->get(),
            ]);
        }

        $bundle = Bundle::query()->with('items.variant.product')->where('sku', $code)->orWhere('barcode', $code)->first();

        if (! $bundle) {
            Barcodes::recordMiss($code, 'mobile', $user->id, $warehouseId);
        }

        return view('mobile.scan-none', ['code' => $code, 'bundle' => $bundle]);
    }
}
