<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseVariantLocation;
use App\Models\WarehouseZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseMasterTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    /**
     * @return array{Warehouse, WarehouseZone, WarehouseRack}
     */
    private function structure(): array
    {
        $warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);

        return [$warehouse, $zone, $rack];
    }

    public function test_all_master_pages_render_for_super_admin(): void
    {
        [$warehouse, $zone, $rack] = $this->structure();
        $location = $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->actingAs($this->superAdmin());

        foreach ([
            '/master/warehouses', '/master/warehouses/create', "/master/warehouses/{$warehouse->id}/edit",
            '/master/zones', '/master/zones/create', "/master/zones/{$zone->id}/edit",
            '/master/racks', '/master/racks/create', "/master/racks/{$rack->id}/edit",
            '/master/locations', '/master/locations/create', "/master/locations/{$location->id}/edit",
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_staff_can_view_but_not_change_master_data(): void
    {
        [$warehouse] = $this->structure();
        $staff = User::factory()->create()->assignRole('Staff Gudang');

        $this->actingAs($staff)->get('/master/warehouses')->assertOk()->assertSee('JKT01');
        $this->get('/master/warehouses/create')->assertForbidden();
        $this->post('/master/warehouses', ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->delete("/master/warehouses/{$warehouse->id}")->assertForbidden();
        $this->get('/master/zones/create')->assertForbidden();
    }

    public function test_user_without_permission_cannot_open_master_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/master/warehouses')->assertForbidden();
        $this->get('/master/locations')->assertForbidden();
    }

    public function test_can_create_warehouse_with_uppercased_unique_code(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post('/master/warehouses', [
            'code' => 'sby01',
            'name' => 'Gudang Surabaya',
            'city' => 'Surabaya',
            'is_active' => '1',
        ])->assertRedirect(route('master.warehouses.index'));

        $this->assertDatabaseHas('warehouses', ['code' => 'SBY01', 'city' => 'Surabaya', 'is_active' => true]);

        $this->post('/master/warehouses', ['code' => 'SBY01', 'name' => 'Duplikat'])->assertSessionHasErrors('code');
    }

    public function test_zone_code_is_unique_per_warehouse_only(): void
    {
        [$warehouse] = $this->structure();
        $other = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung']);
        $this->actingAs($this->superAdmin());

        $this->post('/master/zones', ['warehouse_id' => $warehouse->id, 'code' => 'A', 'name' => 'Dobel', 'type' => 'storage'])
            ->assertSessionHasErrors('code');

        $this->post('/master/zones', ['warehouse_id' => $other->id, 'code' => 'a', 'name' => 'Zona A Bandung', 'type' => 'picking', 'moving_area' => 'fast'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warehouse_zones', ['warehouse_id' => $other->id, 'code' => 'A', 'type' => 'picking', 'moving_area' => 'fast']);
        $this->post('/master/zones', ['warehouse_id' => $other->id, 'code' => 'B', 'name' => 'Zona B', 'type' => 'storage', 'moving_area' => 'medium'])
            ->assertSessionHasErrors('moving_area');
    }

    public function test_creating_rack_can_generate_bin_locations(): void
    {
        [$warehouse, $zone] = $this->structure();
        $this->actingAs($this->superAdmin());

        $this->post('/master/racks', [
            'warehouse_zone_id' => $zone->id,
            'code' => 'b02',
            'levels' => 2,
            'is_active' => '1',
            'generate_locations' => '1',
            'positions' => 3,
        ])->assertSessionHasNoErrors();

        $rack = WarehouseRack::where('code', 'B02')->first();
        $this->assertSame(6, $rack->locations()->count());
        $this->assertDatabaseHas('warehouse_locations', [
            'warehouse_id' => $warehouse->id, 'warehouse_rack_id' => $rack->id, 'code' => 'B02-02-03', 'level' => 2, 'position' => 3,
        ]);

        // Generate ulang setelah level ditambah hanya membuat lokasi yang belum ada.
        $this->put("/master/racks/{$rack->id}", [
            'warehouse_zone_id' => $zone->id,
            'code' => 'B02',
            'levels' => 3,
            'is_active' => '1',
            'generate_locations' => '1',
            'positions' => 3,
        ])->assertSessionHasNoErrors();

        $this->assertSame(9, $rack->locations()->count());
    }

    public function test_rack_code_must_be_unique_across_zones_in_same_warehouse(): void
    {
        [$warehouse] = $this->structure();
        $zoneB = $warehouse->zones()->create(['code' => 'B', 'name' => 'Zona B', 'type' => 'storage']);
        $this->actingAs($this->superAdmin());

        $this->post('/master/racks', ['warehouse_zone_id' => $zoneB->id, 'code' => 'A01', 'levels' => 1])
            ->assertSessionHasErrors('code');
    }

    public function test_can_create_location_manually(): void
    {
        [$warehouse, , $rack] = $this->structure();
        $this->actingAs($this->superAdmin());

        $this->post('/master/locations', [
            'warehouse_rack_id' => $rack->id,
            'code' => 'a01-03-01',
            'level' => 3,
            'position' => 1,
            'type' => 'pallet',
            'max_qty' => 100,
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warehouse_locations', [
            'warehouse_id' => $warehouse->id, 'code' => 'A01-03-01', 'type' => 'pallet', 'max_qty' => 100,
        ]);

        // Level tidak boleh melebihi jumlah level rak.
        $this->post('/master/locations', [
            'warehouse_rack_id' => $rack->id, 'code' => 'A01-09-01', 'level' => 9, 'type' => 'bin',
        ])->assertSessionHasErrors('level');
    }

    public function test_parent_with_children_cannot_be_deleted(): void
    {
        [$warehouse, $zone, $rack] = $this->structure();
        $location = $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin']);
        $this->actingAs($this->superAdmin());

        $this->delete("/master/warehouses/{$warehouse->id}")->assertSessionHas('error');
        $this->delete("/master/racks/{$rack->id}")->assertSessionHas('error');
        $this->assertModelExists($warehouse);

        // Hapus dari bawah ke atas berhasil.
        $this->delete("/master/locations/{$location->id}");
        $this->delete("/master/racks/{$rack->id}");
        $this->delete("/master/zones/{$zone->id}");
        $this->delete("/master/warehouses/{$warehouse->id}")->assertRedirect(route('master.warehouses.index'));

        $this->assertModelMissing($warehouse);
        $this->assertSame(0, WarehouseLocation::count());
    }

    public function test_deleting_zone_removes_its_empty_racks_and_bins(): void
    {
        [$warehouse, $zone, $rack] = $this->structure();
        $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin']);
        $this->actingAs($this->superAdmin());

        $this->delete("/master/zones/{$zone->id}")->assertSessionHas('success', fn ($m) => str_contains($m, '1 rak dan 1 bin kosong'));

        $this->assertModelMissing($zone);
        $this->assertSame(0, WarehouseRack::count());
        $this->assertSame(0, WarehouseLocation::count());
    }

    public function test_zone_used_by_stock_or_documents_cannot_be_deleted(): void
    {
        [$warehouse, $zone, $rack] = $this->structure();
        $bin = $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin']);
        $variant = $this->variant();
        $this->actingAs($this->superAdmin());

        Stock::create(['product_variant_id' => $variant->id, 'warehouse_id' => $warehouse->id, 'warehouse_location_id' => $bin->id, 'qty' => 5]);
        $this->delete("/master/zones/{$zone->id}")->assertSessionHas('error', fn ($m) => str_contains($m, '1 bin masih berisi stok'));
        Stock::query()->delete();

        $fixed = WarehouseVariantLocation::create(['warehouse_id' => $warehouse->id, 'product_variant_id' => $variant->id, 'warehouse_location_id' => $bin->id, 'priority' => 1]);
        $this->delete("/master/zones/{$zone->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'lokasi tetap SKU'));
        $fixed->delete();

        $count = StockCount::create(['number' => 'OP-001', 'status' => 'draft', 'warehouse_id' => $warehouse->id, 'scope' => 'zone', 'warehouse_zone_id' => $zone->id, 'count_date' => now(), 'created_by' => 1]);
        $this->delete("/master/zones/{$zone->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'dokumen Stock Opname'));
        $count->delete();

        $supplier = Supplier::create(['code' => 'SUP01', 'name' => 'Supplier Satu', 'is_active' => true]);
        $receipt = GoodsReceipt::create(['number' => 'GR-001', 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'status' => 'draft', 'receipt_date' => now(), 'created_by' => 1]);
        $receipt->items()->create(['product_variant_id' => $variant->id, 'warehouse_location_id' => $bin->id, 'qty_ordered' => 1, 'qty_received' => 0]);
        $this->delete("/master/zones/{$zone->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'dokumen Penerimaan Barang'));

        $this->assertModelExists($zone);
        $this->assertModelExists($bin);
    }

    public function test_bulk_delete_removes_free_zones_and_reports_skipped_ones(): void
    {
        [$warehouse, $zoneA, $rack] = $this->structure();
        $bin = $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin']);
        $zoneB = $warehouse->zones()->create(['code' => 'B', 'name' => 'Zona B', 'type' => 'storage']);
        $zoneC = $warehouse->zones()->create(['code' => 'C', 'name' => 'Zona C', 'type' => 'picking']);
        $zoneC->racks()->create(['code' => 'C01', 'levels' => 2])->locations()->create(['warehouse_id' => $warehouse->id, 'code' => 'C01-01-01', 'type' => 'bin']);
        Stock::create(['product_variant_id' => $this->variant()->id, 'warehouse_id' => $warehouse->id, 'warehouse_location_id' => $bin->id, 'qty' => 2]);

        $this->actingAs($this->superAdmin());

        $this->delete('/master/zones', ['zones' => [$zoneA->id, $zoneB->id, $zoneC->id, 9999]])
            ->assertRedirect(route('master.zones.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 zona dihapus beserta 1 rak dan 1 bin kosong') && str_contains($m, 'JKT01 · B') && str_contains($m, 'JKT01 · C'))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'JKT01 · A: 1 bin masih berisi stok'))
            ->assertSessionHas('info', fn ($m) => str_contains($m, '1 zona tidak ditemukan'));

        $this->assertModelExists($zoneA);
        $this->assertModelMissing($zoneB);
        $this->assertModelMissing($zoneC);
        $this->assertSame(1, WarehouseLocation::count());
        $this->assertDatabaseHas('activity_logs', ['module' => 'warehouses', 'event' => 'deleted', 'description' => '2 zona dihapus massal beserta 1 rak dan 1 bin kosong']);
    }

    public function test_bulk_delete_needs_delete_permission_and_a_selection(): void
    {
        [$warehouse, $zone] = $this->structure();

        $this->actingAs(User::factory()->create()->assignRole('Staff Gudang'))
            ->delete('/master/zones', ['zones' => [$zone->id]])->assertForbidden();

        $this->actingAs($this->superAdmin())->from('/master/zones')
            ->delete('/master/zones', [])->assertRedirect('/master/zones')->assertSessionHasErrors('zones');

        $this->assertModelExists($zone);
    }

    private function variant(): ProductVariant
    {
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);

        return $product->variants()->create(['sku' => 'KAOS-HTM', 'name' => 'Hitam', 'is_active' => true]);
    }
}
