<?php

namespace App\Support\Inventory;

use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Stock;
use App\Models\User;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use App\Support\Frontend;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Putaway terpisah (setelan gudang "Naik rak: tahap terpisah"): barang yang
 * diterima menunggu di Area Terima, lalu petugas scan koli atau SKU dan scan
 * rak tujuan. Tiap langkah = Transfer Lokasi dari Area Terima ke rak; dokumen
 * penerimaan jadi Selesai saat semua barisnya sudah naik rak.
 */
class Putaway
{
    /**
     * Baris yang masih menunggu untuk satu dokumen: koli utuh (scan kodenya) dan
     * pcs (lepas / koli dipecah / gudang tanpa label) per SKU dengan sisa.
     *
     * @return array{receipt: array<string, mixed>, cartons: list<array<string, mixed>>, items: list<array<string, mixed>>, remaining: int, done: int, total: int}
     */
    public static function pending(GoodsReceipt $receipt, ?User $user = null): array
    {
        $receipt->loadMissing(['items.variant.product', 'items.location', 'warehouse']);
        $cartons = $receipt->storesWholeCartons()
            ? $receipt->cartons()->with(['variant.product', 'location'])->whereIn('status', ['pending', 'stored', 'opened', 'empty'])->orderBy('id')->get()
            : collect();
        $pendingCartons = $cartons->where('status', 'pending');

        $items = $receipt->items->where('qty_received', '>', 0)->map(function (GoodsReceiptItem $item) use ($cartons) {
            // Pcs yang harus dipindah sendiri: total diterima dikurangi isi koli utuh (yang dipindah per koli).
            $wholePcs = $cartons->where('goods_receipt_item_id', $item->id)->sum('qty_initial');
            $loosePcs = max(0, $item->qty_received - $wholePcs);
            $looseDone = max(0, $item->qty_putaway - $cartons->where('goods_receipt_item_id', $item->id)->whereIn('status', ['stored', 'opened', 'empty'])->sum('qty_initial'));

            return [
                'id' => $item->id,
                'variant_id' => $item->product_variant_id,
                'sku' => $item->variant->sku,
                'barcode' => $item->variant->barcode,
                'name' => $item->variant->fullName(),
                'qty_received' => (int) $item->qty_received,
                'qty_putaway' => (int) $item->qty_putaway,
                'loose_total' => (int) $loosePcs,
                'loose_remaining' => (int) max(0, $loosePcs - $looseDone),
                'suggested' => $item->location ? ['id' => $item->location->id, 'code' => $item->location->code] : null,
                'cartons_pending' => $cartons->where('goods_receipt_item_id', $item->id)->where('status', 'pending')->count(),
            ];
        })->values();

        $total = (int) $items->sum('qty_received');
        $done = (int) $items->sum('qty_putaway');

        return [
            'receipt' => [
                'id' => $receipt->id,
                'number' => $receipt->number,
                'status' => $receipt->status,
                'status_label' => $receipt->statusLabel(),
                'rack_scan' => $receipt->rackScanMode(),
                'warehouse' => ['id' => $receipt->warehouse_id, 'code' => $receipt->warehouse->code],
                'area' => $receipt->stagesPutaway() ? $receipt->warehouse->receivingArea()->code : null,
                'url' => $user?->can('receipts.view') ? Frontend::url('inventory.receipts.show', $receipt) : null,
            ],
            'cartons' => $pendingCartons->map(fn (Carton $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'sku' => $c->variant->sku,
                'name' => $c->variant->fullName(),
                'qty' => (int) $c->qty_current,
                'suggested' => optional($receipt->items->firstWhere('id', $c->goods_receipt_item_id)?->location)->code,
            ])->values()->all(),
            'items' => $items->filter(fn ($i) => $i['loose_remaining'] > 0 || $i['cartons_pending'] > 0)->values()->all(),
            'remaining' => max(0, $total - $done),
            'done' => $done,
            'total' => $total,
        ];
    }

    /** Dokumen yang menunggu putaway di satu gudang, terbaru dulu. */
    public static function queue(int $warehouseId): Collection
    {
        return GoodsReceipt::query()->with('supplier')->where('warehouse_id', $warehouseId)->where('status', 'putaway')->latest('received_at')->get();
    }

    /**
     * Koli utuh discan ke rak: Transfer Lokasi isi koli dari Area Terima, koli jadi Di rak.
     *
     * @throws ValidationException
     */
    public static function carton(Carton $carton, ?WarehouseLocation $to, int $userId, ?StockService $stock = null): GoodsReceipt
    {
        return DB::transaction(function () use ($carton, $to, $userId, $stock) {
            $carton = Carton::withoutGlobalScope('warehouse_access')->whereKey($carton->id)->lockForUpdate()->firstOrFail();
            if ($carton->status !== 'pending') {
                throw ValidationException::withMessages(['code' => "Koli {$carton->code} tidak menunggu putaway (status {$carton->statusLabel()})."]);
            }
            $receipt = $carton->goods_receipt_id ? GoodsReceipt::withoutGlobalScope('warehouse_access')->whereKey($carton->goods_receipt_id)->lockForUpdate()->first() : null;
            if (! $receipt || $receipt->warehouse_id !== $carton->warehouse_id) {
                // Koli dari impor / gudang lain: tidak ada dokumen penerimaan gudang ini yang menghitung putaway-nya.
                throw ValidationException::withMessages(['code' => "Koli {$carton->code} bukan dari penerimaan gudang ini; pindahkan lewat menu Koli (Pindah rak)."]);
            }
            if (! $to && $receipt->rackScanMode() !== 'optional') {
                throw ValidationException::withMessages(['to_location_id' => 'Koli utuh harus ditaruh di rak: scan atau pilih rak tujuan.']);
            }
            if ($to && $to->is_receiving) {
                throw ValidationException::withMessages(['to_location_id' => "Rak {$to->code} adalah Area Terima, bukan rak tujuan."]);
            }

            if ($to) {
                Cartons::move($carton, $to, $userId, $stock, 'Putaway '.$receipt->number);
            } else {
                self::cartonWithoutBin($carton, $receipt, $userId, $stock ?? app(StockService::class));
            }
            GoodsReceiptItem::whereKey($carton->goods_receipt_item_id)->increment('qty_putaway', $carton->qty_initial);
            self::refreshStatus($receipt);

            return $receipt->refresh();
        });
    }

