<?php

namespace App\Support\Inventory;

use App\Contracts\PutawayDocument;
use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\Stock;
use App\Models\User;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Services\StockService;
use App\Support\ScanCode;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Putaway terpisah (setelan gudang "Naik rak: tahap terpisah"): barang yang masuk
 * menunggu di Area Terima, lalu petugas scan koli atau SKU dan scan rak tujuan.
 * Tiap langkah = Transfer Lokasi dari Area Terima ke rak; dokumen jadi Selesai saat
 * semua barisnya sudah naik rak. Berlaku untuk Penerimaan dari supplier dan Transfer
 * Antar Gudang yang masuk ke gudang seperti ini (kontrak PutawayDocument).
 */
class Putaway
{
    /**
     * Baris yang masih menunggu untuk satu dokumen: koli utuh (scan kodenya) dan
     * pcs (lepas / koli dipecah / gudang tanpa label) per SKU dengan sisa.
     *
     * Kunci 'receipt' dipakai layar web & Android untuk kedua jenis dokumen (type = receipt / transfer).
     *
     * @return array{receipt: array<string, mixed>, cartons: list<array<string, mixed>>, items: list<array<string, mixed>>, remaining: int, done: int, total: int, suggest_all: bool}
     */
    public static function pending(PutawayDocument $doc, ?User $user = null): array
    {
        $warehouse = $doc->putawayWarehouse();
        $column = $doc->putawayCartonItemColumn();
        $cartons = $doc->storesWholeCartons()
            ? $doc->putawayCartons()->with(['variant.product', 'location'])->whereIn('status', ['pending', 'stored', 'opened', 'empty'])->get()
            : collect();
        $pendingCartons = $cartons->where('status', 'pending');
        $lines = $doc->putawayLines();

        $items = $lines->map(function (array $line) use ($cartons, $column) {
            $mine = $cartons->where($column, $line['id']);
            // Pcs yang harus dipindah sendiri: total diterima dikurangi isi koli utuh (yang dipindah per koli).
            $wholePcs = $mine->sum('qty_initial');
            $loosePcs = max(0, $line['qty'] - $wholePcs);
            $looseDone = max(0, $line['qty_putaway'] - $mine->whereIn('status', ['stored', 'opened', 'empty'])->sum('qty_initial'));

            return [
                'id' => $line['id'],
                'variant_id' => $line['variant']->id,
                'sku' => $line['variant']->sku,
                'barcode' => $line['variant']->barcode,
                'name' => $line['variant']->fullName(),
                'qty_received' => $line['qty'],
                'qty_putaway' => $line['qty_putaway'],
                'loose_total' => (int) $loosePcs,
                'loose_remaining' => (int) max(0, $loosePcs - $looseDone),
                'suggested' => $line['suggested'] ? ['id' => $line['suggested']->id, 'code' => $line['suggested']->code] : null,
                'cartons_pending' => $mine->where('status', 'pending')->count(),
            ];
        })->values();

        $total = (int) $items->sum('qty_received');
        $done = (int) $items->sum('qty_putaway');
        $meta = $doc->putawayMeta($user);
        $suggestedOf = fn (Carton $c) => $items->firstWhere('id', $c->{$column})['suggested'] ?? null;
        $cartonRows = $pendingCartons->map(fn (Carton $c) => [
            'id' => $c->id,
            'code' => $c->code,
            'sku' => $c->variant->sku,
            'name' => $c->variant->fullName(),
            'qty' => (int) $c->qty_current,
            'suggested' => $suggestedOf($c)['code'] ?? null,
            'suggested_id' => $suggestedOf($c)['id'] ?? null,
        ])->values();
        $openItems = $items->filter(fn ($i) => $i['loose_remaining'] > 0 || $i['cartons_pending'] > 0)->values();

        return [
            'receipt' => [
                'id' => $doc->id,
                'type' => $meta['type'],
                'number' => $doc->number,
                'status' => $doc->status,
                'status_label' => $doc->statusLabel(),
                'rack_scan' => $doc->rackScanMode(),
                'warehouse' => ['id' => $warehouse->id, 'code' => $warehouse->code],
                'area' => $doc->stagesPutaway() ? $warehouse->receivingArea()->code : null,
                'subtitle' => $meta['subtitle'],
                'received_at' => $meta['received_at']?->translatedFormat('d M H.i'),
                'url' => $meta['url'],
                'mobile_url' => $meta['mobile_url'],
            ],
            'cartons' => $cartonRows->all(),
            'items' => $openItems->all(),
            'remaining' => max(0, $total - $done),
            'done' => $done,
            'total' => $total,
            // Tombol "Taruh semua ke rak saran": bukan mode wajib scan, dan ada sisa yang punya saran rak.
            'suggest_all' => $doc->awaitsPutaway() && $doc->rackScanMode() !== 'required'
                && ($cartonRows->contains(fn ($c) => $c['suggested_id'] !== null) || $openItems->contains(fn ($i) => $i['loose_remaining'] > 0 && $i['suggested'] !== null)),
        ];
    }

