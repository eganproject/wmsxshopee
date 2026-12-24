<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Carton;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use App\Support\Barcodes;
use App\Support\Inventory\Cartons;
use App\Support\ScanCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Koli di aplikasi Android: scan QR koli → isi, rak, riwayat; ambil
 * sebagian isi; pindah rak dengan scan label rak (Transfer Lokasi).
 */
class CartonController extends Controller
{
    use MobileContext;

    public function index(Request $request): View
    {
        $warehouse = $this->mobileWarehouse($request);

        return view('mobile.cartons', [
            'warehouse' => $warehouse,
            'summary' => $warehouse ? Cartons::summary($warehouse->id) : null,
            'recent' => $warehouse
                ? Carton::query()->with(['variant.product', 'location'])->where('warehouse_id', $warehouse->id)->active()->latest('id')->limit(20)->get()
                    ->map(fn (Carton $c) => Cartons::row($c, $request->user()))->values()
                : collect(),
        ]);
    }

    /** Tebak hasil scan: kode koli → detail koli; kode rak → rak (untuk pindah). */
    public function find(Request $request): JsonResponse
    {
        $code = ScanCode::normalize($request->query('code'));
        $warehouseId = $this->mobileWarehouseId($request);

        if ($carton = Carton::findByCode($code)) {
            abort_unless(Carton::whereKey($carton->id)->exists(), 404, 'Koli ini ada di gudang yang tidak bisa Anda akses.');

            return response()->json(['type' => 'carton', ...Cartons::detail($carton, $request->user()), 'other_warehouse' => $carton->warehouse_id !== $warehouseId]);
        }

        $location = WarehouseLocation::query()->where('warehouse_id', $warehouseId)->where('code', mb_strtoupper($code))->first();
        if ($location) {
            return response()->json(['type' => 'location', 'location' => ['id' => $location->id, 'code' => $location->code, 'active' => (bool) $location->is_active]]);
        }

        Barcodes::recordMiss($code, 'mobile', $request->user()->id, $warehouseId);

        return response()->json(['message' => "Kode \"{$code}\" bukan kode koli maupun rak di gudang ini."], 404);
    }

    public function take(Request $request, Carton $carton): JsonResponse
    {
        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['qty' => 'jumlah diambil', 'notes' => 'catatan']);

        Cartons::take($carton, (int) $data['qty'], $data['notes'] ?? null, $request->user()->id);

        return response()->json(['message' => "{$data['qty']} pcs diambil. Isi koli sekarang {$carton->fresh()->qty_current} pcs.", ...Cartons::detail($carton->fresh(), $request->user())]);
    }

    public function move(Request $request, Carton $carton, StockService $stock): JsonResponse
    {
        $data = $request->validate([
            'to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $carton->warehouse_id)],
            'to_code' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['to_location_id.exists' => 'Rak tujuan harus rak di gudang koli ini.'], ['to_location_id' => 'rak tujuan', 'to_code' => 'kode rak', 'notes' => 'catatan']);

        $to = filled($data['to_location_id'] ?? null)
            ? WarehouseLocation::withoutGlobalScope('warehouse_access')->find($data['to_location_id'])
            : WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $carton->warehouse_id)->where('code', mb_strtoupper(ScanCode::normalize($data['to_code'] ?? '')))->first();
        if (! $to) {
            return response()->json(['message' => 'Rak tujuan "'.($data['to_code'] ?? '').'" tidak ada di gudang koli ini.'], 422);
        }

        $movement = Cartons::move($carton, $to, $request->user()->id, $stock, $data['notes'] ?? null);

        return response()->json(['message' => "Koli {$carton->code} dipindah ke {$to->code} ({$movement->number}).", ...Cartons::detail($carton->fresh(), $request->user())]);
    }
}
