<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseVariantLocation;
use App\Services\SalesOrderService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Picking list berdasarkan lokasi: urutan jalur zona/rak, picking list gelombang,
 * dan menu Ambil Barang di aplikasi Android.
 */
class PickPathTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    /** Bin di zona B rak B01 (kode "lebih kecil" secara teks ada di zona A, tapi jalur dimulai dari B). */
    private WarehouseLocation $b01;

    private WarehouseLocation $a01;

    private WarehouseLocation $a02;

    private WarehouseLocation $inactive;

    private ProductVariant $kaos;

    private ProductVariant $celana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zoneA = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Zona A', 'type' => 'storage', 'sort_order' => 2, 'is_active' => true]);
        $zoneB = $this->warehouse->zones()->create(['code' => 'B', 'name' => 'Zona B', 'type' => 'storage', 'sort_order' => 1, 'is_active' => true]);
        $rackA01 = $zoneA->racks()->create(['code' => 'A01', 'levels' => 2, 'sort_order' => 2, 'is_active' => true]);
        $rackA02 = $zoneA->racks()->create(['code' => 'A02', 'levels' => 2, 'sort_order' => 1, 'is_active' => true]);
        $rackB01 = $zoneB->racks()->create(['code' => 'B01', 'levels' => 2, 'is_active' => true]);

        $bin = fn ($rack, $code, $level, $position, $active = true) => $rack->locations()->create([
            'warehouse_id' => $this->warehouse->id, 'code' => $code, 'level' => $level, 'position' => $position, 'type' => 'bin', 'is_active' => $active,
        ]);
        $this->a01 = $bin($rackA01, 'A01-01-01', 1, 1);
        $this->a02 = $bin($rackA02, 'A02-01-01', 1, 1);
        $this->b01 = $bin($rackB01, 'B01-01-01', 1, 1);
        $this->inactive = $bin($rackB01, 'B01-02-01', 2, 1, false);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaos = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->celana = $product->variants()->create(['sku' => 'CELANA-L', 'name' => 'L', 'is_active' => true]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    private function stock(array $rows): void
    {
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()],
            array_map(fn ($row) => ['product_variant_id' => $row[0]->id, 'to_location_id' => $row[1]?->id, 'qty' => $row[2]], $rows));
    }

    private function order(array $items, string $external = 'ORD-1'): SalesOrder
    {
        $this->post('/sales/orders', [
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'channel_name' => 'Shopee Toko A',
            'external_number' => $external,
            'customer_name' => 'Budi',
            'items' => array_map(fn ($row) => ['product_variant_id' => $row[0]->id, 'qty' => $row[1], 'price' => 10000], $items),
            'action' => 'confirm',
        ])->assertSessionHasNoErrors();

        return SalesOrder::latest('id')->firstOrFail();
    }

    public function test_zone_and_rack_forms_save_route_order(): void
    {
        $this->post('/master/zones', ['warehouse_id' => $this->warehouse->id, 'code' => 'C', 'name' => 'Zona C', 'type' => 'storage', 'sort_order' => 3])
            ->assertSessionHasNoErrors();
        $zone = $this->warehouse->zones()->where('code', 'C')->firstOrFail();
        $this->assertSame(3, $zone->sort_order);

        $this->post('/master/racks', ['warehouse_zone_id' => $zone->id, 'code' => 'C01', 'levels' => 2, 'sort_order' => 7, 'generate_locations' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame(7, $zone->racks()->where('code', 'C01')->value('sort_order'));

        $this->get("/master/zones/{$zone->id}/edit")->assertOk()->assertSee('Urutan Jalur');
        $this->post('/master/zones', ['warehouse_id' => $this->warehouse->id, 'code' => 'D', 'name' => 'Zona D', 'type' => 'storage', 'sort_order' => -1])
            ->assertSessionHasErrors('sort_order');
    }

    public function test_pick_list_follows_route_order_not_bin_code_text(): void
    {
        // Jalur: zona B (urutan 1) dulu, lalu zona A: rak A02 (urutan 1) sebelum A01 (urutan 2).
        $this->stock([[$this->kaos, $this->a01, 5], [$this->celana, $this->a02, 5], [$this->celana, $this->b01, 5]]);
        WarehouseVariantLocation::create(['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->celana->id, 'warehouse_location_id' => $this->a02->id, 'priority' => 1]);
        $order = $this->order([[$this->kaos, 2], [$this->celana, 7]]);

        $html = $this->get("/sales/orders/{$order->id}/pick-list")->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'A02-01-01'), strpos($html, 'B01-01-01'), 'zona B dilewati lebih dulu');
        $this->assertLessThan(strpos($html, 'A01-01-01'), strpos($html, 'A02-01-01'), 'rak A02 sebelum A01 sesuai urutan jalur');

        // Stok bebas per bin (halaman Picking) juga urut jalur, bukan kode teks.
        $slots = app(SalesOrderService::class)->freeByLocation($this->warehouse->id, [$this->celana->id], $order->id);
        $this->assertSame(['B01-01-01', 'A02-01-01'], $slots[$this->celana->id]->pluck('code')->all());
    }

    public function test_suggestion_skips_inactive_bins_when_active_stock_is_enough(): void
    {
        $this->stock([[$this->kaos, $this->inactive, 10], [$this->kaos, $this->b01, 3]]);
        $order = $this->order([[$this->kaos, 2]]);

        $suggestion = app(SalesOrderService::class)->suggestPicks($order);
        $this->assertSame([['warehouse_location_id' => $this->b01->id, 'qty' => 2]], $suggestion[$order->items[0]->id]);

        // Bin aktif tidak cukup: sisanya baru dari bin nonaktif (stoknya memang ada di sana).
        $big = $this->order([[$this->kaos, 5]], 'ORD-2');
        $rows = app(SalesOrderService::class)->suggestPicks($big)[$big->items[0]->id];
        $this->assertSame([[$this->b01->id, 3], [$this->inactive->id, 2]], array_map(fn ($r) => [$r['warehouse_location_id'], $r['qty']], $rows));
    }

    public function test_wave_pick_list_groups_by_rack_and_shares_bin_stock(): void
    {
        $this->stock([[$this->kaos, $this->a01, 4], [$this->kaos, $this->b01, 10], [$this->celana, $this->a02, 6]]);
        $first = $this->order([[$this->kaos, 3], [$this->celana, 1]]);
        $second = $this->order([[$this->kaos, 3], [$this->celana, 2]], 'ORD-2');
        $draft = SalesOrder::create([...$first->only(['warehouse_id', 'order_date', 'customer_name']), 'number' => 'SO-DRAFT', 'status' => 'draft']);

        $this->get('/sales/orders')->assertOk()->assertSee('Picking List Gabungan');

        $response = $this->get('/sales/orders/pick-list?'.http_build_query(['orders' => [$first->id, $second->id, $draft->id]]))->assertOk();
        $response->assertSee('2 pesanan');
        $response->assertSee('Rak A02')->assertSee('Rak B01')->assertSee('SO-DRAFT');
        // Stok bin B01 dibagi berurutan: 10 cukup untuk 3 + 3, jadi A01 (lebih sedikit) tidak dipakai.
        $response->assertSee('B01-01-01')->assertDontSee('A01-01-01');
        // Total per SKU per bin: CELANA-L 3 dari A02 untuk dua pesanan.
        $response->assertSee($first->number.' ×1', false)->assertSee($second->number.' ×2', false);

        $this->get('/sales/orders/pick-list?orders[]='.$draft->id)->assertNotFound();
    }

    public function test_android_pick_flow_scans_bin_and_saves_changed_bin(): void
    {
        $this->stock([[$this->kaos, $this->b01, 5], [$this->kaos, $this->a01, 5], [$this->celana, $this->a02, 2]]);
        $order = $this->order([[$this->kaos, 2], [$this->celana, 1]]);

        $this->get('/m')->assertOk()->assertSee('Ambil Barang')->assertSee('1 siap diambil');
        $this->get('/m/pick')->assertOk()->assertSee('Scan bin, lalu scan barang');

        $queue = $this->getJson('/m/pick/queue')->assertOk()->json('orders');
        $this->assertSame([$order->number], array_column($queue, 'number'));
        $this->assertNull($queue[0]['blocked']);

        $data = $this->getJson('/m/pick/lines?orders[]='.$order->id)->assertOk()->json();
        $this->assertSame(['B01-01-01', 'A02-01-01'], array_column($data['lines'], 'code'), 'urut jalur: zona B dulu');
        $this->assertSame(['8991001'], array_filter(array_column($data['lines'], 'barcode')));
        $this->assertEqualsCanonicalizing(['B01-01-01', 'A01-01-01'], collect($data['bins'][$this->kaos->id])->pluck('code')->all());

        // Picker mengambil KAOS-M dari A01 (scan bin lain): bin baris itu diganti dan tersimpan.
        [$kaosLine, $celanaLine] = $data['lines'];
        $this->postJson("/m/pick/{$order->id}", ['picks' => [
            ['item_id' => $kaosLine['item_id'], 'warehouse_location_id' => $this->a01->id, 'qty' => 2],
            ['item_id' => $celanaLine['item_id'], 'warehouse_location_id' => $celanaLine['location_id'], 'qty' => 1],
        ]])->assertOk()->assertJsonPath('order', $order->number);

        $order->refresh();
        $this->assertSame('picking', $order->status);
        $picks = $order->items()->with('picks')->get()->flatMap->picks->map(fn ($p) => [$p->warehouse_location_id, $p->qty])->all();
        $this->assertEqualsCanonicalizing([[$this->a01->id, 2], [$this->a02->id, 1]], $picks);

        // Dikirim ulang (sinyal putus): tidak gagal, hanya ditandai duplikat.
        $this->postJson("/m/pick/{$order->id}", ['picks' => [['item_id' => $kaosLine['item_id'], 'warehouse_location_id' => $this->a01->id, 'qty' => 2]]])
            ->assertOk()->assertJsonPath('duplicate', true);
        // Sudah bukan Dikonfirmasi: tidak bisa dimuat lagi sebagai daftar ambil.
        $this->getJson('/m/pick/lines?orders[]='.$order->id)->assertStatus(422);

        // Jumlah salah ditolak dengan pesan yang sama dengan halaman Picking web.
        $other = $this->order([[$this->celana, 1]], 'ORD-2');
        $this->postJson("/m/pick/{$other->id}", ['picks' => [['item_id' => $other->items[0]->id, 'warehouse_location_id' => $this->a02->id, 'qty' => 3]]])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Jumlah diambil untuk CELANA-L harus 1 (sekarang 3).']);
    }

    public function test_android_pick_requires_fulfill_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['mobile.access']);
        $this->actingAs($user)->get('/m/pick')->assertForbidden();
        $this->actingAs($user)->get('/m')->assertOk()->assertDontSee('Ambil Barang');
    }
}
