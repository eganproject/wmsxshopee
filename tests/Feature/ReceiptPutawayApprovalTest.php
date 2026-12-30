<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tahap 3 penerimaan per gudang: persetujuan sebelum stok masuk, putaway terpisah lewat Area Terima, setelan scan rak. */
class ReceiptPutawayApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $binA;

    private WarehouseLocation $binB;

    private ProductVariant $variant;

    private Supplier $supplier;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true, 'carton_label' => 'print', 'carton_storage' => 'whole', 'receiving_putaway' => 'staged', 'putaway_rack_scan' => 'list']);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->binB = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);
    }

    /** @param array<string, mixed> $item */
    private function receive(array $item, string $action = 'receive', ?int $locationId = null): GoodsReceipt
    {
        $this->post('/inventory/receipts', [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => now()->toDateString(),
            'action' => $action,
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $locationId, 'qty_received' => 0, 'qty_damaged' => 0, ...$item]],
        ])->assertSessionHasNoErrors();

        return GoodsReceipt::latest('id')->firstOrFail();
    }

    /** Request API memindahkan guard default ke sanctum; kembalikan ke web sebelum request Blade. */
    private function web(?User $user = null): static
    {
        auth()->forgetGuards();
        auth()->shouldUse('web');

        return $this->actingAs($user ?? $this->admin);
    }

    private function qty(?WarehouseLocation $location): int
    {
        return (int) Stock::where('product_variant_id', $this->variant->id)->where('warehouse_location_id', $location?->id)->value('qty');
    }

    private function area(): WarehouseLocation
    {
        return $this->warehouse->receivingArea();
    }

    public function test_staged_receipt_lands_in_area_terima_and_is_excluded_from_picking(): void
    {
        // Gudang putaway terpisah: bin di dokumen tidak wajib, stok masuk ke AREA-TERIMA, status Menunggu Putaway.
        $receipt = $this->receive(['carton_qtys' => [24, 18], 'loose_qty' => 5]);

        $this->assertSame('putaway', $receipt->status);
        $this->assertSame('staged', $receipt->receiving_putaway);
        $area = $this->area();
        $this->assertTrue($area->is_receiving);
        $this->assertSame('AREA-TERIMA', $area->code);
        $this->assertSame(47, $this->qty($area));
        $this->assertSame(0, $this->qty($this->binA));
        $this->assertSame(['pending', 'pending'], $receipt->cartons()->orderBy('id')->pluck('status')->all());
        $this->assertSame($area->id, $receipt->cartons()->first()->warehouse_location_id);

        // Picking tidak melihat stok di Area Terima.
        $free = app(SalesOrderService::class)->freeByLocation($this->warehouse->id, [$this->variant->id]);
        $this->assertTrue($free->isEmpty());

        // Detail API & Blade membawa antrean putaway.
        $show = $this->getJson("/api/inventory/receipts/{$receipt->id}")->assertOk()
            ->assertJsonPath('receipt.stages_putaway', true)
            ->assertJsonPath('receipt.status.key', 'putaway')
            ->assertJsonPath('putaway.remaining', 47)
            ->assertJsonPath('putaway.done', 0)
            ->assertJsonPath('putaway.total', 47)
            ->assertJsonPath('can.putaway', true);
        $this->assertCount(2, $show->json('putaway.cartons'));
        $this->assertSame(5, $show->json('putaway.items.0.loose_remaining'));
        $this->assertNotEmpty($show->json('racks'));
        $this->web()->get("/inventory/receipts/{$receipt->id}")->assertOk()->assertSee('Putaway dari Area Terima')->assertSee('Menunggu Putaway');
    }

    public function test_putaway_moves_cartons_and_loose_pcs_to_racks_until_completed(): void
    {
        $receipt = $this->receive(['carton_qtys' => [24, 18], 'loose_qty' => 5]);
        [$k1, $k2] = $receipt->cartons()->orderBy('id')->get()->all();
        $url = "/api/inventory/receipts/{$receipt->id}/putaway";

        // Koli utuh → rak: status koli stored, stok pindah dari Area Terima, event putaway.
        $this->postJson($url, ['carton_id' => $k1->id, 'to_location_id' => $this->binA->id])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('stored', $k1->fresh()->status);
        $this->assertSame($this->binA->id, $k1->fresh()->warehouse_location_id);
        $this->assertSame(24, $this->qty($this->binA));
        $this->assertSame(23, $this->qty($this->area()));
        $this->assertTrue($k1->events()->where('type', 'putaway')->exists());

        // Koli perlu rak; koli yang sudah di rak tidak bisa diputaway lagi.
        $this->postJson($url, ['carton_id' => $k2->id])->assertStatus(422);
        $this->postJson($url, ['carton_id' => $k1->id, 'to_location_id' => $this->binB->id])->assertStatus(422);
        // Rak dari gudang lain / Area Terima sendiri ditolak.
        $this->postJson($url, ['carton_id' => $k2->id, 'to_location_id' => $this->area()->id])->assertStatus(422);

        // Pcs lepas sebagian, tidak boleh melebihi sisa.
        $this->postJson($url, ['item_id' => $receipt->items()->first()->id, 'qty' => 6, 'to_location_id' => $this->binB->id])->assertStatus(422);
        $this->postJson($url, ['item_id' => $receipt->items()->first()->id, 'qty' => 3, 'to_location_id' => $this->binB->id])->assertOk();
        $this->assertSame(3, $this->qty($this->binB));
        $this->assertSame('putaway', $receipt->fresh()->status);
        $this->assertSame(27, $receipt->fresh()->items()->first()->qty_putaway);

        // Mode "list": rak boleh kosong? Tidak — hanya mode optional yang boleh Tanpa bin.
        $this->postJson($url, ['item_id' => $receipt->items()->first()->id, 'qty' => 2])->assertStatus(422);

        $this->postJson($url, ['carton_id' => $k2->id, 'to_location_id' => $this->binB->id])->assertOk();
        $this->postJson($url, ['item_id' => $receipt->items()->first()->id, 'qty' => 2, 'to_location_id' => $this->binB->id])->assertOk();

        $receipt->refresh();
        $this->assertSame('completed', $receipt->status);
        $this->assertNotNull($receipt->completed_at);
        $this->assertSame(0, $this->qty($this->area()));
        $this->assertSame(24, $this->qty($this->binA));
        $this->assertSame(23, $this->qty($this->binB));
        $this->getJson("/api/inventory/receipts/{$receipt->id}")->assertOk()->assertJsonPath('receipt.status.key', 'completed')->assertJsonPath('putaway.remaining', 0);

        // Setelah selesai, picking melihat stok.
        $free = app(SalesOrderService::class)->freeByLocation($this->warehouse->id, [$this->variant->id]);
        $this->assertSame(47, $free[$this->variant->id]->sum('qty'));
    }

    public function test_optional_rack_scan_allows_tanpa_bin_and_required_rejects_list_choice_on_android(): void
    {
        $this->warehouse->update(['putaway_rack_scan' => 'optional']);
        $receipt = $this->receive(['qty_received' => 10]);
        $this->assertSame('putaway', $receipt->status);
        $item = $receipt->items()->first();

        $this->postJson("/api/inventory/receipts/{$receipt->id}/putaway", ['item_id' => $item->id, 'qty' => 4])->assertOk();
        $this->assertSame(4, $this->qty(null));
        $this->assertSame(6, $this->qty($this->area()));

        // Android: setelan wajib scan → pilihan dari daftar ditolak, kode hasil scan diterima.
        $this->warehouse->update(['putaway_rack_scan' => 'required']);
        $this->web();
        $this->get('/m/putaway')->assertOk()->assertSee($receipt->number);
        $this->get("/m/putaway/{$receipt->id}")->assertOk()->assertSee('Scan koli atau barang');
        $this->getJson("/m/putaway/{$receipt->id}/find?code=8991001")->assertOk()->assertJsonPath('type', 'item')->assertJsonPath('item.loose_remaining', 6);
        $this->getJson("/m/putaway/{$receipt->id}/find?code=a01-01-01")->assertOk()->assertJsonPath('type', 'location');
        $this->getJson("/m/putaway/{$receipt->id}/find?code=TIDAK-ADA")->assertStatus(404);
        $this->postJson("/m/putaway/{$receipt->id}", ['item_id' => $item->id, 'qty' => 6, 'to_location_id' => $this->binA->id, 'scanned' => false])->assertStatus(422);
        $this->postJson("/m/putaway/{$receipt->id}", ['item_id' => $item->id, 'qty' => 6])->assertStatus(422);
        $this->postJson("/m/putaway/{$receipt->id}", ['item_id' => $item->id, 'qty' => 6, 'to_code' => 'a01-01-01'])->assertOk()->assertJsonPath('completed', true)->assertJsonPath('remaining', 0);
        $this->assertSame(6, $this->qty($this->binA));
        $this->assertSame('completed', $receipt->fresh()->status);
    }

    /** Setelan "Boleh dilewati, stok masuk Tanpa bin" berlaku juga untuk koli utuh: tombol Taruh tanpa rak di web. */
    public function test_optional_rack_scan_lets_whole_cartons_be_put_away_without_bin(): void
    {
        $this->warehouse->update(['putaway_rack_scan' => 'optional']);
        $receipt = $this->receive(['carton_qtys' => [100, 100]]);
        [$k1, $k2] = $receipt->cartons()->orderBy('id')->get()->all();
        $url = "/api/inventory/receipts/{$receipt->id}/putaway";

        // Area Terima sendiri tetap ditolak sebagai tujuan.
        $this->postJson($url, ['carton_id' => $k1->id, 'to_location_id' => $this->area()->id])->assertStatus(422);

        $this->postJson($url, ['carton_id' => $k1->id, 'to_location_id' => null])->assertOk()->assertJsonPath('type', 'success');
        $k1->refresh();
        $this->assertSame('stored', $k1->status);
        $this->assertNull($k1->warehouse_location_id);
        $this->assertSame(100, $this->qty(null));
        $this->assertSame(100, $this->qty($this->area()));
        $this->assertTrue($k1->events()->where('type', 'putaway')->whereNull('to_location_id')->exists());
        $this->assertSame(100, $receipt->fresh()->items()->first()->qty_putaway);

        // Koli Tanpa bin masih bisa dipindah ke rak lewat pindah koli biasa.
        $this->postJson("/api/inventory/cartons/{$k1->id}/move", ['to_location_id' => $this->binA->id])->assertOk();
        $this->assertSame($this->binA->id, $k1->fresh()->warehouse_location_id);
        $this->assertSame(0, $this->qty(null));

        // Android: tombol lewati rak juga mengirim koli tanpa tujuan.
        $this->web();
        $this->postJson("/m/putaway/{$receipt->id}", ['carton_id' => $k2->id, 'scanned' => false])->assertOk()->assertJsonPath('completed', true);
        $this->assertSame('completed', $receipt->fresh()->status);
        $this->assertSame(0, $this->qty($this->area()));

        // Mode daftar: koli tetap wajib rak.
        $this->warehouse->update(['putaway_rack_scan' => 'list']);
        $other = $this->receive(['carton_qtys' => [10]]);
        $this->postJson("/api/inventory/receipts/{$other->id}/putaway", ['carton_id' => $other->cartons()->first()->id])->assertStatus(422);
    }

    public function test_approval_holds_stock_until_approved_and_rejection_returns_to_draft_with_note(): void
    {
        $this->warehouse->update(['receiving_approval' => true, 'receiving_putaway' => 'direct']);
        $receipt = $this->receive(['qty_received' => 10], 'receive', $this->binA->id);

        // Terima hanya mengajukan: status Menunggu Persetujuan, stok belum masuk, dokumen terkunci.
        $this->assertSame('pending_approval', $receipt->status);
        $this->assertSame($this->admin->id, $receipt->submitted_by);
        $this->assertSame(0, $this->qty($this->binA));
        $this->getJson("/api/inventory/receipts/{$receipt->id}")->assertOk()
            ->assertJsonPath('receipt.requires_approval', true)
            ->assertJsonPath('receipt.approval.submitter', $this->admin->name)
            ->assertJsonPath('can.approve', true)
            ->assertJsonPath('can.edit', false)
            ->assertJsonPath('can.receive', false);

        // Tolak wajib catatan; kembali ke draft dengan catatan terlihat.
        $this->postJson("/api/inventory/receipts/{$receipt->id}/reject", [])->assertStatus(422);
        $this->postJson("/api/inventory/receipts/{$receipt->id}/reject", ['note' => 'Jumlah koli beda dengan surat jalan'])->assertOk();
        $receipt->refresh();
        $this->assertSame('draft', $receipt->status);
        $this->assertSame('Jumlah koli beda dengan surat jalan', $receipt->approval_note);
        $this->web()->get("/inventory/receipts/{$receipt->id}")->assertOk()->assertSee('Jumlah koli beda dengan surat jalan')->assertSee('Ajukan Terima');

        // Ajukan lagi lalu setujui: stok masuk, status Diterima (gudang naik rak langsung).
        $this->post("/inventory/receipts/{$receipt->id}/receive")->assertRedirect();
        $this->assertSame('pending_approval', $receipt->fresh()->status);
        $this->postJson("/api/inventory/receipts/{$receipt->id}/approve", ['note' => 'OK'])->assertOk()->assertJsonPath('type', 'success');
        $receipt->refresh();
        $this->assertSame('completed', $receipt->status);
        $this->assertSame($this->admin->id, $receipt->approved_by);
        $this->assertSame(10, $this->qty($this->binA));
        $this->postJson("/api/inventory/receipts/{$receipt->id}/approve")->assertStatus(422);
    }

    public function test_approve_and_putaway_need_their_own_permissions(): void
    {
        $this->warehouse->update(['receiving_approval' => true]);
        $receipt = $this->receive(['qty_received' => 10]);

        // Staff Gudang boleh putaway tapi tidak boleh menyetujui; pengguna tanpa hak ditolak.
        $staff = User::factory()->create();
        $staff->assignRole('Staff Gudang');
        $this->web($staff);
        $this->postJson("/api/inventory/receipts/{$receipt->id}/approve")->assertForbidden();
        $this->getJson("/api/inventory/receipts/{$receipt->id}")->assertOk()->assertJsonPath('can.approve', false);
        $this->web($staff)->get('/m/putaway')->assertOk();

        $none = User::factory()->create();
        $none->givePermissionTo('receipts.view');
        $this->web($none);
        $this->get('/m/putaway')->assertForbidden();
        $this->postJson("/api/inventory/receipts/{$receipt->id}/putaway", ['item_id' => 1, 'qty' => 1])->assertForbidden();

        // Admin menyetujui dari Android; dokumen lalu masuk antrean putaway dan tile Putaway tampil di beranda.
        $this->web();
        $this->postJson("/m/receipts/{$receipt->id}/approve", [])->assertOk();
        $this->assertSame('putaway', $receipt->fresh()->status);
        $this->get('/m')->assertOk()->assertSee('Putaway');
        $this->get("/m/receipts/{$receipt->id}")->assertOk()->assertSee('Menunggu putaway');
    }

    public function test_warehouse_form_saves_putaway_settings_and_summary_describes_them(): void
    {
        $this->putJson("/api/master/warehouses/{$this->warehouse->id}", [
            'code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true,
            'carton_label' => 'print', 'carton_storage' => 'whole',
            'receiving_putaway' => 'staged', 'putaway_rack_scan' => 'required', 'receiving_approval' => true, 'receiving_bin_required' => true,
        ])->assertOk();
        $w = $this->warehouse->fresh();
        $this->assertSame('staged', $w->receiving_putaway);
        $this->assertSame('required', $w->putaway_rack_scan);
        $this->assertTrue($w->receiving_approval);
        $this->assertStringContainsString('putaway', $w->receivingSummary());
        $this->assertStringContainsString('persetujuan', $w->receivingSummary());
        // Bin wajib tidak berlaku saat putaway terpisah, jadi tidak disebut.
        $this->assertStringNotContainsString('bin wajib', $w->receivingSummary());

        // Naik rak langsung: setelan scan rak dikembalikan ke optional.
        $this->putJson("/api/master/warehouses/{$this->warehouse->id}", [
            'code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true,
            'receiving_putaway' => 'direct', 'putaway_rack_scan' => 'required', 'receiving_approval' => false,
        ])->assertOk();
        $this->assertSame('optional', $this->warehouse->fresh()->putaway_rack_scan);
        $this->getJson("/api/master/warehouses/{$this->warehouse->id}/form")->assertOk()->assertJsonPath('record.receiving_putaway', 'direct')->assertJsonStructure(['options' => ['putaway_modes', 'rack_scans']]);
    }
}