    /**
     * Setelan "Scan rak saat putaway: boleh dilewati": koli utuh keluar dari Area Terima
     * tanpa rak. Isinya tercatat sebagai stok Tanpa bin, koli tetap dilacak (Di rak, lokasi kosong).
     */
    protected static function cartonWithoutBin(Carton $carton, GoodsReceipt $receipt, int $userId, StockService $stock): void
    {
        $from = $carton->warehouse_location_id;
        $movement = $stock->record([
            'type' => 'transfer',
            'warehouse_id' => $carton->warehouse_id,
            'movement_date' => now()->toDateString(),
            'reference' => $carton->code,
            'notes' => "Pindah koli {$carton->code} · Putaway {$receipt->number} (Tanpa bin)",
            'created_by' => $userId,
        ], [[
            'product_variant_id' => $carton->product_variant_id,
            'from_location_id' => $from,
            'to_location_id' => null,
            'qty' => $carton->qty_current,
            'notes' => "Koli {$carton->code}",
        ]]);

        $carton->update(['warehouse_location_id' => null, 'status' => 'stored']);
        Cartons::event($carton, 'putaway', 0, $from, null, $movement->number, 'Putaway '.$receipt->number.' (Tanpa bin)', $userId);
    }

    /**
     * Pcs (lepas / koli dipecah / gudang tanpa label) dipindah dari Area Terima ke rak,
     * atau ke Tanpa bin bila rak boleh dilewati.
     *
     * @throws ValidationException
     */
    public static function item(GoodsReceiptItem $item, int $qty, ?WarehouseLocation $to, int $userId, ?StockService $stock = null): GoodsReceipt
    {
        $stock ??= app(StockService::class);

        return DB::transaction(function () use ($item, $qty, $to, $userId, $stock) {
            $item = GoodsReceiptItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $receipt = GoodsReceipt::withoutGlobalScope('warehouse_access')->whereKey($item->goods_receipt_id)->lockForUpdate()->firstOrFail();
            if (! $receipt->awaitsPutaway()) {
                throw ValidationException::withMessages(['qty' => "{$receipt->number} tidak sedang menunggu putaway."]);
            }
            $remaining = self::pending($receipt)['items'];
            $row = collect($remaining)->firstWhere('id', $item->id);
            $max = (int) ($row['loose_remaining'] ?? 0);
            if ($qty < 1 || $qty > $max) {
                throw ValidationException::withMessages(['qty' => $max > 0 ? "Sisa yang bisa dipindah untuk SKU ini {$max} pcs." : 'SKU ini sudah selesai putaway (sisanya koli utuh, scan kolinya).']);
            }
            if (! $to && $receipt->rackScanMode() !== 'optional') {
                throw ValidationException::withMessages(['to_location_id' => 'Gudang ini mewajibkan rak tujuan saat putaway.']);
            }
            if ($to && ($to->warehouse_id !== $receipt->warehouse_id || ! $to->is_active || $to->is_receiving)) {
                throw ValidationException::withMessages(['to_location_id' => "Rak {$to->code} bukan rak aktif di gudang ini."]);
            }

            $area = $receipt->warehouse->receivingArea();
            $available = (int) Stock::withoutGlobalScope('warehouse_access')->where('product_variant_id', $item->product_variant_id)->where('warehouse_location_id', $area->id)->value('qty');
            if ($available < $qty) {
                throw ValidationException::withMessages(['qty' => "Stok SKU ini di Area Terima tinggal {$available} pcs (sudah dipindah lewat jalur lain?)."]);
            }

            $stock->record([
                'type' => 'transfer',
                'warehouse_id' => $receipt->warehouse_id,
                'movement_date' => now()->toDateString(),
                'reference' => $receipt->number,
                'notes' => "Putaway {$receipt->number}",
                'created_by' => $userId,
            ], [[
                'product_variant_id' => $item->product_variant_id,
                'from_location_id' => $area->id,
                'to_location_id' => $to?->id,
                'qty' => $qty,
            ]]);

            $item->increment('qty_putaway', $qty);
            self::refreshStatus($receipt);

            return $receipt->refresh();
        });
    }

    /** Semua baris sudah naik rak → Selesai. */
    protected static function refreshStatus(GoodsReceipt $receipt): void
    {
        $receipt->unsetRelation('items');
        $open = $receipt->items()->whereColumn('qty_putaway', '<', 'qty_received')->exists();
        $pendingCartons = $receipt->cartons()->where('status', 'pending')->exists();
        if (! $open && ! $pendingCartons && $receipt->awaitsPutaway()) {
            $receipt->update(['status' => 'completed', 'completed_at' => now()]);
        }
    }
}
