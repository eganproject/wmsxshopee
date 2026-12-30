<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Inventory\StockAdjustmentController;
use App\Http\Requests\Inventory\StockAdjustmentRequest;
use App\Models\Stock;
use App\Models\StockAdjustment;
use App\Models\WarehouseLocation;
use App\Services\StockAdjustmentService;
use App\Support\ScanCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\View\View;

/**
 * Cek stok cepat satu rak: scan bin, hitung ulang, dan selisihnya diajukan
 * sebagai dokumen Penyesuaian Stok yang menunggu approval supervisor.
 * Stok baru berubah setelah disetujui di Optima web.
 */
class StockCheckController extends StockAdjustmentController
{
    use MobileContext;

    public function mobileIndex(Request $request): View
    {
        return view('mobile.stock-check', [
            'warehouse' => $this->mobileWarehouse($request),
            'reasons' => StockAdjustment::REASONS,
        ]);
    }

    /** Isi rak saat ini (stok sistem per barang). */
    public function bin(Request $request): JsonResponse
    {
        $code = ScanCode::normalize($request->validate(['code' => ['required', 'string', 'max:100']], [], ['code' => 'kode rak'])['code']);
        $location = WarehouseLocation::query()
            ->where('warehouse_id', $this->mobileWarehouseId($request))
            ->where('code', $code)
            ->first();

        if (! $location) {
            return response()->json(['message' => "Rak \"{$code}\" tidak ada di gudang ini."], 404);
        }

        $stocks = Stock::query()
            ->with('variant.product')
            ->where('warehouse_location_id', $location->id)
            ->where('qty', '!=', 0)
            ->get();
        $unbinned = $this->unbinned($location->warehouse_id, $stocks->pluck('product_variant_id')->all());

        return response()->json([
            'location' => ['id' => $location->id, 'code' => $location->code, 'active' => (bool) $location->is_active],
            'items' => $stocks->map(fn ($stock) => [
                'variant_id' => $stock->product_variant_id,
                'sku' => $stock->variant->sku,
                'barcode' => $stock->variant->barcode,
                'name' => $stock->variant->fullName(),
                'system_qty' => (int) $stock->qty,
                // Stok SKU ini yang tercatat Tanpa bin: kelebihan hitung diambil dari sini dulu.
                'unbinned' => (int) ($unbinned[$stock->product_variant_id] ?? 0),
            ])->values(),
        ]);
    }

    /**
     * Stok Tanpa bin per varian di gudang ini (hanya yang positif).
     *
     * @param  list<int>  $variantIds
     * @return array<int, int>
     */
    private function unbinned(int $warehouseId, array $variantIds): array
    {
        if (! $variantIds) {
            return [];
        }

        return Stock::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $warehouseId)
            ->whereNull('warehouse_location_id')
            ->whereIn('product_variant_id', $variantIds)
            ->where('qty', '>', 0)
            ->pluck('qty', 'product_variant_id')
            ->map(fn ($qty) => (int) $qty)
            ->all();
    }

    public function mobileStore(Request $request, StockAdjustmentService $service): JsonResponse
    {
        $request->merge([
            'warehouse_id' => $this->mobileWarehouseId($request),
            'adjustment_date' => now()->toDateString(),
        ]);
        // Validasi yang sama dengan form web (StockAdjustmentRequest), tanpa melalui route binding.
        $validated = StockAdjustmentRequest::createFrom($request, new StockAdjustmentRequest);
        $validated->setContainer(app())->setRedirector(app(Redirector::class))->validateResolved();
        $data = $validated->payload();
        [$items, $pulled] = $this->pullFromUnbinned($data['header']['warehouse_id'], $data['items']);

        $adjustment = $service->draft([...$data['header'], 'created_by' => $request->user()->id], $items, submit: true);

        return response()->json([
            'message' => "Penyesuaian {$adjustment->number} diajukan dan menunggu approval.".($pulled > 0 ? " {$pulled} pcs diambil dari stok Tanpa bin, bukan ditambah." : ''),
            'number' => $adjustment->number,
            'pulled' => $pulled,
        ]);
    }

    /**
     * Kelebihan hitung di rak (baris plus) diambil dulu dari stok Tanpa bin SKU yang sama:
     * barang yang tercatat tanpa bin ternyata ada di rak ini, jadi stoknya dipindah, bukan
     * ditambah dua kali. Baris minus Tanpa bin ikut masuk dokumen penyesuaian yang sama.
     *
     * @param  array<int, array{product_variant_id: int, warehouse_location_id: ?int, qty: int, notes: ?string}>  $items
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private function pullFromUnbinned(int $warehouseId, array $items): array
    {
        $rows = collect($items);
        $plus = $rows->filter(fn ($row) => $row['qty'] > 0 && $row['warehouse_location_id'] !== null);
        // SKU yang sudah punya baris Tanpa bin di pengajuan ini tidak diambil otomatis.
        $explicit = $rows->filter(fn ($row) => $row['warehouse_location_id'] === null)->pluck('product_variant_id')->all();
        $pool = $this->unbinned($warehouseId, $plus->pluck('product_variant_id')->unique()->values()->all());
        $pulls = [];
        $total = 0;

        $items = $rows->map(function ($row) use (&$pool, &$pulls, &$total, $explicit) {
            if ($row['qty'] <= 0 || $row['warehouse_location_id'] === null || in_array($row['product_variant_id'], $explicit, true)) {
                return $row;
            }
            $available = $pool[$row['product_variant_id']] ?? 0;
            $pull = min($row['qty'], $available);
            if ($pull <= 0) {
                return $row;
            }
            $pool[$row['product_variant_id']] = $available - $pull;
            $total += $pull;
            $code = WarehouseLocation::whereKey($row['warehouse_location_id'])->value('code');
            $pulls[$row['product_variant_id']] ??= ['qty' => 0, 'to' => []];
            $pulls[$row['product_variant_id']]['qty'] += $pull;
            $pulls[$row['product_variant_id']]['to'][] = "{$pull} ke {$code}";

            $hint = "{$pull} dari tanpa bin";

            return [...$row, 'notes' => filled($row['notes'] ?? null) ? "{$row['notes']} · {$hint}" : $hint];
        })->values()->all();

        foreach ($pulls as $variantId => $pull) {
            $items[] = [
                'product_variant_id' => $variantId,
                'warehouse_location_id' => null,
                'qty' => -$pull['qty'],
                'notes' => 'Dipindah '.implode(', ', $pull['to']),
            ];
        }

        return [$items, $total];
    }
}
