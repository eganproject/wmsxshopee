<?php

namespace App\Services;

use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Support\DocumentNumber;
use App\Support\Inventory\StockRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan Barang antar gudang. Buat / ubah / tutup permintaan, dan hitung ulang
 * jumlah dikirim, diterima & status dari baris Transfer Antar Gudang yang menunjuk
 * baris permintaan (dipanggil WarehouseTransferService setiap kirim / terima / batal).
 */
class StockRequestService
{
    /**
     * @param  array{from_warehouse_id: int, to_warehouse_id: int, request_date: string, needed_by?: ?string, reference?: ?string, notes?: ?string}  $header
     * @param  list<array{product_variant_id: int, qty_requested: int, notes?: ?string}>  $items
     */
    public function create(array $header, array $items, ?int $userId): StockRequest
    {
        return DB::transaction(function () use ($header, $items, $userId) {
            $request = StockRequest::create([
                ...$header,
                'number' => $this->nextNumber(),
                'status' => 'requested',
                'created_by' => $userId,
            ]);
            $request->items()->createMany($items);

            return $request;
        });
    }

    /**
     * Ubah permintaan yang belum dikirimi barang. Baris lama diganti seluruhnya.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array{product_variant_id: int, qty_requested: int, notes?: ?string}>  $items
     */
    public function update(StockRequest $request, array $header, array $items): StockRequest
    {
        return DB::transaction(function () use ($request, $header, $items) {
            $request = $this->lock($request);

            if (! $request->isEditable()) {
                throw ValidationException::withMessages(['request' => "{$request->number} sudah dikirimi barang, isinya tidak bisa diubah lagi."]);
            }

            $request->update($header);
            $request->items()->delete();
            $request->items()->createMany($items);

            return $request;
        });
    }