    /**
     * Dokumen yang menunggu putaway di satu gudang (penerimaan dan transfer masuk), terbaru dulu.
     *
     * @return Collection<int, PutawayDocument>
     */
    public static function queue(int $warehouseId): Collection
    {
        $receipts = GoodsReceipt::query()->with('supplier')->where('warehouse_id', $warehouseId)->where('status', 'putaway')->get();
        $transfers = WarehouseTransfer::withoutGlobalScope('warehouse_access')->where('to_warehouse_id', $warehouseId)->where('status', 'putaway')->get();

        return $receipts->concat($transfers)->sortByDesc(fn (PutawayDocument $doc) => $doc->received_at?->getTimestamp() ?? 0)->values();
    }

    /** Jumlah dokumen (penerimaan + transfer) yang menunggu putaway di satu gudang. */
    public static function queueCount(int $warehouseId): int
    {
        return GoodsReceipt::query()->where('warehouse_id', $warehouseId)->where('status', 'putaway')->count()
            + WarehouseTransfer::withoutGlobalScope('warehouse_access')->where('to_warehouse_id', $warehouseId)->where('status', 'putaway')->count();
    }

    /**
     * Dokumen gudang ini yang menghitung putaway koli: transfer yang membawanya ke gudang ini,
     * kalau tidak ada, penerimaan yang membuatnya. Null untuk koli impor / dari gudang lain.
     */
    public static function documentOf(Carton $carton): ?PutawayDocument
    {
        if ($carton->warehouse_transfer_id) {
            $transfer = WarehouseTransfer::withoutGlobalScope('warehouse_access')->whereKey($carton->warehouse_transfer_id)->lockForUpdate()->first();
            if ($transfer && $transfer->to_warehouse_id === $carton->warehouse_id && $transfer->isReceived()) {
                return $transfer;
            }
        }
        if ($carton->goods_receipt_id) {
            $receipt = GoodsReceipt::withoutGlobalScope('warehouse_access')->whereKey($carton->goods_receipt_id)->lockForUpdate()->first();
            if ($receipt && $receipt->warehouse_id === $carton->warehouse_id) {
                return $receipt;
            }
        }

        return null;
    }

