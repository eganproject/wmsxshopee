<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Courier;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** API Master Data untuk frontend Next.js: daftar, form, simpan, hapus + aturan yang sama dengan Blade. */
class ApiMasterTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    public function test_units_crud_validation_and_delete_guard(): void
    {
        $this->getJson('/api/master/units/form')->assertOk()->assertJsonPath('record.is_active', true);

        $this->postJson('/api/master/units', ['code' => 'pcs', 'name' => 'Dobel'])->assertStatus(422)->assertJsonValidationErrors(['code']);

        $this->postJson('/api/master/units', ['code' => 'kodi-x', 'name' => 'Kodi', 'is_active' => '1'])
            ->assertOk()->assertJsonPath('type', 'success')->assertJsonPath('redirect', route('master.units.index'));
        $unit = Unit::where('code', 'KODI-X')->firstOrFail();

        $list = $this->getJson('/api/master/units?search=kodi-x')->assertOk();
        $this->assertSame('KODI-X', $list->json('rows.0.code'));
        $this->assertSame(1, $list->json('pagination.total'));
        $this->assertTrue($list->json('can.delete'));

        $this->putJson("/api/master/units/{$unit->id}", ['code' => 'KODI-X', 'name' => 'Kodi (20)', 'is_active' => '0'])->assertOk();
        $this->assertSame(['Kodi (20)', false], [$unit->fresh()->name, $unit->fresh()->is_active]);

        // Satuan yang dipakai produk tidak bisa dihapus.
        $pcs = Unit::where('code', 'PCS')->first();
        Product::create(['sku' => 'BAJU', 'name' => 'Baju', 'unit_id' => $pcs->id, 'has_variants' => false, 'is_active' => true]);
        $this->deleteJson("/api/master/units/{$pcs->id}")->assertOk()->assertJsonPath('type', 'error');
        $this->assertNotNull($pcs->fresh());

        $this->deleteJson("/api/master/units/{$unit->id}")->assertOk()->assertJsonPath('type', 'success');
        $this->assertNull($unit->fresh());
    }

    public function test_suppliers_and_couriers(): void
    {
        $this->postJson('/api/master/suppliers', ['code' => 'sup1', 'name' => 'CV Sumber', 'city' => 'Bandung', 'payment_term_days' => 30, 'is_active' => '1'])->assertOk();
        $supplier = Supplier::where('code', 'SUP1')->firstOrFail();
        $row = $this->getJson('/api/master/suppliers')->assertOk()->json('rows.0');
        $this->assertSame(['CV Sumber', '30 hari', 0], [$row['name'], $row['payment_term'], $row['receipts_count']]);
        $this->assertStringContainsString('export=xlsx', $this->getJson('/api/master/suppliers?status=active')->json('urls.export'));
        $this->deleteJson("/api/master/suppliers/{$supplier->id}")->assertOk()->assertJsonPath('type', 'success');

        // Baris layanan kosong dibuang, kode layanan duplikat ditolak.
        $this->postJson('/api/master/couriers', ['code' => 'krx', 'name' => 'Kurir X', 'services' => [['code' => 'reg', 'name' => 'Reguler'], ['code' => 'REG', 'name' => 'Lagi']]])
            ->assertStatus(422)->assertJsonValidationErrors(['services.0.code']);
        $this->postJson('/api/master/couriers', ['code' => 'krx', 'name' => 'Kurir X', 'pickup_cutoff' => '16:30', 'services' => [['code' => 'reg', 'name' => 'Reguler'], ['code' => '', 'name' => '']], 'is_active' => '1'])->assertOk();
        $courier = Courier::where('code', 'KRX')->firstOrFail();
        $this->assertSame([['code' => 'REG', 'name' => 'Reguler']], $courier->services);
        $form = $this->getJson("/api/master/couriers/{$courier->id}/form")->assertOk();
        $this->assertSame('16:30', $form->json('record.pickup_cutoff'));
        $this->assertSame('REG', $this->getJson('/api/master/couriers?search=krx')->json('rows.0.services.0.code'));
    }

    public function test_warehouse_structure_zones_racks_locations(): void
    {
        $this->postJson('/api/master/warehouses', ['code' => 'jkt01', 'name' => 'Gudang Jakarta', 'city' => 'Jakarta', 'is_active' => '1'])->assertOk();
        $warehouse = Warehouse::where('code', 'JKT01')->firstOrFail();
        $this->assertSame(100, $warehouse->supply_stock_percent);
        // Alur penerimaan bawaan: koli tanpa label, bin tidak wajib.
        $this->assertSame('none', $warehouse->carton_label);
        $this->assertFalse($warehouse->receiving_bin_required);
        $this->assertNull($this->getJson('/api/master/warehouses')->json('rows.0.receiving'));
        $form = $this->getJson("/api/master/warehouses/{$warehouse->id}/form")->assertOk();
        $this->assertSame(['none', 'print', 'scan'], array_column($form->json('options.carton_labels'), 'value'));
        $this->putJson("/api/master/warehouses/{$warehouse->id}", ['code' => 'jkt01', 'name' => 'Gudang Jakarta', 'is_active' => '1', 'carton_label' => 'print', 'receiving_bin_required' => '1'])->assertOk();
        $warehouse->refresh();
        $this->assertTrue($warehouse->labelsCartons());
        $this->assertTrue($warehouse->receiving_bin_required);
        $this->assertSame('Koli QR Optima · bin wajib', $this->getJson('/api/master/warehouses')->json('rows.0.receiving'));
        $this->putJson("/api/master/warehouses/{$warehouse->id}", ['code' => 'jkt01', 'name' => 'Gudang Jakarta', 'carton_label' => 'rfid'])->assertStatus(422)->assertJsonValidationErrors(['carton_label']);

        $this->postJson('/api/master/zones', ['warehouse_id' => $warehouse->id, 'code' => 'a', 'name' => 'Zona A', 'type' => 'storage', 'is_active' => '1'])
            ->assertOk()->assertJsonPath('redirect', route('master.zones.index', ['warehouse' => $warehouse->id]));
        $zone = WarehouseZone::where('code', 'A')->firstOrFail();
        $this->postJson('/api/master/zones', ['warehouse_id' => $warehouse->id, 'code' => 'A', 'name' => 'Dobel', 'type' => 'storage'])->assertStatus(422);

        // Rak dengan bin otomatis: 2 level × 3 posisi = 6 bin.
        $this->postJson('/api/master/racks', ['warehouse_zone_id' => $zone->id, 'code' => 'a01', 'levels' => 2, 'generate_locations' => '1', 'positions' => 3, 'is_active' => '1'])
            ->assertOk()->assertJsonPath('message', 'Rak A01 berhasil ditambahkan beserta 6 lokasi bin.');
        $rack = WarehouseRack::where('code', 'A01')->firstOrFail();
        $this->assertSame(6, $rack->locations()->count());

        $form = $this->getJson("/api/master/racks/{$rack->id}/form")->assertOk();
        $this->assertSame(6, $form->json('record.locations_count'));

        $this->postJson('/api/master/locations', ['warehouse_rack_id' => $rack->id, 'code' => 'a01-03-01', 'level' => 3, 'position' => 1, 'type' => 'bin'])
            ->assertStatus(422)->assertJsonValidationErrors(['level']);
        $this->postJson('/api/master/locations', ['warehouse_rack_id' => $rack->id, 'code' => 'a01-02-09', 'level' => 2, 'position' => 9, 'type' => 'bin', 'max_qty' => 500, 'is_active' => '1'])->assertOk();
        $location = WarehouseLocation::where('code', 'A01-02-09')->firstOrFail();
        $this->assertSame($warehouse->id, $location->warehouse_id);

        $rows = $this->getJson("/api/master/locations?rack={$rack->id}")->assertOk();
        $this->assertSame(7, $rows->json('pagination.total'));
        $this->assertSame('500 pcs', collect($rows->json('rows'))->firstWhere('code', 'A01-02-09')['capacity']);
        $this->assertSame('a6-6', $rows->json('quick_print.fields.size'));

        // Gudang dan zona berisi tidak bisa dihapus; rak berisi bin juga tidak.
        $this->deleteJson("/api/master/warehouses/{$warehouse->id}")->assertOk()->assertJsonPath('type', 'error');
        $this->deleteJson("/api/master/racks/{$rack->id}")->assertOk()->assertJsonPath('type', 'error');

        // Zona dengan stok dilewati saat hapus massal, zona kosong terhapus beserta rak dan bin kosongnya.
        $other = WarehouseZone::create(['warehouse_id' => $warehouse->id, 'code' => 'B', 'name' => 'Zona B', 'type' => 'storage', 'is_active' => true]);
        $unit = Unit::where('code', 'PCS')->first();
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos', 'unit_id' => $unit->id, 'has_variants' => false, 'is_active' => true]);
        $variant = $product->variants()->create(['sku' => 'KAOS', 'is_active' => true]);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $warehouse->id, 'movement_date' => now()->toDateString()], [['product_variant_id' => $variant->id, 'to_location_id' => $location->id, 'qty' => 2]]);

        $result = $this->deleteJson('/api/master/zones', ['zones' => [$zone->id, $other->id, 9999]])->assertOk();
        $this->assertSame(['success', 'warning', 'info'], collect($result->json('messages'))->pluck('type')->all());
        $this->assertNull($other->fresh());
        $this->assertNotNull($zone->fresh());
    }

    public function test_products_with_variants_images_and_bundles(): void
    {
        $unit = Unit::where('code', 'PCS')->first();
        $form = $this->getJson('/api/master/products/form?sku=baju-x&name=Baju X')->assertOk();
        $this->assertSame(['BAJU-X', 'Baju X', 9], [$form->json('record.sku'), $form->json('record.name'), $form->json('options.max_images')]);

        $response = $this->post('/api/master/products', [
            'sku' => 'kaos-polos', 'name' => 'Kaos Polos', 'unit_id' => $unit->id, 'has_variants' => '1', 'is_active' => '1',
            'variants' => [
                ['sku' => 'kaos-m', 'name' => 'M', 'barcode' => '8991000001', 'is_active' => '1'],
                ['sku' => 'kaos-l', 'name' => 'L', 'is_active' => '1'],
            ],
            'images' => [UploadedFile::fake()->image('a.jpg', 200, 200)],
            'primary_image' => 'new-0',
        ], ['Accept' => 'application/json']);
        $response->assertOk()->assertJsonPath('type', 'success');
        $product = Product::where('sku', 'KAOS-POLOS')->firstOrFail();
        $this->assertSame(['KAOS-M', 'KAOS-L'], $product->variants()->orderBy('sort_order')->pluck('sku')->all());
        $this->assertTrue($product->images()->first()->is_primary);

        $edit = $this->getJson("/api/master/products/{$product->id}/form")->assertOk();
        $this->assertCount(2, $edit->json('record.variants'));
        $this->assertCount(1, $edit->json('record.images'));

        $list = $this->getJson('/api/master/products?search=8991000001')->assertOk();
        $this->assertSame('KAOS-POLOS', $list->json('rows.0.sku'));
        $this->assertNotNull($list->json('rows.0.image'));

        // Varian yang punya stok tidak boleh dibuang.
        $warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang', 'is_active' => true]);
        $medium = $product->variants()->where('sku', 'KAOS-M')->first();
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $warehouse->id, 'movement_date' => now()->toDateString()], [['product_variant_id' => $medium->id, 'to_location_id' => null, 'qty' => 1]]);
        $this->putJson("/api/master/products/{$product->id}", [
            'sku' => 'KAOS-POLOS', 'name' => 'Kaos Polos', 'unit_id' => $unit->id, 'has_variants' => '1', 'is_active' => '1',
            'variants' => [['id' => $product->variants()->where('sku', 'KAOS-L')->value('id'), 'sku' => 'KAOS-L', 'name' => 'L', 'is_active' => '1']],
        ])->assertStatus(422)->assertJsonValidationErrors(['variants']);
        $this->deleteJson("/api/master/products/{$product->id}")->assertOk()->assertJsonPath('type', 'error');

        // Paket: isi wajib, SKU tidak boleh sama dengan varian.
        $this->postJson('/api/master/bundles', ['sku' => 'kaos-m', 'name' => 'Paket', 'items' => [['product_variant_id' => $medium->id, 'qty' => 2]]])->assertStatus(422)->assertJsonValidationErrors(['sku']);
        $this->postJson('/api/master/bundles', ['sku' => 'paket-2', 'name' => 'Paket 2 Kaos', 'price' => 50000, 'is_active' => '1', 'items' => [['product_variant_id' => $medium->id, 'qty' => 2], ['product_variant_id' => '', 'qty' => '']]])->assertOk();
        $bundle = Bundle::where('sku', 'PAKET-2')->firstOrFail();
        $this->assertSame(1, $bundle->items()->count());

        $rows = $this->getJson("/api/master/bundles?warehouse={$warehouse->id}")->assertOk();
        $this->assertSame(['PAKET-2', 2, 0, 50000.0], [$rows->json('rows.0.sku'), $rows->json('rows.0.items.0.qty'), $rows->json('rows.0.available'), (float) $rows->json('rows.0.price')]);
        $this->assertSame($medium->id, $this->getJson("/api/master/bundles/{$bundle->id}/form")->json('record.items.0.product_variant_id'));
        $this->deleteJson("/api/master/bundles/{$bundle->id}")->assertOk()->assertJsonPath('type', 'success');
    }

    public function test_permissions_are_enforced(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo(['products.view', 'warehouses.view']);
        $this->actingAs($viewer);

        $list = $this->getJson('/api/master/units')->assertOk();
        $this->assertFalse($list->json('can.create'));
        $this->getJson('/api/master/units/form')->assertForbidden();
        $this->postJson('/api/master/units', ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->getJson('/api/master/suppliers')->assertForbidden();
        $this->getJson('/api/master/couriers')->assertForbidden();
        $this->deleteJson('/api/master/zones', ['zones' => [1]])->assertForbidden();
        $this->getJson('/api/master/warehouses')->assertOk();
    }
}
