<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockLedger;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use App\Models\WarehouseVariantLocation;
use App\Models\WarehouseVariantSetting;
use App\Models\WarehouseZone;
use App\Support\Barcode;
use App\Support\Barcodes;
use App\Support\ScanCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Label A6 zona & rak dengan QR, dan halaman isi zona/rak yang dibuka QR itu.
 */
class AreaLabelTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseZone $zone;

    private WarehouseRack $rack;

    private ProductVariant $hitam;

    private ProductVariant $putih;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $this->zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'moving_area' => 'fast', 'is_active' => true]);
        $this->rack = $this->zone->racks()->create(['code' => 'A01', 'name' => 'Rak Depan', 'levels' => 2, 'is_active' => true]);
        $bin1 = $this->rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'level' => 1, 'position' => 1, 'type' => 'bin', 'is_active' => true]);
        $bin2 = $this->rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-02-01', 'level' => 2, 'position' => 1, 'type' => 'bin', 'is_active' => true]);
        $this->rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-02-02', 'level' => 2, 'position' => 2, 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->hitam = $product->variants()->create(['sku' => 'KAOS-HTM', 'name' => 'Hitam', 'is_active' => true]);
        $this->putih = $product->variants()->create(['sku' => 'KAOS-PTH', 'name' => 'Putih', 'is_active' => true]);

        Stock::create(['product_variant_id' => $this->hitam->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $bin1->id, 'qty' => 7]);
        Stock::create(['product_variant_id' => $this->hitam->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $bin2->id, 'qty' => 3]);
        Stock::create(['product_variant_id' => $this->putih->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $bin2->id, 'qty' => 2]);

        // Stok minimum 20 per gudang: KAOS-HTM (tersedia 10) harus muncul sebagai perlu restock.
        WarehouseVariantSetting::create(['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->hitam->id, 'min_qty' => 20, 'default_location_id' => $bin1->id]);
        WarehouseVariantLocation::create(['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->hitam->id, 'warehouse_location_id' => $bin1->id, 'priority' => 1]);
    }

    private function superadmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    public function test_guest_scanning_the_qr_is_sent_to_login_and_back_after_signing_in(): void
    {
        $url = route('areas.zone', $this->zone);

        $this->get($url)->assertRedirect(route('login'));
        $this->assertSame($url, session('url.intended'));

        $this->post(route('login'), ['username' => 'superadmin', 'password' => 'password'])->assertRedirect($url);
    }

    public function test_zone_page_lists_items_stock_per_bin_and_restock_advice(): void
    {
        $this->actingAs($this->superadmin());

        $response = $this->get(route('areas.zone', $this->zone))->assertOk();

        $response->assertSeeText('Zona A');
        $response->assertSeeText('Penyimpanan A');
        $response->assertSeeText('KAOS-HTM');
        $response->assertSeeText('KAOS-PTH');
        // Qty di zona: 7 + 3 untuk hitam, 2 untuk putih; rincian per bin.
        $response->assertSeeText('A01-01-01');
        $response->assertSeeText('A01-02-01');
        // Di bawah stok minimum 20 dengan tersedia 10: saran beli 10.
        $response->assertSeeText('Restock: saran beli 10');
        // Rak di zona ini dengan tautan ke halaman rak.
        $response->assertSee(route('areas.rack', $this->rack), false);
        $response->assertSee(route('labels.areas', ['zones' => [$this->zone->id]]), false);
    }

    public function test_rack_page_shows_each_bin_and_missing_fixed_location_items(): void
    {
        // KAOS-PTH punya lokasi tetap di rak ini tapi stoknya di rak ini dipindah ke rak lain.
        $other = $this->zone->racks()->create(['code' => 'A02', 'levels' => 1, 'is_active' => true]);
        $otherBin = $other->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A02-01-01', 'type' => 'bin', 'is_active' => true]);
        Stock::where('product_variant_id', $this->putih->id)->update(['warehouse_location_id' => $otherBin->id]);
        WarehouseVariantLocation::create(['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->putih->id, 'warehouse_location_id' => $this->rack->locations()->where('code', 'A01-02-02')->value('id'), 'priority' => 1]);

        $this->actingAs($this->superadmin());

        $response = $this->get(route('areas.rack', $this->rack))->assertOk();

        $response->assertSeeText('Rak A01');
        $response->assertSeeText('Isi per bin');
        $response->assertSeeText('A01-02-02');
        $response->assertSeeText('kosong');
        $response->assertSeeText('Seharusnya di sini, tapi kosong');
        $response->assertSeeText('KAOS-PTH');
        $response->assertSeeText('Rak Depan');
    }

    public function test_area_pages_need_stock_or_warehouse_permission_and_respect_warehouse_access(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->get(route('areas.zone', $this->zone))->assertForbidden();

        $user->givePermissionTo(Permission::findOrCreate('warehouses.view'));
        $this->get(route('areas.zone', $this->zone))->assertOk();
        $this->get(route('areas.rack', $this->rack))->assertOk();

        // User yang dibatasi ke gudang lain tidak bisa membuka zona gudang ini.
        $bandung = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $user->update(['all_warehouses' => false]);
        $user->warehouses()->sync([$bandung->id]);
        $this->get(route('areas.zone', $this->zone))->assertNotFound();
        $this->get(route('areas.rack', $this->rack))->assertNotFound();
    }

    public function test_label_builder_lists_selected_zones_and_racks_and_all_filtered_rows(): void
    {
        $this->actingAs($this->superadmin());

        $this->get(route('labels.areas', ['zones' => [$this->zone->id], 'racks' => [$this->rack->id]]))
            ->assertOk()
            ->assertSee("z-{$this->zone->id}")
            ->assertSee("r-{$this->rack->id}")
            ->assertSee('Penyimpanan A')
            ->assertSee('Rak Depan')
            ->assertSee(route('labels.areas.print'), false);

        $this->get(route('labels.areas', ['all' => 'racks', 'warehouse' => $this->warehouse->id]))
            ->assertOk()
            ->assertSee("r-{$this->rack->id}")
            ->assertSee('Rak Depan')
            ->assertDontSee("z-{$this->zone->id}");

        $this->getJson(route('labels.areas.lookup', ['q' => 'A0']))
            ->assertOk()
            ->assertJsonFragment(['value' => "r-{$this->rack->id}"]);
        $this->getJson(route('labels.areas.lookup', ['warehouse' => $this->warehouse->id]))
            ->assertOk()
            ->assertJsonFragment(['value' => "z-{$this->zone->id}"]);
    }

    public function test_a6_print_page_has_logo_qr_to_the_area_page_and_one_sheet_per_copy(): void
    {
        $this->actingAs($this->superadmin());

        $response = $this->post(route('labels.areas.print'), [
            'qty' => ["z-{$this->zone->id}" => 2, "r-{$this->rack->id}" => 1],
            'show_children' => 1, 'show_url' => 1, 'show_type' => 1,
        ])->assertOk();

        $response->assertSee('size: 105mm 148mm', false);
        $this->assertSame(3, substr_count($response->getContent(), 'class="label"'));
        $response->assertSee('aria-label="'.config('app.name').'"', false);
        $response->assertSeeText('GUDANG JKT01');
        $response->assertSeeText('Penyimpanan A');
        $response->assertSeeText('Area Fast Moving');
        $response->assertSeeText('Rak Depan');
        // Daftar rak di label zona, daftar bin di label rak.
        $response->assertSeeText('1 rak:');
        $response->assertSeeText('3 bin:');
        $response->assertSeeText('A01-02-02');
        // QR berisi tautan halaman isi zona/rak.
        $response->assertSee(Barcode::qr(route('areas.zone', $this->zone)), false);
        $response->assertSee(Barcode::qr(route('areas.rack', $this->rack)), false);

        $this->post(route('labels.areas.print'), ['qty' => []])->assertSessionHasErrors('qty');

        $this->get(route('labels.areas.print', ['preview' => 1, 'qty' => ["z-{$this->zone->id}" => 1]]))
            ->assertOk()
            ->assertSee('class="pages preview"', false);
    }

    public function test_label_pages_follow_warehouse_permission(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('labels.areas'))->assertForbidden();
        $user->givePermissionTo(Permission::findOrCreate('warehouses.view'));
        $this->get(route('labels.areas'))->assertOk();
    }

    public function test_bin_page_shows_stock_and_movement_history_and_needs_login(): void
    {
        $bin1 = $this->rack->locations()->where('code', 'A01-01-01')->first();
        $bin2 = $this->rack->locations()->where('code', 'A01-02-01')->first();

        $movement = StockMovement::create(['number' => 'TRF-001', 'type' => 'transfer', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->subDays(2), 'reference' => 'Rapikan Gudang', 'created_by' => 1]);
        $item = $movement->items()->create(['product_variant_id' => $this->hitam->id, 'from_location_id' => $bin2->id, 'to_location_id' => $bin1->id, 'qty' => 3]);
        StockLedger::create(['stock_movement_id' => $movement->id, 'stock_movement_item_id' => $item->id, 'product_variant_id' => $this->hitam->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $bin2->id, 'type' => 'transfer', 'qty_in' => 0, 'qty_out' => 3, 'movement_date' => now()->subDays(2)]);
        StockLedger::create(['stock_movement_id' => $movement->id, 'stock_movement_item_id' => $item->id, 'product_variant_id' => $this->hitam->id, 'warehouse_id' => $this->warehouse->id, 'warehouse_location_id' => $bin1->id, 'type' => 'transfer', 'qty_in' => 3, 'qty_out' => 0, 'movement_date' => now()->subDays(2)]);

        $url = ScanCode::binUrl('A01-01-01');
        $this->assertSame(route('areas.bin', ['code' => 'A01-01-01']), $url);

        $this->get($url)->assertRedirect(route('login'));
        $this->assertSame($url, session('url.intended'));

        $this->actingAs($this->superadmin());
        $response = $this->get($url)->assertOk();
        $response->assertSeeText('Bin A01-01-01');
        $response->assertSeeText('KAOS-HTM');
        $response->assertSeeText('Riwayat mutasi bin');
        $response->assertSeeText('TRF-001');
        $response->assertSeeText('dari A01-02-01');
        $response->assertSeeText('Rapikan Gudang');
        $response->assertSee(route('areas.rack', $this->rack), false);

        $this->get(ScanCode::binUrl('TIDAK-ADA'))->assertNotFound();
    }

    public function test_bin_page_asks_for_the_warehouse_when_the_code_exists_in_several(): void
    {
        $bandung = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $zone = $bandung->zones()->create(['code' => 'A', 'name' => 'Zona A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 1, 'is_active' => true]);
        $rack->locations()->create(['warehouse_id' => $bandung->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $this->actingAs($this->superadmin());

        $this->get(route('areas.bin', ['code' => 'A01-01-01']))->assertOk()
            ->assertSeeText('Pilih gudangnya')
            ->assertSee(route('areas.bin', ['code' => 'A01-01-01', 'w' => $bandung->id]), false);
        $this->get(route('areas.bin', ['code' => 'A01-01-01', 'w' => $this->warehouse->id]))->assertOk()->assertSeeText('Gudang JKT01');
    }

    public function test_scanned_bin_link_is_read_as_the_bin_code_everywhere(): void
    {
        $this->assertSame('A01-01-01', ScanCode::normalize(ScanCode::binUrl('A01-01-01')));
        $this->assertSame('A01-01-01', ScanCode::normalize('https://optisync.tech/b/A01-01-01?w=2'));
        $this->assertSame('A 01', ScanCode::normalize('https://optisync.tech/b/A%2001'));
        $this->assertSame('A01-01-01', ScanCode::normalize('  A01-01-01 '));
        $this->assertSame('https://optisync.tech/areas/zones/1', ScanCode::normalize('https://optisync.tech/areas/zones/1'));

        $this->actingAs($this->superadmin());
        $link = ScanCode::binUrl('A01-01-01');

        // Scan umum di aplikasi Android membuka halaman bin yang sama seperti scan kodenya.
        $this->get('/m/scan?code='.urlencode($link))->assertOk()->assertSee('A01-01-01')->assertSee('KAOS-HTM');
        $this->getJson('/m/locations/find?code='.urlencode($link))->assertOk()->assertJsonPath('type', 'bin');
        $this->getJson('/m/sku-location/find?code='.urlencode($link))->assertOk()->assertJsonPath('type', 'location');
        $this->assertTrue(Barcodes::isKnown($link));
    }

    public function test_bin_label_qr_holds_the_bin_link_unless_turned_off(): void
    {
        $this->actingAs($this->superadmin());
        $bin = $this->rack->locations()->where('code', 'A01-01-01')->first();

        $this->post(route('labels.locations.print'), ['size' => 'a6-6', 'symbol' => 'qr', 'show_path' => 1, 'qty' => ["l-{$bin->id}" => 1]])
            ->assertOk()
            ->assertSee(Barcode::qr(ScanCode::binUrl('A01-01-01')), false)
            ->assertSeeText('A01-01-01');

        $this->post(route('labels.locations.print'), ['size' => 'a6-6', 'symbol' => 'both', 'show_path' => 1, 'qr_link' => 0, 'qty' => ["l-{$bin->id}" => 1]])
            ->assertOk()
            ->assertSee(Barcode::qr('A01-01-01'), false)
            ->assertSee(Barcode::code128('A01-01-01'), false);
    }
}
