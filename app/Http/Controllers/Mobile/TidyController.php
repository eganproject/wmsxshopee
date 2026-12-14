<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\WarehouseLocation;
use App\Services\FixedBins;
use App\Services\StockService;
use App\Support\Barcodes;
use App\Support\ScanCode;
use App\Support\WarehouseTidy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Rapikan Gudang di aplikasi Android: daftar tugas pindah barang yang dihitung
 * dari posisi stok sebenarnya (WarehouseTidy), pindah lokasi antar bin dengan
 * scan (dicatat sebagai Transfer Lokasi dan bisa sekaligus menjadikan bin tujuan
 * lokasi tetap), saran slotting SKU tanpa lokasi tetap, dan Cek Rak.
 */
class TidyController extends Controller
{
    use MobileContext;

    private const PER_PAGE = 40;

    public function index(Request $request): View
    {
        $warehouse = $this->mobileWarehouse($request);

        return view('mobile.tidy', [
            'warehouse' => $warehouse,
            'tagged' => $warehouse ? $this->tidy($request)->hasTaggedZones() : false,
            'reasons' => collect(WarehouseTidy::REASONS)->map(fn ($r) => ['label' => $r['label'], 'tone' => $r['tone'], 'hint' => $r['hint']])->all(),
            'areas' => collect(WarehouseTidy::AREAS)->map(fn ($a) => ['label' => $a['label'], 'short' => $a['short'], 'tone' => $a['tone']])->all(),
            'defaults' => ['from' => now()->subDays(89)->toDateString(), 'to' => now()->toDateString()],
        ]);
    }

    /** Daftar tugas pindah (JSON per halaman) + ringkasan gudang. */
    public function tasks(Request $request): JsonResponse
    {
        $tidy = $this->tidy($request);
        $reason = (string) $request->input('reason');
        $search = mb_strtolower(trim((string) $request->input('search')));

        $rows = $tidy->tasks()
            ->when(isset(WarehouseTidy::REASONS[$reason]), fn ($c) => $c->where('reason', $reason))
            ->when($search !== '', fn ($c) => $c->filter(fn ($t) => str_contains(mb_strtolower($t['variant']['sku']), $search)
                || str_contains(mb_strtolower($t['variant']['name']), $search)
                || str_contains(mb_strtolower($t['from']['code']), $search)
                || ($t['to'] && str_contains(mb_strtolower($t['to']['code']), $search))))
            ->values();

        $page = max(1, (int) $request->integer('page', 1));
        $slice = $rows->forPage($page, self::PER_PAGE + 1)->values();

        return response()->json([
            'page' => $page,
            'has_more' => $slice->count() > self::PER_PAGE,
            'filtered' => $rows->count(),
            'summary' => $page === 1 ? $tidy->summary() : null,
            'rows' => $slice->take(self::PER_PAGE)->values(),
        ]);
    }

    /** Saran slotting: SKU berstok tanpa lokasi tetap + bin yang disarankan. */
    public function suggestions(Request $request): JsonResponse
    {
        $tidy = $this->tidy($request);
        $search = mb_strtolower(trim((string) $request->input('search')));

        $rows = $tidy->suggestions()
            ->when($search !== '', fn ($c) => $c->filter(fn ($s) => str_contains(mb_strtolower($s['variant']['sku']), $search)
                || str_contains(mb_strtolower($s['variant']['name']), $search)))
            ->values();

        $page = max(1, (int) $request->integer('page', 1));
        $slice = $rows->forPage($page, self::PER_PAGE + 1)->values();

        return response()->json([
            'page' => $page,
            'has_more' => $slice->count() > self::PER_PAGE,
            'filtered' => $rows->count(),
            'rows' => $slice->take(self::PER_PAGE)->values(),
        ]);
    }

    /**
     * Kode hasil scan: SKU / barcode / alias -> rincian SKU & tugasnya;
     * kode rak gudang aktif -> isi rak (Cek Rak).
     */
    public function find(Request $request): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $code = ScanCode::normalize($request->validate(['code' => ['required', 'string', 'max:100']], [], ['code' => 'kode'])['code']);
        $tidy = $this->tidy($request);

        if ($variant = ProductVariant::findByCode($code)) {
            return response()->json(['type' => 'variant', ...$tidy->variant($variant->id)]);
        }

        if ($location = $this->location($warehouseId, $code)) {
            return response()->json(['type' => 'location', ...$tidy->rack($location)]);
        }

        Barcodes::recordMiss($code, 'mobile', $request->user()->id, $warehouseId);

