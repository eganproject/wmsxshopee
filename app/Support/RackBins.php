<?php

namespace App\Support;

use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use Illuminate\Support\Facades\DB;

/**
 * Membuat lokasi bin satu rak secara massal: setiap level × posisi yang belum ada,
 * dengan kode standar {RAK}-{LEVEL}-{POSISI}. Dipakai form Rak di web dan
 * menu Kelola Lokasi di aplikasi Android.
 */
class RackBins
{
    /** Membuat bin untuk setiap level × posisi yang belum ada; mengembalikan jumlah yang dibuat. */
    public static function generate(WarehouseRack $rack, int $positions): int
    {
        $rack->loadMissing('zone');
        $warehouseId = $rack->zone->warehouse_id;
        $existing = WarehouseLocation::where('warehouse_id', $warehouseId)->pluck('code')->flip();
        $created = [];

        for ($level = 1; $level <= $rack->levels; $level++) {
            for ($position = 1; $position <= $positions; $position++) {
                $code = WarehouseLocation::makeCode($rack->code, $level, $position);

                if ($existing->has($code)) {
                    continue;
                }

                // Lokasi massal dicatat sebagai satu ringkasan di bawah, bukan satu log per bin.
                Activity::withoutLogging(fn () => $rack->locations()->create([
                    'warehouse_id' => $warehouseId,
                    'code' => $code,
                    'level' => $level,
                    'position' => $position,
                    'type' => 'bin',
                    'is_active' => true,
                ]));
                $created[] = $code;
            }
        }

        if ($created) {
            DB::afterCommit(fn () => Activity::record('created', 'warehouses', count($created)." lokasi bin dibuat untuk rak {$rack->code}",
                $rack, [], ['Lokasi Bin' => $created]));
        }

        return count($created);
    }
}
