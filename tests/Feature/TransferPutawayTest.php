<?php

namespace Tests\Feature;

use App\Models\Carton;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockRequest;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseVariantLocation;
use App\Services\StockService;
use App\Support\Inventory\Putaway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Transfer Antar Gudang ke gudang dengan putaway terpisah: stok masuk Area Terima, transfer
 * Menunggu Putaway, koli (yang tiba utuh / dibuat dari baris pcs) dan pcs dinaikkan lewat
 * antrean Putaway yang sama dengan Penerimaan, lalu transfer Selesai.
 */
class TransferPutawayTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $bogor;

    private Warehouse $jakarta;

    private WarehouseLocation $binBgr;

    private WarehouseLocation $looseBgr;

    private WarehouseLocation $binJkt;

    private WarehouseLocation $binJkt2;

    private ProductVariant $variant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bogor = Warehouse::create(['code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true, 'carton_label' => 'print', 'carton_storage' => 'whole']);
        $this->jakarta = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true, 'carton_label' => 'print', 'carton_storage' => 'whole', 'receiving_putaway' => 'staged', 'putaway_rack_scan' => 'list']);
        $this->binBgr = $this->bin($this->bogor, 'B01-01-01');
        $this->looseBgr = $this->bin($this->bogor, 'C01-01-01');
        $this->binJkt = $this->bin($this->jakarta, 'J01-01-01');
        $this->binJkt2 = $this->bin($this->jakarta, 'K01-01-01');

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'pcs_per_carton' => 12, 'is_active' => true]);
        $supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);

        // Bogor: dua koli utuh ber-QR (24 + 18) di B01 + 100 pcs lepas di C01.
        $this->post('/inventory/receipts', [
            'supplier_id' => $supplier->id, 'warehouse_id' => $this->bogor->id, 'receipt_date' => now()->toDateString(), 'action' => 'receive',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binBgr->id, 'qty_received' => 0, 'qty_damaged' => 0, 'carton_qtys' => [24, 18], 'loose_qty' => 0]],
        ])->assertSessionHasNoErrors();
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->bogor->id, 'movement_date' => today()->toDateString(), 'created_by' => $this->admin->id],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => $this->looseBgr->id, 'qty' => 100]]);
    }

    private function bin(Warehouse $warehouse, string $code): WarehouseLocation
    {
        $zone = $warehouse->zones()->create(['code' => substr($code, 0, 1), 'name' => 'Zona', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => substr($code, 0, 3), 'levels' => 3, 'is_active' => true]);

        return $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => $code, 'type' => 'bin', 'is_active' => true]);
    }

    private function qty(?WarehouseLocation $location, ?Warehouse $warehouse = null): int
    {
        return (int) Stock::withoutGlobalScope('warehouse_access')->where('product_variant_id', $this->variant->id)
            ->where('warehouse_location_id', $location?->id)
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->sum('qty');
    }

    /** @param list<array<string, mixed>> $items */
    private function send(array $items): WarehouseTransfer
    {
        $this->postJson('/api/inventory/transfers', [
            'from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(), 'items' => $items,
        ])->assertOk();

        return WarehouseTransfer::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail();
    }

    /** Request API memindahkan guard default ke sanctum; kembalikan ke web sebelum request Blade. */
    private function web(): static
    {
        auth()->forgetGuards();
        auth()->shouldUse('web');

        return $this->actingAs($this->admin);
    }

    public function test_transfer_into_a_staged_warehouse_waits_in_area_terima_and_is_put_away_through_the_shared_queue(): void
    {
        $k1 = Carton::orderBy('id')->firstOrFail();
        // PB terbuka di rute ini: dihitung terpenuhi saat barang sampai (Menunggu Putaway), bukan saat naik rak.
        $this->postJson('/api/inventory/requests', ['to_warehouse_id' => $this->jakarta->id, 'from_warehouse_id' => $this->bogor->id, 'request_date' => now()->toDateString(),
            'items' => [['product_variant_id' => $this->variant->id, 'qty_requested' => 60]]])->assertOk();
        $pb = StockRequest::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail();

        $transfer = $this->send([
            ['carton_code' => $k1->code, 'to_location_id' => $this->binJkt->id],
            ['product_variant_id' => $this->variant->id, 'from_location_id' => $this->looseBgr->id, 'qty' => 30, 'to_location_id' => $this->binJkt2->id],
        ]);
        [$cartonRow, $pcsRow] = $transfer->items()->orderBy('id')->get()->all();

        $show = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertTrue($show->json('destination.stages_putaway'));
        $this->assertTrue($show->json('destination.labels_cartons'));
        $this->assertFalse($show->json('bin_required'));
        $this->assertSame(12, $show->json('items.1.per'));
        $this->assertNull($show->json('putaway'));

        // Terima: baris pcs dirinci 2 koli × 12 + 6 lepas (jumlah dihitung server), semuanya ke Area Terima.
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [
            $cartonRow->id => ['received_qty' => 24, 'to_location_id' => $this->binJkt->id],
            $pcsRow->id => ['received_qty' => 999, 'to_location_id' => $this->binJkt2->id, 'carton_qtys' => [12, 12], 'loose_qty' => 6],
        ]])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'Area Terima'));

        $transfer->refresh();
        $area = $this->jakarta->receivingArea();
        $this->assertSame('putaway', $transfer->status);
        $this->assertNotNull($transfer->received_at);
        $this->assertNull($transfer->completed_at);
        $this->assertSame(30, $pcsRow->fresh()->received_qty);
        $this->assertSame(54, $this->qty($area));
        $this->assertSame(0, $this->qty($this->binJkt));
        $this->assertSame(60 - 54, $pb->items()->first()->fresh()->remaining());
        $this->assertSame(54, $pb->items()->first()->fresh()->qty_received);

        // Koli yang tiba utuh menunggu di Area Terima; dua koli baru TAG-…-K01/K02 dibuat dari rincian pcs.
        $k1->refresh();
        $this->assertSame(['pending', $this->jakarta->id, $area->id, $transfer->id, $cartonRow->id], [$k1->status, $k1->warehouse_id, $k1->warehouse_location_id, $k1->warehouse_transfer_id, $k1->warehouse_transfer_item_id]);
        $new = Carton::withoutGlobalScope('warehouse_access')->where('warehouse_transfer_item_id', $pcsRow->id)->orderBy('id')->get();
        $this->assertSame(["{$transfer->number}-K01", "{$transfer->number}-K02"], $new->pluck('code')->all());
        $this->assertSame(['pending', 'transfer', 12, $area->id], [$new[0]->status, $new[0]->source, $new[0]->qty_current, $new[0]->warehouse_location_id]);

        $show = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertSame('putaway', $show->json('transfer.status.key'));
        $this->assertCount(3, $show->json('putaway.cartons'));
        // items[0] = baris koli (sisa koli utuh), items[1] = baris pcs dengan 6 pcs lepas.
        $this->assertSame([0, 1], [$show->json('putaway.items.0.loose_remaining'), $show->json('putaway.items.0.cartons_pending')]);
        $this->assertSame(6, $show->json('putaway.items.1.loose_remaining'));
        $this->assertSame($this->binJkt2->code, $show->json('putaway.items.1.suggested.code'));
        $this->assertSame($this->binJkt->code, $show->json('putaway.cartons.0.suggested'));
        $this->assertTrue($show->json('putaway.suggest_all'));
        $this->assertTrue($show->json('can.putaway'));
        $this->assertCount(2, $show->json('items.1.arrived_cartons'));
        $this->assertNotNull($show->json('urls.labels'));
        $this->assertSame(1, Putaway::queueCount($this->jakarta->id));

        // Label koli transfer bisa dicetak di gudang tujuan; antrean Putaway Android menampilkan transfer.
        $this->web();
        $this->get("/labels/cartons?transfer={$transfer->id}")->assertOk()->assertSee("{$transfer->number}-K01")->assertSee($k1->code);
        $this->withSession(['mobile_warehouse_id' => $this->jakarta->id])->get('/m/putaway')->assertOk()->assertSee($transfer->number)->assertSee('Dari BGR01');
        $this->get("/m/putaway/t/{$transfer->id}")->assertOk()->assertSee('Taruh semua ke rak saran');
        $this->getJson("/m/putaway/t/{$transfer->id}/find?code={$k1->code}")->assertOk()->assertJsonPath('type', 'carton')->assertJsonPath('carton.suggested', $this->binJkt->code);
        $this->getJson("/m/putaway/t/{$transfer->id}/find?code=8991001")->assertOk()->assertJsonPath('type', 'item')->assertJsonPath('item.loose_remaining', 6);
        $this->postJson("/m/putaway/t/{$transfer->id}", ['carton_id' => $k1->id, 'to_code' => 'j01-01-01'])->assertOk()->assertJsonPath('completed', false)->assertJsonPath('remaining', 30);
        $this->assertSame(['stored', $this->binJkt->id], [$k1->fresh()->status, $k1->fresh()->warehouse_location_id]);
        $this->assertSame(24, $this->qty($this->binJkt));
        $this->assertSame(24, $cartonRow->fresh()->qty_putaway);

        // Web: pcs lepas ke rak pilihan, lalu sisa koli sekaligus ke rak saran → transfer Selesai.
        $this->postJson("/api/inventory/transfers/{$transfer->id}/putaway", ['item_id' => $pcsRow->id, 'qty' => 6, 'to_location_id' => $this->binJkt2->id])->assertOk();
        $this->assertSame('putaway', $transfer->fresh()->status);
        $this->postJson("/api/inventory/transfers/{$transfer->id}/putaway", ['all' => true])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'selesai'));
        $transfer->refresh();
        $this->assertSame('completed', $transfer->status);
        $this->assertNotNull($transfer->completed_at);
        $this->assertSame(0, $this->qty($area));
        $this->assertSame(30, $this->qty($this->binJkt2));
        $this->assertSame(30, $pcsRow->fresh()->qty_putaway);
        $this->assertSame(['stored', 'stored'], $new->map(fn ($c) => $c->fresh()->status)->all());
        $this->assertSame(0, Putaway::queueCount($this->jakarta->id));
        // Riwayat putaway tetap tampil setelah Selesai; PB tidak berubah karena sudah dihitung saat sampai.
        $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk()->assertJsonPath('putaway.remaining', 0)->assertJsonPath('transfer.status.label', 'Selesai');
        $this->assertSame(54, $pb->items()->first()->fresh()->qty_received);
    }

    public function test_bin_required_is_skipped_for_staged_destinations_and_pcs_warehouses_break_cartons_down_in_area_terima(): void
    {
        $this->jakarta->update(['receiving_bin_required' => true, 'carton_storage' => 'pcs', 'putaway_rack_scan' => 'optional']);
        $k1 = Carton::orderBy('id')->firstOrFail();
        $transfer = $this->send([['carton_code' => $k1->code]]);
        $itemId = $transfer->items()->first()->id;

        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 20, 'to_location_id' => null]]])->assertOk();
        $area = $this->jakarta->receivingArea();
        $k1->refresh();
        $this->assertSame('putaway', $transfer->fresh()->status);
        // Gudang simpan pcs: koli Dipecah begitu tiba, isinya jadi pcs di Area Terima yang dinaikkan per SKU.
        $this->assertSame(['broken_down', 0, $area->id], [$k1->status, $k1->qty_current, $k1->warehouse_location_id]);
        $this->assertSame(20, $this->qty($area));
        $this->assertSame(4, $transfer->fresh()->items()->first()->qty - 20);

        $pending = Putaway::pending($transfer->fresh());
        $this->assertSame([], $pending['cartons']);
        $this->assertSame(20, $pending['items'][0]['loose_remaining']);
        $this->assertFalse($pending['suggest_all']);

        // Boleh dilewati: pcs ke Tanpa bin → Selesai.
        $this->postJson("/api/inventory/transfers/{$transfer->id}/putaway", ['item_id' => $itemId, 'qty' => 20])->assertOk();
        $this->assertSame('completed', $transfer->fresh()->status);
        $this->assertSame(20, $this->qty(null, $this->jakarta));
        $this->assertSame(0, $this->qty($area));
    }

    public function test_direct_warehouse_rows_can_be_split_into_labelled_cartons_at_receive_and_scan_codes_must_be_unique(): void
    {
        $this->jakarta->update(['receiving_putaway' => 'direct']);
        $transfer = $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->looseBgr->id, 'qty' => 30]]);
        $itemId = $transfer->items()->first()->id;

        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 30, 'to_location_id' => $this->binJkt->id, 'carton_qtys' => [12, 12], 'loose_qty' => 6]]])->assertOk();
        $this->assertSame('completed', $transfer->fresh()->status);
        $cartons = Carton::withoutGlobalScope('warehouse_access')->where('warehouse_transfer_id', $transfer->id)->orderBy('id')->get();
        $this->assertSame(['stored', 'stored'], $cartons->pluck('status')->all());
        $this->assertSame([$this->binJkt->id, $this->binJkt->id], $cartons->pluck('warehouse_location_id')->all());
        $this->assertSame(30, $this->qty($this->binJkt));
        $this->assertNull($this->getJson("/api/inventory/transfers/{$transfer->id}")->json('putaway'));
        $this->web()->get("/inventory/transfers/{$transfer->id}")->assertOk()->assertSee("{$transfer->number}-K02")->assertSee('Cetak Label Koli');

        // Mode scan: kode koli discan harus unik; jumlah pcs lepas tidak boleh melebihi yang dikirim.
        $this->jakarta->update(['carton_label' => 'scan']);
        $t2 = $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->looseBgr->id, 'qty' => 24]]);
        $id2 = $t2->items()->first()->id;
        $this->postJson("/api/inventory/transfers/{$t2->id}/receive", ['items' => [$id2 => ['received_qty' => 0, 'to_location_id' => $this->binJkt->id, 'carton_qtys' => [12, 12], 'carton_codes' => ['LAMA-1', 'LAMA-1'], 'loose_qty' => 0]]])
            ->assertStatus(422)->assertJsonValidationErrors(["items.{$id2}.carton_codes.1"]);
        $this->postJson("/api/inventory/transfers/{$t2->id}/receive", ['items' => [$id2 => ['received_qty' => 0, 'to_location_id' => $this->binJkt->id, 'carton_qtys' => [12, 12], 'carton_codes' => ['LAMA-1', ''], 'loose_qty' => 5]]])
            ->assertStatus(422)->assertJsonValidationErrors(["items.{$id2}.received_qty"]);
        $this->postJson("/api/inventory/transfers/{$t2->id}/receive", ['items' => [$id2 => ['received_qty' => 0, 'to_location_id' => $this->binJkt->id, 'carton_qtys' => [12, 12], 'carton_codes' => ['LAMA-1', ''], 'loose_qty' => 0]]])->assertOk();
        $this->assertSame(['LAMA-1', "{$t2->number}-K02"], Carton::withoutGlobalScope('warehouse_access')->where('warehouse_transfer_id', $t2->id)->orderBy('id')->pluck('code')->all());
    }

    public function test_list_counts_inbox_filter_receive_flag_and_suggested_bins_help_the_receiving_warehouse(): void
    {
        WarehouseVariantLocation::create(['warehouse_id' => $this->jakarta->id, 'product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binJkt2->id, 'priority' => 1]);
        $transfer = $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->looseBgr->id, 'qty' => 7]]);

        // Superadmin melihat semua gudang: pil "Perlu diterima" = 1, baris bisa langsung Terima.
        $list = $this->getJson('/api/inventory/transfers')->assertOk();
        $this->assertSame(1, $list->json('counts.sent'));
        $this->assertSame(1, $list->json('counts.inbox'));
        $this->assertSame(0, $list->json('counts.completed'));
        $this->assertTrue($list->json('rows.0.can_receive'));
        $this->assertCount(1, $this->getJson('/api/inventory/transfers?inbox=1')->json('rows'));
        $this->assertSame('1', $this->getJson('/api/inventory/transfers?inbox=1')->json('query.inbox'));

        // Detail saat menerima: bin saran per varian = bin utama lokasi tetap di gudang tujuan.
        $show = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertSame($this->binJkt2->id, $show->json("suggested_bins.{$this->variant->id}"));
        $this->assertSame($this->variant->id, $show->json('items.0.variant_id'));

        // Staf gudang Bogor saja: kiriman ini bukan untuk gudangnya → inbox 0, tidak bisa Terima.
        $bgr = User::factory()->create(['is_active' => true]);
        $bgr->givePermissionTo(['inventory.view', 'inventory.create']);
        $bgr->syncWarehouseAccess(false, [$this->bogor->id]);
        $list = $this->actingAs($bgr)->getJson('/api/inventory/transfers')->assertOk();
        $this->assertSame(0, $list->json('counts.inbox'));
        $this->assertFalse($list->json('rows.0.can_receive'));
        $this->assertCount(0, $this->getJson('/api/inventory/transfers?inbox=1')->json('rows'));

        // Setelah diterima kiriman hilang dari inbox dan bin saran tidak dikirim lagi.
        $this->actingAs($this->admin);
        $itemId = $transfer->items()->first()->id;
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 7, 'to_location_id' => null]]])->assertOk();
        $this->assertSame(0, $this->getJson('/api/inventory/transfers')->json('counts.inbox'));
        $this->assertSame([], (array) $this->getJson("/api/inventory/transfers/{$transfer->id}")->json('suggested_bins'));
    }

    public function test_qr_link_of_the_delivery_note_opens_the_transfer(): void
    {
        $transfer = $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->looseBgr->id, 'qty' => 7]]);

        $url = \App\Support\ScanCode::transferUrl($transfer->number);
        $this->assertStringEndsWith('/t/'.$transfer->number, $url);
        // Scanner mengubah tautan QR kembali ke nomor transfer; nomor SJ juga dikenali.
        $this->assertSame($transfer->number, \App\Support\ScanCode::normalize($url));
        $this->assertSame($transfer->id, WarehouseTransfer::findByNumber($transfer->deliveryNoteNumber())?->id);

        $this->web()->get(route('inventory.transfers.delivery-note', $transfer))->assertOk()->assertSee('Scan untuk terima')->assertSee('<svg', false);
        $this->get("/t/{$transfer->number}")->assertRedirect(\App\Support\Frontend::url('inventory.transfers.show', $transfer));
        $this->get("/t/{$transfer->deliveryNoteNumber()}")->assertRedirect(\App\Support\Frontend::url('inventory.transfers.show', $transfer));
        $this->get('/t/TAG-TIDAK-ADA')->assertNotFound();
    }

    public function test_fixed_bin_of_the_sku_is_suggested_when_the_sender_picked_no_bin(): void
    {
        WarehouseVariantLocation::create(['warehouse_id' => $this->jakarta->id, 'product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binJkt2->id, 'priority' => 1]);
        $transfer = $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->looseBgr->id, 'qty' => 7]]);
        $itemId = $transfer->items()->first()->id;
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 7, 'to_location_id' => null]]])->assertOk();

        $pending = Putaway::pending($transfer->fresh());
        $this->assertSame($this->binJkt2->code, $pending['items'][0]['suggested']['code']);
        $this->assertTrue($pending['suggest_all']);
        $this->web()->post("/inventory/transfers/{$transfer->id}/putaway", ['all' => 1])->assertSessionHasNoErrors();
        $this->assertSame('completed', $transfer->fresh()->status);
        $this->assertSame(7, $this->qty($this->binJkt2));
    }
}
