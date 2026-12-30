<?php

namespace App\Services;

use App\Models\Carton;
use App\Models\LostItem;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Support\DocumentNumber;
use App\Support\Inventory\Cartons;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfer antar gudang. Kirim: stok keluar dari bin gudang asal (mutasi
 * Kirim Antar Gudang) dan tercatat dalam perjalanan. Terima: stok masuk
 * gudang tujuan (mutasi Terima Antar Gudang) ke bin pilihan penerima, atau ke
 * Area Terima bila gudang tujuan berputaway terpisah; selisih kurang dicatat.
 * Batal: stok kembali ke bin asal.
 */
class WarehouseTransferService
{
    public function __construct(private readonly StockService $stock, private readonly StockRequestService $requests) {}

    /**
     * @param  array{from_warehouse_id: int, to_warehouse_id: int, transfer_date: string, reference?: ?string, notes?: ?string}  $header
     * @param  array<int, array{product_variant_id: int, from_location_id: ?int, to_location_id: ?int, qty: int, notes?: ?string, carton_id?: ?int, stock_request_item_id?: ?int}>  $items
     */
    public function send(array $header, array $items, ?int $userId): WarehouseTransfer
    {
        return DB::transaction(function () use ($header, $items, $userId) {
            $transfer = WarehouseTransfer::create([
                ...$header,
                'number' => $this->nextNumber(),
                'status' => 'sent',
                'created_by' => $userId,
            ]);
            // Baris tanpa PB otomatis memenuhi Permintaan Barang terbuka rute ini untuk SKU yang sama,
            // supaya satu kebutuhan tidak dikirim dua kali (sekali lewat PB, sekali manual / saran isi ulang).
            $items = $this->requests->linkOpenRequests((int) $transfer->from_warehouse_id, (int) $transfer->to_warehouse_id, $items);
            $transfer->items()->createMany($items);
            $this->shipCartons($transfer, $userId);

            $movement = $this->stock->record([
                'type' => 'transfer_out',
                'warehouse_id' => $transfer->from_warehouse_id,
                'movement_date' => $transfer->transfer_date->toDateString(),
                'reference' => $transfer->number,
                'notes' => 'Kirim ke gudang '.$transfer->toWarehouse()->withoutGlobalScope('warehouse_access')->value('code'),
                'created_by' => $userId,
            ], collect($items)->map(fn ($row) => [
                'product_variant_id' => $row['product_variant_id'],
                'from_location_id' => $row['from_location_id'],
                'qty' => $row['qty'],
                'notes' => $row['notes'] ?? null,
            ])->all());

            $transfer->update(['out_movement_id' => $movement->id]);
            // Permintaan Barang yang dipenuhi baris-baris ini: dikirim bertambah, status jadi Sebagian / Selesai.
            $this->requests->refreshForTransfer($transfer);

            return $transfer;
        });
    }

