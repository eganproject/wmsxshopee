<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SavedFilter;
use App\Models\ShopeeShop;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API daftar Pesanan untuk frontend Next.js: hasilnya harus sama dengan halaman Blade /sales/orders. */
class ApiOrderListTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'is_active' => true]);
        app(StockService::class)->record(
            ['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => null, 'qty' => 10]],
        );

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    private function order(string $number, array $attributes = []): SalesOrder
    {
        $order = SalesOrder::create([
            'number' => $number, 'status' => 'confirmed', 'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(), 'customer_name' => 'Pembeli '.$number, 'delivery_type' => 'courier',
            'created_by' => auth()->id(),
        ]);
        $order->forceFill($attributes)->save();
        $order->items()->create(['product_variant_id' => $this->variant->id, 'qty' => 2, 'price' => 10000]);

        return $order;
    }

    public function test_list_mirrors_blade_filters_tabs_and_chips(): void
    {
        $shop = ShopeeShop::create(['environment' => 'test', 'shop_id' => 777, 'shop_name' => 'Toko Oranye', 'warehouse_id' => $this->warehouse->id, 'status' => 'connected']);
        $courier = Courier::firstOrCreate(['code' => 'JNE'], ['name' => 'JNE', 'is_active' => true]);
        $this->order('SO-A', ['channel_name' => 'Toko Oranye', 'shopee_shop_id' => $shop->id, 'shopee_order_status' => 'READY_TO_SHIP', 'tracking_number' => 'RESI-1', 'courier_id' => $courier->id]);
        $this->order('SO-B', ['channel_name' => 'Toko Oranye', 'shopee_shop_id' => $shop->id, 'shopee_order_status' => 'IN_CANCEL', 'status' => 'packed']);
        $this->order('SO-C', ['status' => 'draft']);
        $this->order('SO-OLD', ['order_date' => now()->subDays(45)->toDateString()]);

        $response = $this->getJson('/api/sales/orders')->assertOk();

        // Rentang 30 hari bawaan: SO-OLD tidak ikut; tab & jumlahnya sama dengan Blade.
        $this->assertTrue($response->json('default_dates'));
        $this->assertSame(['SO-C', 'SO-B', 'SO-A'], collect($response->json('orders'))->pluck('number')->sort()->values()->reverse()->values()->all());
        $tabs = collect($response->json('tabs'))->keyBy('key');
        $this->assertSame(3, $tabs['']['total']);
        $this->assertSame(2, $tabs['confirmed']['total'] + $tabs['packed']['total']);
        $this->assertSame(1, $tabs['draft']['total']);

        $marketplace = collect($response->json('marketplace.statuses'))->keyBy('key');
        $this->assertSame(1, $marketplace['to_ship']['total']);
        $this->assertTrue($marketplace['cancel_requested']['urgent']);
        $this->assertSame(1, $response->json('cancel_requests.total'));
        $this->assertSame('SO-B', $response->json('cancel_requests.items.0.number'));

        $this->assertSame([['name' => 'Toko Oranye', 'platform' => 'shopee']], $response->json('chips.shops'));
        $this->assertSame($courier->name, $response->json('chips.couriers.0.name'));
        $this->assertSame(1, $response->json('chips.couriers.0.count'));

        $row = collect($response->json('orders'))->firstWhere('number', 'SO-A');
        $this->assertSame('KAOS-M', $row['lines'][0]['sku']);
        $this->assertSame(2, $row['lines'][0]['qty']);
        $this->assertSame('shopee', $row['platform']);
        $this->assertSame('Perlu Dikirim', $row['marketplace']['label']);
        $this->assertSame('RESI-1', $row['courier']['tracking_number']);
        $this->assertTrue($row['bulk']['pick']);
        $this->assertTrue($row['bulk']['arrange']);
        $this->assertStringContainsString('/sales/orders/'.$row['id'], $row['actions']['show']);
        $this->assertStringContainsString('/api/sales/orders/'.$row['id'].'/history', $row['actions']['history']);

        // Filter sama dengan Blade: platform, pencarian banyak nomor, tab, semua tanggal.
        $this->assertSame(['SO-A', 'SO-B'], collect($this->getJson('/api/sales/orders?platform=shopee')->json('orders'))->pluck('number')->sort()->values()->all());
        $this->assertSame(['SO-A'], collect($this->getJson('/api/sales/orders?search_by=tracking&search='.urlencode("RESI-1\nRESI-9"))->json('orders'))->pluck('number')->all());
        $this->assertSame(['SO-A', 'SO-OLD'], collect($this->getJson('/api/sales/orders?status=confirmed&dates=all')->json('orders'))->pluck('number')->sort()->values()->all());
        $this->assertSame(4, $this->getJson('/api/sales/orders?dates=all')->json('pagination.total'));
        $this->assertSame(1, $this->getJson('/api/sales/orders?mp=cancel_requested')->json('pagination.total'));
        // Tautan lama ?status=picked diperlakukan sebagai picking.
        $this->assertSame(0, $this->getJson('/api/sales/orders?status=picked')->json('pagination.total'));

        // Riwayat & catatan pembeli dalam bentuk JSON.
        $this->getJson('/api/sales/orders/'.$row['id'].'/history')->assertOk()->assertJsonPath('order.number', 'SO-A')->assertJsonStructure(['logs']);
        $withNote = $this->order('SO-NOTE', ['notes' => 'Tolong bungkus kado']);
        $notes = $this->getJson('/api/sales/orders/buyer-notes?status=confirmed')->assertOk();
        $this->assertSame(1, $notes->json('total'));
        $this->assertSame('Tolong bungkus kado', $notes->json('orders.0.note'));
        $this->assertSame($withNote->number, $notes->json('orders.0.number'));
    }

    public function test_bulk_pick_and_qc_check_return_json_messages(): void
    {
        $confirmed = $this->order('SO-PICK');
        $draft = $this->order('SO-DRAFT', ['status' => 'draft']);
        $skipped = $this->order('SO-SKIP', ['status' => 'shipped', 'shipped_automatically' => true, 'shipped_at' => now()]);

        $pick = $this->postJson('/api/sales/orders/pick', ['orders' => [$confirmed->id, $draft->id]])->assertOk();
        $this->assertSame('success', $pick->json('type'));
        $this->assertStringContainsString('1 pesanan ditandai Sedang Diambil', $pick->json('message'));
        $this->assertStringContainsString('SO-DRAFT', $pick->json('message'));
        $this->assertSame('picking', $confirmed->fresh()->status);

        $this->postJson('/api/sales/orders/pick', ['orders' => []])->assertStatus(422);

        $qc = $this->postJson('/api/sales/orders/qc-skip-check', ['orders' => [$skipped->id, $confirmed->id], 'qc_skip_note' => 'SPX Instant, barang sesuai'])->assertOk();
        $this->assertSame('success', $qc->json('type'));
        $this->assertNotNull($skipped->fresh()->qc_skip_checked_at);
        $this->assertSame('SPX Instant, barang sesuai', $skipped->fresh()->qc_skip_note);

        // Halaman Blade tetap bekerja lewat jalur lama (guard bawaan dikembalikan setelah request sanctum).
        auth()->shouldUse('web');
        $this->from('/sales/orders')->post('/sales/orders/pick', ['orders' => [$confirmed->id]])
            ->assertRedirect('/sales/orders')->assertSessionHas('info');
    }

    public function test_saved_filters_api_is_private_per_user(): void
    {
        $this->order('SO-SAVE', ['channel_name' => 'Toko Biru']);

        $this->postJson('/api/sales/orders/saved-filters', ['name' => 'Toko Biru', 'query' => ['channel' => 'Toko Biru', 'sort' => 'deadline', 'page' => '3', 'foo' => 'bar']])
            ->assertOk()->assertJsonPath('query', ['channel' => 'Toko Biru', 'sort' => 'deadline']);
        $this->postJson('/api/sales/orders/saved-filters', ['name' => 'Kosong', 'query' => ['page' => '2']])->assertStatus(422);

        $saved = SavedFilter::sole();
        $list = $this->getJson('/api/sales/orders?channel=Toko+Biru&sort=deadline')->assertOk();
        $this->assertTrue($list->json('saved_filters.0.active'));
        $this->assertSame('Toko Biru', $list->json('saved_filters.0.name'));

        $other = User::factory()->create(['is_active' => true]);
        $other->assignRole('Super Admin');
        $this->actingAs($other)->getJson('/api/sales/orders')->assertOk()->assertJsonCount(0, 'saved_filters');
        $this->actingAs($other)->deleteJson('/api/sales/orders/saved-filters/'.$saved->id)->assertNotFound();

        $this->actingAs(User::where('username', 'superadmin')->first())->deleteJson('/api/sales/orders/saved-filters/'.$saved->id)->assertOk();
        $this->assertSame(0, SavedFilter::count());
    }

    public function test_list_requires_sales_view_and_limited_user_sees_no_bulk_actions(): void
    {
        $this->order('SO-X');

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('sales.view');
        $response = $this->actingAs($viewer)->getJson('/api/sales/orders')->assertOk();
        $this->assertFalse($response->json('can.fulfill'));
        $this->assertNull($response->json('orders.0.actions.edit'));
        $this->assertNull($response->json('orders.0.actions.resync'));

        $this->actingAs($viewer)->postJson('/api/sales/orders/pick', ['orders' => [1]])->assertForbidden();

        $nobody = User::factory()->create(['is_active' => true]);
        $this->actingAs($nobody)->getJson('/api/sales/orders')->assertForbidden();
    }
}
