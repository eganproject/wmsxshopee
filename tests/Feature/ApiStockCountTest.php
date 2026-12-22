<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockCount;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseZone;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API stock opname untuk frontend Next.js (fase 3c-3). */
class ApiStockCountTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseZone $zoneA;

    private WarehouseLocation $binA;

    private WarehouseLocation $binB;

    private ProductVariant $variant;

    private ProductVariant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::where('username', 'superadmin')->first());

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $this->zoneA = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $zoneB = $this->warehouse->zones()->create(['code' => 'B', 'name' => 'Penyimpanan B', 'type' => 'storage', 'is_active' => true]);
        $rackA = $this->zoneA->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $rackB = $zoneB->racks()->create(['code' => 'B01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rackA->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->binB = $rackB->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'B01-01-01', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->other = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);

        // KAOS-M: 10 di A01-01-01, 4 di B01-01-01. KAOS-L: 5 tanpa bin.
        app(StockService::class)->record(
            ['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'created_by' => auth()->id()],
            [
                ['product_variant_id' => $this->variant->id, 'to_location_id' => $this->binA->id, 'qty' => 10],
                ['product_variant_id' => $this->variant->id, 'to_location_id' => $this->binB->id, 'qty' => 4],
                ['product_variant_id' => $this->other->id, 'to_location_id' => null, 'qty' => 5],
            ],
        );
    }

    public function test_zone_count_sheet_save_and_post(): void
    {
        $form = $this->getJson('/api/inventory/counts/form')->assertOk();
        $this->assertSame($this->warehouse->id, $form->json('record.warehouse_id'));
        $this->assertCount(2, $form->json('options.zones'));
        $this->assertSame(['all', 'zone', 'unbinned'], collect($form->json('options.scopes'))->pluck('value')->all());

        $this->postJson('/api/inventory/counts', ['warehouse_id' => $this->warehouse->id, 'scope' => 'zone', 'count_date' => now()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors(['warehouse_zone_id']);

        $this->postJson('/api/inventory/counts', ['warehouse_id' => $this->warehouse->id, 'scope' => 'zone', 'warehouse_zone_id' => $this->zoneA->id, 'count_date' => now()->toDateString(), 'notes' => 'E2E'])
            ->assertOk()->assertJsonPath('type', 'success');
        $count = StockCount::firstOrFail();

        // Lembar draft: hanya bin zona A, lokasi yang boleh ditambah hanya zona A, tanpa bin tidak boleh.
        $show = $this->getJson("/api/inventory/counts/{$count->id}")->assertOk();
        $this->assertTrue($show->json('count.is_draft'));
        $this->assertCount(1, $show->json('sheet.lines'));
        $this->assertSame(10, $show->json('sheet.lines.0.current_qty'));
        $this->assertSame(['A01-01-01'], collect($show->json('sheet.scope_locations'))->pluck('code')->all());
        $this->assertFalse($show->json('sheet.allow_unbinned'));
        $this->assertTrue($show->json('can.post'));
        $lineId = $show->json('sheet.lines.0.id');

        // Baris baru di luar cakupan ditolak.
        $this->putJson("/api/inventory/counts/{$count->id}", ['lines' => [
            ['id' => $lineId, 'counted_qty' => 8],
            ['id' => null, 'product_variant_id' => $this->other->id, 'warehouse_location_id' => $this->binB->id, 'counted_qty' => 1],
        ]])->assertStatus(422)->assertJsonValidationErrors(['lines.1.warehouse_location_id']);

        // Simpan hasil hitung + barang baru di zona A, lalu posting.
        $this->putJson("/api/inventory/counts/{$count->id}", ['lines' => [
            ['id' => $lineId, 'counted_qty' => 8, 'notes' => 'kurang 2'],
            ['id' => null, 'product_variant_id' => $this->other->id, 'warehouse_location_id' => $this->binA->id, 'counted_qty' => 2],
        ]])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame(2, $count->items()->count());
        $this->assertSame(2, $this->getJson("/api/inventory/counts/{$count->id}")->json('count.summary.counted'));

        $this->putJson("/api/inventory/counts/{$count->id}", ['action' => 'post', 'lines' => [
            ['id' => $lineId, 'counted_qty' => 8],
            ['id' => $count->items()->where('product_variant_id', $this->other->id)->value('id'), 'counted_qty' => 2],
        ]])->assertOk()->assertJsonPath('type', 'success');

        $this->assertSame(8, (int) Stock::where('product_variant_id', $this->variant->id)->where('warehouse_location_id', $this->binA->id)->value('qty'));
        $this->assertSame(2, (int) Stock::where('product_variant_id', $this->other->id)->where('warehouse_location_id', $this->binA->id)->value('qty'));

        $posted = $this->getJson("/api/inventory/counts/{$count->id}")->assertOk();
        $this->assertFalse($posted->json('count.is_draft'));
        $this->assertSame('Diposting', $posted->json('count.status.label'));
        $this->assertSame(-2, $posted->json('items.0.variance'));
        $this->assertSame(2, $posted->json('items.1.variance'));
        $this->assertNotNull($posted->json('count.movement.number'));
        $this->assertSame(['plus' => 2, 'minus' => -2], ['plus' => $posted->json('count.summary.plus'), 'minus' => $posted->json('count.summary.minus')]);

        $this->deleteJson("/api/inventory/counts/{$count->id}")->assertOk()->assertJsonPath('type', 'error');
        $this->putJson("/api/inventory/counts/{$count->id}", ['lines' => []])->assertOk()->assertJsonPath('type', 'error');

        $list = $this->getJson('/api/inventory/counts?status=posted')->assertOk();
        $this->assertCount(1, $list->json('rows'));
        $this->assertSame(2, $list->json('rows.0.counted'));
        $this->assertStringContainsString('Zona A', $list->json('rows.0.scope'));
    }

    public function test_unbinned_count_targets_bin_and_draft_delete(): void
    {
        $this->postJson('/api/inventory/counts', ['warehouse_id' => $this->warehouse->id, 'scope' => 'unbinned', 'count_date' => now()->toDateString()])->assertOk();
        $count = StockCount::firstOrFail();
        $show = $this->getJson("/api/inventory/counts/{$count->id}")->assertOk();
        $this->assertTrue($show->json('sheet.allow_unbinned'));
        $this->assertSame([], $show->json('sheet.scope_locations'));
        $this->assertCount(2, $show->json('sheet.bins'));
        $this->assertSame('KAOS-L', $show->json('sheet.lines.0.sku'));

        $this->putJson("/api/inventory/counts/{$count->id}", ['action' => 'post', 'lines' => [['id' => $show->json('sheet.lines.0.id'), 'counted_qty' => 5, 'target_location_id' => $this->binB->id]]])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame(5, (int) Stock::where('product_variant_id', $this->other->id)->where('warehouse_location_id', $this->binB->id)->value('qty'));

        $this->postJson('/api/inventory/counts', ['warehouse_id' => $this->warehouse->id, 'scope' => 'all', 'count_date' => now()->toDateString()])->assertOk();
        $draft = StockCount::latest('id')->firstOrFail();
        $this->deleteJson("/api/inventory/counts/{$draft->id}")->assertOk()->assertJsonPath('redirect', route('inventory.counts.index'));
        $this->assertDatabaseMissing('stock_counts', ['id' => $draft->id]);
    }

    public function test_permissions(): void
    {
        $this->postJson('/api/inventory/counts', ['warehouse_id' => $this->warehouse->id, 'scope' => 'all', 'count_date' => now()->toDateString()])->assertOk();
        $count = StockCount::firstOrFail();

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo(['opname.view', 'opname.create']);
        $this->actingAs($viewer);
        $this->getJson('/api/inventory/counts')->assertOk()->assertJsonPath('can.create', true);
        $show = $this->getJson("/api/inventory/counts/{$count->id}")->assertOk();
        $this->assertFalse($show->json('can.post'));
        $this->assertFalse($show->json('can.delete'));
        $this->putJson("/api/inventory/counts/{$count->id}", ['action' => 'post', 'lines' => []])->assertForbidden();
        $this->deleteJson("/api/inventory/counts/{$count->id}")->assertForbidden();

        $this->actingAs(User::factory()->create(['is_active' => true]));
        $this->getJson('/api/inventory/counts')->assertForbidden();
    }
}
