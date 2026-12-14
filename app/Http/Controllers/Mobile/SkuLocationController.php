<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\WarehouseLocation;
use App\Services\FixedBins;
use App\Support\Barcodes;
use App\Support\ScanCode;
use App\Support\WarehouseTidy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Set Lokasi SKU di aplikasi Android: scan SKU lalu scan rak, dan rak itu jadi
 * lokasi tetap SKU di gudang aktif (bin utama, atau bin cadangan berikutnya).
 * Datanya sama dengan halaman SKU per Gudang di web (FixedBins). Hanya mengubah
 * penugasan bin: stok tidak dipindah, itu tetap lewat Transfer Lokasi.
 */
class SkuLocationController extends Controller
{
    use MobileContext;

    private const MAX_BINS = 10;

    public function index(Request $request): View
    {
        return view('mobile.sku-location', [
            'warehouse' => $this->mobileWarehouse($request),
            'maxBins' => self::MAX_BINS,
        ]);
    }

    /**
     * Kode hasil scan: SKU / barcode / alias -> rincian barang beserta lokasi tetapnya;
     * kode rak gudang aktif -> rak (dipakai bila SKU sudah terbuka).
     */
    public function find(Request $request, FixedBins $fixed): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $code = ScanCode::normalize($request->validate(['code' => ['required', 'string', 'max:100']], [], ['code' => 'kode'])['code']);

        if ($variant = ProductVariant::findByCode($code)?->load('product.unit')) {
            return response()->json(['type' => 'variant', ...$this->detail($warehouseId, $variant, $fixed)]);
        }

        if ($location = $this->location($warehouseId, $code)) {
            return response()->json(['type' => 'location', 'location' => $this->locationRow($location)]);
        }

        Barcodes::recordMiss($code, 'mobile', $request->user()->id, $warehouseId);

