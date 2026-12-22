<?php

namespace App\Support\Master;

use App\Models\WarehouseZone;
use App\Support\Activity;
use App\Support\ZoneDeletion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Query daftar, hapus massal & aturan pindah gudang Zona, dipakai halaman Blade dan API Next.js. */
class Zones
{
    public const PER_PAGE = 15;

    public static function query(Request $request): Builder
    {
        return WarehouseZone::query()
            ->with('warehouse')
            ->withCount('racks')
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            })
            ->orderBy('warehouse_id')
            ->orderBy('code');
    }

    /** Alasan zona tidak bisa diubah dengan data baru ini (pindah gudang saat sudah punya rak), atau null. */
    public static function updateBlocker(WarehouseZone $zone, array $data): ?string
    {
        return $data['warehouse_id'] !== $zone->warehouse_id && $zone->racks()->exists()
            ? 'Gudang tidak bisa dipindah karena zona ini sudah memiliki rak.'
            : null;
    }

    /**
     * Hapus beberapa zona sekaligus. Zona yang masih berisi stok, dipakai sebagai lokasi tetap,
     * atau dirujuk dokumen dilewati dengan alasannya; sisanya dihapus beserta rak & bin kosongnya.
     *
     * @param  list<int>  $ids
     * @return array{deleted: list<string>, skipped: list<string>, missing: int, racks: int, bins: int}
     */
    public static function destroyMany(array $ids): array
    {
        // Scope gudang: zona di gudang yang tidak bisa diakses user tidak ikut terambil.
        $zones = WarehouseZone::whereKey($ids)->with('warehouse')->orderBy('warehouse_id')->orderBy('code')->get();
        $deleted = [];
        $skipped = [];
        $racks = 0;
        $bins = 0;

        foreach ($zones as $zone) {
            if ($reason = ZoneDeletion::blocker($zone)) {
                $skipped[] = "{$zone->warehouse->code} · {$zone->code}: {$reason}";

                continue;
            }

            // Satu ringkasan di log aktivitas, bukan satu baris per zona.
            $counts = Activity::withoutLogging(fn () => ZoneDeletion::delete($zone));
            $racks += $counts['racks'];
            $bins += $counts['bins'];
            $deleted[] = "{$zone->warehouse->code} · {$zone->code}";
        }

        if ($deleted) {
            Activity::record('deleted', 'warehouses', count($deleted).' zona dihapus massal'.ZoneDeletion::describe(['racks' => $racks, 'bins' => $bins]),
                null, [], ['Zona' => $deleted]);
        }

        return ['deleted' => $deleted, 'skipped' => $skipped, 'missing' => count($ids) - $zones->count(), 'racks' => $racks, 'bins' => $bins];
    }

    /**
     * Pesan hasil hapus massal per jenis (success / warning / error / info), urutan sama dengan flash Blade.
     *
     * @param  array{deleted: list<string>, skipped: list<string>, missing: int, racks: int, bins: int}  $result
     * @return list<array{type: string, message: string}>
     */
    public static function describeMany(array $result): array
    {
        $messages = [];

        if ($result['deleted']) {
            $messages[] = ['type' => 'success', 'message' => count($result['deleted']).' zona dihapus'.ZoneDeletion::describe(['racks' => $result['racks'], 'bins' => $result['bins']]).': '.implode(', ', $result['deleted']).'.'];
        }

        if ($result['skipped']) {
            $messages[] = ['type' => $result['deleted'] ? 'warning' : 'error', 'message' => count($result['skipped'])." zona dilewati karena tidak bisa dihapus:\n- ".implode("\n- ", $result['skipped'])];
        }

        if ($result['missing']) {
            $messages[] = ['type' => 'info', 'message' => "{$result['missing']} zona tidak ditemukan atau di luar akses gudang Anda."];
        }

        return $messages;
    }
}