        return response()->json(['message' => "Kode \"{$code}\" bukan SKU dan bukan rak di gudang ini."], 404);
    }

    /**
     * Pindahkan stok satu SKU dari satu bin (atau "Tanpa bin") ke bin tujuan.
     * Dicatat sebagai Transfer Lokasi; bila set_fixed, bin tujuan jadi lokasi tetap utama.
     */
    public function move(Request $request, StockService $stock, FixedBins $fixed): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $location = fn () => Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouseId);

        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            'from_location_id' => ['nullable', 'integer', $location()],
            'to_location_id' => ['nullable', 'integer', $location()->where('is_active', true)],
            'to_code' => ['nullable', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'set_fixed' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'to_location_id.exists' => 'Rak tujuan harus rak aktif di gudang ini.',
            'from_location_id.exists' => 'Rak asal harus berada di gudang ini.',
        ], [
            'product_variant_id' => 'barang', 'from_location_id' => 'rak asal', 'to_location_id' => 'rak tujuan',
            'to_code' => 'kode rak tujuan', 'qty' => 'jumlah', 'note' => 'catatan',
        ]);

        $to = filled($data['to_location_id'] ?? null)
            ? WarehouseLocation::query()->where('warehouse_id', $warehouseId)->whereKey($data['to_location_id'])->first()
            : $this->location($warehouseId, (string) ($data['to_code'] ?? ''));
        if (! $to) {
            return response()->json(['message' => 'Rak tujuan "'.($data['to_code'] ?? '').'" tidak ada di gudang ini.'], 422);
        }
        if (! $to->is_active) {
            return response()->json(['message' => "Rak {$to->code} nonaktif."], 422);
        }
        $fromId = filled($data['from_location_id'] ?? null) ? (int) $data['from_location_id'] : null;
        if ($fromId === $to->id) {
            return response()->json(['message' => 'Rak tujuan harus berbeda dari rak asal.'], 422);
        }

        $variant = ProductVariant::query()->with('product')->findOrFail($data['product_variant_id']);
        $reason = WarehouseTidy::REASONS[$data['reason'] ?? '']['label'] ?? null;

        $movement = $stock->record([
            'type' => 'transfer',
            'warehouse_id' => $warehouseId,
            'movement_date' => now()->toDateString(),
            'reference' => WarehouseTidy::REFERENCE,
            'notes' => trim('Pindah barang dari aplikasi Android.'.($reason ? " Alasan: {$reason}." : '').(filled($data['note'] ?? null) ? ' '.$data['note'] : '')),
            'created_by' => $request->user()->id,
        ], [[
            'product_variant_id' => $variant->id,
            'from_location_id' => $fromId,
            'to_location_id' => $to->id,
            'qty' => (int) $data['qty'],
            'notes' => $reason,
        ]]);

        $fixedChanged = false;
        if ($data['set_fixed'] ?? false) {
            $fixedChanged = $fixed->setPrimary($warehouseId, $variant->id, $to->id);
        }

        $tidy = $this->tidy($request);

        return response()->json([
            'message' => "{$data['qty']} {$variant->sku} dipindah ke {$to->code}".($fixedChanged ? ', jadi lokasi tetap.' : '.'),
            'number' => $movement->number,
            'fixed_changed' => $fixedChanged,
            ...$tidy->variant($variant->id),
            'summary' => $tidy->summary(),
        ]);
    }

    /** Tetapkan bin sebagai lokasi tetap utama SKU tanpa memindah stok (dari saran slotting / Cek Rak). */
    public function fix(Request $request, FixedBins $fixed): JsonResponse
    {
        $warehouseId = $this->mobileWarehouseId($request);
        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            'location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouseId)->where('is_active', true)],
        ], ['location_id.exists' => 'Rak harus rak aktif di gudang ini.'], ['product_variant_id' => 'barang', 'location_id' => 'rak']);

        $variant = ProductVariant::query()->findOrFail($data['product_variant_id']);
        $location = WarehouseLocation::query()->whereKey($data['location_id'])->firstOrFail();
        $fixed->setPrimary($warehouseId, $variant->id, $location->id);
        $tidy = $this->tidy($request);

        return response()->json([
            'message' => "Lokasi tetap {$variant->sku}: {$location->code}.",
            ...$tidy->variant($variant->id),
            'summary' => $tidy->summary(),
        ]);
    }

    private function tidy(Request $request): WarehouseTidy
    {
        $from = ($request->date('from') ?? now()->subDays(89))->startOfDay();
        $to = ($request->date('to') ?? now())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return new WarehouseTidy($this->mobileWarehouseId($request), $from, $to);
    }

    private function location(int $warehouseId, string $code): ?WarehouseLocation
    {
        $code = ScanCode::normalize($code);

        return $code === '' ? null : WarehouseLocation::query()->where('warehouse_id', $warehouseId)->where('code', $code)->first();
    }
}
