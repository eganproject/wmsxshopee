<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\LostItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** API Penerimaan Barang & Transfer Antar Gudang untuk frontend Next.js (fase 3c-1). */
class ApiInventoryDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $jkt;

    private Warehouse $bdg;

    private WarehouseLocation $binA;

    private WarehouseLocation $binBdg;

    private ProductVariant $variant;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::where('username', 'superadmin')->first());

        $this->jkt = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->jkt->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rack->locations()->create(['warehouse_id' => $this->jkt->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $this->bdg = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true, 'supply_warehouse_id' => $this->jkt->id]);
        $zoneB = $this->bdg->zones()->create(['code' => 'B', 'name' => 'Penyimpanan B', 'type' => 'storage', 'is_active' => true]);
        $rackB = $zoneB->racks()->create(['code' => 'B01', 'levels' => 1, 'is_active' => true]);
        $this->binBdg = $rackB->locations()->create(['warehouse_id' => $this->bdg->id, 'code' => 'B01-01-01', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'pcs_per_carton' => 12, 'is_active' => true]);

        $this->supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);
    }

    public function test_receipt_form_store_update_receive_and_delete(): void
    {
        $form = $this->getJson('/api/inventory/receipts/form')->assertOk();
        $this->assertFalse($form->json('locked'));
        $this->assertSame('KAOS-M', $form->json('options.variants.0.sku'));
        $this->assertSame(['8991001'], array_values(array_filter([$form->json('options.variants.0.barcode')])));
        $this->assertTrue($form->json('can.receive'));
        $this->assertSame('none', $form->json('options.warehouses.0.carton_label'));
        $this->assertFalse($form->json('options.warehouses.0.bin_required'));

        // Baris tanpa jumlah diterima / rusak ditolak dengan pesan per baris.
        $this->postJson('/api/inventory/receipts', $this->receiptPayload(['items' => [['product_variant_id' => $this->variant->id, 'qty_received' => 0]]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.qty_received']);

        // Simpan draft dengan lampiran.
        $res = $this->post('/api/inventory/receipts', [...$this->receiptPayload(), 'attachment' => UploadedFile::fake()->image('sj.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('type', 'success');
        $receipt = GoodsReceipt::firstOrFail();
        $this->assertSame(route('inventory.receipts.show', $receipt), $res->json('redirect'));
        $this->assertTrue($receipt->isDraft());
        $this->assertNotNull($receipt->attachment_path);
        $this->assertSame(0, (int) Stock::where('warehouse_id', $this->jkt->id)->sum('qty'));

        $list = $this->getJson('/api/inventory/receipts?status=draft')->assertOk();
        $this->assertSame($receipt->number, $list->json('rows.0.number'));
        $this->assertSame(15, $list->json('rows.0.received'));
        // Kolom Barang: dua baris SKU sama digabung, qty = diterima + rusak.
        $this->assertSame([['sku' => 'KAOS-M', 'qty' => 16]], collect($list->json('rows.0.items.items'))->map(fn ($i) => ['sku' => $i['sku'], 'qty' => $i['qty']])->all());
        $this->assertSame(1, $list->json('rows.0.items.count'));
        $this->assertSame('Draft', $list->json('rows.0.status.label'));
        $this->assertTrue($list->json('filtered'));

        // Form ubah memuat baris & lampiran; simpan ulang lalu "Simpan & Terima".
        $edit = $this->getJson("/api/inventory/receipts/{$receipt->id}/form")->assertOk();
        $this->assertCount(2, $edit->json('record.items'));
        $this->assertNotNull($edit->json('record.attachment_url'));

        $this->putJson("/api/inventory/receipts/{$receipt->id}", $this->receiptPayload(['action' => 'receive', 'remove_attachment' => '1', 'items' => [
            ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_ordered' => 12, 'qty_received' => 10, 'qty_damaged' => 1],
        ]]))->assertOk()->assertJsonPath('type', 'success');
        $receipt->refresh();
        $this->assertFalse($receipt->isDraft());
        $this->assertNull($receipt->attachment_path);
        $this->assertSame(10, (int) Stock::where('warehouse_location_id', $this->binA->id)->sum('qty'));

        $show = $this->getJson("/api/inventory/receipts/{$receipt->id}")->assertOk();
        $this->assertSame('Selesai', $show->json('receipt.status.label'));
        $this->assertSame(['ordered' => 12, 'received' => 10, 'damaged' => 1], $show->json('receipt.totals'));
        $this->assertSame(-1, $show->json('items.0.variance'));
        $this->assertNotNull($show->json('receipt.movement.number'));
        $this->assertFalse($show->json('can.edit'));

        // Sudah diterima: form terkunci, hapus ditolak.
        $this->getJson("/api/inventory/receipts/{$receipt->id}/form")->assertOk()->assertJsonPath('locked', true);
        $this->deleteJson("/api/inventory/receipts/{$receipt->id}")->assertOk()->assertJsonPath('type', 'error');

        // Draft baru: "Simpan & Terima" dengan lokasi nonaktif → draft tersimpan, pesan peringatan ke form edit.
        $this->binA->update(['is_active' => false]);
        $this->postJson('/api/inventory/receipts', $this->receiptPayload(['action' => 'draft']))->assertStatus(422)->assertJsonValidationErrors(['items.0.warehouse_location_id']);
        $draft = $this->postJson('/api/inventory/receipts', $this->receiptPayload(['action' => 'receive', 'items' => [['product_variant_id' => $this->variant->id, 'qty_received' => 3]]]))->assertOk();
        $this->assertSame('success', $draft->json('type'));

        $pending = GoodsReceipt::create(['number' => 'GR-TEST', 'status' => 'draft', 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->jkt->id, 'receipt_date' => now(), 'created_by' => auth()->id()]);
        $this->postJson("/api/inventory/receipts/{$pending->id}/receive")->assertStatus(422);
        $this->deleteJson("/api/inventory/receipts/{$pending->id}")->assertOk()->assertJsonPath('type', 'success');
        $this->assertNull($pending->fresh());
    }

    public function test_transfer_form_store_receive_with_shortage_and_cancel(): void
    {
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->jkt->id, 'movement_date' => now()->toDateString(), 'created_by' => auth()->id()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => $this->binA->id, 'qty' => 50]]);

        $form = $this->getJson("/api/inventory/transfers/form?from={$this->jkt->id}&to={$this->bdg->id}")->assertOk();
        $this->assertSame($this->jkt->id, $form->json('record.from_warehouse_id'));
        $this->assertSame(12, $form->json('options.variants.0.per'));
        $this->assertCount(2, $form->json('options.destinations'));

        $this->postJson('/api/inventory/transfers', $this->transferPayload(['to_warehouse_id' => $this->jkt->id]))
            ->assertStatus(422)->assertJsonValidationErrors(['to_warehouse_id']);

        $res = $this->postJson('/api/inventory/transfers', $this->transferPayload())->assertOk()->assertJsonPath('type', 'success');
        $transfer = WarehouseTransfer::firstOrFail();
        $this->assertSame(route('inventory.transfers.show', $transfer), $res->json('redirect'));
        $this->assertSame(26, (int) Stock::where('warehouse_location_id', $this->binA->id)->sum('qty'));

        $list = $this->getJson('/api/inventory/transfers')->assertOk();
        $this->assertSame(24, $list->json('rows.0.qty'));
        $this->assertSame('Dalam Perjalanan', $list->json('rows.0.status.label'));
        $this->assertIsArray($list->json('suggestions'));

        $show = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertTrue($show->json('receiving'));
        $this->assertTrue($show->json('can.cancel'));
        $this->assertSame('2 koli', $show->json('items.0.qty_label'));
        $this->assertSame('B01-01-01', $show->json('locations.0.code'));

        $itemId = $show->json('items.0.id');
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 30]]])->assertStatus(422);
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 20, 'to_location_id' => $this->binBdg->id]]])
            ->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame(20, (int) Stock::where('warehouse_location_id', $this->binBdg->id)->sum('qty'));
        $this->assertSame(4, (int) LostItem::where('reference', $transfer->number)->sum('qty'));

        $after = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertFalse($after->json('receiving'));
        $this->assertSame(20, $after->json('items.0.received_qty'));
        $this->assertNotNull($after->json('items.0.lost_url'));

        // Transfer kedua dibatalkan: stok kembali ke bin asal.
        $this->postJson('/api/inventory/transfers', $this->transferPayload(['items' => [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binA->id, 'qty' => 6]]]))->assertOk();
        $second = WarehouseTransfer::latest('id')->first();
        $this->postJson("/api/inventory/transfers/{$second->id}/cancel", ['cancel_reason' => 'Truk batal'])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('cancelled', $second->fresh()->status);
        $this->assertSame(26, (int) Stock::where('warehouse_location_id', $this->binA->id)->sum('qty'));
    }

    public function test_permissions_follow_web_routes(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo(['receipts.view', 'inventory.view']);
        $this->actingAs($viewer);

        $this->getJson('/api/inventory/receipts')->assertOk()->assertJsonStructure(['rows' => ['*' => ['items' => ['items', 'count', 'more']]]]);
        $this->getJson('/api/inventory/receipts/form')->assertForbidden();
        $this->getJson('/api/inventory/transfers')->assertOk();
        $this->getJson('/api/inventory/transfers/form')->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function receiptPayload(array $overrides = []): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->jkt->id,
            'receipt_date' => now()->toDateString(),
            'supplier_reference' => 'SJ-0912',
            'items' => [
                ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_ordered' => 12, 'qty_received' => 10, 'qty_damaged' => 1],
                ['product_variant_id' => $this->variant->id, 'qty_received' => 5],
            ],
            ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function transferPayload(array $overrides = []): array
    {
        return [
            'from_warehouse_id' => $this->jkt->id,
            'to_warehouse_id' => $this->bdg->id,
            'transfer_date' => now()->toDateString(),
            'reference' => 'SJ-AG-1',
            'items' => [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binA->id, 'to_location_id' => $this->binBdg->id, 'qty' => 24]],
            ...$overrides,
        ];
    }
}
