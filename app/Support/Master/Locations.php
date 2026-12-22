<?php

namespace App\Support\Master;

use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Query daftar, ekspor, pilihan rak & aturan hapus Lokasi bin, dipakai halaman Blade dan API Next.js. */
class Locations
{
    public const PER_PAGE = 25;

    public static function query(Request $request): Builder
    {
        return WarehouseLocation::query()
            ->with(['warehouse', 'rack.zone'])
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('rack'), fn ($query) => $query->where('warehouse_rack_id', $request->integer('rack')))
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->when($request->filled('search'), fn ($query) => $query->where('code', 'like', '%'.$request->string('search').'%'))
            ->orderBy('warehouse_id')
            ->orderBy('code');
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('lokasi-bin-'.now()->format('Ymd-His').'.xlsx',
            ['Gudang', 'Zona', 'Rak', 'Kode Lokasi', 'Level', 'Posisi', 'Tipe', 'Maks. Qty', 'Maks. Berat (kg)', 'Status'],
            $query->lazy(500)->map(fn ($l) => [
                $l->warehouse?->code, $l->rack?->zone?->code, $l->rack?->code, $l->code, $l->level, $l->position, $l->typeLabel(),
                $l->max_qty, $l->max_weight_kg !== null ? (float) $l->max_weight_kg : null, $l->is_active ? 'Aktif' : 'Nonaktif',
            ]));
    }

    public static function rackOptions(): Collection
    {
        return WarehouseRack::with('zone.warehouse')->orderBy('warehouse_zone_id')->orderBy('code')->get();
    }

    /** Alasan lokasi tidak bisa dihapus, atau null bila boleh. */
    public static function blocker(WarehouseLocation $location): ?string
    {
        return $location->ledgers()->exists()
            ? "Lokasi {$location->code} sudah punya riwayat stok sehingga tidak bisa dihapus. Nonaktifkan lokasi ini sebagai gantinya."
            : null;
    }

    /** Kapasitas bin untuk ditampilkan: "500 pcs · 12,5 kg", atau null bila tidak dibatasi. */
    public static function capacityLabel(WarehouseLocation $location): ?string
    {
        if (! $location->max_qty && ! $location->max_weight_kg) {
            return null;
        }

        return collect([
            $location->max_qty ? number_format($location->max_qty, 0, ',', '.').' pcs' : null,
            $location->max_weight_kg ? rtrim(rtrim(number_format($location->max_weight_kg, 2, ',', '.'), '0'), ',').' kg' : null,
        ])->filter()->join(' · ');
    }
}