    /** Tutup permintaan yang belum selesai: sisa tidak akan dikirim. Transfer yang sudah jalan tidak terpengaruh. */
    public function close(StockRequest $request, ?string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($request, $reason, $userId) {
            $request = $this->lock($request);

            if (! $request->isOpen()) {
                throw ValidationException::withMessages(['request' => "{$request->number} berstatus {$request->statusLabel()}, tidak bisa ditutup."]);
            }

            $request->update([
                'status' => 'closed',
                'closed_by' => $userId,
                'closed_at' => now(),
                'close_reason' => $reason,
            ]);
        });
    }

    /** Buka kembali permintaan yang ditutup, selama sisanya masih ada. */
    public function reopen(StockRequest $request): void
    {
        DB::transaction(function () use ($request) {
            $request = $this->lock($request);

            if ($request->status !== 'closed') {
                throw ValidationException::withMessages(['request' => "{$request->number} tidak sedang ditutup."]);
            }

            $request->update(['status' => 'requested', 'closed_by' => null, 'closed_at' => null, 'close_reason' => null]);
            $this->refresh($request);
        });
    }

    /**
     * Hitung ulang dikirim / diterima tiap baris dan status permintaan dari baris transfer
     * yang menunjuknya. Transfer batal tidak dihitung. Permintaan yang Ditutup tetap Ditutup.
     */
    public function refresh(StockRequest $request): void
    {
        $request = StockRequest::withoutGlobalScope('warehouse_access')->whereKey($request->id)->lockForUpdate()->firstOrFail();
        $items = StockRequestItem::where('stock_request_id', $request->id)->get();

        $sums = WarehouseTransferItem::query()
            ->join('warehouse_transfers', 'warehouse_transfers.id', '=', 'warehouse_transfer_items.warehouse_transfer_id')
            ->whereIn('warehouse_transfer_items.stock_request_item_id', $items->pluck('id'))
            ->where('warehouse_transfers.status', '!=', 'cancelled')
            ->groupBy('warehouse_transfer_items.stock_request_item_id')
            ->selectRaw('warehouse_transfer_items.stock_request_item_id as item_id, SUM(warehouse_transfer_items.qty) as sent, SUM(COALESCE(warehouse_transfer_items.received_qty, 0)) as received, SUM(CASE WHEN warehouse_transfers.status = \'sent\' THEN 1 ELSE 0 END) as in_transit')
            ->get()
            ->keyBy('item_id');

        $allSent = true;
        $anySent = false;
        $inTransit = false;

        foreach ($items as $item) {
            $row = $sums->get($item->id);
            $sent = (int) ($row->sent ?? 0);
            $item->update(['qty_sent' => $sent, 'qty_received' => (int) ($row->received ?? 0)]);
            $anySent = $anySent || $sent > 0;
            $allSent = $allSent && $sent >= $item->qty_requested;
            $inTransit = $inTransit || (int) ($row->in_transit ?? 0) > 0;
        }

        if ($request->status === 'closed') {
            return;
        }

        $status = match (true) {
            $items->isNotEmpty() && $allSent && ! $inTransit => 'completed',
            $anySent => 'partial',
            default => 'requested',
        };

        $request->update([
            'status' => $status,
            'completed_at' => $status === 'completed' ? ($request->completed_at ?? now()) : null,
        ]);
    }

    /** Hitung ulang semua permintaan yang disentuh transfer ini. */
    public function refreshForTransfer(WarehouseTransfer $transfer): void
    {
        $ids = StockRequestItem::whereIn('id', $transfer->items()->whereNotNull('stock_request_item_id')->pluck('stock_request_item_id'))
            ->pluck('stock_request_id')->unique();

        foreach (StockRequest::withoutGlobalScope('warehouse_access')->whereIn('id', $ids)->get() as $request) {
            $this->refresh($request);
        }
    }

    /**
     * Tautkan baris transfer yang belum menunjuk PB ke baris Permintaan Barang terbuka rute
     * pemasok → peminta ini untuk SKU yang sama, urut prioritas (dibutuhkan paling dekat, lalu
     * PB terlama). Satu aturan untuk semua jalan masuk ke Transfer (manual, saran isi ulang,
     * pesanan tertahan): kiriman SKU yang sedang diminta selalu dihitung memenuhi PB-nya.
     *
     * Baris pcs dipecah bila sisanya tersebar di beberapa PB (sisa di luar PB jadi baris bebas);
     * baris koli utuh tidak dipecah, hanya ditautkan bila sisa satu baris PB mencukupi.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function linkOpenRequests(int $from, int $to, array $items): array
    {
        $open = StockRequests::openItems($from, $to);
        if ($open->isEmpty()) {
            return array_values($items);
        }

        // Sisa tiap baris PB setelah dikurangi baris transfer yang sudah menunjuknya (dari form PB).
        $left = $open->mapWithKeys(fn (StockRequestItem $item) => [$item->id => $item->remaining()])->all();
        foreach ($items as $row) {
            if (! empty($row['stock_request_item_id']) && isset($left[$row['stock_request_item_id']])) {
                $left[$row['stock_request_item_id']] = max(0, $left[$row['stock_request_item_id']] - (int) $row['qty']);
            }
        }
        $byVariant = $open->groupBy('product_variant_id');

        $out = [];
        foreach ($items as $row) {
            if (! empty($row['stock_request_item_id']) || empty($byVariant[$row['product_variant_id']])) {
                $out[] = $row;

                continue;
            }

            $qty = (int) $row['qty'];
            if (! empty($row['carton_id'])) {
                $fit = $byVariant[$row['product_variant_id']]->first(fn ($item) => $left[$item->id] >= $qty);
                if ($fit) {
                    $left[$fit->id] -= $qty;
                    $row['stock_request_item_id'] = $fit->id;
                }
                $out[] = $row;

                continue;
            }

            foreach ($byVariant[$row['product_variant_id']] as $item) {
                if ($qty <= 0) {
                    break;
                }
                $take = min($qty, $left[$item->id]);
                if ($take <= 0) {
                    continue;
                }
                $left[$item->id] -= $take;
                $qty -= $take;
                $out[] = [...$row, 'qty' => $take, 'stock_request_item_id' => $item->id];
            }
            if ($qty > 0) {
                $out[] = [...$row, 'qty' => $qty, 'stock_request_item_id' => null];
            }
        }

        return $out;
    }

    private function lock(StockRequest $request): StockRequest
    {
        return StockRequest::withoutGlobalScope('warehouse_access')->whereKey($request->id)->lockForUpdate()->firstOrFail();
    }

    /** PB-202612-0001, berurutan per bulan. */
    private function nextNumber(): string
    {
        $prefix = StockRequest::PREFIX.'-'.now()->format('Ym').'-';

        return DocumentNumber::next(StockRequest::withoutGlobalScope('warehouse_access'), $prefix, 4);
    }
}
