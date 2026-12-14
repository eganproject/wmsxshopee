<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockLedger;
use App\Models\StockMovementItem;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Support\AreaContents;
use Illuminate\Http\Request;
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
            'warehouseId' => $zone->warehouse_id,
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
    public function bin(Request $request, string $code): View
    {
        $matches = WarehouseLocation::query()
            ->with(['warehouse', 'rack.zone'])
            ->where('code', $code)
            ->when($request->filled('w'), fn ($q) => $q->where('warehouse_id', $request->integer('w')))
            ->get()
            ->sortBy(fn (WarehouseLocation $bin) => $bin->warehouse->code)
            ->values();

        abort_if($matches->isEmpty(), 404);

        if ($matches->count() > 1) {
            return view('inventory.areas.bin-choose', ['code' => $code, 'bins' => $matches]);
        }

        $bin = $matches->first();
        $contents = new AreaContents($bin->warehouse_id, collect([$bin]), $bin->rack?->zone?->moving_area);

        $ledger = StockLedger::query()
            ->with(['movement', 'variant.product'])
            ->where('warehouse_location_id', $bin->id)
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        // Transfer: tampilkan bin lawan (dari/ke) dari baris mutasinya.
        $items = StockMovementItem::query()
            ->with(['fromLocation:id,code', 'toLocation:id,code'])
            ->whereIn('id', $ledger->getCollection()->pluck('stock_movement_item_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $since = now()->subDays(30)->startOfDay();
        $recent = StockLedger::query()
            ->where('warehouse_location_id', $bin->id)
            ->where('movement_date', '>=', $since)
            ->selectRaw('COUNT(*) as moves, COALESCE(SUM(qty_in), 0) as qty_in, COALESCE(SUM(qty_out), 0) as qty_out, MAX(movement_date) as last_at')
            ->first();

        return view('inventory.areas.bin', [
            'bin' => $bin,
            'warehouseId' => $bin->warehouse_id,
            'zone' => $bin->rack?->zone,
            'summary' => $contents->summary(),
            'skus' => $contents->skus(),
            'missing' => $contents->missing(),
            'ledger' => $ledger,
            'items' => $items,
            'recent' => [
                'moves' => (int) ($recent->moves ?? 0),
                'in' => (int) ($recent->qty_in ?? 0),
                'out' => (int) ($recent->qty_out ?? 0),
                'last_at' => StockLedger::query()->where('warehouse_location_id', $bin->id)->max('movement_date'),
            ],
        ]);
    }
}
