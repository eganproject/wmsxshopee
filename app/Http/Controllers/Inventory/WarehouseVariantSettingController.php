<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\SkuSettingsRequest;
use App\Services\FixedBins;
use App\Support\Inventory\SkuSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman SKU per Gudang: lokasi tetap SKU (satu atau beberapa bin berurutan:
 * utama lalu cadangan) dan stok min/maks per gudang. Lokasi tetap disarankan saat
 * transfer & penerimaan dan didahulukan saat picking; min dipakai stok menipis,
 * laporan Stok Minimum & Saran Pembelian (StockLevels), min/maks dipakai saran
 * isi ulang dari gudang cadangan. Logika ada di App\Support\Inventory\SkuSettings.
 */
class WarehouseVariantSettingController extends Controller
{
    public function index(Request $request, FixedBins $fixed): View
    {
        return view('inventory.sku-settings.index', SkuSettings::pageData($request, $fixed));
    }

    public function update(SkuSettingsRequest $request, FixedBins $fixed): RedirectResponse
    {
        SkuSettings::save($request->validated(), $fixed);

        return back()->with('success', 'Lokasi tetap & stok min/maks disimpan.');
    }
}
