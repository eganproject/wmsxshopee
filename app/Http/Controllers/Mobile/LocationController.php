<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Support\RackBins;
use App\Support\ScanCode;
use App\Support\WarehouseTidy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Kelola Lokasi di aplikasi Android: zona → rak → bin gudang aktif, dengan
 * aturan dan permission yang sama dengan Master Gudang di web (warehouses.*).
 * Semua perubahan lewat POST supaya seragam dengan endpoint mobile lain.
 */
class LocationController extends Controller
{
    use MobileContext;

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('mobile.locations', [
            'warehouse' => $this->mobileWarehouse($request),
            'zoneTypes' => WarehouseZone::TYPES,
            'areas' => collect(WarehouseZone::MOVING_AREAS)->map(fn ($label, $key) => [
                'label' => $label,
                'short' => WarehouseTidy::AREAS[$key]['short'],
                'tone' => WarehouseTidy::AREAS[$key]['tone'],
            ])->all(),
            'binTypes' => WarehouseLocation::TYPES,
            'can' => [
                'create' => $user->can('warehouses.create'),
                'edit' => $user->can('warehouses.edit'),
                'delete' => $user->can('warehouses.delete'),
            ],
        ]);
    }

    /* ---------- Daftar ---------- */

    public function zones(Request $request): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $zones = WarehouseZone::query()->where('warehouse_id', $warehouseId)->withCount('racks')->orderBy('code')->get();
        $bins = WarehouseLocation::query()
            ->selectRaw('warehouse_racks.warehouse_zone_id as zone_id, count(*) as total')
            ->join('warehouse_racks', 'warehouse_racks.id', '=', 'warehouse_locations.warehouse_rack_id')
            ->where('warehouse_locations.warehouse_id', $warehouseId)
            ->groupBy('warehouse_racks.warehouse_zone_id')
            ->pluck('total', 'zone_id');

        return response()->json(['zones' => $zones->map(fn (WarehouseZone $z) => $this->zoneRow($z, (int) ($bins[$z->id] ?? 0)))->values()]);
    }

    public function racks(Request $request): JsonResponse
    {
        $zone = $this->zone($request, $request->integer('zone'));
        $racks = $zone->racks()->withCount('locations')->orderBy('code')->get();

        return response()->json([
            'zone' => $this->zoneRow($zone->loadCount('racks'), (int) $racks->sum('locations_count')),
            'racks' => $racks->map(fn (WarehouseRack $r) => $this->rackRow($r))->values(),
        ]);
    }

    public function bins(Request $request): JsonResponse
    {
        $rack = $this->rack($request, $request->integer('rack'));
        $bins = $rack->locations()->orderBy('level')->orderBy('position')->orderBy('code')->get();
        $stock = Stock::query()
            ->selectRaw('warehouse_location_id, sum(qty) as qty, count(*) as skus')
            ->whereIn('warehouse_location_id', $bins->pluck('id'))
            ->where('qty', '!=', 0)
            ->groupBy('warehouse_location_id')
            ->get()->keyBy('warehouse_location_id');

        return response()->json([
            'zone' => $this->zoneRow($rack->zone),
            'rack' => $this->rackRow($rack->loadCount('locations')),
            'bins' => $bins->map(fn (WarehouseLocation $b) => $this->binRow($b, $stock[$b->id] ?? null))->values(),
        ]);
    }

    /** Kode hasil scan: bin gudang aktif → zona/rak/bin-nya, supaya aplikasi bisa langsung lompat ke sana. */
    public function find(Request $request): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $code = strtoupper(ScanCode::normalize($request->validate(['code' => ['required', 'string', 'max:100']], [], ['code' => 'kode'])['code']));

        $bin = WarehouseLocation::query()->with('rack.zone')->where('warehouse_id', $warehouseId)->where('code', $code)->first();
        if ($bin) {
            return response()->json(['type' => 'bin', 'zone_id' => $bin->rack->warehouse_zone_id, 'rack_id' => $bin->warehouse_rack_id, 'bin_id' => $bin->id]);
        }

        $rack = WarehouseRack::query()->where('code', $code)->whereHas('zone', fn ($q) => $q->where('warehouse_id', $warehouseId))->first();
        if ($rack) {
            return response()->json(['type' => 'rack', 'zone_id' => $rack->warehouse_zone_id, 'rack_id' => $rack->id]);
        }

        $zone = WarehouseZone::query()->where('warehouse_id', $warehouseId)->where('code', $code)->first();
        if ($zone) {
            return response()->json(['type' => 'zone', 'zone_id' => $zone->id]);
        }

        return response()->json(['message' => "Kode \"{$code}\" bukan zona, rak, atau bin di gudang ini."], 404);
    }

    /* ---------- Zona ---------- */

    public function storeZone(Request $request): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $zone = WarehouseZone::create([...$this->zoneData($request, $warehouseId), 'warehouse_id' => $warehouseId]);

        return response()->json(['message' => "Zona {$zone->name} ditambahkan.", 'zone' => $this->zoneRow($zone->loadCount('racks'))]);
    }

    public function updateZone(Request $request, WarehouseZone $zone): JsonResponse
    {
        $this->zone($request, $zone->id);
        $zone->update($this->zoneData($request, $zone->warehouse_id, $zone));

        return response()->json(['message' => "Zona {$zone->name} diperbarui.", 'zone' => $this->zoneRow($zone->loadCount('racks'))]);
    }

    public function destroyZone(Request $request, WarehouseZone $zone): JsonResponse
    {
        $this->zone($request, $zone->id);
        if ($zone->racks()->exists()) {
            return response()->json(['message' => "Zona {$zone->name} masih memiliki rak. Hapus rak terlebih dahulu atau nonaktifkan zona."], 422);
        }
        $zone->delete();

        return response()->json(['message' => "Zona {$zone->name} dihapus."]);
    }

    /* ---------- Rak ---------- */

    public function storeRack(Request $request): JsonResponse
    {
        $zone = $this->zone($request, $request->integer('zone_id'));
        $data = $this->rackData($request, $zone);

        [$rack, $created] = DB::transaction(function () use ($zone, $data) {
            $rack = $zone->racks()->create($data['rack']);

            return [$rack, $data['positions'] ? RackBins::generate($rack, $data['positions']) : 0];
        });

        return response()->json([
            'message' => "Rak {$rack->code} ditambahkan".($created ? " beserta {$created} bin." : '.'),
            'rack' => $this->rackRow($rack->loadCount('locations')),
        ]);
    }

    public function updateRack(Request $request, WarehouseRack $rack): JsonResponse
    {
        $this->rack($request, $rack->id);
        $zone = $request->filled('zone_id') ? $this->zone($request, $request->integer('zone_id')) : $rack->zone;
        $data = $this->rackData($request, $zone, $rack);
        $rack->update([...$data['rack'], 'warehouse_zone_id' => $zone->id]);

        return response()->json(['message' => "Rak {$rack->code} diperbarui.", 'rack' => $this->rackRow($rack->loadCount('locations'))]);
    }

    /** Buat bin otomatis untuk rak yang sudah ada: level × bin per level, yang sudah ada dilewati. */
    public function generateBins(Request $request, WarehouseRack $rack): JsonResponse
    {
        $this->rack($request, $rack->id);
        $data = $request->validate(['positions' => ['required', 'integer', 'min:1', 'max:100']], [], ['positions' => 'jumlah bin per level']);
        $created = DB::transaction(fn () => RackBins::generate($rack, (int) $data['positions']));

        return response()->json([
            'message' => $created ? "{$created} bin dibuat untuk rak {$rack->code}." : "Semua bin rak {$rack->code} sudah ada, tidak ada yang dibuat.",
            'created' => $created,
            'rack' => $this->rackRow($rack->loadCount('locations')),
        ]);
    }

    public function destroyRack(Request $request, WarehouseRack $rack): JsonResponse
    {
        $this->rack($request, $rack->id);
        if ($rack->locations()->exists()) {
            return response()->json(['message' => "Rak {$rack->code} masih memiliki bin. Hapus bin terlebih dahulu atau nonaktifkan rak."], 422);
        }
        $rack->delete();

        return response()->json(['message' => "Rak {$rack->code} dihapus."]);
    }

    /* ---------- Bin ---------- */

    public function storeBin(Request $request): JsonResponse
    {
        $rack = $this->rack($request, $request->integer('rack_id'));
        $bin = $rack->locations()->create([...$this->binData($request, $rack), 'warehouse_id' => $rack->zone->warehouse_id]);

        return response()->json(['message' => "Bin {$bin->code} ditambahkan.", 'bin' => $this->binRow($bin)]);
    }

    public function updateBin(Request $request, WarehouseLocation $bin): JsonResponse
    {
        $rack = $this->rack($request, $bin->warehouse_rack_id);
        $bin->update($this->binData($request, $rack, $bin));
        $stock = Stock::query()->selectRaw('sum(qty) as qty, count(*) as skus')->where('warehouse_location_id', $bin->id)->where('qty', '!=', 0)->first();

        return response()->json(['message' => "Bin {$bin->code} diperbarui.", 'bin' => $this->binRow($bin, $stock)]);
    }

    public function destroyBin(Request $request, WarehouseLocation $bin): JsonResponse
    {
        $this->rack($request, $bin->warehouse_rack_id);
        if ($bin->ledgers()->exists() || $bin->stocks()->where('qty', '!=', 0)->exists()) {
            return response()->json(['message' => "Bin {$bin->code} sudah punya riwayat stok sehingga tidak bisa dihapus. Nonaktifkan bin ini sebagai gantinya."], 422);
        }
        $bin->delete();

        return response()->json(['message' => "Bin {$bin->code} dihapus."]);
    }

    /* ---------- Validasi (sama dengan Master Gudang web) ---------- */

    /** @return array<string, mixed> */
    private function zoneData(Request $request, int $warehouseId, ?WarehouseZone $zone = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'alpha_dash', 'max:20', Rule::unique('warehouse_zones')->where('warehouse_id', $warehouseId)->ignore($zone)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(WarehouseZone::TYPES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'moving_area' => ['nullable', Rule::in(array_keys(WarehouseZone::MOVING_AREAS))],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], ['code.unique' => 'Kode zona sudah dipakai di gudang ini.'], [
            'code' => 'kode zona', 'name' => 'nama zona', 'type' => 'jenis zona', 'sort_order' => 'urutan jalur', 'moving_area' => 'area pergerakan', 'description' => 'keterangan',
        ]);

        return [...$data, 'is_active' => $data['is_active'] ?? true, 'moving_area' => $data['moving_area'] ?? null, 'sort_order' => $data['sort_order'] ?? null, 'description' => $data['description'] ?? null];
    }

    /** @return array{rack: array<string, mixed>, positions: int} */
    private function rackData(Request $request, WarehouseZone $zone, ?WarehouseRack $rack = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        // Kode rak unik per gudang, karena menjadi awalan kode bin.
        $zoneIds = WarehouseZone::where('warehouse_id', $zone->warehouse_id)->pluck('id')->all();
        $data = $request->validate([
            'code' => ['required', 'string', 'alpha_dash', 'max:20', Rule::unique('warehouse_racks')->whereIn('warehouse_zone_id', $zoneIds)->ignore($rack)],
            'name' => ['nullable', 'string', 'max:255'],
            'levels' => ['required', 'integer', 'min:1', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'positions' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], ['code.unique' => 'Kode rak sudah dipakai di gudang ini.'], [
            'code' => 'kode rak', 'name' => 'nama rak', 'levels' => 'jumlah level', 'sort_order' => 'urutan jalur', 'description' => 'keterangan', 'positions' => 'jumlah bin per level',
        ]);

        return [
            'rack' => [
                'code' => $data['code'], 'name' => $data['name'] ?? null, 'levels' => (int) $data['levels'], 'sort_order' => $data['sort_order'] ?? null,
                'is_active' => $data['is_active'] ?? true, 'description' => $data['description'] ?? null,
            ],
            'positions' => (int) ($data['positions'] ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    private function binData(Request $request, WarehouseRack $rack, ?WarehouseLocation $bin = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'alpha_dash', 'max:50', Rule::unique('warehouse_locations')->where('warehouse_id', $rack->zone->warehouse_id)->ignore($bin)],
            'level' => ['nullable', 'integer', 'min:1', 'max:'.$rack->levels],
            'position' => ['nullable', 'integer', 'min:1', 'max:999'],
            'type' => ['required', Rule::in(array_keys(WarehouseLocation::TYPES))],
            'max_qty' => ['nullable', 'integer', 'min:0'],
            'max_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], ['code.unique' => 'Kode bin sudah dipakai di gudang ini.'], [
            'code' => 'kode bin', 'level' => 'level', 'position' => 'posisi', 'type' => 'jenis lokasi', 'max_qty' => 'kapasitas maksimum', 'max_weight_kg' => 'berat maksimum',
        ]);

        return [
            'code' => $data['code'], 'level' => $data['level'] ?? null, 'position' => $data['position'] ?? null, 'type' => $data['type'],
            'max_qty' => $data['max_qty'] ?? null, 'max_weight_kg' => $data['max_weight_kg'] ?? null, 'is_active' => $data['is_active'] ?? true,
        ];
    }

    /* ---------- Pembantu ---------- */

    /** Zona harus milik gudang aktif (bukan sekadar gudang yang boleh diakses). */
    private function zone(Request $request, int $id): WarehouseZone
    {
        $zone = WarehouseZone::query()->where('warehouse_id', $this->mobileWarehouseId($request))->find($id);
        abort_unless($zone, 404, 'Zona tidak ada di gudang ini.');

        return $zone;
    }

    private function rack(Request $request, int $id): WarehouseRack
    {
        $rack = WarehouseRack::query()->with('zone')->whereHas('zone', fn ($q) => $q->where('warehouse_id', $this->mobileWarehouseId($request)))->find($id);
        abort_unless($rack, 404, 'Rak tidak ada di gudang ini.');

        return $rack;
    }

    /** @return array<string, mixed> */
    private function zoneRow(WarehouseZone $zone, ?int $bins = null): array
    {
        return [
            'id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'type' => $zone->type,
            'type_label' => $zone->typeLabel(),
            'moving_area' => $zone->moving_area,
            'area_label' => $zone->moving_area ? WarehouseTidy::AREAS[$zone->moving_area]['short'] ?? $zone->moving_area : null,
            'is_active' => (bool) $zone->is_active,
            'description' => $zone->description,
            'racks' => (int) ($zone->racks_count ?? 0),
            'bins' => $bins,
        ];
    }

    /** @return array<string, mixed> */
    private function rackRow(WarehouseRack $rack): array
    {
        return [
            'id' => $rack->id,
            'zone_id' => $rack->warehouse_zone_id,
            'code' => $rack->code,
            'name' => $rack->name,
            'levels' => (int) $rack->levels,
            'is_active' => (bool) $rack->is_active,
            'description' => $rack->description,
            'bins' => (int) ($rack->locations_count ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    private function binRow(WarehouseLocation $bin, mixed $stock = null): array
    {
        return [
            'id' => $bin->id,
            'rack_id' => $bin->warehouse_rack_id,
            'code' => $bin->code,
            'level' => $bin->level,
            'position' => $bin->position,
            'type' => $bin->type,
            'type_label' => $bin->typeLabel(),
            'max_qty' => $bin->max_qty,
            'max_weight_kg' => $bin->max_weight_kg !== null ? (float) $bin->max_weight_kg : null,
            'is_active' => (bool) $bin->is_active,
            'qty' => (int) ($stock->qty ?? 0),
            'skus' => (int) ($stock->skus ?? 0),
        ];
    }
}