    /**
     * Koli utuh discan ke rak: Transfer Lokasi isi koli dari Area Terima, koli jadi Di rak.
     *
     * @throws ValidationException
     */
    public static function carton(Carton $carton, ?WarehouseLocation $to, int $userId, ?StockService $stock = null): PutawayDocument
    {
        return DB::transaction(function () use ($carton, $to, $userId, $stock) {
            $carton = Carton::withoutGlobalScope('warehouse_access')->whereKey($carton->id)->lockForUpdate()->firstOrFail();
            if ($carton->status !== 'pending') {
                throw ValidationException::withMessages(['code' => "Koli {$carton->code} tidak menunggu putaway (status {$carton->statusLabel()})."]);
            }
            $doc = self::documentOf($carton);
            if (! $doc) {
                // Koli dari impor / gudang lain: tidak ada dokumen gudang ini yang menghitung putaway-nya.
                throw ValidationException::withMessages(['code' => "Koli {$carton->code} bukan dari penerimaan atau transfer masuk gudang ini; pindahkan lewat menu Koli (Pindah rak)."]);
            }
            if (! $to && $doc->rackScanMode() !== 'optional') {
                throw ValidationException::withMessages(['to_location_id' => 'Koli utuh harus ditaruh di rak: scan atau pilih rak tujuan.']);
            }
            if ($to && $to->is_receiving) {
                throw ValidationException::withMessages(['to_location_id' => "Rak {$to->code} adalah Area Terima, bukan rak tujuan."]);
            }

            $moved = (int) $carton->qty_current;
            if ($to) {
                Cartons::move($carton, $to, $userId, $stock, 'Putaway '.$doc->number);
            } else {
                self::cartonWithoutBin($carton, $doc, $userId, $stock ?? app(StockService::class));
            }
            if ($lineId = $carton->{$doc->putawayCartonItemColumn()}) {
                $doc->putawayLineModel()::whereKey($lineId)->increment('qty_putaway', $moved);
            }
            self::refreshStatus($doc);

            return $doc->refresh();
        });
    }

    /**
     * Setelan "Scan rak saat putaway: boleh dilewati": koli utuh keluar dari Area Terima
     * tanpa rak. Isinya tercatat sebagai stok Tanpa bin, koli tetap dilacak (Di rak, lokasi kosong).
     */
    protected static function cartonWithoutBin(Carton $carton, PutawayDocument $doc, int $userId, StockService $stock): void
    {
        $from = $carton->warehouse_location_id;
        $movement = $stock->record([
            'type' => 'transfer',
            'warehouse_id' => $carton->warehouse_id,
            'movement_date' => now()->toDateString(),
            'reference' => $carton->code,
            'notes' => "Pindah koli {$carton->code} · Putaway {$doc->number} (Tanpa bin)",
            'created_by' => $userId,
        ], [[
            'product_variant_id' => $carton->product_variant_id,
            'from_location_id' => $from,
            'to_location_id' => null,
            'qty' => $carton->qty_current,
            'notes' => "Koli {$carton->code}",
        ]]);

        $carton->update(['warehouse_location_id' => null, 'status' => 'stored']);
        Cartons::event($carton, 'putaway', 0, $from, null, $movement->number, 'Putaway '.$doc->number.' (Tanpa bin)', $userId);
    }