    /**
     * Terima di gudang tujuan. Gudang langsung-rak: stok masuk bin yang dipilih per baris, transfer Selesai.
     * Gudang berputaway terpisah: stok masuk Area Terima dan transfer Menunggu Putaway sampai semua
     * baris dinaikkan ke rak lewat menu Putaway (bin yang dipilih jadi saran rak). Baris pcs boleh
     * dirinci jadi koli × isi + pcs lepas (carton_qtys / carton_codes / loose_qty) di gudang berlabel
     * koli: tiap koli dapat kode TAG-…-Kxx yang bisa dicetak dan discan saat putaway.
     *
     * @param  array<int, array{received_qty: int, to_location_id: ?int, carton_qtys?: ?list<int>, carton_codes?: ?list<string>, loose_qty?: ?int}>  $rows  per item id
     */
    public function receive(WarehouseTransfer $transfer, array $rows, ?int $userId): WarehouseTransfer
    {
        return DB::transaction(function () use ($transfer, $rows, $userId) {
            $transfer = $this->lock($transfer);
            $transfer->load(['items.variant', 'items.carton']);
            $to = $transfer->toWarehouse()->withoutGlobalScope('warehouse_access')->firstOrFail();
            $staged = $to->stagesPutaway();
            $area = $staged ? $to->receivingArea() : null;
            $lines = [];
            $sequence = 0;

            foreach ($transfer->items as $item) {
                $row = $rows[$item->id] ?? [];
                $received = (int) ($row['received_qty'] ?? $item->qty);

                if ($received < 0 || $received > $item->qty) {
                    throw ValidationException::withMessages(["items.{$item->id}.received_qty" => "Jumlah diterima {$item->variant->sku} harus 0 sampai {$item->qty}."]);
                }

                $item->update([
                    'received_qty' => $received,
                    'to_location_id' => array_key_exists('to_location_id', $row) ? $row['to_location_id'] : $item->to_location_id,
                ]);

                // Kekurangan dicatat sebagai barang hilang: stoknya sudah keluar dari
                // gudang asal saat dikirim dan tidak masuk ke gudang tujuan.
                if ($received < $item->qty) {
                    LostItem::create([
                        'warehouse_id' => $transfer->to_warehouse_id,
                        'from_warehouse_id' => $transfer->from_warehouse_id,
                        'product_variant_id' => $item->product_variant_id,
                        'source' => 'transfer',
                        'source_id' => $transfer->id,
                        'reference' => $transfer->number,
                        'lost_date' => now()->toDateString(),
                        'qty' => $item->qty - $received,
                        'notes' => "Dikirim {$item->qty}, diterima {$received}",
                        'created_by' => $userId,
                    ]);
                }

                // Lokasi stok: Area Terima (putaway terpisah) atau bin yang dipilih penerima.
                $location = $staged ? $area->id : $item->to_location_id;

                if ($item->carton_id) {
                    // Koli utuh tiba: mengikuti alur gudang tujuan (Area Terima / koli utuh di rak / dipecah jadi pcs).
                    $this->arriveCarton($transfer, $item, $received, $to, $location, $userId);
                } elseif ($received > 0 && $to->labelsCartons() && ! empty($row['carton_qtys'])) {
                    // Baris pcs dirinci jadi koli berlabel di gudang tujuan.
                    $sequence = Cartons::createForTransferItem($transfer, $item, $to, $location, $row['carton_qtys'], $row['carton_codes'] ?? [], $sequence, $userId);
                }

                if ($received > 0) {
                    $lines[] = [
                        'product_variant_id' => $item->product_variant_id,
                        'to_location_id' => $location,
                        'qty' => $received,
                        'notes' => trim(($item->carton_id ? "Koli {$item->carton->code} " : '').($received < $item->qty ? 'kurang '.($item->qty - $received).' dari yang dikirim' : '')) ?: null,
                    ];
                }
            }

            $movement = $lines ? $this->stock->record([
                'type' => 'transfer_in',
                'warehouse_id' => $transfer->to_warehouse_id,
                'movement_date' => now()->toDateString(),
                'reference' => $transfer->number,
                'notes' => 'Terima dari gudang '.$transfer->fromWarehouse()->withoutGlobalScope('warehouse_access')->value('code').($staged ? ' (Area Terima, menunggu putaway)' : ''),
                'created_by' => $userId,
            ], $lines) : null;

            // Ada barang di Area Terima → Menunggu Putaway; tidak ada yang sampai / langsung ke bin → Selesai.
            $awaiting = $staged && $lines !== [];
            $transfer->update([
                'status' => $awaiting ? 'putaway' : 'completed',
                'in_movement_id' => $movement?->id,
                'received_by' => $userId,
                'received_at' => now(),
                'completed_at' => $awaiting ? null : now(),
            ]);
            // PB dihitung terpenuhi saat barang sampai di gudang peminta, bukan saat naik rak.
            $this->requests->refreshForTransfer($transfer);

            return $transfer;
        });
    }

    /** Batalkan transfer yang masih dalam perjalanan: stok kembali ke bin asal. */
    public function cancel(WarehouseTransfer $transfer, ?string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($transfer, $reason, $userId) {
            $transfer = $this->lock($transfer);
            $transfer->load('items.carton');
            $this->unshipCartons($transfer, $userId);

            $movement = $this->stock->record([
                'type' => 'transfer_in',
                'warehouse_id' => $transfer->from_warehouse_id,
                'movement_date' => now()->toDateString(),
                'reference' => $transfer->number,
                'notes' => 'Batal transfer, stok kembali'.($reason ? ": {$reason}" : ''),
                'created_by' => $userId,
            ], $transfer->items->map(fn ($item) => [
                'product_variant_id' => $item->product_variant_id,
                'to_location_id' => $item->from_location_id,
                'qty' => $item->qty,
            ])->all());

            $transfer->update([
                'status' => 'cancelled',
                'return_movement_id' => $movement->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);
            // Transfer batal tidak dihitung: sisa permintaan kembali bisa dikirim.
            $this->requests->refreshForTransfer($transfer);
        });
    }

