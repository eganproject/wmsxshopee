<?php

namespace App\Http\Controllers\Mobile;

use App\Contracts\PutawayDocument;
use App\Http\Controllers\Controller;
use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Services\StockService;
use App\Support\Barcodes;
use App\Support\Inventory\Putaway;
use App\Support\ScanCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Menu Putaway di Android (gudang dengan naik rak tahap terpisah): antrean dokumen
 * Menunggu Putaway (penerimaan dari supplier dan transfer masuk), lalu scan koli / SKU
 * dan scan rak tujuan. Tiap langkah jadi Transfer Lokasi dari Area Terima; dokumen
 * Selesai saat semua barang naik rak.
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
            'queue' => $queue->map(fn (PutawayDocument $doc) => Putaway::pending($doc, $request->user())),
        ]);
    }

    public function show(Request $request, GoodsReceipt $receipt): View
    {
        abort_unless($receipt->stagesPutaway() && $receipt->isPosted(), 404);

        return $this->showDocument($request, $receipt, ['find' => route('mobile.putaway.find', $receipt), 'store' => route('mobile.putaway.store', $receipt), 'document' => auth()->user()->can('receipts.view') ? route('mobile.receipts.show', $receipt) : null]);
    }

    /** Transfer antar gudang yang masuk ke gudang berputaway terpisah. */
    public function showTransfer(Request $request, WarehouseTransfer $transfer): View
    {
        abort_unless($transfer->isReceived() && ($transfer->awaitsPutaway() || $transfer->items()->where('qty_putaway', '>', 0)->exists()), 404);

        return $this->showDocument($request, $transfer, ['find' => route('mobile.putaway.transfer.find', $transfer), 'store' => route('mobile.putaway.transfer.store', $transfer), 'document' => null]);
    }

    /** @param  array{find: string, store: string, document: ?string}  $urls */
    private function showDocument(Request $request, PutawayDocument $doc, array $urls): View
    {
        $warehouseId = $doc->putawayWarehouse()->id;

        return view('mobile.putaway-show', [
            'doc' => $doc,
            'urls' => $urls,
            'data' => Putaway::pending($doc, $request->user()),
            'racks' => $doc->rackScanMode() === 'required' ? [] : WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $warehouseId)->storable()->orderBy('code')->get(['id', 'code'])->map(fn ($l) => ['id' => $l->id, 'code' => $l->code])->values()->all(),
        ]);
    }

    public function find(Request $request, GoodsReceipt $receipt): JsonResponse
    {
        return $this->findIn($request, $receipt);
    }

    public function findTransfer(Request $request, WarehouseTransfer $transfer): JsonResponse
    {
        return $this->findIn($request, $transfer);
    }

    /** Tebak hasil scan di dokumen ini: koli menunggu, SKU/barcode dengan sisa pcs, atau rak tujuan. */
    private function findIn(Request $request, PutawayDocument $doc): JsonResponse
    {
        $code = ScanCode::normalize($request->query('code'));
        $pending = Putaway::pending($doc, $request->user());
        $warehouseId = $pending['receipt']['warehouse']['id'];

        $carton = collect($pending['cartons'])->first(fn ($c) => mb_strtolower($c['code']) === mb_strtolower($code));
        if ($carton) {
            return response()->json(['type' => 'carton', 'carton' => $carton]);
        }
        if ($known = Carton::findByCode($code)) {
            $mine = $doc->putawayCartons()->whereKey($known->id)->exists();
            $hint = $mine ? "Koli {$known->code} sudah {$known->statusLabel()}." : "Koli {$known->code} bukan dari dokumen ini".($known->reference ? " (asal {$known->reference})." : '.');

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

            return response()->json(['message' => $any ? 'Sisa SKU ini berupa koli utuh: scan kode kolinya.' : 'SKU ini tidak ada di dokumen ini atau sudah selesai putaway.'], 422);
        }

        $location = WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $warehouseId)->where('code', mb_strtoupper($code))->first();
        if ($location) {
            return response()->json(['type' => 'location', 'location' => ['id' => $location->id, 'code' => $location->code, 'active' => (bool) $location->is_active, 'receiving' => (bool) $location->is_receiving]]);
        }

        Barcodes::recordMiss($code, 'mobile', $request->user()->id, $warehouseId);

        return response()->json(['message' => "Kode \"{$code}\" bukan koli, SKU, maupun rak di gudang ini."], 404);
    }

    public function store(Request $request, GoodsReceipt $receipt, StockService $stock): JsonResponse
    {
        return $this->storeIn($request, $receipt, $stock);
    }

    public function storeTransfer(Request $request, WarehouseTransfer $transfer, StockService $stock): JsonResponse
    {
        return $this->storeIn($request, $transfer, $stock);
    }

    /** Taruh koli / pcs ke rak (scan to_code atau pilihan to_location_id), atau semua ke rak saran (all=1). */
    private function storeIn(Request $request, PutawayDocument $doc, StockService $stock): JsonResponse
    {
        $result = Putaway::fromRequest($request, $doc, $stock);
        $doc = $result['doc'];

        return response()->json([
            'message' => $result['message'],
            // 'done' sudah dipakai Putaway::pending untuk jumlah pcs, jadi penanda selesai bernama 'completed'.
            'completed' => ! $doc->awaitsPutaway(),
            ...Putaway::pending($doc, $request->user()),
        ]);
    }
}
