<?php

namespace App\Contracts;

use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dokumen yang barangnya menunggu di Area Terima lalu dinaikkan ke rak lewat Putaway:
 * Penerimaan dari supplier dan Transfer Antar Gudang ke gudang berputaway terpisah.
 * App\Support\Inventory\Putaway bekerja lewat kontrak ini supaya antrean, scan koli / SKU,
 * dan "Taruh semua ke rak saran" sama untuk kedua dokumen.
 */
interface PutawayDocument
{
    /** Gudang tempat barang naik rak (gudang penerimaan / gudang tujuan transfer). */
    public function putawayWarehouse(): Warehouse;

    /**
     * Baris barang yang diterima, bentuk seragam:
     * [id, variant (ProductVariant), qty (pcs diterima), qty_putaway, suggested (?WarehouseLocation)].
     *
     * @return Collection<int, array{id: int, variant: ProductVariant, qty: int, qty_putaway: int, suggested: ?WarehouseLocation}>
     */
    public function putawayLines(): Collection;

    /** Koli yang masuk gudang ini lewat dokumen ini (tanpa batasan akses gudang). */
    public function putawayCartons(): Builder;

    /** Kolom di tabel cartons yang menunjuk baris dokumen ini (goods_receipt_item_id / warehouse_transfer_item_id). */
    public function putawayCartonItemColumn(): string;

    /** Kelas model baris dokumen (punya kolom qty_putaway). */
    public function putawayLineModel(): string;

    /** Sedang berstatus Menunggu Putaway. */
    public function awaitsPutaway(): bool;

    /** Alur gudang: stok masuk Area Terima dulu. */
    public function stagesPutaway(): bool;

    public function storesWholeCartons(): bool;

    /** Setelan gudang "Scan rak saat putaway": required / list / optional. */
    public function rackScanMode(): string;

    public function statusLabel(): string;

    /** Semua barang sudah naik rak: dokumen jadi Selesai. */
    public function finishPutaway(): void;

    /**
     * Keterangan dokumen untuk antrean & layar putaway:
     * type (receipt/transfer), subtitle (pemasok / gudang asal), received_at, url (web), mobile_url.
     *
     * @return array{type: string, subtitle: ?string, received_at: ?Carbon, url: ?string, mobile_url: ?string}
     */
    public function putawayMeta(?User $user = null): array;
}
