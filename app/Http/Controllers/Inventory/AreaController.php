<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Support\AreaContents;
use Illuminate\View\View;

/**
 * Halaman isi zona & rak, tujuan QR pada label A6: barang apa saja di dalamnya,
 * SKU, jumlah stok per bin, kelas perputaran, dan rekomendasi restock.
 *
 * Hanya untuk user login (middleware auth mengarahkan tamu ke halaman login
 * lalu kembali ke sini) dengan hak lihat stok atau lihat gudang.
 */
class AreaController extends Controller
{
    public function zone(WarehouseZone $zone): View
    {
        $zone->load(['warehouse', 'racks' => fn ($q) => $q->orderBy('code'), 'racks.locations']);
        $contents = AreaContents::forZone($zone);
        $bins = $contents->bins()->groupBy('rack');

        return view('inventory.areas.zone', [
            'zone' => $zone,
            'summary' => $contents->summary(),
            'skus' => $contents->skus(),
            'missing' => $contents->missing(),
            'racks' => $zone->racks->map(function (WarehouseRack $rack) use ($bins) {
                $rows = $bins->get($rack->code, collect());

                return [
                    'rack' => $rack,
                    'bins' => $rows->count(),
                    'filled' => $rows->where('qty', '>', 0)->count(),
                    'qty' => (int) $rows->sum('qty'),
                    'skus' => $rows->flatMap(fn ($bin) => collect($bin['items'])->pluck('id'))->unique()->count(),
                ];
            }),
        ]);
    }

    public function rack(WarehouseRack $rack): View
    {
        $rack->load(['zone.warehouse', 'locations']);
        $contents = AreaContents::forRack($rack);

        return view('inventory.areas.rack', [
            'rack' => $rack,
            'zone' => $rack->zone,
            'summary' => $contents->summary(),
            'skus' => $contents->skus(),
            'bins' => $contents->bins(),
            'missing' => $contents->missing(),
        ]);
    }
}
