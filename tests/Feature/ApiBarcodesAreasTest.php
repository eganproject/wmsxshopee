<?php

namespace Tests\Feature;

use App\Models\BarcodeScanMiss;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API Barcode alias / tidak dikenali dan isi zona / rak / bin untuk halaman Next.js (fase 5c). */
class ApiBarcodesAreasTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseZone $zone;

    private WarehouseRack $rack;

    private WarehouseLocation $bin1;

    private WarehouseLocation $bin2;

    private ProductVariant $hitam;

    private ProductVariant $putih;

    protected function setUp(): void
    {
        parent::setUp();

        config(['frontend.enabled' => true, 'frontend.pages' => [
            'master.barcodes.index' => '/master/barcodes', 'master.barcodes.misses' => '/master/barcodes/tidak-dikenali',
            'areas.zone' => '/inventori/area/zona/{zone}', 'areas.rack' => '/inventori/area/rak/{rack}', 'areas.bin' => '/inventori/area/bin/{code}',
            'sales.orders.show' => '/pesanan/{order}', 'inventory.movements.show' => '/inventori/mutasi/{movement}', 'master.zones.edit' => '/master/gudang/zona/{zone}/edit',
        ]]);

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $this->zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'moving_area' => 'fast', 'is_active' => true]);
        $this->rack = $this->zone->racks()->create(['code' => 'A01', 'name' => 'Rak Depan', 'levels' => 2, 'is_active' => true]);
        $this->bin1 = $this->rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'level' => 1, 'position' => 1, 'type' => 'bin', 'is_active' => true]);
        $this->bin2 = $this->rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-02-01', 'level' => 2, 'position' => 1, 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->hitam = $product->variants()->create(['sku' => 'KAOS-HTM', 'name' => 'Hitam', 'barcode' => '8991001', 'is_active' => true]);
        $this->putih = $product->variants()->create(['sku' => 'KAOS-PTH', 'name' => 'Putih', 'is_active' => true]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    public function test_barcode_alias_list_store_validation_and_delete(): void
    {
        $this->postJson('/api/master/barcodes', ['product_variant_id' => $this->hitam->id, 'barcode' => '8991001'])
            ->assertStatus(422)->assertJsonValidationErrors(['barcode']);
        $this->postJson('/api/master/barcodes', ['barcode' => 'ALIAS 1'])
            ->assertStatus(422)->assertJsonValidationErrors(['product_variant_id', 'barcode']);

        BarcodeScanMiss::create(['code' => 'SUP-001', 'context' => 'qc', 'scan_count' => 2, 'last_seen_at' => now(), 'user_id' => auth()->id()]);

        $this->postJson('/api/master/barcodes', ['product_variant_id' => $this->hitam->id, 'barcode' => ' SUP-001 ', 'notes' => 'Supplier B'])
            ->assertOk()->assertJsonPath('type', 'success')->assertJsonPath('message', 'Barcode SUP-001 ditambahkan ke KAOS-HTM.');
        $alias = ProductBarcode::where('barcode', 'SUP-001')->firstOrFail();
        $this->assertNotNull(BarcodeScanMiss::where('code', 'SUP-001')->first()->resolved_at, 'alias baru menutup barcode tidak dikenali yang sama');

        $list = $this->getJson('/api/master/barcodes?search=sup-001')->assertOk();
        $this->assertSame(['SUP-001', 'KAOS-HTM', 'Kaos Polos / Hitam', '8991001', 'Supplier B'], [
            $list->json('rows.0.barcode'), $list->json('rows.0.sku'), $list->json('rows.0.name'), $list->json('rows.0.primary_barcode'), $list->json('rows.0.notes'),
        ]);
        $this->assertTrue($list->json('filtered'));
        $this->assertSame(0, $list->json('open_misses'));
        $this->assertTrue($list->json('can.edit'));
        $this->assertStringContainsString('export=xlsx', $list->json('urls.export'));
        $this->assertSame('/app/master/barcodes/tidak-dikenali', $list->json('urls.misses'));

        $this->getJson('/api/master/barcodes/lookup?q=htm')->assertOk()->assertJsonPath('0.value', $this->hitam->id);

        $this->deleteJson("/api/master/barcodes/{$alias->id}")->assertOk()->assertJsonPath('type', 'success');
        $this->assertNull($alias->fresh());
    }

    public function test_barcode_misses_list_filters_and_resolve(): void
    {
        $open = BarcodeScanMiss::create(['code' => 'XYZ-999', 'context' => 'qc', 'scan_count' => 3, 'last_seen_at' => now(), 'warehouse_id' => $this->warehouse->id]);
        BarcodeScanMiss::create(['code' => 'OLD-1', 'context' => 'mobile', 'scan_count' => 1, 'last_seen_at' => now()->subDay(), 'resolved_at' => now(), 'resolution' => 'ignored']);

        $list = $this->getJson('/api/master/barcodes/misses')->assertOk();
        $this->assertSame(['open', 1, ['XYZ-999']], [$list->json('status'), $list->json('open_misses'), collect($list->json('rows'))->pluck('code')->all()]);
        $this->assertSame('QC Kemas', $list->json('rows.0.context'));
        $this->assertSame('JKT01', $list->json('rows.0.warehouse'));
        $this->assertFalse($list->json('filtered'));
        $this->assertCount(3, $list->json('options.resolutions'));

        $all = $this->getJson('/api/master/barcodes/misses?status=all&context=mobile')->assertOk();
        $this->assertSame(['OLD-1'], collect($all->json('rows'))->pluck('code')->all());
        $this->assertSame('Diabaikan', $all->json('rows.0.resolution.label'));
        $this->assertTrue($all->json('filtered'));

        // Jadikan alias tanpa varian → 422.
        $this->postJson("/api/master/barcodes/misses/{$open->id}/resolve", ['resolution' => 'alias'])
            ->assertStatus(422)->assertJsonValidationErrors(['product_variant_id']);

        $this->postJson("/api/master/barcodes/misses/{$open->id}/resolve", ['resolution' => 'alias', 'product_variant_id' => $this->putih->id, 'resolution_note' => 'Barcode baru'])
            ->assertOk()->assertJsonPath('type', 'success')->assertJsonPath('message', 'Kode XYZ-999 dijadikan barcode alias KAOS-PTH.');
        $this->assertSame($this->putih->id, ProductBarcode::where('barcode', 'XYZ-999')->value('product_variant_id'));
        $this->assertSame('alias', $open->fresh()->resolution);

        // Sudah selesai → error tanpa perubahan.
        $this->postJson("/api/master/barcodes/misses/{$open->id}/resolve", ['resolution' => 'fixed'])
            ->assertOk()->assertJsonPath('type', 'error');
    }

    public function test_barcode_api_requires_products_permissions(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('products.view');
        $this->actingAs($viewer);

        $this->getJson('/api/master/barcodes')->assertOk()->assertJsonPath('can.edit', false);
        $this->postJson('/api/master/barcodes', ['product_variant_id' => $this->hitam->id, 'barcode' => 'X1'])->assertForbidden();
    }

    public function test_zone_rack_and_bin_contents(): void
    {
        Stock::create(['product_variant_id' => $this->hitam->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $this->bin1->id, 'qty' => 7]);
        Stock::create(['product_variant_id' => $this->hitam->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $this->bin2->id, 'qty' => 3]);
        Stock::create(['product_variant_id' => $this->putih->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $this->bin2->id, 'qty' => 2]);

        $zone = $this->getJson("/api/inventory/areas/zones/{$this->zone->id}")->assertOk();
        $this->assertSame(['A', 'Penyimpanan A', 'Area Fast Moving', 1], [$zone->json('zone.code'), $zone->json('zone.name'), $zone->json('zone.moving_area'), $zone->json('zone.racks_count')]);
        $this->assertSame([2, 12, 2, 2, 0], [$zone->json('summary.skus'), $zone->json('summary.qty'), $zone->json('summary.bins'), $zone->json('summary.filled'), $zone->json('summary.empty')]);
        $this->assertSame(['A01', 2, 2, 12, 2, "/app/inventori/area/rak/{$this->rack->id}"], [
            $zone->json('racks.0.code'), $zone->json('racks.0.bins'), $zone->json('racks.0.filled'), $zone->json('racks.0.qty'), $zone->json('racks.0.skus'), $zone->json('racks.0.url'),
        ]);
        $this->assertSame('KAOS-HTM', $zone->json('skus.0.sku'));
        $this->assertSame('/app/inventori/area/bin/A01-01-01?w='.$this->warehouse->id, $zone->json('skus.0.bins.0.url'));
        $this->assertCount(4, $zone->json('classes'));
        $this->assertSame("/app/master/gudang/zona/{$this->zone->id}/edit", $zone->json('urls.edit'));

        $rack = $this->getJson("/api/inventory/areas/racks/{$this->rack->id}")->assertOk();
        $this->assertSame(['A01', 'Rak Depan', 2, "/app/inventori/area/zona/{$this->zone->id}"], [$rack->json('rack.code'), $rack->json('rack.name'), $rack->json('rack.bins_count'), $rack->json('zone.url')]);
        $this->assertSame(['A01-01-01', 7, 'KAOS-HTM'], [$rack->json('bins.0.code'), $rack->json('bins.0.qty'), $rack->json('bins.0.items.0.sku')]);
        $this->assertSame(['A01-02-01', 5], [$rack->json('bins.1.code'), $rack->json('bins.1.qty')]);

        // Mutasi menyentuh bin2 agar riwayat bin terisi.
        app(StockService::class)->record(
            ['type' => 'transfer', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'reference' => 'Rapikan'],
            [['product_variant_id' => $this->putih->id, 'qty' => 2, 'from_location_id' => $this->bin2->id, 'to_location_id' => $this->bin1->id]],
        );

        $bin = $this->getJson('/api/inventory/areas/bins/A01-02-01')->assertOk();
        $this->assertNull($bin->json('choose'));
        $this->assertSame(['A01-02-01', 'A', 'A01'], [$bin->json('bin.code'), $bin->json('bin.zone.code'), $bin->json('bin.rack.code')]);
        $this->assertSame([3, 1], [$bin->json('summary.qty'), $bin->json('summary.skus')]);
        $this->assertSame(1, $bin->json('recent.moves'));
        $this->assertSame(['transfer', 'ke A01-01-01', 2], [$bin->json('ledger.rows.0.type.key'), $bin->json('ledger.rows.0.counterpart'), $bin->json('ledger.rows.0.qty_out')]);
        $this->assertStringStartsWith('/app/inventori/mutasi/', $bin->json('ledger.rows.0.movement.url'));

        $this->getJson('/api/inventory/areas/bins/TIDAK-ADA')->assertNotFound();
    }

    public function test_bin_code_in_two_warehouses_asks_for_warehouse(): void
    {
        $other = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $otherRack = $other->zones()->create(['code' => 'B', 'name' => 'B', 'type' => 'storage', 'is_active' => true])->racks()->create(['code' => 'B01', 'levels' => 1, 'is_active' => true]);
        $otherBin = $otherRack->locations()->create(['warehouse_id' => $other->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $choose = $this->getJson('/api/inventory/areas/bins/A01-01-01')->assertOk();
        $this->assertCount(2, $choose->json('choose'));
        $this->assertSame('BDG01 · Gudang Bandung', $choose->json('choose.0.warehouse'));
        $this->assertSame('/app/inventori/area/bin/A01-01-01?w='.$other->id, $choose->json('choose.0.url'));

        $this->getJson("/api/inventory/areas/bins/A01-01-01?w={$other->id}")->assertOk()->assertJsonPath('bin.id', $otherBin->id)->assertJsonPath('bin.rack.code', 'B01');
    }

    public function test_blade_area_pages_redirect_to_next_when_enabled(): void
    {
        $this->get("/areas/zones/{$this->zone->id}")->assertRedirect("/app/inventori/area/zona/{$this->zone->id}");
        $this->get("/areas/racks/{$this->rack->id}")->assertRedirect("/app/inventori/area/rak/{$this->rack->id}");
        $this->get('/b/A01-01-01?w='.$this->warehouse->id)->assertRedirect('/app/inventori/area/bin/A01-01-01?w='.$this->warehouse->id);

        config(['frontend.enabled' => false]);
        $this->get("/areas/zones/{$this->zone->id}")->assertOk()->assertSee('Rak di zona ini');
        $this->get("/areas/racks/{$this->rack->id}")->assertOk()->assertSee('Isi per bin');
        $this->get('/b/A01-01-01')->assertOk()->assertSee('Riwayat mutasi bin');
    }

    public function test_area_api_requires_areas_view(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('products.view');
        $this->actingAs($user);

        $this->getJson("/api/inventory/areas/zones/{$this->zone->id}")->assertForbidden();

        $user->givePermissionTo('warehouses.view');
        $this->actingAs($user->fresh());
        $this->getJson("/api/inventory/areas/zones/{$this->zone->id}")->assertOk()->assertJsonPath('urls.edit', null);
    }
}
