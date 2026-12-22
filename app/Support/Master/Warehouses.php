<?php

namespace App\Support\Master;

use App\Models\GoodsReceipt;
use App\Models\SalesOrder;
use App\Models\StockLedger;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Query daftar, pilihan gudang cadangan, simpan & aturan hapus Gudang, dipakai halaman Blade dan API Next.js. */
class Warehouses
{
    public const PER_PAGE = 10;

    public static function query(Request $request): Builder
    {
        return Warehouse::query()
            ->withCount(['zones', 'racks', 'locations'])
            ->with(['supplyWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access')])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%"));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->orderBy('code');
    }

    /** Pilihan gudang cadangan: semua gudang lain (tanpa batasan akses user). */
    public static function supplyOptions(?Warehouse $warehouse = null): Collection
    {
        return Warehouse::withoutGlobalScope('warehouse_access')->when($warehouse, fn ($q) => $q->whereKeyNot($warehouse->id))->orderBy('code')->get(['id', 'code', 'name', 'is_active']);
    }

    /**
     * Buat gudang. User dengan akses gudang terbatas otomatis mendapat akses ke gudang
     * yang baru dibuatnya, supaya gudang itu tidak langsung hilang dari daftar.
     *
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $user): Warehouse
    {
        return DB::transaction(function () use ($data, $user) {
            $warehouse = Warehouse::create($data);

            if (! $user->hasAllWarehouses()) {
                $user->syncWarehouseAccess(false, [...$user->accessibleWarehouseIds(), $warehouse->id]);
            }

            return $warehouse;
        });
    }

    /** Alasan gudang tidak bisa dihapus, atau null bila boleh. */
    public static function blocker(Warehouse $warehouse): ?string
    {
        if ($warehouse->zones()->exists()) {
            return "Gudang {$warehouse->name} masih memiliki zona. Hapus zona terlebih dahulu atau nonaktifkan gudang.";
        }

        // Stok tanpa bin dan dokumen tidak butuh zona, jadi dicek terpisah.
        $used = StockLedger::withoutGlobalScope('warehouse_access')->where('warehouse_id', $warehouse->id)->exists()
            || SalesOrder::withoutGlobalScope('warehouse_access')->where('warehouse_id', $warehouse->id)->exists()
            || GoodsReceipt::withoutGlobalScope('warehouse_access')->where('warehouse_id', $warehouse->id)->exists();

        return $used
            ? "Gudang {$warehouse->name} sudah punya riwayat stok atau dokumen sehingga tidak bisa dihapus. Nonaktifkan gudang ini sebagai gantinya."
            : null;
    }
}