    /**
     * Pcs (lepas / koli dipecah / gudang tanpa label) satu baris dokumen dipindah dari
     * Area Terima ke rak, atau ke Tanpa bin bila rak boleh dilewati.
     *
     * @throws ValidationException
     */
    public static function item(PutawayDocument $doc, int $lineId, int $qty, ?WarehouseLocation $to, int $userId, ?StockService $stock = null): PutawayDocument
    {
        $stock ??= app(StockService::class);

        return DB::transaction(function () use ($doc, $lineId, $qty, $to, $userId, $stock) {
            $doc = $doc::withoutGlobalScope('warehouse_access')->whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $line = $doc->putawayLineModel()::whereKey($lineId)->lockForUpdate()->firstOrFail();
            if (! $doc->awaitsPutaway()) {
                throw ValidationException::withMessages(['qty' => "{$doc->number} tidak sedang menunggu putaway."]);
            }
            $row = collect(self::pending($doc)['items'])->firstWhere('id', $line->id);
            $max = (int) ($row['loose_remaining'] ?? 0);
            if ($qty < 1 || $qty > $max) {
                throw ValidationException::withMessages(['qty' => $max > 0 ? "Sisa yang bisa dipindah untuk SKU ini {$max} pcs." : 'SKU ini sudah selesai putaway (sisanya koli utuh, scan kolinya).']);
            }
            if (! $to && $doc->rackScanMode() !== 'optional') {
                throw ValidationException::withMessages(['to_location_id' => 'Gudang ini mewajibkan rak tujuan saat putaway.']);
            }
            $warehouse = $doc->putawayWarehouse();
            if ($to && ($to->warehouse_id !== $warehouse->id || ! $to->is_active || $to->is_receiving)) {
                throw ValidationException::withMessages(['to_location_id' => "Rak {$to->code} bukan rak aktif di gudang ini."]);
            }

            $area = $warehouse->receivingArea();
            $available = (int) Stock::withoutGlobalScope('warehouse_access')->where('product_variant_id', $line->product_variant_id)->where('warehouse_location_id', $area->id)->value('qty');
            if ($available < $qty) {
                throw ValidationException::withMessages(['qty' => "Stok SKU ini di Area Terima tinggal {$available} pcs (sudah dipindah lewat jalur lain?)."]);
            }

            $stock->record([
                'type' => 'transfer',
                'warehouse_id' => $warehouse->id,
                'movement_date' => now()->toDateString(),
                'reference' => $doc->number,
                'notes' => "Putaway {$doc->number}",
                'created_by' => $userId,
            ], [[
                'product_variant_id' => $line->product_variant_id,
                'from_location_id' => $area->id,
                'to_location_id' => $to?->id,
                'qty' => $qty,
            ]]);

            $line->increment('qty_putaway', $qty);
            self::refreshStatus($doc);

            return $doc->refresh();
        });
    }

    /**
     * "Taruh semua ke rak saran": tiap koli menunggu dan sisa pcs yang punya saran rak
     * (bin tujuan / lokasi tetap SKU) dinaikkan sekaligus tanpa scan. Baris tanpa saran dilewati.
     * Tidak tersedia bila gudang mewajibkan scan rak.
     *
     * @return array{placed: int, skipped: int, doc: PutawayDocument}
     *
     * @throws ValidationException
     */
    public static function all(PutawayDocument $doc, int $userId, ?StockService $stock = null): array
    {
        if ($doc->rackScanMode() === 'required') {
            throw ValidationException::withMessages(['all' => 'Gudang ini mewajibkan scan label rak saat putaway, jadi tidak bisa ditaruh sekaligus.']);
        }
        $pending = self::pending($doc);
        $warehouseId = $pending['receipt']['warehouse']['id'];
        $racks = WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $warehouseId)->storable()->get()->keyBy('id');
        $placed = 0;
        $skipped = 0;

        foreach ($pending['cartons'] as $c) {
            $to = $c['suggested_id'] ? $racks->get($c['suggested_id']) : null;
            if (! $to) {
                $skipped++;

                continue;
            }
            $doc = self::carton(Carton::withoutGlobalScope('warehouse_access')->findOrFail($c['id']), $to, $userId, $stock);
            $placed++;
        }
        foreach ($pending['items'] as $i) {
            if ($i['loose_remaining'] <= 0) {
                continue;
            }
            $to = $i['suggested'] ? $racks->get($i['suggested']['id']) : null;
            if (! $to) {
                $skipped++;

                continue;
            }
            $doc = self::item($doc, $i['id'], (int) $i['loose_remaining'], $to, $userId, $stock);
            $placed++;
        }

