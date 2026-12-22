<?php

namespace App\Support\Master;

use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Support\RackBins;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Query daftar, pilihan zona, simpan (+ buat bin otomatis) & aturan hapus Rak, dipakai halaman Blade dan API Next.js. */
class Racks
{
    public const PER_PAGE = 15;

    public static function query(Request $request): Builder
    {
        return WarehouseRack::query()
            ->with('zone.warehouse')
            ->withCount('locations')
            ->when($request->filled('warehouse'), fn ($query) => $query->whereHas('zone', fn ($q) => $q->where('warehouse_id', $request->integer('warehouse'))))
            ->when($request->filled('zone'), fn ($query) => $query->where('warehouse_zone_id', $request->integer('zone')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            })
            ->orderBy('warehouse_zone_id')
            ->orderBy('code');
    }

    public static function zoneOptions(): Collection
    {
        return WarehouseZone::with('warehouse')->orderBy('warehouse_id')->orderBy('code')->get();
    }

    /** Alasan rak tidak bisa diubah dengan data baru ini (pindah gudang saat sudah punya bin), atau null. */
    public static function updateBlocker(WarehouseRack $rack, array $data): ?string
    {
        $newZone = WarehouseZone::find($data['rack']['warehouse_zone_id']);

        return $newZone && $newZone->warehouse_id !== $rack->zone->warehouse_id && $rack->locations()->exists()
            ? 'Rak yang sudah memiliki lokasi bin tidak bisa dipindah ke gudang lain.'
            : null;
    }

    /**
     * Simpan rak lalu buat lokasi bin yang belum ada bila diminta.
     *
     * @param  array{rack: array<string, mixed>, positions: int}  $data
     * @return int jumlah bin yang dibuat
     */
    public static function save(WarehouseRack $rack, array $data): int
    {
        return DB::transaction(function () use ($rack, $data) {
            $rack->fill($data['rack'])->save();
            $rack->load('zone');

            return $data['positions'] ? RackBins::generate($rack, $data['positions']) : 0;
        });
    }

    /** Alasan rak tidak bisa dihapus, atau null bila boleh. */
    public static function blocker(WarehouseRack $rack): ?string
    {
        return $rack->locations()->exists()
            ? "Rak {$rack->code} masih memiliki lokasi bin. Hapus lokasi terlebih dahulu atau nonaktifkan rak."
            : null;
    }
}
