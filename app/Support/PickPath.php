<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Urutan jalur ambil barang di gudang: zona → rak → level → posisi. Zona dan rak
 * memakai nomor urut jalur (sort_order) bila diisi, sisanya menurut kode. Dipakai
 * picking list satu pesanan, picking list gelombang, dan menu Ambil Barang Android,
 * supaya picker berjalan satu arah tanpa bolak-balik.
 */
class PickPath
{
    /** Kunci urut untuk baris tanpa bin: selalu paling akhir. */
    public const NO_BIN = '~';

    /**
     * Data jalur per lokasi bin: kunci urut (string yang bisa dibanding) dan label
     * zona/rak untuk pengelompokan.
     *
     * @param  iterable<int|null>  $locationIds
     * @return Collection<int, array{key: string, rack_key: string, code: string, zone_id: ?int, zone_code: ?string, zone_name: ?string, rack_id: ?int, rack_code: ?string, rack_name: ?string, level: ?int, position: ?int, active: bool}>
     */
    public static function for(iterable $locationIds): Collection
    {
        $ids = collect($locationIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return DB::table('warehouse_locations as l')
            ->leftJoin('warehouse_racks as r', 'r.id', '=', 'l.warehouse_rack_id')
            ->leftJoin('warehouse_zones as z', 'z.id', '=', 'r.warehouse_zone_id')
            ->whereIn('l.id', $ids->all())
            ->get([
                'l.id', 'l.code', 'l.level', 'l.position', 'l.is_active',
                'r.id as rack_id', 'r.code as rack_code', 'r.name as rack_name', 'r.sort_order as rack_sort',
                'z.id as zone_id', 'z.code as zone_code', 'z.name as zone_name', 'z.sort_order as zone_sort',
            ])
            ->mapWithKeys(fn ($row) => [(int) $row->id => [
                'key' => self::key($row->zone_sort, $row->zone_code, $row->rack_sort, $row->rack_code, $row->level, $row->position, $row->code),
                // Kunci kelompok rak (zona + rak) untuk judul di picking list gelombang.
                'rack_key' => self::key($row->zone_sort, $row->zone_code, $row->rack_sort, $row->rack_code, null, null, ''),
                'code' => $row->code,
                'zone_id' => $row->zone_id ? (int) $row->zone_id : null,
                'zone_code' => $row->zone_code,
                'zone_name' => $row->zone_name,
                'rack_id' => $row->rack_id ? (int) $row->rack_id : null,
                'rack_code' => $row->rack_code,
                'rack_name' => $row->rack_name,
                'level' => $row->level !== null ? (int) $row->level : null,
                'position' => $row->position !== null ? (int) $row->position : null,
                'active' => (bool) $row->is_active,
            ]]);
    }

    /**
     * Kunci urut zona/rak/bin yang bisa dibanding sebagai teks. Nomor urut kosong
     * jatuh di belakang yang terisi; di dalamnya urut kode.
     */
    public static function key(?int $zoneSort, ?string $zoneCode, ?int $rackSort, ?string $rackCode, ?int $level, ?int $position, string $code): string
    {
        return implode('|', [
            self::number($zoneSort), (string) $zoneCode,
            self::number($rackSort), (string) $rackCode,
            self::number($level), self::number($position),
            $code,
        ]);
    }

    private static function number(?int $value): string
    {
        return $value === null ? '99999' : sprintf('%05d', $value);
    }
}