        return response()->json(['message' => "Kode \"{$code}\" bukan SKU dan bukan rak di gudang ini."], 404);
    }

    /**
     * Ubah lokasi tetap satu SKU di gudang aktif.
     * add = tambah bin (bin pertama otomatis utama), replace = ganti bin utama (cadangan tetap),
     * primary = jadikan utama, remove = hapus bin, capacity = ubah kapasitas bin, clear = hapus semua.
     */
    public function update(Request $request, ProductVariant $variant, FixedBins $fixed): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'replace', 'primary', 'remove', 'capacity', 'clear'])],
            'code' => ['nullable', 'string', 'max:100'],
            'location_id' => ['nullable', 'integer'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], [], ['action' => 'aksi', 'code' => 'kode rak', 'location_id' => 'rak', 'capacity' => 'kapasitas']);

        $bins = ($fixed->for([$warehouseId], [$variant->id])->first() ?? collect())
            ->map(fn ($bin) => ['location_id' => $bin['location_id'], 'capacity' => $bin['capacity']])
            ->values()->all();
        $codes = WarehouseLocation::query()->whereIn('id', collect($bins)->pluck('location_id'))->pluck('code', 'id');

        $location = null;
        if ($data['action'] !== 'clear') {
            $location = filled($data['location_id'] ?? null)
                ? WarehouseLocation::query()->where('warehouse_id', $warehouseId)->whereKey($data['location_id'])->first()
                : $this->location($warehouseId, (string) ($data['code'] ?? ''));
            if (! $location) {
                return response()->json(['message' => 'Rak "'.($data['code'] ?? '').'" tidak ada di gudang ini.'], 422);
            }
        }

        $index = $location ? collect($bins)->search(fn ($bin) => $bin['location_id'] === $location->id) : false;

        switch ($data['action']) {
            case 'add':
                if ($index !== false) {
                    return response()->json(['message' => "Rak {$location->code} sudah jadi lokasi tetap {$variant->sku}."], 422);
                }
                if (count($bins) >= self::MAX_BINS) {
                    return response()->json(['message' => 'Lokasi tetap maksimal '.self::MAX_BINS.' bin per SKU.'], 422);
                }
                if (! $location->is_active) {
                    return response()->json(['message' => "Rak {$location->code} nonaktif."], 422);
                }
                $bins[] = ['location_id' => $location->id, 'capacity' => $data['capacity'] ?? null];
                $message = count($bins) === 1
                    ? "Lokasi tetap {$variant->sku}: {$location->code}."
                    : "{$location->code} ditambah sebagai lokasi cadangan {$variant->sku}.";
                break;

            case 'replace':
                if (! $location->is_active) {
                    return response()->json(['message' => "Rak {$location->code} nonaktif."], 422);
                }
                // Bin yang sudah jadi cadangan dipindah ke depan; selain itu bin utama lama diganti.
                if ($index !== false) {
                    array_splice($bins, $index, 1);
                } elseif ($bins !== []) {
                    array_shift($bins);
                }
                array_unshift($bins, ['location_id' => $location->id, 'capacity' => $data['capacity'] ?? null]);
                $message = "Lokasi tetap {$variant->sku} diganti ke {$location->code}.";
                break;

            case 'primary':
                if ($index === false) {
                    return response()->json(['message' => "Rak {$location->code} bukan lokasi tetap SKU ini."], 422);
                }
                [$bin] = array_splice($bins, $index, 1);
                array_unshift($bins, $bin);
                $message = "{$location->code} jadi lokasi utama {$variant->sku}.";
                break;

            case 'remove':
                if ($index === false) {
                    return response()->json(['message' => "Rak {$location->code} bukan lokasi tetap SKU ini."], 422);
                }
                array_splice($bins, $index, 1);
                $message = "{$location->code} dihapus dari lokasi tetap {$variant->sku}.";
                break;

            case 'capacity':
                if ($index === false) {
                    return response()->json(['message' => "Rak {$location->code} bukan lokasi tetap SKU ini."], 422);
                }
                $bins[$index]['capacity'] = $data['capacity'] ?? null;
                $message = isset($data['capacity']) ? "Kapasitas {$location->code} diset {$data['capacity']} pcs." : "Kapasitas {$location->code} dikosongkan.";
                break;

            default:
                $bins = [];
                $message = "Semua lokasi tetap {$variant->sku} dihapus.";
        }

        $fixed->assign($warehouseId, $variant->id, $bins);

        return response()->json([
            'message' => $message,
            'previous' => $codes->values()->all(),
            ...$this->detail($warehouseId, $variant->load('product.unit'), $fixed),
        ]);
    }

    private function location(int $warehouseId, string $code): ?WarehouseLocation
    {
        $code = ScanCode::normalize($code);

        return $code === '' ? null : WarehouseLocation::query()->with('rack.zone')->where('warehouse_id', $warehouseId)->where('code', $code)->first();
    }

    /** @return array<string, mixed> */
    private function detail(int $warehouseId, ProductVariant $variant, FixedBins $fixed): array
    {
        $bins = $fixed->for([$warehouseId], [$variant->id])->first() ?? collect();
        $locations = WarehouseLocation::query()->with('rack.zone')->whereIn('id', $bins->pluck('location_id'))->get()->keyBy('id');
        $stocks = Stock::query()
            ->with('location.rack.zone')
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variant->id)
            ->where('qty', '!=', 0)
            ->get();
        $qtyByLocation = $stocks->whereNotNull('warehouse_location_id')->mapWithKeys(fn (Stock $s) => [$s->warehouse_location_id => (int) $s->qty]);
        $fixedIds = $bins->pluck('location_id')->all();

        return [
            'variant' => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'name' => $variant->fullName(),
                'unit' => $variant->product?->unit?->code,
                'on_hand' => (int) $stocks->sum('qty'),
            ],
            'fixed' => $bins->map(fn ($bin) => [
                ...$this->locationRow($locations[$bin['location_id']]),
                'priority' => $bin['priority'],
                'capacity' => $bin['capacity'],
                'qty' => $qtyByLocation[$bin['location_id']] ?? 0,
            ])->filter(fn ($bin) => $bin['id'] !== null)->values()->all(),
            // Stok fisik saat ini per bin; "fixed" = bin itu termasuk lokasi tetap.
            'stock' => $stocks->sortBy(fn (Stock $s) => $s->location?->code ?? '')->map(fn (Stock $s) => [
                'location_id' => $s->warehouse_location_id,
                'code' => $s->location?->code ?? 'Tanpa bin',
                'zone' => $s->location?->rack?->zone?->code,
                'area_label' => ($area = $s->location?->rack?->zone?->moving_area) ? (WarehouseTidy::AREAS[$area]['short'] ?? $area) : null,
                'qty' => (int) $s->qty,
                'fixed' => in_array($s->warehouse_location_id, $fixedIds, true),
            ])->values()->all(),
        ];
    }

    /** @return array{id: ?int, code: ?string, active: bool, zone: ?string, area: ?string, area_label: ?string} */
    private function locationRow(?WarehouseLocation $location): array
    {
        $zone = $location?->rack?->zone;

        return [
            'id' => $location?->id,
            'code' => $location?->code,
            'active' => (bool) $location?->is_active,
            // Zona & area (fast/slow/dead) bin ini: zona tidak discan, ikut dari rak tempat bin berada.
            'zone' => $zone ? $zone->code.' · '.$zone->name : null,
            'area' => $zone?->moving_area,
            'area_label' => $zone?->moving_area ? (WarehouseTidy::AREAS[$zone->moving_area]['short'] ?? $zone->moving_area) : null,
        ];
    }
}
