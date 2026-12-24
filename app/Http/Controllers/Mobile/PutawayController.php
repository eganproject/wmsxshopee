<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use App\Support\Barcodes;
use App\Support\Inventory\Putaway;
use App\Support\ScanCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Putaway di Android (gudang dengan naik rak tahap terpisah): antrean dokumen
 * Menunggu Putaway, lalu scan koli / SKU dan scan rak tujuan. Tiap langkah jadi
 * Transfer Lokasi dari Area Terima; dokumen Selesai saat semua barang naik rak.
 */
class PutawayController extends Controller
{
    use MobileContext;

    public function index(Request $request): View
    {
        $warehouse = $this->mobileWarehouse($request);
        $queue = $warehouse ? Putaway::queue($warehouse->id) : collect();

        return view('mobile.putaway', [
            'warehouse' => $warehouse,
            'queue' => $queue->map(fn (GoodsReceipt $r) => ['receipt' => $r, 'pending' => Putaway::pending($r, $request->user())]),
        ]);
    }

    public function show(Request $request, GoodsReceipt $receipt): View
    {
        abort_unless($receipt->stagesPutaway() && $receipt->isPosted(), 404);

        return view('mobile.putaway-show', [
            'receipt' => $receipt,
            'data' => Putaway::pending($receipt, $request->user()),
            'racks' => $receipt->rackScanMode() === 'required' ? [] : WarehouseLocation::where('warehouse_id', $receipt->warehouse_id)->where('is_active', true)->where('is_receiving', false)->orderBy('code')->get(['id', 'code'])->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values()->all(),
        ]);
    }

    /** Tebak hasil scan di dokumen ini: koli menunggu, SKU/barcode dengan sisa pcs, atau rak tujuan. */
    public function find(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        $code = ScanCode::normalize($request->query('code'));
        $pending = Putaway::pending($receipt, $request->user());

        $carton = collect($pending['cartons'])->first(fn ($c) => mb_strtolower($c['code']) === mb_strtolower($code));
        if ($carton) {
            return response()->json(['type' => 'carton', 'carton' => $carton]);
        }
        if ($known = Carton::findByCode($code)) {
            $hint = $known->goods_receipt_id === $receipt->id ? "Koli {$known->code} sudah {$known->statusLabel()}." : "Koli {$known->code} bukan dari penerimaan ini".($known->receipt ? " (asal {$known->receipt->number})." : '.');

            return response()->json(['message' => $hint], 422);
        }

        $variant = ProductVariant::query()->where('is_active', true)->where(fn ($q) => $q->whereRaw('LOWER(sku) = ?', [mb_strtolower($code)])->orWhereRaw('LOWER(barcode) = ?', [mb_strtolower($code)]))->first();
        $variantId = $variant?->id ?? ProductBarcode::query()->whereRaw('LOWER(barcode) = ?', [mb_strtolower($code)])->value('product_variant_id');
        if ($variantId) {
            $item = collect($pending['items'])->first(fn ($i) => $i['variant_id'] === $variantId && $i['loose_remaining'] > 0);
            if ($item) {
                return response()->json(['type' => 'item', 'item' => $item]);
            }
            $any = collect($pending['items'])->first(fn ($i) => $i['variant_id'] === $variantId);

            return response()->json(['message' => $any ? 'Sisa SKU ini berupa koli utuh: scan kode kolinya.' : 'SKU ini tidak ada di penerimaan ini atau sudah selesai putaway.'], 422);
        }

        $location = WarehouseLocation::query()->where('warehouse_id', $receipt->warehouse_id)->where('code', mb_strtoupper($code))->first();
        if ($location) {
            return response()->json(['type' => 'location', 'location' => ['id' => $location->id, 'code' => $location->code, 'active' => (bool) $location->is_active, 'receiving' => (bool) $location->is_receiving]]);
        }

        Barcodes::recordMiss($code, 'mobile', $request->user()->id, $receipt->warehouse_id);

        return response()->json(['message' => "Kode \"{$code}\" bukan koli, SKU, maupun rak di gudang ini."], 404);
    }

    public function store(Request $request, GoodsReceipt $receipt, StockService $stock): JsonResponse
    {
        $data = $request->validate([
            'carton_id' => ['nullable', 'integer', Rule::exists('cartons', 'id')->where('goods_receipt_id', $receipt->id)],
            'item_id' => ['required_without:carton_id', 'nullable', 'integer', Rule::exists('goods_receipt_items', 'id')->where('goods_receipt_id', $receipt->id)],
            'qty' => ['required_with:item_id', 'nullable', 'integer', 'min:1'],
            'to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $receipt->warehouse_id)],
            'to_code' => ['nullable', 'string', 'max:100'],
            'scanned' => ['nullable', 'boolean'],
        ], [], ['carton_id' => 'koli', 'item_id' => 'baris', 'qty' => 'jumlah', 'to_location_id' => 'rak tujuan', 'to_code' => 'kode rak']);

        $to = null;
        if (filled($data['to_code'] ?? null)) {
            $to = WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $receipt->warehouse_id)->where('code', mb_strtoupper(ScanCode::normalize($data['to_code'])))->first();
            if (! $to) {
                return response()->json(['message' => "Rak \"{$data['to_code']}\" tidak ada di gudang ini."], 422);
            }
        } elseif (filled($data['to_location_id'] ?? null)) {
            // Wajib scan: rak hanya boleh datang dari scan label, bukan pilihan daftar.
            if ($receipt->rackScanMode() === 'required' && ! $request->boolean('scanned')) {
                return response()->json(['message' => 'Gudang ini mewajibkan scan label rak saat putaway.'], 422);
            }
            $to = WarehouseLocation::withoutGlobalScope('warehouse_access')->find($data['to_location_id']);
        }

        $receipt = filled($data['carton_id'] ?? null)
            ? Putaway::carton(Carton::withoutGlobalScope('warehouse_access')->findOrFail($data['carton_id']), $to, $request->user()->id, $stock)
            : Putaway::item(GoodsReceiptItem::findOrFail($data['item_id']), (int) $data['qty'], $to, $request->user()->id, $stock);

        return response()->json([
            'message' => $receipt->status === 'completed' ? "Putaway {$receipt->number} selesai, semua barang sudah di rak." : ($to ? "Ditaruh di {$to->code}." : 'Dicatat sebagai stok Tanpa bin.'),
            // 'done' sudah dipakai Putaway::pending untuk jumlah pcs, jadi penanda selesai bernama 'completed'.
            'completed' => $receipt->status === 'completed',
            ...Putaway::pending($receipt, $request->user()),
        ]);
    }
}
