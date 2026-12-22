<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseVariantLocation;
use App\Models\WarehouseVariantSetting;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API Catat Transfer Lokasi manual + SKU per Gudang untuk frontend Next.js (fase 3c-3). */
class ApiInventoryToolsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $binA;

    private WarehouseLocation $binB;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::where('username', 'superadmin')->first());

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->binB = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true, 'min_stock' => 3]);

        app(StockService::class)->record(
            ['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'created_by' => auth()->id()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => $this->binA->id, 'qty' => 10]],
        );
    }

    public function test_manual_transfer_form_and_store(): void
    {
        $form = $this->getJson('/api/inventory/movements/form?type=transfer')->assertOk();
        $this->assertSame('Transfer Lokasi', $form->json('meta.label'));
        $this->assertSame($this->warehouse->id, $form->json('record.warehouse_id'));
        $this->assertCount(2, $form->json('options.locations'));
        $this->getJson('/api/inventory/movements/form?type=adjustment')->assertNotFound();

        $payload = fn (array $item) => ['type' => 'transfer', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'reference' => 'TRF-E2E', 'items' => [$item]];

        $this->postJson('/api/inventory/movements', $payload(['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binA->id, 'to_location_id' => $this->binA->id, 'qty' => 2]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.to_location_id']);
        $this->postJson('/api/inventory/movements', ['type' => 'adjustment', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'items' => []])->assertNotFound();

        $res = $this->postJson('/api/inventory/movements', $payload(['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binA->id, 'to_location_id' => $this->binB->id, 'qty' => 3]))->assertOk();
        $this->assertSame('success', $res->json('type'));
        $movement = StockMovement::where('type', 'transfer')->firstOrFail();
        $this->assertSame(route('inventory.movements.show', $movement), $res->json('redirect'));
        $this->assertSame(7, (int) Stock::where('warehouse_location_id', $this->binA->id)->value('qty'));
        $this->assertSame(3, (int) Stock::where('warehouse_location_id', $this->binB->id)->value('qty'));

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('inventory.view');
        $this->actingAs($viewer);
        $this->getJson('/api/inventory/movements/form')->assertForbidden();
        $this->postJson('/api/inventory/movements', $payload(['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binA->id, 'to_location_id' => $this->binB->id, 'qty' => 1]))->assertForbidden();
    }

    public function test_sku_settings_index_and_update(): void
    {
        $index = $this->getJson("/api/inventory/sku-settings?warehouse={$this->warehouse->id}")->assertOk();
        $this->assertSame('JKT01', $index->json('warehouse.code'));
        $this->assertSame('KAOS-M', $index->json('rows.0.sku'));
        $this->assertSame(10, $index->json('rows.0.qty'));
        $this->assertSame(['A01-01-01'], $index->json('rows.0.bins_now'));
        $this->assertSame(3, $index->json('rows.0.min_default'));
        $this->assertSame([], $index->json('rows.0.fixed'));
        $this->assertCount(2, $index->json('options.locations'));
        $this->assertTrue($index->json('can.edit'));

        // Maks < min dan bin ganda ditolak.
        $this->putJson('/api/inventory/sku-settings', ['warehouse_id' => $this->warehouse->id, 'settings' => [$this->variant->id => ['min_qty' => 5, 'max_qty' => 2]]])
            ->assertStatus(422)->assertJsonValidationErrors(["settings.{$this->variant->id}.max_qty"]);
        $this->putJson('/api/inventory/sku-settings', ['warehouse_id' => $this->warehouse->id, 'settings' => [$this->variant->id => ['bins' => [['location_id' => $this->binA->id], ['location_id' => $this->binA->id]]]]])
            ->assertStatus(422)->assertJsonValidationErrors(["settings.{$this->variant->id}.bins"]);

        $this->putJson('/api/inventory/sku-settings', ['warehouse_id' => $this->warehouse->id, 'settings' => [
            $this->variant->id => ['bins' => [['location_id' => $this->binB->id, 'capacity' => 50], ['location_id' => $this->binA->id, 'capacity' => '']], 'min_qty' => 2, 'max_qty' => 20],
        ]])->assertOk()->assertJsonPath('type', 'success');

        $setting = WarehouseVariantSetting::where('product_variant_id', $this->variant->id)->firstOrFail();
        $this->assertSame([$this->binB->id, 2, 20], [$setting->default_location_id, $setting->min_qty, $setting->max_qty]);
        $this->assertSame(2, WarehouseVariantLocation::withoutGlobalScope('warehouse_access')->where('product_variant_id', $this->variant->id)->count());

        $again = $this->getJson("/api/inventory/sku-settings?warehouse={$this->warehouse->id}&filter=unset")->assertOk();
        $this->assertCount(0, $again->json('rows'));
        $again = $this->getJson("/api/inventory/sku-settings?warehouse={$this->warehouse->id}")->assertOk();
        $this->assertSame([(string) $this->binB->id, (string) $this->binA->id], collect($again->json('rows.0.fixed'))->pluck('location_id')->all());
        $this->assertSame('50', $again->json('rows.0.fixed.0.capacity'));

        // Kosongkan semua → baris setelan dihapus.
        $this->putJson('/api/inventory/sku-settings', ['warehouse_id' => $this->warehouse->id, 'settings' => [$this->variant->id => ['bins' => [], 'min_qty' => '', 'max_qty' => '']]])->assertOk();
        $this->assertDatabaseMissing('warehouse_variant_settings', ['product_variant_id' => $this->variant->id]);

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('inventory.view');
        $this->actingAs($viewer);
        $this->getJson('/api/inventory/sku-settings')->assertOk()->assertJsonPath('can.edit', false);
        $this->putJson('/api/inventory/sku-settings', ['warehouse_id' => $this->warehouse->id, 'settings' => [$this->variant->id => ['min_qty' => 1]]])->assertForbidden();
    }
}
