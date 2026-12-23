<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Support\AreaContents;
use App\Support\Frontend;
use App\Support\Inventory\Areas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman isi zona & rak, tujuan QR pada label A6: barang apa saja di dalamnya,
 * SKU, jumlah stok per bin, kelas perputaran, dan rekomendasi restock.
 *
 * Hanya untuk user login (middleware auth mengarahkan tamu ke halaman login
 * lalu kembali ke sini) dengan hak lihat stok atau lihat gudang. Tautan di QR
 * label yang sudah dicetak tetap ke route ini; bila halaman Next.js aktif,
 * pengunjung dialihkan ke sana.
 */
class AreaController extends Controller
{
    public function zone(WarehouseZone $zone): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('areas.zone', $zone)) {
            return redirect($next);
        }

        $zone->load(['warehouse', 'racks' => fn ($q) => $q->orderBy('code'), 'racks.locations']);
        $contents = AreaContents::forZone($zone);

        return view('inventory.areas.zone', [
            'zone' => $zone,
            'warehouseId' => $zone->warehouse_id,
            'summary' => $contents->summary(),
            'skus' => $contents->skus(),
            'missing' => $contents->missing(),
            'racks' => Areas::racks($zone, $contents),
        ]);
    }

    public function rack(WarehouseRack $rack): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('areas.rack', $rack)) {
            return redirect($next);
        }

        $rack->load(['zone.warehouse', 'locations']);
        $contents = AreaContents::forRack($rack);

        return view('inventory.areas.rack', [
            'rack' => $rack,
            'warehouseId' => $rack->zone->warehouse_id,
            'zone' => $rack->zone,
            'summary' => $contents->summary(),
            'skus' => $contents->skus(),
            'bins' => $contents->bins(),
            'missing' => $contents->missing(),
        ]);
    }

    /**
     * Halaman bin dari QR label bin: stok per SKU di bin itu dan riwayat mutasinya.
     * Kode bin unik per gudang; bila kode yang sama ada di beberapa gudang yang
     * boleh diakses, user memilih gudangnya dulu (?w=id).
     */
    public function bin(Request $request, string $code): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('areas.bin', ['code' => $code, 'w' => $request->input('w')])) {
            return redirect($next);
        }

        $matches = Areas::binMatches($request, $code);

        abort_if($matches->isEmpty(), 404);

        if ($matches->count() > 1) {
            return view('inventory.areas.bin-choose', ['code' => $code, 'bins' => $matches]);
        }

        $bin = $matches->first();
        $contents = new AreaContents($bin->warehouse_id, collect([$bin]), $bin->rack?->zone?->moving_area);
        $history = Areas::binHistory($bin);

        return view('inventory.areas.bin', [
            'bin' => $bin,
            'warehouseId' => $bin->warehouse_id,
            'zone' => $bin->rack?->zone,
            'summary' => $contents->summary(),
            'skus' => $contents->skus(),
            'missing' => $contents->missing(),
            'ledger' => $history['ledger'],
            'items' => $history['items'],
            'recent' => $history['recent'],
        ]);
    }
}