    /** Tandai koli di baris transfer sebagai Dikirim; isinya harus utuh dan koli masih aktif di gudang asal. */
    private function shipCartons(WarehouseTransfer $transfer, ?int $userId): void
    {
        foreach ($transfer->items()->whereNotNull('carton_id')->get() as $item) {
            $carton = Carton::withoutGlobalScope('warehouse_access')->whereKey($item->carton_id)->lockForUpdate()->firstOrFail();

            if (! $carton->isActive() || $carton->warehouse_id !== $transfer->from_warehouse_id) {
                throw ValidationException::withMessages(['items' => "Koli {$carton->code} sudah {$carton->statusLabel()}, tidak bisa dikirim."]);
            }
            if ($carton->qty_current !== $item->qty || $carton->warehouse_location_id !== $item->from_location_id) {
                throw ValidationException::withMessages(['items' => "Isi atau rak koli {$carton->code} berubah sejak discan; scan ulang."]);
            }

            $carton->update(['status' => 'shipped', 'warehouse_transfer_id' => $transfer->id]);
            Cartons::event($carton, 'shipped', 0, $carton->warehouse_location_id, null, $transfer->number, 'Transfer ke gudang '.$transfer->toWarehouse()->withoutGlobalScope('warehouse_access')->value('code'), $userId);
        }
    }

    /**
     * Koli tiba di gudang tujuan: pindah gudang. Gudang langsung-rak: ke bin yang dipilih penerima,
     * koli langsung Di rak (gudang simpan koli utuh) atau Dipecah jadi pcs (gudang simpan pcs).
     * Gudang berputaway terpisah: ke Area Terima dengan status Menunggu putaway (koli utuh) sampai
     * discan ke rak lewat menu Putaway, atau Dipecah bila gudang simpan pcs. Transfer tetap tercatat
     * di koli (warehouse_transfer_id / warehouse_transfer_item_id) sebagai dokumen yang membawanya.
     */
    private function arriveCarton(WarehouseTransfer $transfer, WarehouseTransferItem $item, int $received, Warehouse $to, ?int $location, ?int $userId): void
    {
        $carton = Carton::withoutGlobalScope('warehouse_access')->whereKey($item->carton_id)->lockForUpdate()->firstOrFail();
        $from = $carton->warehouse_location_id;
        $link = ['warehouse_transfer_id' => $transfer->id, 'warehouse_transfer_item_id' => $item->id];

        if ($received <= 0) {
            // Tidak sampai sama sekali: isinya tercatat hilang, koli ditutup di gudang tujuan.
            $carton->update(['warehouse_id' => $to->id, 'warehouse_location_id' => null, 'qty_current' => 0, 'status' => 'empty', ...$link]);
            Cartons::event($carton, 'arrived', -$item->qty, $from, null, $transfer->number, 'Tidak sampai, tercatat hilang', $userId);

            return;
        }

        $staged = $to->stagesPutaway();
        $status = $to->storesWholeCartons() ? ($staged ? 'pending' : 'stored') : 'broken_down';

        $carton->update(['warehouse_id' => $to->id, 'warehouse_location_id' => $location, 'qty_current' => $status === 'broken_down' ? 0 : $received, 'status' => $status, ...$link]);
        Cartons::event($carton, 'arrived', $received - $item->qty, $from, $location, $transfer->number, match ($status) {
            'pending' => 'Tiba, menunggu putaway di Area Terima',
            'stored' => $location ? 'Tiba, koli utuh di rak' : 'Tiba, koli utuh (Tanpa bin)',
            default => $staged ? 'Tiba di Area Terima, dipecah jadi stok pcs' : 'Tiba, dipecah jadi stok pcs',
        }.($received < $item->qty ? ' · kurang '.($item->qty - $received) : ''), $userId);
    }

    /** Batal transfer: koli kembali Di rak asalnya. */
    private function unshipCartons(WarehouseTransfer $transfer, ?int $userId): void
    {
        foreach ($transfer->items->whereNotNull('carton_id') as $item) {
            $carton = Carton::withoutGlobalScope('warehouse_access')->whereKey($item->carton_id)->lockForUpdate()->first();
            if (! $carton || $carton->status !== 'shipped') {
                continue;
            }
            $carton->update(['status' => 'stored', 'warehouse_location_id' => $item->from_location_id, 'warehouse_transfer_id' => null, 'warehouse_transfer_item_id' => null]);
            Cartons::event($carton, 'arrived', 0, null, $item->from_location_id, $transfer->number, 'Batal transfer, koli kembali', $userId);
        }
    }

    private function lock(WarehouseTransfer $transfer): WarehouseTransfer
    {
        $locked = WarehouseTransfer::withoutGlobalScope('warehouse_access')->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isSent()) {
            throw ValidationException::withMessages(['transfer' => "{$locked->number} berstatus {$locked->statusLabel()}, aksi ini tidak bisa dilakukan."]);
        }

        return $locked;
    }

    /** TAG-202610-0001, berurutan per bulan. */
    private function nextNumber(): string
    {
        $prefix = WarehouseTransfer::PREFIX.'-'.now()->format('Ym').'-';

        return DocumentNumber::next(WarehouseTransfer::withoutGlobalScope('warehouse_access'), $prefix, 4);
    }
}
