<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Courier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** API form Pesanan Baru / Edit, Picking, dan Atur Pengiriman untuk halaman Next.js (fase 5b). */
class ApiSalesOrderFormsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $bin;

    private ProductVariant $variant;

    private ProductVariant $other;

    private Bundle $bundle;

    private Courier $courier;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['frontend.enabled' => true, 'frontend.pages' => [
            'sales.orders.index' => '/pesanan', 'sales.orders.show' => '/pesanan/{order}', 'sales.orders.create' => '/pesanan/baru',
            'sales.orders.edit' => '/pesanan/{order}/edit', 'sales.orders.picking' => '/pesanan/{order}/picking', 'sales.orders.shipment' => '/pesanan/{order}/pengiriman',
        ]]);

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'address' => 'Jl. Gudang 1', 'city' => 'Jakarta', 'pic_name' => 'Rina', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->bin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->other = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);
        $this->bundle = Bundle::create(['sku' => 'PAKET-2', 'name' => 'Paket M+L', 'price' => 150000, 'is_active' => true]);
        $this->bundle->items()->createMany([
            ['product_variant_id' => $this->variant->id, 'qty' => 1],
            ['product_variant_id' => $this->other->id, 'qty' => 1],
        ]);
        $this->courier = Courier::firstOrCreate(['code' => 'JNE'], ['name' => 'JNE Express', 'is_active' => true]);

        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->variant->id, 'to_location_id' => $this->bin->id, 'qty' => 10],
            ['product_variant_id' => $this->other->id, 'to_location_id' => null, 'qty' => 5],
        ]);

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);
    }

    public function test_form_serves_options_for_sale_and_outbound(): void
    {
        $form = $this->getJson('/api/sales/orders/form')->assertOk()->json();
        $this->assertFalse($form['locked']);
        $this->assertSame(['sale', 'courier', 'unpaid', $this->warehouse->id], [$form['record']['kind'], $form['record']['delivery_type'], $form['record']['payment_status'], $form['record']['warehouse_id']]);
        $this->assertTrue($form['can_confirm']);
        $this->assertSame('/api/sales/orders', parse_url($form['urls']['save'], PHP_URL_PATH));
        $this->assertSame('/app/pesanan', $form['urls']['back']);
        $this->assertSame('Lainnya', end($form['options']['channels']));
        $refs = collect($form['options']['variants'])->pluck('ref')->all();
        $this->assertSame(["v:{$this->other->id}", "v:{$this->variant->id}", "b:{$this->bundle->id}"], $refs, 'barang urut SKU (KAOS-L dulu), paket di akhir');
        $this->assertEquals(150000, collect($form['options']['variants'])->firstWhere('ref', "b:{$this->bundle->id}")['price']);
        $this->assertStringStartsWith('SO', $form['number_example']);

        $outbound = $this->getJson('/api/sales/orders/form?kind=outbound')->assertOk()->json();
        $this->assertSame(['outbound', null], [$outbound['record']['kind'], $outbound['record']['payment_status']]);
        $this->assertStringStartsWith('BKM', $outbound['number_example']);
        $this->assertSame('/app/pesanan?kind=outbound', $outbound['urls']['back']);
    }

    public function test_store_update_and_confirm_via_api(): void
    {
        // Validasi 422 bentuk JSON per baris.
        $this->postJson('/api/sales/orders', ['warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'customer_name' => 'Budi', 'items' => [['product_variant_id' => '', 'bundle_id' => '', 'qty' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0.product_variant_id']);

        // Simpan draft lewat FormData (ResourceForm) dengan paket + barang biasa.
        $res = $this->post('/api/sales/orders', [
            'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'customer_name' => 'Budi', 'channel_name' => 'WhatsApp',
            'delivery_type' => 'courier', 'courier_id' => $this->courier->id, 'shipping_fee' => 10000, 'action' => 'draft',
            'items' => [
                ['product_variant_id' => $this->variant->id, 'bundle_id' => '', 'qty' => 2, 'price' => 75000],
                ['product_variant_id' => '', 'bundle_id' => $this->bundle->id, 'qty' => 1, 'price' => 150000],
            ],
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $order = SalesOrder::sole();
        $this->assertSame(['success', "/app/pesanan/{$order->id}", 'draft'], [$res['type'], $res['redirect'], $order->status]);
        $this->assertSame(1, $order->bundles()->count());
        $this->assertSame(3, $order->items()->count(), 'paket dipecah jadi isinya');

        // Form edit mengembalikan baris gabungan (barang lalu paket) dengan ref.
        $edit = $this->getJson("/api/sales/orders/{$order->id}/form")->assertOk()->json();
        $this->assertSame([["v:{$this->variant->id}", 2], ["b:{$this->bundle->id}", 1]], collect($edit['record']['items'])->map(fn ($i) => [$i['ref'], $i['qty']])->all());
        $this->assertSame("/app/pesanan/{$order->id}", $edit['urls']['back']);

        // Simpan & Konfirmasi: stok dicadangkan, redirect ke detail.
        $res = $this->put("/api/sales/orders/{$order->id}", [
            'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'customer_name' => 'Budi Santoso', 'delivery_type' => 'self_pickup', 'action' => 'confirm',
            'items' => [['product_variant_id' => $this->variant->id, 'bundle_id' => '', 'qty' => 2, 'price' => 75000]],
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $order->refresh();
        $this->assertSame(['success', 'confirmed', 'Budi Santoso', null], [$res['type'], $order->status, $order->customer_name, $order->courier_id]);
        $this->assertStringContainsString('dikonfirmasi', $res['message']);

        // Bukan draft: form edit terkunci, update ditolak.
        $this->getJson("/api/sales/orders/{$order->id}/form")->assertOk()->assertJson(['locked' => true, 'redirect' => "/app/pesanan/{$order->id}"]);
        $this->putJson("/api/sales/orders/{$order->id}", ['warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'customer_name' => 'X', 'items' => [['product_variant_id' => $this->variant->id, 'qty' => 1]]])->assertForbidden();
    }

    public function test_confirm_failure_keeps_draft_with_warning(): void
    {
        $res = $this->post('/api/sales/orders', [
            'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'customer_name' => 'Budi', 'action' => 'confirm',
            'items' => [['product_variant_id' => $this->other->id, 'bundle_id' => '', 'qty' => 99, 'price' => 0]],
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $order = SalesOrder::sole();
        $this->assertSame(['warning', 'draft'], [$res['type'], $order->status]);
        $this->assertStringContainsString('belum bisa dikonfirmasi', $res['message']);
        $this->assertStringContainsString('KAOS-L', $res['message'], 'alasan stok ikut di pesan');
    }

    public function test_picking_page_and_pick_via_api(): void
    {
        $order = $this->confirmedOrder([['product_variant_id' => $this->variant->id, 'bundle_id' => '', 'qty' => 3, 'price' => 1]]);

        $page = $this->getJson("/api/sales/orders/{$order->id}/picking")->assertOk()->json();
        $this->assertFalse($page['blocked']);
        $this->assertSame([], $page['shortage']);
        $item = $page['items'][0];
        $this->assertSame(['KAOS-M', 3, 'PCS', 0], [$item['sku'], $item['qty'], $item['unit'], $item['unbinned']]);
        $this->assertSame([(string) $this->bin->id, 3], [$item['rows'][0]['warehouse_location_id'], $item['rows'][0]['qty']], 'usulan bin otomatis');
        $this->assertSame('A01-01-01 (bebas 10)', $item['options'][0]['text']);
        $this->assertSame(route('inventory.transfers.index'), $page['urls']['transfers'], 'halaman transfer belum dipetakan di tes ini → route Blade');

        // Jumlah tidak pas → 422 dengan kunci picks.{item}.
        $this->postJson("/api/sales/orders/{$order->id}/pick", ['picks' => [$item['id'] => [['warehouse_location_id' => $this->bin->id, 'qty' => 2]]]])
            ->assertUnprocessable()->assertJsonValidationErrors(["picks.{$item['id']}"]);

        $res = $this->postJson("/api/sales/orders/{$order->id}/pick", ['picks' => [$item['id'] => [['warehouse_location_id' => $this->bin->id, 'qty' => 3]]]])->assertOk()->json();
        $this->assertSame(['success', "/app/pesanan/{$order->id}"], [$res['type'], $res['redirect']]);
        $this->assertSame('picking', $order->fresh()->status);

        // Sudah bukan Dikonfirmasi: halaman diblokir.
        $this->getJson("/api/sales/orders/{$order->id}/picking")->assertOk()->assertJson(['blocked' => true, 'redirect' => "/app/pesanan/{$order->id}"]);
    }

    public function test_manual_shipment_form_and_store_via_api(): void
    {
        $order = $this->confirmedOrder([['product_variant_id' => $this->variant->id, 'bundle_id' => '', 'qty' => 1, 'price' => 1]], ['courier_id' => $this->courier->id, 'shipping_address' => 'Jl. Merdeka 1']);

        $form = $this->getJson("/api/sales/orders/{$order->id}/shipment")->assertOk()->json();
        $this->assertFalse($form['blocked']);
        $this->assertSame([null, 'JNE Express', 'Jl. Merdeka 1'], [$form['order']['platform'], $form['order']['courier'], $form['order']['shipping_address']]);
        $this->assertSame(['pickup', 'dropoff'], collect($form['methods'])->pluck('value')->all());
        $this->assertSame('pickup', $form['default_method']);
        $this->assertSame('Jl. Gudang 1, Jakarta', $form['record']['pickup_address'], 'default alamat gudang');
        $this->assertNull($form['shopee']);

        $this->postJson("/api/sales/orders/{$order->id}/shipment", ['shipping_method' => 'dropoff'])->assertUnprocessable()->assertJsonValidationErrors(['dropoff_point']);

        $res = $this->post("/api/sales/orders/{$order->id}/shipment", ['shipping_method' => 'dropoff', 'dropoff_point' => 'Agen JNE Merdeka', 'courier_id' => $this->courier->id, 'tracking_number' => 'JNE123'], ['Accept' => 'application/json'])->assertOk()->json();
        $order->refresh();
        $this->assertSame(['success', "/app/pesanan/{$order->id}", 'dropoff', 'Agen JNE Merdeka', 'JNE123'], [$res['type'], $res['redirect'], $order->shipping_method, $order->dropoff_point, $order->tracking_number]);
        $this->assertNotNull($order->shipment_arranged_at);

        // Diambil pembeli: tidak ada pengaturan kirim.
        $order->update(['delivery_type' => 'self_pickup']);
        $this->getJson("/api/sales/orders/{$order->id}/shipment")->assertOk()->assertJson(['blocked' => true]);
    }

    public function test_shopee_shipment_form_and_pickup_via_api(): void
    {
        ShopeeSetting::create(['environment' => 'test', 'test_partner_id' => 1000001, 'test_partner_key' => 'rahasia-test']);
        $shop = ShopeeShop::create([
            'environment' => 'test', 'shop_id' => 555, 'shop_name' => 'Toko Uji', 'warehouse_id' => $this->warehouse->id,
            'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3),
        ]);
        $order = $this->confirmedOrder([['product_variant_id' => $this->variant->id, 'bundle_id' => '', 'qty' => 1, 'price' => 1]]);
        $order->update(['shopee_shop_id' => $shop->id, 'external_number' => 'S1', 'shopee_order_status' => 'READY_TO_SHIP', 'shopee_package_number' => 'PKG-S1', 'channel_name' => 'Shopee · Toko Uji', 'shopee_ship_by' => now()->addDays(2)]);

        Http::fake([
            '*/logistics/get_shipping_parameter*' => Http::response(['error' => '', 'response' => [
                'info_needed' => ['pickup' => ['address_id', 'pickup_time_id'], 'dropoff' => ['branch_id']],
                'pickup' => ['address_list' => [
                    ['address_id' => 2, 'city' => 'Jakarta', 'address' => 'Jl. Gudang 1', 'address_flag' => ['pickup_address'], 'time_slot_list' => [
                        ['date' => now()->addDay()->startOfDay()->getTimestamp(), 'time_text' => '09:00-12:00', 'pickup_time_id' => 'slot-b1'],
                        ['date' => now()->addDay()->startOfDay()->getTimestamp(), 'time_text' => '13:00-17:00', 'pickup_time_id' => 'slot-b2', 'flags' => ['recommended']],
                    ]],
                ]],
                'dropoff' => ['branch_list' => [['branch_id' => 77, 'city' => 'Jakarta', 'address' => 'SPX Hub Kemang']]],
            ]]),
            '*/logistics/ship_order*' => Http::response(['error' => '', 'response' => []]),
            '*/logistics/get_tracking_number*' => Http::response(['error' => '', 'response' => ['tracking_number' => 'SPXID777']]),
        ]);

        $form = $this->getJson("/api/sales/orders/{$order->id}/shipment")->assertOk()->json();
        $this->assertSame(['shopee', 'Shopee'], [$form['order']['platform'], $form['order']['platform_name']]);
        $this->assertSame('Kirim sebelum', substr($form['order']['ship_by']['label'], 0, 13));
        $this->assertSame(['pickup', 'dropoff'], collect($form['methods'])->pluck('value')->all());
        $this->assertNull($form['error']);
        $this->assertSame(['address_id', 'pickup_time_id'], $form['shopee']['pickup']['needs']);
        $this->assertSame(['2', ['pickup_address'], 2], [$form['shopee']['pickup']['addresses'][0]['address_id'], $form['shopee']['pickup']['addresses'][0]['flags'], count($form['shopee']['pickup']['addresses'][0]['slots'])]);
        $this->assertTrue($form['shopee']['pickup']['addresses'][0]['slots'][1]['recommended']);
        $this->assertSame([['value' => '77', 'label' => 'SPX Hub Kemang, Jakarta']], $form['shopee']['dropoff']['branches']);
        $this->assertNotNull($form['raw'], 'panel diagnosa untuk Super Admin');

        $res = $this->postJson("/api/sales/orders/{$order->id}/shipment", ['method' => 'pickup', 'address_id' => 2, 'pickup_time_id' => 'slot-b2'])->assertOk()->json();
        $this->assertSame(['success', "/app/pesanan/{$order->id}"], [$res['type'], $res['redirect']]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ship_order') && $r['pickup'] === ['address_id' => 2, 'pickup_time_id' => 'slot-b2']);
        $order->refresh();
        $this->assertSame(['pickup', 'SPXID777'], [$order->shipping_method, $order->tracking_number]);

        // Shopee tidak menerima pengaturan ulang: halaman diblokir.
        $this->getJson("/api/sales/orders/{$order->id}/shipment")->assertOk()->assertJson(['blocked' => true, 'message' => "Pengiriman {$order->number} sudah diatur di Shopee."]);
    }

    public function test_links_switch_to_next_pages_when_enabled(): void
    {
        $order = $this->confirmedOrder([['product_variant_id' => $this->variant->id, 'bundle_id' => '', 'qty' => 1, 'price' => 1]], ['courier_id' => $this->courier->id]);

        $list = $this->getJson('/api/sales/orders?status=confirmed')->assertOk()->json();
        $this->assertSame('/app/pesanan/baru', $list['urls']['create']);
        $this->assertSame("/app/pesanan/{$order->id}/pengiriman", $list['orders'][0]['actions']['shipment']['url']);

        $detail = $this->getJson("/api/sales/orders/{$order->id}")->assertOk()->json();
        $this->assertSame("/app/pesanan/{$order->id}/picking", $detail['actions']['next']['url']);
        $this->assertSame("/app/pesanan/{$order->id}/pengiriman", $detail['actions']['shipment']['url']);

        $res = $this->postJson("/api/sales/orders/{$order->id}/reopen")->assertOk()->json();
        $this->assertSame("/app/pesanan/{$order->id}/edit", $res['redirect']);
        $this->assertSame("/app/pesanan/{$order->id}/edit", $this->getJson("/api/sales/orders/{$order->id}")->json('actions.edit'));
    }

    /** Pesanan terkonfirmasi lewat API form (stok dicadangkan). */
    private function confirmedOrder(array $items, array $attributes = []): SalesOrder
    {
        $this->post('/api/sales/orders', [
            'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'customer_name' => 'Budi', 'delivery_type' => 'courier', 'action' => 'confirm', 'items' => $items, ...$attributes,
        ], ['Accept' => 'application/json'])->assertOk()->assertJson(['type' => 'success']);

        return SalesOrder::latest('id')->firstOrFail();
    }
}