        return ['placed' => $placed, 'skipped' => $skipped, 'doc' => $doc->refresh()];
    }

    /**
     * Satu titik masuk untuk web (Blade & API Next.js) dan Android: validasi isian lalu
     * taruh koli (carton_id) / pcs baris (item_id + qty) ke rak (to_location_id atau to_code
     * hasil scan), atau semuanya ke rak saran (all=1).
     *
     * @return array{doc: PutawayDocument, message: string}
     *
     * @throws ValidationException
     */
    public static function fromRequest(Request $request, PutawayDocument $doc, ?StockService $stock = null): array
    {
        $warehouse = $doc->putawayWarehouse();
        $docColumn = $doc instanceof GoodsReceipt ? 'goods_receipt_id' : 'warehouse_transfer_id';
        $lineTable = (new ($doc->putawayLineModel()))->getTable();

        $data = $request->validate([
            'all' => ['nullable', 'boolean'],
            'carton_id' => ['nullable', 'integer', Rule::exists('cartons', 'id')->where($docColumn, $doc->id)],
            'item_id' => ['required_without_all:carton_id,all', 'nullable', 'integer', Rule::exists($lineTable, 'id')->where($docColumn, $doc->id)],
            'qty' => ['required_with:item_id', 'nullable', 'integer', 'min:1'],
            'to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouse->id)->where('is_active', 1)],
            'to_code' => ['nullable', 'string', 'max:100'],
            'scanned' => ['nullable', 'boolean'],
        ], [], ['all' => 'taruh semua', 'carton_id' => 'koli', 'item_id' => 'baris', 'qty' => 'jumlah', 'to_location_id' => 'rak tujuan', 'to_code' => 'kode rak']);

        if ($request->boolean('all')) {
            $result = self::all($doc, $request->user()->id, $stock);
            $doc = $result['doc'];
            $message = $result['placed'] > 0
                ? "{$result['placed']} baris ditaruh ke rak saran.".($result['skipped'] > 0 ? " {$result['skipped']} baris tanpa saran rak masih menunggu." : '')
                : 'Tidak ada baris yang punya saran rak; scan atau pilih rak satu per satu.';

            return ['doc' => $doc, 'message' => $doc->awaitsPutaway() ? $message : "Putaway {$doc->number} selesai, semua barang sudah di rak."];
        }

        $to = null;
        if (filled($data['to_code'] ?? null)) {
            $to = WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $warehouse->id)->where('code', mb_strtoupper(ScanCode::normalize($data['to_code'])))->first();
            if (! $to) {
                throw ValidationException::withMessages(['to_code' => "Rak \"{$data['to_code']}\" tidak ada di gudang ini."]);
            }
        } elseif (filled($data['to_location_id'] ?? null)) {
            // Wajib scan: rak hanya boleh datang dari scan label, bukan pilihan daftar.
            if ($doc->rackScanMode() === 'required' && ! $request->boolean('scanned')) {
                throw ValidationException::withMessages(['to_location_id' => 'Gudang ini mewajibkan scan label rak saat putaway.']);
            }
            $to = WarehouseLocation::withoutGlobalScope('warehouse_access')->find($data['to_location_id']);
        }

        $doc = filled($data['carton_id'] ?? null)
            ? self::carton(Carton::withoutGlobalScope('warehouse_access')->findOrFail($data['carton_id']), $to, $request->user()->id, $stock)
            : self::item($doc, (int) $data['item_id'], (int) $data['qty'], $to, $request->user()->id, $stock);

        return [
            'doc' => $doc,
            'message' => ! $doc->awaitsPutaway() ? "Putaway {$doc->number} selesai, semua barang sudah di rak." : ($to ? "Ditaruh di {$to->code}." : 'Dicatat sebagai stok Tanpa bin.'),
        ];
    }

    /** Semua baris sudah naik rak → Selesai. */
    protected static function refreshStatus(PutawayDocument $doc): void
    {
        $doc->unsetRelation('items');
        $open = $doc->putawayLines()->contains(fn (array $line) => $line['qty_putaway'] < $line['qty']);
        $pendingCartons = $doc->putawayCartons()->where('status', 'pending')->exists();
        if (! $open && ! $pendingCartons && $doc->awaitsPutaway()) {
            $doc->finishPutaway();
        }
    }
}
