<?php

namespace Tests\Feature;

use App\Jobs\RunMarketplaceTask;
use App\Models\ActivityLog;
use App\Models\Bundle;
use App\Models\Courier;
use App\Models\MarketplaceStockHold;
use App\Models\MarketplaceWebhookEvent;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AlertService;
use App\Services\MarketplaceOrderRelink;
use App\Services\SalesOrderService;
use App\Services\Shopee\ShopeeCatalog;
use App\Services\Shopee\ShopeeException;
use App\Services\Shopee\ShopeeOrderSync;
use App\Services\Shopee\ShopeeStockSync;
use App\Services\Shopee\ShopeeSync;
use App\Services\StockService;
use App\Services\WarehouseSupply;
use App\Support\BackgroundTasks;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ShopeeSyncTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ShopeeShop $shop;

    private ProductVariant $kaosM;

    private ProductVariant $kaosL;

    private Bundle $bundle;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        ShopeeSetting::create(['environment' => 'test', 'test_partner_id' => 1000001, 'test_partner_key' => 'rahasia-test']);

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'is_active' => true]);
        $this->kaosL = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);
        $this->bundle = Bundle::create(['sku' => 'PAKET-2', 'name' => 'Paket M+L', 'price' => 1, 'is_active' => true]);
        $this->bundle->items()->createMany([
            ['product_variant_id' => $this->kaosM->id, 'qty' => 1],
            ['product_variant_id' => $this->kaosL->id, 'qty' => 1],
        ]);

        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->kaosM->id, 'to_location_id' => null, 'qty' => 10],
            ['product_variant_id' => $this->kaosL->id, 'to_location_id' => null, 'qty' => 4],
        ]);

        $this->shop = ShopeeShop::create([
            'stock_push' => true,
            'environment' => 'test', 'shop_id' => 555, 'shop_name' => 'Toko Uji', 'warehouse_id' => $this->warehouse->id,
            'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3),
        ]);
        $this->shop->mappings()->createMany([
            ['item_id' => 11, 'model_id' => 101, 'shopee_sku' => 'KAOS-M', 'product_variant_id' => $this->kaosM->id],
            ['item_id' => 11, 'model_id' => 102, 'shopee_sku' => 'KAOS-L', 'product_variant_id' => $this->kaosL->id],
            ['item_id' => 22, 'model_id' => 0, 'shopee_sku' => 'PAKET-2', 'bundle_id' => $this->bundle->id],
        ]);
    }

    /** @return array<string, mixed> */
    private function order(string $sn, string $status, array $items, array $extra = []): array
    {
        return [
            'order_sn' => $sn, 'order_status' => $status, 'create_time' => now()->getTimestamp(),
            'buyer_username' => 'budi', 'recipient_address' => ['name' => 'Budi', 'phone' => '0812', 'full_address' => 'Jl. Merdeka 1, Bandung'],
            'shipping_carrier' => 'SPX Standard', 'package_list' => [['package_number' => 'PKG-'.$sn]],
            'item_list' => $items, ...$extra,
        ];
    }

    private function line(int $itemId, int $modelId, int $qty, string $sku = ''): array
    {
        return ['item_id' => $itemId, 'model_id' => $modelId, 'model_sku' => $sku, 'item_name' => 'Kaos', 'model_name' => '', 'model_quantity_purchased' => $qty, 'model_discounted_price' => 75000];
    }

    /** @param list<array<string, mixed>> $orders */
    private function fakeOrders(array $orders, array $more = []): void
    {
        Http::fake([
            '*/order/get_order_list*' => Http::response(['error' => '', 'response' => ['order_list' => array_map(fn ($o) => ['order_sn' => $o['order_sn']], $orders), 'more' => false]]),
            '*/order/get_order_detail*' => Http::response(['error' => '', 'response' => ['order_list' => $orders]]),
            '*/logistics/get_tracking_number*' => Http::response(['error' => '', 'response' => ['tracking_number' => 'SPXID001']]),
            ...$more,
            '*/payment/get_escrow_detail*' => Http::response(['error' => '', 'response' => ['order_income' => $this->income(129000)]]),
        ]);
    }

    /** @return array<string, mixed> */
    private function income(int $escrow): array
    {
        return [
            'escrow_amount' => $escrow, 'original_price' => 150000, 'seller_discount' => 10000, 'voucher_from_seller' => 5000,
            'shopee_discount' => 3000, 'voucher_from_shopee' => 2000, 'commission_fee' => 6750, 'service_fee' => 4500,
            'seller_transaction_fee' => 2750, 'buyer_paid_shipping_fee' => 12000, 'actual_shipping_fee' => 12000, 'shopee_shipping_rebate' => 0,
            'items' => [['item_id' => 11, 'item_name' => 'Kaos Polos', 'model_sku' => 'KAOS-M', 'model_name' => 'M', 'quantity_purchased' => 2,
                'original_price' => 150000, 'discounted_price' => 140000, 'discount_from_voucher_seller' => 5000]],
        ];
    }

    private function available(ProductVariant $variant): int
    {
        return app(SalesOrderService::class)->availability($this->warehouse->id, [$variant->id])[$variant->id]['available'];
    }

    public function test_ready_to_ship_orders_are_created_and_reserve_stock(): void
    {
        $this->fakeOrders([
            $this->order('A1', 'READY_TO_SHIP', [$this->line(11, 101, 2), $this->line(22, 0, 1)]),
            $this->order('A2', 'UNPAID', [$this->line(11, 101, 1)]),
            $this->order('A3', 'COMPLETED', [$this->line(11, 101, 1)]),
        ]);

        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'A1')->firstOrFail();
        $this->assertSame(['confirmed', $this->shop->id, 'READY_TO_SHIP', 'Shopee · Toko Uji', 'Budi'], [$order->status, $order->shopee_shop_id, $order->shopee_order_status, $order->channel_name, $order->customer_name]);
        $this->assertSame(Courier::where('code', 'SPX')->value('id'), $order->courier_id);
        $this->assertCount(1, $order->bundles);
        $this->assertSame(10 - 3, $this->available($this->kaosM));
        $this->assertSame(4 - 1, $this->available($this->kaosL));
        $this->assertNull($order->shopee_package_number, 'Pesanan yang tidak dipecah tidak menyimpan package_number.');
        $this->assertSame(1, SalesOrder::count(), 'Pesanan belum bayar / sudah selesai tidak dibuat.');
        $this->assertNotNull($this->shop->fresh()->orders_synced_until);

        // Sinkron ulang tidak menggandakan pesanan.
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->assertSame(1, SalesOrder::count());
    }

    /** Satu pesanan yang error tidak menahan pesanan lain; pesanan itu dicoba lagi di sinkron berikutnya. */
    public function test_one_broken_order_does_not_stop_the_shop_sync(): void
    {
        $broken = $this->order('BAD', 'READY_TO_SHIP', [['model_id' => 101, 'model_quantity_purchased' => 1]]);
        $good = $this->order('OK1', 'READY_TO_SHIP', [$this->line(11, 101, 1)]);
        $fixed = $this->order('BAD', 'READY_TO_SHIP', [$this->line(11, 101, 1)]);
        $this->fakeOrders([$broken, $good], [
            // Sinkron 1: BAD rusak. Sinkron 2: percobaan ulang BAD, lalu jendela biasa.
            '*/order/get_order_detail*' => Http::sequence()
                ->push(['error' => '', 'response' => ['order_list' => [$broken, $good]]])
                ->push(['error' => '', 'response' => ['order_list' => [$fixed]]])
                ->push(['error' => '', 'response' => ['order_list' => [$fixed, $good]]]),
        ]);

        $stats = app(ShopeeOrderSync::class)->sync($this->shop);

        $this->assertSame([1, 1], [$stats['created'], $stats['failed']]);
        $this->assertSame('confirmed', SalesOrder::where('external_number', 'OK1')->value('status'));
        $this->assertNotNull($this->shop->fresh()->orders_synced_until);
        $this->assertSame(['BAD'], Cache::get("shopee:order-retry:{$this->shop->id}"));
        $this->assertStringContainsString('1 gagal', ShopeeSync::summary(['orders' => $stats]));

        // Sinkron berikutnya mencoba BAD lagi lebih dulu; yang sudah beres tidak dobel.
        $stats = app(ShopeeOrderSync::class)->sync($this->shop->fresh());

        $this->assertSame(0, $stats['failed']);
        $this->assertSame('confirmed', SalesOrder::where('external_number', 'BAD')->value('status'));
        $this->assertSame(2, SalesOrder::count());
        $this->assertNull(Cache::get("shopee:order-retry:{$this->shop->id}"));
    }

    public function test_retry_list_survives_an_api_error_mid_sync(): void
    {
        $key = "shopee:order-retry:{$this->shop->id}";
        Cache::forever($key, ['BAD']);
        $this->fakeOrders([], [
            '*/order/get_order_detail*' => Http::response(['error' => 'error_auth', 'message' => 'Token kedaluwarsa']),
        ]);

        try {
            app(ShopeeOrderSync::class)->sync($this->shop);
            $this->fail('Error API seharusnya diteruskan.');
        } catch (ShopeeException) {
        }

        // Pesanan yang menunggu coba-ulang tidak hilang karena error API.
        $this->assertSame(['BAD'], Cache::get($key));
    }

    public function test_split_order_keeps_its_package_number(): void
    {
        $this->fakeOrders([
            $this->order('A9', 'READY_TO_SHIP', [$this->line(11, 101, 1)], ['split_up' => true, 'package_list' => [['package_number' => 'PKG-A9-1'], ['package_number' => 'PKG-A9-2']]]),
        ]);

        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $this->assertSame('PKG-A9-1', SalesOrder::where('external_number', 'A9')->value('shopee_package_number'));
    }

    public function test_income_breakdown_is_stored_and_finalised_when_completed(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->fakeOrders([$this->order('I1', 'READY_TO_SHIP', [$this->line(11, 101, 2)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'I1')->firstOrFail();
        $this->assertSame('129000.00', $order->shopee_escrow_amount);
        $this->assertFalse($order->shopee_income_final);
        $this->assertSame(6750, $order->shopee_income['commission_fee']);

        $this->get("/sales/orders/{$order->id}")->assertOk()
            ->assertSee('Rincian Pendapatan Shopee')->assertSee('Biaya administrasi')->assertSee('Voucher toko')
            ->assertSee('Rp 129.000')->assertSee('Perkiraan')->assertSee('Voucher Shopee');

        // Sinkron berikutnya tidak memanggil escrow lagi sampai pesanan Selesai.
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        Http::assertSentCount(5);

        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            '*/order/get_order_list*' => Http::response(['error' => '', 'response' => ['order_list' => [['order_sn' => 'I1']], 'more' => false]]),
            '*/order/get_order_detail*' => Http::response(['error' => '', 'response' => ['order_list' => [$this->order('I1', 'COMPLETED', [$this->line(11, 101, 2)])]]]),
            '*/payment/get_escrow_detail*' => Http::response(['error' => '', 'response' => ['order_income' => $this->income(127500)]]),
            '*/logistics/get_tracking_number*' => Http::response(['error' => '', 'response' => ['tracking_number' => 'SPXID002']]),
        ]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order->refresh();
        $this->assertTrue($order->shopee_income_final);
        $this->assertSame('127500.00', $order->shopee_escrow_amount);
        $this->get("/sales/orders/{$order->id}")->assertSee('Final')->assertDontSee('Perkiraan');
    }

    public function test_income_is_only_visible_with_permission(): void
    {
        $this->fakeOrders([$this->order('J1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $order = SalesOrder::where('external_number', 'J1')->firstOrFail();

        $staff = User::factory()->create(['username' => 'admin2', 'is_active' => true]);
        $staff->assignRole('Admin');
        $this->actingAs($staff);

        $this->get("/sales/orders/{$order->id}")->assertOk()->assertDontSee('Rincian Pendapatan Shopee')->assertDontSee('Rp 129.000');
        $header = $this->xlsxHeader('/sales/orders?export=xlsx');
        $this->assertNotContains('Dana Diterima Shopee', $header);
        $this->assertArrayNotHasKey('shopee_escrow_amount', $order->toArray());

        $staff->givePermissionTo('sales.income');
        $this->actingAs($staff->fresh());
        $this->get("/sales/orders/{$order->id}")->assertSee('Rincian Pendapatan Shopee')->assertSee('Rp 129.000');
        $this->assertContains('Dana Diterima Shopee', $this->xlsxHeader('/sales/orders?export=xlsx'));
    }

    /** @return list<mixed> */
    private function xlsxHeader(string $url): array
    {
        $reader = new Reader;
        $reader->open($this->get($url)->assertOk()->getFile()->getPathname());
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $header = $row->toArray();
                break 2;
            }
        }
        $reader->close();

        return $header ?? [];
    }

    public function test_unmapped_sku_keeps_order_as_draft_until_mapped(): void
    {
        $this->fakeOrders([$this->order('B1', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'TOPI-X')])]);

        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'B1')->firstOrFail();
        $this->assertSame('draft', $order->status);
        $this->assertStringContainsString('TOPI-X', $order->shopee_sync_error);
        $mapping = $this->shop->mappings()->where('item_id', 33)->firstOrFail();
        $this->assertFalse($mapping->isMapped(), 'Item baru didaftarkan ke tabel pemetaan.');

        $mapping->update(['product_variant_id' => $this->kaosL->id]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order->refresh();
        $this->assertSame('confirmed', $order->status);
        $this->assertNull($order->shopee_sync_error);
        $this->assertSame(1, SalesOrder::count());
    }

    public function test_unmapped_order_is_linked_when_product_with_same_sku_is_added(): void
    {
        $this->fakeOrders([$this->order('B2', 'READY_TO_SHIP', [$this->line(33, 301, 2, 'TOPI-X'), $this->line(11, 101, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'B2')->firstOrFail();
        $this->assertSame('draft', $order->status);
        $this->assertSame(['TOPI-X'], $order->unmapped_skus);

        // Produk dengan SKU yang sama dibuat di Optima: pesanan terhubung di akhir request.
        $topi = Product::create(['sku' => 'TOPI', 'name' => 'Topi', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => false, 'is_active' => true])
            ->variants()->create(['sku' => 'TOPI-X', 'name' => 'Topi', 'is_active' => true]);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $topi->id, 'to_location_id' => null, 'qty' => 5],
        ]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->app->terminate();

        $order->refresh();
        $this->assertSame('confirmed', $order->status);
        $this->assertNull($order->shopee_sync_error);
        $this->assertSame($topi->id, $this->shop->mappings()->where('item_id', 33)->value('product_variant_id'));
        $this->assertSame(2, (int) $order->items->firstWhere('product_variant_id', $topi->id)->qty);
        $this->assertSame(1, SalesOrder::count());
    }

    public function test_unmapped_draft_still_reserves_stock_of_its_mapped_lines(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        // KAOS-L stok 4: B4 (SKU TOPI-X belum dipetakan) memesan 3, B5 memesan 2.
        $this->fakeOrders([
            $this->order('B4', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'TOPI-X'), $this->line(11, 102, 3)]),
            $this->order('B5', 'READY_TO_SHIP', [$this->line(11, 102, 2)]),
        ]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $b4 = SalesOrder::where('external_number', 'B4')->firstOrFail();
        $b5 = SalesOrder::where('external_number', 'B5')->firstOrFail();
        $this->assertSame('draft', $b4->status);
        $this->assertSame(['TOPI-X'], $b4->unmapped_skus);
        $this->assertSame('draft', $b5->status, 'Stok KAOS-L sudah ditahan draft B4, jadi B5 tertahan stok.');
        $this->assertTrue(SalesOrder::stockHeld()->whereKey($b5->id)->exists());

        $level = app(SalesOrderService::class)->availability($this->warehouse->id, [$this->kaosL->id])[$this->kaosL->id];
        $this->assertSame(['on_hand' => 4, 'reserved' => 3, 'available' => 1], $level);
        $this->assertSame(1, app(WarehouseSupply::class)->sellable($this->warehouse->id, [$this->kaosL->id])[$this->kaosL->id]['pushable']);

        $alerts = app(AlertService::class)->groups(User::where('username', 'superadmin')->first());
        $this->assertSame(['B4'], $alerts['unmapped_orders']['items']->pluck('external_number')->all());
        $this->get('/notifications')->assertOk()->assertSee('Pesanan dengan SKU belum dipetakan')->assertSee('TOPI-X');
        $this->get('/sales/orders?shopee=unmapped')->assertOk()->assertSee($b4->number)->assertDontSee($b5->number);

        // Setelah dipetakan, B4 dikonfirmasi tanpa terhalang cadangannya sendiri.
        $this->shop->mappings()->where('item_id', 33)->firstOrFail()->update(['product_variant_id' => $this->kaosM->id]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->app->terminate();

        $this->assertSame('confirmed', $b4->refresh()->status);
        $this->assertSame('draft', $b5->refresh()->status);
    }

    public function test_cancelling_unmapped_draft_releases_its_stock(): void
    {
        $this->fakeOrders([$this->order('B6', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'TOPI-X'), $this->line(11, 102, 4)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->assertSame(0, app(SalesOrderService::class)->availability($this->warehouse->id, [$this->kaosL->id])[$this->kaosL->id]['available']);

        $this->resync([$this->order('B6', 'CANCELLED', [$this->line(33, 301, 1, 'TOPI-X'), $this->line(11, 102, 4)])]);

        $this->assertSame('cancelled', SalesOrder::where('external_number', 'B6')->value('status'));
        $this->assertSame(4, app(SalesOrderService::class)->availability($this->warehouse->id, [$this->kaosL->id])[$this->kaosL->id]['available']);
    }

    public function test_new_sku_or_mapping_schedules_relink_but_unrelated_edits_do_not(): void
    {
        $relink = $this->mock(MarketplaceOrderRelink::class);
        $relink->shouldReceive('queue')->times(3);

        $this->kaosM->update(['name' => 'M (ganti nama)']); // tanpa ganti SKU: tidak dijadwalkan
        $this->kaosM->update(['sku' => 'KAOS-M2']);
        Bundle::create(['sku' => 'PAKET-3', 'name' => 'Paket 3', 'price' => 1, 'is_active' => true]);
        $this->shop->mappings()->create(['item_id' => 44, 'model_id' => 0, 'shopee_sku' => 'X']); // belum dipetakan
        $this->shop->mappings()->where('item_id', 44)->first()->update(['product_variant_id' => $this->kaosL->id]);
    }

    public function test_resync_button_links_order_after_mapping(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->fakeOrders([$this->order('B3', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'TOPI-Y')])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'B3')->firstOrFail();
        $this->get("/sales/orders/{$order->id}")->assertOk()->assertSee('Sinkronkan ulang')->assertSee('Buka Pemetaan SKU');

        $this->post("/sales/orders/{$order->id}/resync")->assertSessionHas('error', fn ($m) => str_contains($m, 'masih draft') && str_contains($m, 'TOPI-Y'));

        $this->shop->mappings()->where('item_id', 33)->firstOrFail()->updateQuietly(['product_variant_id' => $this->kaosL->id]);
        $this->post("/sales/orders/{$order->id}/resync")->assertSessionHas('success');

        $this->assertSame('confirmed', $order->refresh()->status);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'get_order_detail') && str_contains($r['order_sn_list'], 'B3'));
    }

    public function test_unmapped_sku_can_be_resolved_from_the_order_page(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->fakeOrders([$this->order('B6', 'READY_TO_SHIP', [[...$this->line(33, 301, 2, 'KAOSL'), 'item_name' => 'Kaos Polos', 'model_name' => 'L']])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $order = SalesOrder::where('external_number', 'B6')->firstOrFail();
        $mapping = $this->shop->mappings()->where('item_id', 33)->firstOrFail();

        $this->get('/sales/orders?status=draft')->assertOk()->assertSee('SKU belum terhubung')->assertSee('#sku-mapping', false);
        $this->get("/sales/orders/{$order->id}")->assertOk()
            ->assertSee('SKU Shopee belum terhubung')
            ->assertSee('variant:'.$this->kaosL->id, false) // saran produk mirip
            ->assertSee('Buat produk baru dengan SKU KAOSL');

        $this->post("/sales/orders/{$order->id}/map-sku", ['mapping_id' => $mapping->id, 'target' => 'variant:'.$this->kaosL->id])
            ->assertRedirect("/sales/orders/{$order->id}")
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'KAOSL dipetakan') && str_contains($m, '1 pesanan'));

        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertSame($this->kaosL->id, $mapping->refresh()->product_variant_id);
        $this->get("/sales/orders/{$order->id}")->assertDontSee('SKU Shopee belum terhubung');
    }

    public function test_new_product_from_order_page_is_prefilled_and_links_the_order(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->fakeOrders([$this->order('B7', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'mur1')])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $order = SalesOrder::where('external_number', 'B7')->firstOrFail();

        $this->get("/master/products/create?sku=mur1&name=Mur+Baut&return_order={$order->id}")->assertOk()
            ->assertSee('value="MUR1"', false)->assertSee('Mur Baut')->assertSee($order->number);

        $this->post('/master/products', [
            'sku' => 'MUR1', 'name' => 'Mur Baut', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => '0', 'is_active' => '1',
            'variants' => [['sku' => '', 'name' => '']], 'return_order' => $order->id,
        ])->assertSessionHasNoErrors()->assertRedirect("/sales/orders/{$order->id}");

        $order->refresh();
        $this->assertNull($order->unmapped_skus, 'SKU terhubung ke produk baru.');
        $this->assertStringContainsString('MUR1 tidak cukup', (string) $order->shopee_sync_error); // stok belum ada
    }

    public function test_map_sku_from_order_requires_mapping_permission_and_same_shop(): void
    {
        $this->fakeOrders([$this->order('B8', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'TOPI-Q')])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $order = SalesOrder::where('external_number', 'B8')->firstOrFail();
        $mapping = $this->shop->mappings()->where('item_id', 33)->firstOrFail();

        $staff = User::factory()->create(['username' => 'staf', 'is_active' => true]);
        $staff->assignRole('Staff Gudang');
        $staff->warehouses()->sync([$this->warehouse->id]);
        $this->actingAs($staff)->post("/sales/orders/{$order->id}/map-sku", ['mapping_id' => $mapping->id, 'target' => 'variant:'.$this->kaosL->id])->assertForbidden();

        $other = ShopeeShop::create(['environment' => 'test', 'shop_id' => 556, 'shop_name' => 'Lain', 'status' => 'connected']);
        $foreign = $other->mappings()->create(['item_id' => 99, 'model_id' => 0, 'shopee_sku' => 'X']);
        $this->actingAs(User::where('username', 'superadmin')->first())
            ->post("/sales/orders/{$order->id}/map-sku", ['mapping_id' => $foreign->id, 'target' => 'variant:'.$this->kaosL->id])->assertNotFound();
        $this->assertFalse($mapping->refresh()->isMapped());
    }

    public function test_resync_falls_back_to_saved_items_when_shopee_is_unreachable(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->fakeOrders([$this->order('B4', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'TOPI-Z')])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $order = SalesOrder::where('external_number', 'B4')->firstOrFail();

        $this->shop->mappings()->where('item_id', 33)->firstOrFail()->updateQuietly(['product_variant_id' => $this->kaosM->id]);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['error' => 'error_server', 'message' => 'Sedang gangguan'], 500)]);

        $this->post("/sales/orders/{$order->id}/resync")->assertSessionHas('success');
        $this->assertSame('confirmed', $order->refresh()->status);
    }

    public function test_manually_edited_draft_is_not_relinked_automatically(): void
    {
        $this->fakeOrders([$this->order('B5', 'READY_TO_SHIP', [$this->line(33, 301, 1, 'TOPI-W')])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $order = SalesOrder::where('external_number', 'B5')->firstOrFail();
        $this->assertNotNull($order->unmapped_skus);

        $order->update(['unmapped_skus' => null]); // seperti setelah disimpan dari form Edit
        $this->shop->mappings()->where('item_id', 33)->firstOrFail()->update(['product_variant_id' => $this->kaosL->id]);
        $this->app->terminate();

        $this->assertSame('draft', $order->refresh()->status);
    }

    public function test_short_stock_keeps_draft_with_reason(): void
    {
        $this->fakeOrders([$this->order('C1', 'READY_TO_SHIP', [$this->line(11, 102, 9)])]);

        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'C1')->firstOrFail();
        $this->assertSame('draft', $order->status);
        $this->assertStringContainsString('KAOS-L tidak cukup', $order->shopee_sync_error);
    }

    public function test_cancelled_in_shopee_releases_reservation_and_tracking_is_fetched(): void
    {
        $this->fakeOrders([$this->order('D1', 'READY_TO_SHIP', [$this->line(11, 101, 2)]), $this->order('D2', 'READY_TO_SHIP', [$this->line(11, 101, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->assertSame(7, $this->available($this->kaosM));

        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->fakeOrders([
            $this->order('D1', 'CANCELLED', [$this->line(11, 101, 2)], ['cancel_reason' => 'BUYER_REQUEST']),
            $this->order('D2', 'PROCESSED', [$this->line(11, 101, 1)]),
        ]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $d1 = SalesOrder::where('external_number', 'D1')->first();
        $this->assertSame('cancelled', $d1->status);
        $this->assertStringContainsString('BUYER_REQUEST', $d1->cancel_reason);
        $this->assertSame(9, $this->available($this->kaosM));
        $this->assertSame('SPXID001', SalesOrder::where('external_number', 'D2')->value('tracking_number'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'get_tracking_number') && $r['order_sn'] === 'D2' && ! isset($r['package_number']));
    }

    /** Batal disetujui setelah paket dikemas: alasan batal mengingatkan gudang membongkar paket. */
    public function test_cancel_after_packing_reminds_to_unpack_and_restock(): void
    {
        $this->fakeOrders([$this->order('D3', 'READY_TO_SHIP', [$this->line(11, 101, 2)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        SalesOrder::where('external_number', 'D3')->update(['status' => 'packed', 'packed_at' => now()]);

        $this->resync([$this->order('D3', 'IN_CANCEL', [$this->line(11, 101, 2)])]);
        $this->assertTrue(SalesOrder::where('external_number', 'D3')->first()->cancelRequested());

        $this->resync([$this->order('D3', 'CANCELLED', [$this->line(11, 101, 2)], ['cancel_reason' => 'BUYER_REQUEST'])]);

        $order = SalesOrder::where('external_number', 'D3')->first();
        $this->assertSame('cancelled', $order->status);
        $this->assertStringContainsString('BUYER_REQUEST', $order->cancel_reason);
        $this->assertStringContainsString('bongkar paket dan kembalikan barang ke bin asal', $order->cancel_reason);
    }

    private function resync(array $orders): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->fakeOrders($orders);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
    }

    public function test_shipped_in_shopee_ships_order_automatically_and_takes_stock_out(): void
    {
        $this->fakeOrders([$this->order('E1', 'READY_TO_SHIP', [$this->line(11, 101, 2)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->assertSame(8, $this->available($this->kaosM));

        $this->resync([$this->order('E1', 'SHIPPED', [$this->line(11, 101, 2)])]);

        $order = SalesOrder::where('external_number', 'E1')->firstOrFail();
        $this->assertSame('shipped', $order->status);
        $this->assertTrue($order->shipped_automatically);
        $this->assertNotNull($order->shopee_shipped_at);
        $this->assertNotNull($order->stock_movement_id);
        $this->assertNull($order->shopee_sync_error);
        $this->assertSame(8, $this->available($this->kaosM));
        $this->assertSame(8, (int) Stock::where('product_variant_id', $this->kaosM->id)->sum('qty'), 'Stok fisik berkurang 2.');

        // Sinkron berikutnya (Selesai) tidak mengirim dua kali.
        $this->resync([$this->order('E1', 'COMPLETED', [$this->line(11, 101, 2)])]);
        $this->assertSame(1, StockMovement::where('reference', $order->number)->count());
        $this->assertSame('COMPLETED', $order->fresh()->shopee_order_status);
    }

    /** @return array<string, int> stok yang akan dikirim ke Shopee per SKU */
    private function pushLevels(): array
    {
        $mappings = $this->shop->mappings()->get();
        $level = app(ShopeeStockSync::class)->levels($this->shop, $mappings);

        return $mappings->mapWithKeys(fn ($row) => [$row->shopee_sku => $level($row)])->all();
    }

    public function test_unpaid_order_holds_pushed_stock_until_paid_or_cancelled(): void
    {
        // Belum bayar: belum jadi pesanan Optima, stok gudang tetap, tapi stok kirim ke marketplace dikurangi.
        $this->fakeOrders([$this->order('U1', 'UNPAID', [$this->line(11, 101, 3), $this->line(22, 0, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $this->assertSame(0, SalesOrder::count());
        $this->assertSame(10, $this->available($this->kaosM));
        $this->assertSame(['KAOS-M' => 6, 'KAOS-L' => 3, 'PAKET-2' => 3], $this->pushLevels());
        $this->assertSame(2, MarketplaceStockHold::count());
        $admin = User::where('email', 'superadmin@wms.local')->firstOrFail();
        $this->actingAs($admin)->get(route('marketplace.products'))->assertOk()->assertSee('belum bayar 4');

        // Sinkron ulang tanpa perubahan tidak menggandakan cadangan.
        $this->resync([$this->order('U1', 'UNPAID', [$this->line(11, 101, 3), $this->line(22, 0, 1)])]);
        $this->assertSame(['KAOS-M' => 6, 'KAOS-L' => 3, 'PAKET-2' => 3], $this->pushLevels());

        // Dibayar: cadangan sementara lepas, berganti cadangan pesanan Optima (angka kirim sama).
        $this->resync([$this->order('U1', 'READY_TO_SHIP', [$this->line(11, 101, 3), $this->line(22, 0, 1)])]);
        $this->assertSame(0, MarketplaceStockHold::count());
        $this->assertSame('confirmed', SalesOrder::where('external_number', 'U1')->value('status'));
        $this->assertSame(['KAOS-M' => 6, 'KAOS-L' => 3, 'PAKET-2' => 3], $this->pushLevels());

        // Pesanan belum bayar lain dibatalkan: cadangan lepas tanpa membuat pesanan.
        $this->resync([$this->order('U2', 'UNPAID', [$this->line(11, 102, 2)])]);
        $this->assertSame(1, $this->pushLevels()['KAOS-L']);
        $this->resync([$this->order('U2', 'CANCELLED', [$this->line(11, 102, 2)])]);
        $this->assertSame(3, $this->pushLevels()['KAOS-L']);
        $this->assertNull(SalesOrder::where('external_number', 'U2')->first());
    }

    public function test_unpaid_hold_does_not_block_paid_orders_and_expires(): void
    {
        $this->fakeOrders([$this->order('U3', 'UNPAID', [$this->line(11, 102, 4)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->assertSame(0, $this->pushLevels()['KAOS-L']);

        // Pesanan yang sudah dibayar tetap dikonfirmasi walau stoknya sedang ditahan pesanan belum bayar.
        $this->resync([$this->order('P1', 'READY_TO_SHIP', [$this->line(11, 102, 2)])]);
        $this->assertSame('confirmed', SalesOrder::where('external_number', 'P1')->value('status'));
        $this->assertSame(0, $this->pushLevels()['KAOS-L']);

        // Status batal tidak pernah sampai: cadangan lepas sendiri setelah batas waktunya.
        $this->travel((int) config('marketplace.unpaid_hold_hours') + 1)->hours();
        $this->assertSame(2, $this->pushLevels()['KAOS-L']);
        $this->artisan('model:prune', ['--model' => [MarketplaceStockHold::class]])->assertSuccessful();
        $this->travel(25)->hours();
        $this->artisan('model:prune', ['--model' => [MarketplaceStockHold::class]])->assertSuccessful();
        $this->assertSame(0, MarketplaceStockHold::count());
    }

    public function test_order_shipped_automatically_is_flagged_as_skipped_qc_until_checked(): void
    {
        $this->fakeOrders([$this->order('Q1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->resync([$this->order('Q1', 'SHIPPED', [$this->line(11, 101, 1)])]);

        $order = SalesOrder::where('external_number', 'Q1')->firstOrFail();
        $this->assertTrue($order->needsQcSkipCheck());
        $this->assertSame([$order->id], SalesOrder::qcSkipped('unchecked')->pluck('id')->all());

        $admin = User::where('email', 'superadmin@wms.local')->firstOrFail();
        $this->assertSame(1, app(AlertService::class)->groups($admin)['qc_skipped']['count']);
        $this->actingAs($admin)->get(route('sales.orders.index', ['qc' => 'unchecked']))
            ->assertOk()->assertSee($order->number)->assertSee('Terlewat QC, belum dicek');
        $this->actingAs($admin)->get(route('sales.orders.show', $order))
            ->assertOk()->assertSee('Terlewat QC kemas dan serah terima')->assertSee('Tandai Sudah Dicek');
        // Ditonjolkan di tab Dikirim (banner + badge di baris), tidak di tab lain.
        $this->actingAs($admin)->get(route('sales.orders.index', ['status' => 'shipped']))->assertOk()
            ->assertSee('data-testid="qc-skip-banner"', false)->assertSee('1 pesanan terlewat QC dan belum dicek.')
            ->assertSee('data-testid="qc-skip-badge"', false);
        $this->actingAs($admin)->get(route('sales.orders.index', ['status' => 'packed']))->assertOk()
            ->assertDontSee('data-testid="qc-skip-banner"', false);

        $this->actingAs($admin)->post(route('sales.orders.qc-skip-check', $order), ['qc_skip_note' => 'Barang & bin sesuai'])
            ->assertRedirect();

        $order->refresh();
        $this->assertFalse($order->needsQcSkipCheck());
        $this->assertSame($admin->id, $order->qc_skip_checked_by);
        $this->assertSame('Barang & bin sesuai', $order->qc_skip_note);
        $this->assertSame([], SalesOrder::qcSkipped('unchecked')->pluck('id')->all());
        $this->assertSame(0, app(AlertService::class)->groups($admin)['qc_skipped']['count']);
        $log = ActivityLog::where('subject_type', $order->getMorphClass())->where('subject_id', $order->id)->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringContainsString('Barang & bin sesuai', json_encode($log->properties, JSON_UNESCAPED_UNICODE));
        $this->actingAs($admin)->get(route('sales.orders.show', $order))->assertOk()->assertSee('Sudah dicek oleh');
        $this->actingAs($admin)->get(route('sales.orders.index', ['status' => 'shipped']))->assertOk()
            ->assertDontSee('data-testid="qc-skip-banner"', false)->assertDontSee('data-testid="qc-skip-badge"', false)
            ->assertDontSee('Terlewat QC · sudah dicek'); // tanda lama hanya tampil lewat filter
        $this->actingAs($admin)->get(route('sales.orders.index', ['qc' => 'checked']))->assertOk()
            ->assertSee($order->number)->assertSee('Terlewat QC · sudah dicek');

        // Dua kali tidak bisa; pesanan yang lewat proses gudang biasa juga tidak.
        $this->actingAs($admin)->post(route('sales.orders.qc-skip-check', $order))->assertSessionHasErrors('order');
    }

    public function test_skipped_qc_orders_can_be_checked_in_bulk_from_the_order_list(): void
    {
        $this->fakeOrders([
            $this->order('B1', 'READY_TO_SHIP', [$this->line(11, 101, 1)]),
            $this->order('B2', 'READY_TO_SHIP', [$this->line(11, 101, 1)]),
            $this->order('B3', 'READY_TO_SHIP', [$this->line(11, 101, 1)]),
        ]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->resync([
            $this->order('B1', 'SHIPPED', [$this->line(11, 101, 1)]),
            $this->order('B2', 'SHIPPED', [$this->line(11, 101, 1)]),
            $this->order('B3', 'READY_TO_SHIP', [$this->line(11, 101, 1)]),
        ]);

        [$b1, $b2, $b3] = ['B1', 'B2', 'B3'];
        $orders = SalesOrder::whereIn('external_number', [$b1, $b2, $b3])->get()->keyBy('external_number');
        $this->assertSame(2, SalesOrder::qcSkipped('unchecked')->count());

        $admin = User::where('email', 'superadmin@wms.local')->firstOrFail();
        $this->actingAs($admin)->get(route('sales.orders.index', ['status' => 'shipped']))->assertOk()
            ->assertSee('data-testid="qc-skip-bulk"', false);

        $this->actingAs($admin)
            ->post(route('sales.orders.qc-skip-check.bulk'), ['orders' => [$orders[$b1]->id, $orders[$b2]->id, $orders[$b3]->id, 999999], 'qc_skip_note' => 'SPX Instant, barang & bin sesuai'])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '2 pesanan ditandai sudah dicek.')
                && str_contains($m, '1 pesanan dilewati') && str_contains($m, '1 pesanan tidak ditemukan.'));

        $this->assertSame(0, SalesOrder::qcSkipped('unchecked')->count());
        foreach ([$b1, $b2] as $sn) {
            $order = $orders[$sn]->fresh();
            $this->assertSame($admin->id, $order->qc_skip_checked_by);
            $this->assertSame('SPX Instant, barang & bin sesuai', $order->qc_skip_note);
        }
        $this->assertNull($orders[$b3]->fresh()->qc_skip_checked_at);
        $this->assertSame(0, app(AlertService::class)->groups($admin)['qc_skipped']['count']);

        // Sekali lagi: semuanya dilewati, tidak ada yang ditimpa.
        $this->actingAs($admin)->post(route('sales.orders.qc-skip-check.bulk'), ['orders' => [$orders[$b1]->id]])
            ->assertRedirect()->assertSessionHas('info');

        // Staff Gudang tanpa izin sales.skip_scan tidak bisa.
        $staff = User::factory()->create(['username' => 'staf-qc', 'is_active' => true]);
        $staff->assignRole('Staff Gudang');
        $this->actingAs($staff)->post(route('sales.orders.qc-skip-check.bulk'), ['orders' => [$orders[$b1]->id]])->assertForbidden();
    }

    public function test_qc_skip_check_rejects_orders_shipped_through_the_warehouse(): void
    {
        $this->fakeOrders([$this->order('Q2', 'PROCESSED', [$this->line(11, 101, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'Q2')->firstOrFail();
        $service = app(SalesOrderService::class);
        $service->pick($order, $service->suggestPicks($order));
        $service->pack($order);
        $service->ship($order, [], null);

        $admin = User::where('email', 'superadmin@wms.local')->firstOrFail();
        $this->assertFalse($order->refresh()->skippedQc());
        $this->actingAs($admin)->post(route('sales.orders.qc-skip-check', $order))->assertSessionHasErrors('order');
        $this->assertNull($order->refresh()->qc_skip_checked_at);
    }

    public function test_handed_over_order_is_flagged_until_courier_scan_reaches_shopee(): void
    {
        $this->fakeOrders([$this->order('F1', 'PROCESSED', [$this->line(11, 101, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        $order = SalesOrder::where('external_number', 'F1')->firstOrFail();
        $service = app(SalesOrderService::class);
        $service->pick($order, $service->suggestPicks($order));
        $service->pack($order);
        $service->ship($order, [], null);
        SalesOrder::whereKey($order->id)->update(['shipped_at' => now()->subHours(30)]);

        $order->refresh();
        $this->assertTrue($order->awaitingCourierScan());
        $this->assertTrue($order->courierScanOverdue());
        $this->assertSame([$order->id], SalesOrder::shopeeFilter('courier_overdue')->pluck('id')->all());

        $admin = User::where('email', 'superadmin@wms.local')->firstOrFail();
        $this->actingAs($admin)->get(route('sales.orders.index', ['shopee' => 'courier_pending']))
            ->assertOk()->assertSee('Belum discan kurir')->assertSee($order->number);
        $this->assertSame(1, app(AlertService::class)->groups($admin)['courier_pending']['count']);

        $this->resync([$this->order('F1', 'SHIPPED', [$this->line(11, 101, 1)])]);

        $order->refresh();
        $this->assertFalse($order->awaitingCourierScan());
        $this->assertNotNull($order->shopee_shipped_at);
        $this->assertFalse($order->shipped_automatically);
        $this->actingAs($admin)->get(route('sales.orders.index'))->assertOk()->assertSee('Diterima kurir')->assertSee('Dalam Pengiriman');
    }

    public function test_marketplace_status_is_unified_and_mismatches_are_flagged(): void
    {
        $this->fakeOrders([
            $this->order('M1', 'READY_TO_SHIP', [$this->line(11, 101, 1)]),
            $this->order('M2', 'READY_TO_SHIP', [$this->line(11, 101, 1)]),
            $this->order('M3', 'READY_TO_SHIP', [$this->line(11, 101, 1)]),
        ]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();

        // Simulasi status Shopee berubah tanpa gudang ikut berubah.
        SalesOrder::where('external_number', 'M2')->update(['shopee_order_status' => 'IN_CANCEL']);
        SalesOrder::where('external_number', 'M3')->update(['shopee_order_status' => 'SHIPPED']);
        [$m1, $m2, $m3] = ['M1', 'M2', 'M3'];
        $orders = SalesOrder::all()->keyBy('external_number');

        $this->assertSame('to_ship', $orders[$m1]->marketplaceStatus());
        $this->assertNull($orders[$m1]->syncIssue());
        $this->assertSame('cancel_requested', $orders[$m2]->marketplaceStatus());
        $this->assertSame('Pembeli minta batal: jangan diproses dulu', $orders[$m2]->syncIssue());
        $this->assertSame('in_transit', $orders[$m3]->marketplaceStatus());
        $this->assertSame('Sudah dikirim di Shopee, belum di gudang', $orders[$m3]->syncIssue());

        $this->assertEqualsCanonicalizing([$orders[$m2]->id, $orders[$m3]->id], SalesOrder::outOfSync()->pluck('id')->all());
        $this->assertSame([$orders[$m1]->id], SalesOrder::whereMarketplaceStatus('to_ship')->pluck('id')->all());

        // Kode TikTok dipetakan ke label yang sama; pengajuan batal TikTok diutamakan.
        $this->assertSame('to_ship', SalesOrder::marketplaceStatusKey(null, 'AWAITING_SHIPMENT'));
        $this->assertSame('awaiting_courier', SalesOrder::marketplaceStatusKey(null, 'AWAITING_COLLECTION'));
        $this->assertSame('cancel_requested', SalesOrder::marketplaceStatusKey(null, 'AWAITING_SHIPMENT', true));
        $this->assertSame('cancelled', SalesOrder::marketplaceStatusKey(null, 'CANCELLED', true));

        $admin = User::where('email', 'superadmin@wms.local')->firstOrFail();
        $this->actingAs($admin)->get(route('sales.orders.index', ['mp' => 'out_of_sync']))->assertOk()
            ->assertSee('Status Marketplace')->assertSee('Pembeli minta batal: jangan diproses dulu')
            ->assertSee($orders[$m2]->number)->assertSee($orders[$m3]->number)->assertDontSee($orders[$m1]->number);
        $this->actingAs($admin)->get(route('sales.orders.index', ['mp' => 'to_ship']))->assertOk()
            ->assertSee($orders[$m1]->number)->assertSee('READY_TO_SHIP')
            // M2 tetap muncul di banner "Pembeli minta batal", tapi tidak di daftar.
            ->assertViewHas('orders', fn ($page) => $page->getCollection()->pluck('id')->all() === [$orders[$m1]->id]);
    }

    public function test_shipped_in_shopee_without_stock_is_flagged(): void
    {
        $this->fakeOrders([$this->order('G1', 'READY_TO_SHIP', [$this->line(11, 102, 9)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $this->assertSame('draft', SalesOrder::where('external_number', 'G1')->value('status'));

        $this->resync([$this->order('G1', 'SHIPPED', [$this->line(11, 102, 9)])]);

        $order = SalesOrder::where('external_number', 'G1')->firstOrFail();
        $this->assertSame('draft', $order->status);
        $this->assertTrue($order->shopeeAhead());
        $this->assertStringContainsString('Sudah dikirim di Shopee', $order->shopee_sync_error);
        $this->assertSame([$order->id], SalesOrder::shopeeFilter('shopee_ahead')->pluck('id')->all());
    }

    public function test_stock_push_sends_available_stock_including_bundles(): void
    {
        // Pesanan terkonfirmasi mencadangkan 3 KAOS-M.
        $this->fakeOrders([$this->order('E1', 'READY_TO_SHIP', [$this->line(11, 101, 3)])], [
            '*/product/update_stock*' => Http::response(['error' => '', 'response' => ['success_list' => [], 'failure_list' => []]]),
        ]);

        $this->artisan('shopee:sync --only=orders --only=stock')->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'update_stock') && $r['item_id'] === 11
            && $r['stock_list'] === [
                ['model_id' => 101, 'seller_stock' => [['stock' => 7]]],
                ['model_id' => 102, 'seller_stock' => [['stock' => 4]]],
            ]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'update_stock') && $r['item_id'] === 22
            && $r['stock_list'] === [['model_id' => 0, 'seller_stock' => [['stock' => 4]]]]);
        $this->assertNotNull($this->shop->fresh()->stock_pushed_at);
        $this->assertSame([7, 4, 4], $this->shop->mappings()->orderBy('id')->pluck('stock_pushed')->all());
        $this->assertSame(0, $this->shop->mappings()->whereNotNull('stock_error')->count());
    }

    public function test_stock_push_switched_off_leaves_marketplace_stock_alone(): void
    {
        Http::fake(['*/product/update_stock*' => Http::response(['error' => '', 'response' => ['success_list' => [], 'failure_list' => []]])]);
        $this->actingAs(User::where('username', 'superadmin')->first());

        // Matikan kirim stok dari daftar toko: gudang tetap.
        $this->put("/shopee/shops/{$this->shop->id}", ['warehouse_id' => $this->warehouse->id, 'is_active' => 1])->assertSessionHas('success');
        $this->assertFalse($this->shop->fresh()->stock_push);
        $this->assertSame($this->warehouse->id, $this->shop->fresh()->warehouse_id);

        $this->artisan('marketplace:push-stock --all')->assertSuccessful();
        $this->assertTrue(app(ShopeeStockSync::class)->push($this->shop->fresh())['disabled']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'update_stock'));
        $this->assertSame(0, $this->shop->mappings()->whereNotNull('stock_pushed')->count());

        // Nyalakan lagi: stok terkirim.
        $this->put("/shopee/shops/{$this->shop->id}", ['warehouse_id' => $this->warehouse->id, 'is_active' => 1, 'stock_push' => 1]);
        $this->assertTrue($this->shop->fresh()->stock_push);
        $this->artisan('marketplace:push-stock --all')->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'update_stock'));
    }

    public function test_stock_push_records_rejected_models_per_sku(): void
    {
        Http::fake([
            '*/product/update_stock*' => Http::sequence()
                ->push(['error' => '', 'response' => ['success_list' => [['model_id' => 101]], 'failure_list' => [['model_id' => 102, 'failed_reason' => 'Model sudah dihapus']]]])
                ->push(['error' => 'error_auth', 'message' => 'Item dibekukan'], 200),
        ]);

        app(ShopeeStockSync::class)->push($this->shop);

        $rows = $this->shop->mappings()->get()->keyBy('model_id');
        $this->assertSame(10, $rows[101]->stock_pushed);
        $this->assertNull($rows[101]->stock_error);
        $this->assertNull($rows[102]->stock_pushed);
        $this->assertSame('Model sudah dihapus', $rows[102]->stock_error);
        $this->assertNotNull($rows[0]->stock_error);
    }

    public function test_product_status_page_lists_linked_and_unlinked_skus(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $kaosXl = $this->kaosM->product->variants()->create(['sku' => 'KAOS-XL', 'name' => 'XL', 'is_active' => true]);
        $this->shop->mappings()->where('model_id', 102)->update(['stock_error' => 'Model sudah dihapus']);
        $this->shop->mappings()->where('model_id', 101)->update(['stock_pushed' => 7, 'stock_pushed_at' => now()]);

        $this->get('/shopee/products')->assertRedirect(route('marketplace.products', ['platform' => 'shopee']));
        $this->get('/marketplace/products')->assertOk()
            ->assertSee('KAOS-M')->assertSee('KAOS-XL')->assertSee('Toko Uji')
            ->assertSeeText('Stok dikirim 7')->assertSee('Model sudah dihapus');

        $this->get('/marketplace/products?status=unlinked')->assertOk()->assertSee('KAOS-XL');
        $unlinked = $this->get('/marketplace/products?status=unlinked')->viewData('rows')->pluck('sku')->all();
        $this->assertSame(['KAOS-XL'], $unlinked);
        $this->assertSame(['KAOS-L', 'KAOS-M'], $this->get('/marketplace/products?status=linked')->viewData('rows')->pluck('sku')->all());
        $this->assertSame(['KAOS-L'], $this->get('/marketplace/products?status=error')->viewData('rows')->pluck('sku')->all());
        $this->assertSame(['PAKET-2'], $this->get('/marketplace/products?type=bundle&status=linked')->viewData('rows')->pluck('sku')->all());

        // Toko lain belum punya pemetaan apa pun: semua SKU belum terhubung di toko itu.
        $other = ShopeeShop::create(['environment' => 'test', 'shop_id' => 777, 'shop_name' => 'Toko Dua', 'warehouse_id' => $this->warehouse->id, 'status' => 'connected']);
        $this->assertSame(['KAOS-L', 'KAOS-M', 'KAOS-XL'], $this->get("/marketplace/products?shop=shopee-{$other->id}&status=unlinked")->viewData('rows')->pluck('sku')->all());
        $this->assertNotNull($kaosXl);

        $this->get('/marketplace/products?export=xlsx')->assertOk()->assertDownload();
    }

    public function test_return_is_pulled_as_draft_for_shipped_order(): void
    {
        $order = SalesOrder::create([
            'number' => 'SO2610-900', 'status' => 'shipped', 'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(),
            'channel_name' => 'Shopee · Toko Uji', 'external_number' => 'F1', 'shopee_shop_id' => $this->shop->id, 'customer_name' => 'Budi',
        ]);
        app(SalesOrderService::class)->fillLines($order, [['product_variant_id' => $this->kaosM->id, 'qty' => 2, 'price' => 1, 'notes' => null]], [['bundle_id' => $this->bundle->id, 'qty' => 1, 'price' => 1, 'notes' => null]]);

        Http::fake(['*/returns/get_return_list*' => Http::response(['error' => '', 'response' => ['more' => false, 'return' => [
            ['return_sn' => 'R1', 'order_sn' => 'F1', 'status' => 'REQUESTED', 'reason' => 'ITEM_DAMAGED', 'create_time' => now()->getTimestamp(), 'tracking_number' => 'RTN01', 'user' => ['username' => 'budi'],
                'item' => [['item_id' => 11, 'model_id' => 101, 'amount' => 1], ['item_id' => 22, 'model_id' => 0, 'amount' => 1]]],
            ['return_sn' => 'R2', 'order_sn' => 'F1', 'status' => 'REQUESTED', 'needs_logistics' => false, 'item' => [['item_id' => 11, 'model_id' => 101, 'amount' => 1]]],
            ['return_sn' => 'R3', 'order_sn' => 'TIDAK-ADA', 'status' => 'REQUESTED', 'item' => [['item_id' => 11, 'model_id' => 101, 'amount' => 1]]],
        ]]])]);

        $this->artisan('shopee:sync --only=returns')->assertSuccessful();

        $return = SalesReturn::with('items')->sole();
        $this->assertSame(['draft', $order->id, 'R1', 'RTN01', 'REQUESTED'], [$return->status, $return->sales_order_id, $return->external_return_number, $return->tracking_number, $return->shopee_return_status]);
        $this->assertSame([[$this->kaosM->id, 1, 'damaged'], [$this->kaosM->id, 1, 'damaged'], [$this->kaosL->id, 1, 'damaged']],
            $return->items->sortBy('id')->map(fn ($i) => [$i->product_variant_id, $i->qty_received, $i->reason])->values()->all());

        // Retur yang belum selesai diperbarui lewat get_return_detail (status lama ikut berubah).
        $this->travel(2)->hours();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*/returns/get_return_list*' => Http::response(['error' => '', 'response' => ['more' => false, 'return' => []]])]);
        Http::fake(['*/returns/get_return_detail*' => Http::response(['error' => '', 'response' => ['return_sn' => 'R1', 'status' => 'CANCELLED', 'tracking_number' => 'RTN01']])]);
        $this->artisan('shopee:sync --only=returns')->assertSuccessful();
        $this->assertSame(1, SalesReturn::count());
        $this->assertSame('CANCELLED', $return->fresh()->shopee_return_status);
    }

    public function test_auto_return_skips_quantity_already_returned_manually(): void
    {
        $order = SalesOrder::create([
            'number' => 'SO2610-901', 'status' => 'shipped', 'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(),
            'channel_name' => 'Shopee · Toko Uji', 'external_number' => 'F2', 'shopee_shop_id' => $this->shop->id, 'customer_name' => 'Budi',
        ]);
        app(SalesOrderService::class)->fillLines($order, [['product_variant_id' => $this->kaosM->id, 'qty' => 3, 'price' => 1, 'notes' => null]], []);
        $line = $order->items()->sole();

        // Gudang sudah menerima 2 dari 3 lewat retur manual sebelum Shopee mengirim data returnya.
        $manual = SalesReturn::create(['number' => 'RT-MANUAL', 'status' => 'received', 'source' => 'order', 'sales_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(), 'sender_name' => 'Budi']);
        $manual->items()->create(['sales_order_item_id' => $line->id, 'product_variant_id' => $this->kaosM->id, 'qty_good' => 2, 'reason' => 'changed_mind']);

        Http::fake(['*/returns/get_return_list*' => Http::response(['error' => '', 'response' => ['more' => false, 'return' => [
            ['return_sn' => 'R10', 'order_sn' => 'F2', 'status' => 'REQUESTED', 'reason' => 'ITEM_DAMAGED', 'item' => [['item_id' => 11, 'model_id' => 101, 'amount' => 3]]],
        ]]])]);

        $this->artisan('shopee:sync --only=returns')->assertSuccessful();

        // Hanya sisa 1 yang masuk draft, bukan 3.
        $auto = SalesReturn::where('external_return_number', 'R10')->with('items')->sole();
        $this->assertSame([1], $auto->items->pluck('qty_received')->all());

        // Bila semua sudah diretur, tidak ada draft baru.
        $manual->items()->update(['qty_good' => 3]);
        $auto->items()->delete();
        $auto->delete();
        $this->artisan('shopee:sync --only=returns')->assertSuccessful();
        $this->assertFalse(SalesReturn::where('external_return_number', 'R10')->exists());
    }

    public function test_webhook_verifies_signature_and_syncs_order(): void
    {
        $this->fakeOrders([$this->order('G1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])]);
        $body = json_encode(['shop_id' => 555, 'code' => 3, 'timestamp' => now()->getTimestamp(), 'data' => ['ordersn' => 'G1', 'status' => 'READY_TO_SHIP']]);
        $url = route('shopee.webhook');

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'palsu'], $body)->assertOk();
        $this->assertSame(0, SalesOrder::count());

        $signature = hash_hmac('sha256', $url.'|'.$body, 'rahasia-test');
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => $signature], $body)->assertOk();
        $this->assertSame('confirmed', SalesOrder::where('external_number', 'G1')->value('status'));

        $tracking = json_encode(['shop_id' => 555, 'code' => 4, 'data' => ['ordersn' => 'G1', 'tracking_no' => 'JNT123', 'package_number' => 'PKG-G1']]);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => hash_hmac('sha256', $url.'|'.$tracking, 'rahasia-test')], $tracking)->assertOk();
        $this->assertSame('JNT123', SalesOrder::where('external_number', 'G1')->value('tracking_number'));
    }

    public function test_webhook_accepts_live_push_partner_key_and_records_rejections(): void
    {
        $this->fakeOrders([$this->order('P1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])]);
        ShopeeSetting::current()->update(['test_push_key' => 'kunci-push']);
        $body = json_encode(['shop_id' => 555, 'code' => 3, 'timestamp' => now()->getTimestamp(), 'data' => ['ordersn' => 'P1', 'status' => 'READY_TO_SHIP']]);
        $url = route('shopee.webhook');

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'palsu'], $body)->assertOk();
        $this->assertStringContainsString('tanda tangan tidak cocok', ShopeeSetting::current()->last_push_result);
        $this->assertSame(0, SalesOrder::count());

        // Shopee menandatangani URL https yang didaftarkan walau Laravel melihat http.
        $signature = hash_hmac('sha256', preg_replace('#^http://#', 'https://', $url).'|'.$body, 'kunci-push');
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => $signature], $body)->assertOk();
        $this->assertSame('confirmed', SalesOrder::where('external_number', 'P1')->value('status'));
        $this->assertStringStartsWith('Push diterima', ShopeeSetting::current()->last_push_result);

        $other = json_encode(['shop_id' => 999, 'code' => 3, 'data' => ['ordersn' => 'X']]);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'x'], $other)->assertOk();
        $this->assertStringContainsString('#999 belum terhubung', ShopeeSetting::current()->last_push_result);
        $this->assertStringContainsString('tidak cocok', ShopeeSetting::current()->last_push_result);

        $signed = hash_hmac('sha256', $url.'|'.$other, 'kunci-push');
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => $signed], $other)->assertOk();
        $this->assertStringContainsString('sudah cocok', ShopeeSetting::current()->last_push_result);
    }

    public function test_webhook_is_stored_deduplicated_and_kept_when_processing_fails(): void
    {
        $this->fakeOrders([$this->order('W1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])]);
        $url = route('shopee.webhook');
        $send = function (array $payload) use ($url) {
            $body = json_encode($payload);

            return $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => hash_hmac('sha256', $url.'|'.$body, 'rahasia-test')], $body);
        };
        $push = ['shop_id' => 555, 'code' => 3, 'timestamp' => 1700000000, 'data' => ['ordersn' => 'W1', 'status' => 'READY_TO_SHIP']];

        $send($push)->assertOk();
        $send($push)->assertOk();

        $event = MarketplaceWebhookEvent::sole();
        $this->assertSame(['shopee', '555', $this->shop->id, 3, 'W1', 'processed', 1], [$event->platform, $event->shop_id, $event->shop_ref, $event->event_type, $event->order_id, $event->status, $event->attempts]);
        $this->assertSame(1, SalesOrder::where('external_number', 'W1')->count());

        // Shopee sedang error: push tetap diterima (200) dan tersimpan sebagai gagal beserta alasannya.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*/order/get_order_detail*' => Http::response(['error' => 'error_server', 'message' => 'Sistem sibuk'])]);
        $send([...$push, 'timestamp' => 1700000100, 'data' => ['ordersn' => 'W2']])->assertOk();

        $failed = MarketplaceWebhookEvent::where('order_id', 'W2')->sole();
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('Sistem sibuk', $failed->error);
    }

    public function test_same_marketplace_order_cannot_be_stored_twice(): void
    {
        $this->fakeOrders([$this->order('U1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])]);
        $this->artisan('shopee:sync --only=orders')->assertSuccessful();
        $order = SalesOrder::where('external_number', 'U1')->sole();

        $this->expectException(QueryException::class);
        SalesOrder::create([...$order->only(['warehouse_id', 'order_date', 'channel_name', 'shopee_shop_id', 'external_number']), 'number' => 'SO-DOBEL', 'status' => 'draft']);
    }

    public function test_stock_push_sends_only_changed_skus_and_runs_after_stock_changes(): void
    {
        Http::fake(['*/product/update_stock*' => Http::response(['error' => '', 'response' => []])]);

        $this->artisan('marketplace:push-stock')->assertSuccessful();
        Http::assertSentCount(2);

        // Tidak ada yang berubah: tidak ada panggilan ke Shopee.
        $this->artisan('marketplace:push-stock')->assertSuccessful();
        Http::assertSentCount(2);

        // Stok berubah: kirim otomatis lewat antrean, hanya SKU yang terdampak.
        config(['marketplace.instant_stock_push' => true]);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->kaosL->id, 'to_location_id' => null, 'qty' => 3],
        ]);

        Http::assertSentCount(4);
        Http::assertSent(fn (Request $r) => $r['item_id'] === 11 && $r['stock_list'] === [['model_id' => 102, 'seller_stock' => [['stock' => 7]]]]);
        Http::assertSent(fn (Request $r) => $r['item_id'] === 22 && $r['stock_list'] === [['model_id' => 0, 'seller_stock' => [['stock' => 7]]]]);

        // --all tetap mengirim semua SKU.
        $this->artisan('marketplace:push-stock --all')->assertSuccessful();
        Http::assertSentCount(6);
    }

    public function test_deauthorization_push_marks_shop_after_confirming(): void
    {
        Http::fake(['*/api/v2/shop/get_shop_info*' => Http::response(['error' => 'error_auth', 'message' => 'Invalid access_token'])]);
        $url = route('shopee.webhook');
        $body = json_encode(['code' => 2, 'timestamp' => now()->getTimestamp(), 'data' => ['shop_id' => 555, 'partner_id' => 1000001]]);

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => hash_hmac('sha256', $url.'|'.$body, 'rahasia-test')], $body)->assertOk();

        $this->assertSame('expired', $this->shop->fresh()->status);
        $this->assertStringContainsString('dicabut', $this->shop->fresh()->last_error);
    }

    public function test_stock_push_splits_items_with_many_models(): void
    {
        $this->shop->mappings()->delete();
        foreach (range(1, 60) as $i) {
            $this->shop->mappings()->create(['item_id' => 99, 'model_id' => 1000 + $i, 'shopee_sku' => 'X'.$i, 'product_variant_id' => $this->kaosM->id]);
        }
        Http::fake(['*/product/update_stock*' => Http::response(['error' => '', 'response' => []])]);

        $this->artisan('shopee:sync --only=stock')->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => count($r['stock_list']) === 50);
        Http::assertSent(fn ($r) => count($r['stock_list']) === 10);
    }

    public function test_sync_buttons_run_in_queue_and_report_back(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        Queue::fake();

        // Tombol tidak menunggu API Shopee (504 di nginx), cukup masuk antrean.
        $this->post("/shopee/shops/{$this->shop->id}/sync")->assertSessionHas('success', fn ($m) => str_contains($m, 'latar belakang'));
        $this->post("/shopee/shops/{$this->shop->id}/mappings/pull")->assertSessionHas('success');
        Queue::assertPushed(RunMarketplaceTask::class, 2);
        Http::assertNothingSent();

        // Tombol yang sama ditekan lagi sebelum selesai: tidak dobel.
        $this->post("/shopee/shops/{$this->shop->id}/sync")->assertSessionHas('warning');
        Queue::assertPushed(RunMarketplaceTask::class, 2);

        // Selama berjalan, halaman menampilkan pil status dan endpoint melaporkannya.
        $this->get('/dashboard')->assertOk()->assertSee('Sinkron berjalan', false);
        $this->getJson('/marketplace/background-tasks')->assertOk()->assertJsonCount(2, 'running')->assertJsonCount(0, 'finished');

        // Job selesai / mati di tengah jalan: hasilnya dilaporkan sekali, lalu boleh ditekan lagi.
        BackgroundTasks::finish(auth()->id(), RunMarketplaceTask::key('orders', 'shopee', $this->shop->id), true, 'Pesanan: 1 baru.');
        (new RunMarketplaceTask('pull', 'shopee', $this->shop->id, auth()->id()))->failed(null);
        $this->getJson('/marketplace/background-tasks')->assertOk()->assertJsonCount(0, 'running')
            ->assertJsonPath('finished.0.type', 'success')->assertJsonPath('finished.1.type', 'error');
        $this->getJson('/marketplace/background-tasks')->assertJsonCount(0, 'finished');
        $this->post("/shopee/shops/{$this->shop->id}/sync")->assertSessionHas('success');
    }

    public function test_sync_button_and_order_page(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->fakeOrders([$this->order('H1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])], [
            '*/returns/get_return_list*' => Http::response(['error' => '', 'response' => ['more' => false, 'return' => []]]),
            '*/product/update_stock*' => Http::response(['error' => '', 'response' => []]),
        ]);

        $this->post("/shopee/shops/{$this->shop->id}/sync")->assertSessionHas('success');

        $order = SalesOrder::where('external_number', 'H1')->firstOrFail();
        $this->get("/sales/orders/{$order->id}")->assertOk()->assertSee('Siap Dikirim');
        $this->get('/marketplace/shops')->assertOk()->assertSee('Sinkron');
    }

    public function test_sync_products_button_pulls_catalog_matches_sku_and_pushes_stock(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        Http::fake([
            '*/product/get_item_list*' => Http::response(['error' => '', 'response' => ['item' => [['item_id' => 11], ['item_id' => 33]], 'has_next_page' => false]]),
            '*/product/get_item_base_info*' => Http::response(['error' => '', 'response' => ['item_list' => [
                ['item_id' => 11, 'item_name' => 'Kaos Polos', 'has_model' => true],
                ['item_id' => 33, 'item_name' => 'Kaos L Baru', 'item_sku' => 'kaos-l', 'has_model' => false],
            ]]]),
            '*/product/get_model_list*' => Http::response(['error' => '', 'response' => [
                'tier_variation' => [], 'model' => [['model_id' => 101, 'model_sku' => 'KAOS-M', 'model_name' => 'M'], ['model_id' => 102, 'model_sku' => 'KAOS-L', 'model_name' => 'L']],
            ]]),
            '*/product/update_stock*' => Http::response(['error' => '', 'response' => []]),
        ]);

        $this->post('/marketplace/sync-products')->assertSessionHas('success');

        $this->assertSame($this->kaosL->id, $this->shop->mappings()->where('item_id', 33)->value('product_variant_id'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'update_stock') && $r['item_id'] === 33);
        $this->get('/marketplace/shops')->assertOk()->assertSee('Sinkron Produk');
        $this->get('/marketplace/products')->assertOk()->assertSee('Sinkron Produk');
    }

    public function test_sync_products_command_skips_stock_for_shop_without_warehouse(): void
    {
        $this->shop->update(['warehouse_id' => null]);
        Http::fake([
            '*/product/get_item_list*' => Http::response(['error' => '', 'response' => ['item' => [], 'has_next_page' => false]]),
        ]);

        $this->artisan('marketplace:sync-products')->expectsOutputToContain('gudang pengirim belum dipilih')->assertSuccessful();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'update_stock'));
    }

    public function test_topbar_shops_menu_lists_shops_and_syncs_products_orders_and_stock(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->fakeOrders([$this->order('T1', 'READY_TO_SHIP', [$this->line(11, 101, 1)])], [
            '*/product/get_item_list*' => Http::response(['error' => '', 'response' => ['item' => [['item_id' => 11]], 'has_next_page' => false]]),
            '*/product/get_item_base_info*' => Http::response(['error' => '', 'response' => ['item_list' => [['item_id' => 11, 'item_name' => 'Kaos Polos', 'has_model' => true]]]]),
            '*/product/get_model_list*' => Http::response(['error' => '', 'response' => [
                'tier_variation' => [], 'model' => [['model_id' => 101, 'model_sku' => 'KAOS-M', 'model_name' => 'M'], ['model_id' => 102, 'model_sku' => 'KAOS-L', 'model_name' => 'L']],
            ]]),
            '*/returns/get_return_list*' => Http::response(['error' => '', 'response' => ['more' => false, 'return' => []]]),
            '*/product/update_stock*' => Http::response(['error' => '', 'response' => []]),
        ]);

        $this->get('/dashboard')->assertOk()->assertSee('Toko Terhubung')->assertSee('Toko Uji')->assertSee('Sinkron Semua');

        $this->post("/marketplace/shops/shopee/{$this->shop->id}/sync-all")->assertSessionHas('success');
        $this->assertDatabaseHas('sales_orders', ['external_number' => 'T1']);
        $this->assertNotNull($this->shop->fresh()->last_synced_at);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'get_item_list'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'update_stock'));

        $this->post('/marketplace/sync-all')->assertSessionHas('success');
    }

    public function test_topbar_shop_sync_requires_sync_permission(): void
    {
        $user = User::where('username', 'superadmin')->first();
        $this->actingAs($user);
        $this->shop->update(['is_active' => false]);

        $this->post('/marketplace/sync-all')->assertSessionHas('error');
        $this->post('/marketplace/shops/shopee/999/sync-all')->assertNotFound();
        $this->post('/marketplace/shops/lazada/1/sync-all')->assertNotFound();
    }

    /** @var array<int, array<int|string, string>> katalog Shopee palsu, lihat fakeCatalog() */
    private array $catalog = [];

    private bool $catalogFaked = false;

    /**
     * Katalog palsu: item => ['sku' => item_sku] (tanpa variasi) atau [model_id => model_sku].
     * Bisa dipanggil ulang untuk mengganti isi katalog di tengah tes.
     */
    private function fakeCatalog(array $items): void
    {
        $this->catalog = $items;

        if ($this->catalogFaked) {
            return;
        }

        $this->catalogFaked = true;
        Http::fake([
            '*/product/get_item_list*' => fn (Request $r) => Http::response(['error' => '', 'response' => [
                // Item arsip (UNLIST) ditarik juga; di tes ini semua item tayang.
                'item' => $r['item_status'] === 'NORMAL' ? array_map(fn ($id) => ['item_id' => $id], array_keys($this->catalog)) : [],
                'has_next_page' => false,
            ]]),
            '*/product/get_item_base_info*' => fn () => Http::response(['error' => '', 'response' => ['item_list' => array_map(
                fn ($id) => ['item_id' => $id, 'item_name' => "Produk {$id}", 'has_model' => ! array_key_exists('sku', $this->catalog[$id]), 'item_sku' => $this->catalog[$id]['sku'] ?? null],
                array_keys($this->catalog),
            )]]),
            '*/product/get_model_list*' => fn (Request $r) => Http::response(['error' => '', 'response' => [
                'tier_variation' => [],
                'model' => collect($this->catalog[(int) $r['item_id']] ?? [])->map(fn ($sku, $modelId) => ['model_id' => $modelId, 'model_sku' => $sku, 'model_name' => "Model {$modelId}"])->values()->all(),
            ]]),
            '*/product/update_stock*' => Http::response(['error' => '', 'response' => []]),
        ]);
    }

    public function test_pull_retires_skus_gone_from_shopee_and_rematches_changed_auto_sku(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $pod2 = $this->kaosM->product->variants()->create(['sku' => 'POD2', 'name' => 'POD2', 'is_active' => true]);
        $rows = $this->shop->mappings()->get()->keyBy('model_id');
        $rows[101]->update(['match_type' => 'auto', 'shopee_sku' => 'KAOS-M']);
        $rows[102]->update(['match_type' => 'manual', 'stock_error' => 'model_id not exist']);

        // Di Shopee: SKU variasi 101 diganti KAOS-M -> POD2, variasi 102 dihapus
        // (diganti variasi baru 103), item 22 (paket) dihapus.
        $this->fakeCatalog([11 => [101 => 'POD2', 103 => 'KAOS-L']]);

        $this->post('/marketplace/sync-products')->assertSessionHas('success');
        $this->assertStringContainsString('2 SKU sudah tidak ada di toko', $this->backgroundResult());

        $rows = $this->shop->mappings()->get()->keyBy('model_id');
        $this->assertSame([$pod2->id, 'auto', 'POD2'], [$rows[101]->product_variant_id, $rows[101]->match_type, $rows[101]->shopee_sku]);
        $this->assertSame($this->kaosL->id, $rows[103]->product_variant_id);
        // Baris yang hilang ditandai, pemetaan manualnya tidak dibuang, dan tidak dihitung gagal lagi.
        $this->assertNotNull($rows[102]->removed_at);
        $this->assertSame([$this->kaosL->id, 'manual', null], [$rows[102]->product_variant_id, $rows[102]->match_type, $rows[102]->stock_error]);
        $this->assertNotNull($rows[0]->removed_at);
        $this->assertSame($this->bundle->id, $rows[0]->bundle_id);

        // Stok hanya dikirim untuk SKU yang masih ada.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'update_stock') && $r['item_id'] === 11
            && collect($r['stock_list'])->pluck('model_id')->sort()->values()->all() === [101, 103]);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'update_stock') && $r['item_id'] === 22);

        $this->get('/marketplace/shops')->assertOk()->assertSee('2 SKU')->assertDontSee('gagal kirim stok');
        $this->get("/shopee/shops/{$this->shop->id}/mappings")->assertOk()
            ->assertSee('POD2')->assertDontSee('PAKET-2')->assertSee('2 SKU sudah tidak ada lagi di Shopee');
        $this->get("/shopee/shops/{$this->shop->id}/mappings?status=removed")->assertOk()->assertSee('PAKET-2')->assertSee('Tidak ada di Shopee sejak');

        // Variasi muncul lagi: tanda dilepas, pemetaan manual dipakai kembali.
        $this->fakeCatalog([11 => [101 => 'POD2', 102 => 'KAOS-L-LAMA', 103 => 'KAOS-L']]);
        app(ShopeeCatalog::class)->pull($this->shop);
        $back = $this->shop->mappings()->where('model_id', 102)->first();
        $this->assertSame([null, $this->kaosL->id, 'manual'], [$back->removed_at, $back->product_variant_id, $back->match_type]);
    }

    public function test_empty_catalog_answer_does_not_retire_mappings(): void
    {
        $this->fakeCatalog([]);

        app(ShopeeCatalog::class)->pull($this->shop);

        $this->assertSame(0, $this->shop->mappings()->whereNotNull('removed_at')->count());
    }

    public function test_failed_stock_push_explains_which_sku_failed_and_how_to_fix(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->shop->mappings()->where('model_id', 101)->update(['item_name' => 'Produk A', 'model_name' => 'Merah']);
        Http::fake(['*/product/update_stock*' => Http::response(['error' => '', 'response' => [
            'success_list' => [['model_id' => 102]],
            'failure_list' => [['model_id' => 101, 'failed_reason' => 'model_id not exist']],
        ]])]);

        app(ShopeeStockSync::class)->push($this->shop);

        $this->get('/marketplace/shops')->assertOk()
            ->assertSee('1 gagal kirim stok')
            ->assertSee("/shopee/shops/{$this->shop->id}/mappings?status=failed", false)
            ->assertSee('KAOS-M (Produk A · Merah): model_id not exist')
            ->assertSee('SKU sudah tidak ada di Shopee')
            ->assertSee('Tarik dari Shopee');

        $this->get("/shopee/shops/{$this->shop->id}/mappings?status=failed")->assertOk()
            ->assertSee('KAOS-M')->assertDontSee('PAKET-2')
            ->assertSee('SKU sudah tidak ada di Shopee')->assertSee('model_id not exist');
    }
}
