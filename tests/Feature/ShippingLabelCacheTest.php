<?php

namespace Tests\Feature;

use App\Jobs\PrepareShippingLabels;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ShippingLabelCache;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Label resi disiapkan di latar belakang (ShippingLabelCache + PrepareShippingLabels)
 * lalu Cetak Resi membacanya dari simpanan tanpa memanggil Shopee/TikTok lagi.
 */
class ShippingLabelCacheTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ShopeeShop $shop;

    private ProductVariant $kaosM;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake(ShippingLabelCache::DISK);
        config(['shopee.document_poll_ms' => 0, 'marketplace.label_prefetch' => true]);
        ShopeeSetting::create(['environment' => 'test', 'test_partner_id' => 1000001, 'test_partner_key' => 'rahasia-test']);

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'address' => 'Jl. Gudang 1', 'city' => 'Jakarta', 'pic_name' => 'Rina', 'is_active' => true]);
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->kaosM->id, 'to_location_id' => null, 'qty' => 50],
        ]);

        $this->shop = ShopeeShop::create([
            'environment' => 'test', 'shop_id' => 555, 'shop_name' => 'Toko Uji', 'warehouse_id' => $this->warehouse->id,
            'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3),
        ]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    private function order(array $attributes = []): SalesOrder
    {
        $this->post('/sales/orders', [
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'customer_name' => 'Budi',
            'shipping_address' => 'Jl. Merdeka 1, Bandung',
            'items' => [['product_variant_id' => $this->kaosM->id, 'qty' => 1, 'price' => 75000]],
            'action' => 'confirm',
        ])->assertSessionHasNoErrors();

        $order = SalesOrder::latest('id')->firstOrFail();
        $order->update($attributes);

        return $order->fresh();
    }

    /** Pesanan Shopee yang pengirimannya sudah diatur (label bisa dicetak). */
    private function shopeeOrder(string $sn, array $attributes = []): SalesOrder
    {
        return $this->order([
            'shopee_shop_id' => $this->shop->id, 'external_number' => $sn, 'shopee_order_status' => 'PROCESSED', 'shopee_package_number' => 'PKG-'.$sn,
            'channel_name' => 'Shopee · Toko Uji', 'tracking_number' => 'SPX'.$sn, 'shipment_arranged_at' => now(), ...$attributes,
        ]);
    }

    /** @param  array<string, mixed>  $more */
    private function fakeShopeeDocuments(array $more = []): void
    {
        $rows = fn (Request $r, array $extra = []) => array_map(fn ($row) => ['order_sn' => $row['order_sn'], ...$extra], $r['order_list']);
        Http::fake([
            '*/logistics/get_shipping_document_parameter*' => fn (Request $r) => Http::response(['error' => '', 'response' => ['result_list' => $rows($r, ['suggest_shipping_document_type' => 'THERMAL_AIR_WAYBILL'])]]),
            '*/logistics/create_shipping_document*' => fn (Request $r) => Http::response(['error' => '', 'response' => ['result_list' => $rows($r)]]),
            '*/logistics/get_shipping_document_result*' => fn (Request $r) => Http::response(['error' => '', 'response' => ['result_list' => $rows($r, ['status' => 'READY'])]]),
            '*/logistics/download_shipping_document*' => fn (Request $r) => Http::response('%PDF-1.4 label '.$r['order_list'][0]['order_sn'], 200, ['Content-Type' => 'application/pdf']),
            ...$more,
        ]);
    }

    private function runJob(array $ids): PrepareShippingLabels
    {
        $job = (new PrepareShippingLabels($ids))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        return $job;
    }

    public function test_label_is_prepared_in_background_and_printed_from_storage(): void
    {
        $order = $this->shopeeOrder('C1');
        $this->fakeShopeeDocuments();

        $this->runJob([$order->id])->assertNotReleased();

        $order->refresh();
        $this->assertNotNull($order->shipping_label_cached_at);
        $this->assertSame('SPXC1', $order->shipping_label_cached_for);
        Storage::disk(ShippingLabelCache::DISK)->assertExists($order->shipping_label_path);
        $this->assertNull($order->shipping_label_printed_at, 'Menyiapkan label bukan mencetak.');

        // Cetak: dibaca dari simpanan, Shopee tidak dipanggil sama sekali.
        Http::fake();
        $this->get("/sales/orders/{$order->id}/shipping-label")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4 label C1', false);
        Http::assertNothingSent();
        $this->assertSame(1, $order->fresh()->shipping_label_print_count);

        // Bagian cetak gabungan juga dari simpanan.
        $this->getJson(route('sales.orders.shipping-labels.part', ['orders' => [$order->id]]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Http::assertNothingSent();
    }

    public function test_batch_part_mixes_prepared_and_live_labels(): void
    {
        $cached = $this->shopeeOrder('C2');
        $live = $this->shopeeOrder('C3');
        $this->fakeShopeeDocuments();
        $this->runJob([$cached->id]);

        Http::fake();
        $this->fakeShopeeDocuments();
        $response = $this->getJson(route('sales.orders.shipping-labels.part', ['orders' => [$cached->id, $live->id]]))->assertOk();

        $pdfs = array_map('base64_decode', $response->json('pdfs'));
        $this->assertSame(['%PDF-1.4 label C2', '%PDF-1.4 label C3'], $pdfs);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'create_shipping_document') && count($r['order_list']) === 1 && $r['order_list'][0]['order_sn'] === 'C3');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'create_shipping_document') && $r['order_list'][0]['order_sn'] === 'C2');
        $this->assertSame([1, 1], [$cached->fresh()->shipping_label_print_count, $live->fresh()->shipping_label_print_count]);
    }

    public function test_job_is_released_until_tracking_number_is_issued(): void
    {
        $order = $this->shopeeOrder('C4', ['tracking_number' => null]);
        Http::fake(['*/logistics/get_tracking_number*' => Http::response(['error' => '', 'response' => ['tracking_number' => '']])]);

        $this->runJob([$order->id])->assertReleased(60);

        $this->assertNull($order->fresh()->shipping_label_path);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'shipping_document'));
    }

    public function test_job_is_released_while_shopee_is_still_creating_the_label(): void
    {
        $order = $this->shopeeOrder('C5');
        config(['shopee.document_poll_attempts' => 1]);
        $this->fakeShopeeDocuments([
            '*/logistics/get_shipping_document_result*' => Http::response(['error' => '', 'response' => ['result_list' => [['order_sn' => 'C5', 'status' => 'PROCESSING']]]]),
        ]);

        $this->runJob([$order->id])->assertReleased(60);
        $this->assertNull($order->fresh()->shipping_label_path);
    }

    public function test_stored_label_is_ignored_when_tracking_number_changes(): void
    {
        $order = $this->shopeeOrder('C6');
        $this->fakeShopeeDocuments();
        $this->runJob([$order->id]);

        $order->update(['tracking_number' => 'SPXBARU']);
        $this->assertNull(app(ShippingLabelCache::class)->get($order->fresh()));

        // Sapuan berkala mengantrekan ulang pesanan yang simpanannya kedaluwarsa.
        Queue::fake();
        $this->artisan('labels:prefetch')->expectsOutputToContain('1 pesanan diantrekan');
        Queue::assertPushed(PrepareShippingLabels::class, fn (PrepareShippingLabels $job) => $job->orderIds === [$order->id]);
    }

    public function test_arranging_shipment_queues_label_preparation(): void
    {
        Queue::fake();
        $order = $this->shopeeOrder('C7', ['shopee_order_status' => 'READY_TO_SHIP', 'tracking_number' => null, 'shipment_arranged_at' => null]);
        Http::fake([
            '*/logistics/get_shipping_parameter*' => Http::response(['error' => '', 'response' => ['info_needed' => ['dropoff' => []], 'dropoff' => ['branch_list' => []]]]),
            '*/logistics/ship_order*' => Http::response(['error' => '', 'response' => []]),
            '*/logistics/get_tracking_number*' => Http::response(['error' => '', 'response' => ['tracking_number' => 'SPXC7']]),
        ]);

        $this->post("/sales/orders/{$order->id}/shipment", ['method' => 'dropoff'])->assertSessionHasNoErrors();

        Queue::assertPushed(PrepareShippingLabels::class, fn (PrepareShippingLabels $job) => $job->orderIds === [$order->id]);
        $this->assertNotNull($order->fresh()->shipping_label_queued_at);
    }

    public function test_prefetch_command_queues_arranged_orders_once(): void
    {
        Queue::fake();
        $a = $this->shopeeOrder('C8');
        $b = $this->shopeeOrder('C9');
        $this->shopeeOrder('C10', ['shopee_order_status' => 'READY_TO_SHIP', 'tracking_number' => null, 'shipment_arranged_at' => null]);
        $this->order(['tracking_number' => 'JNE1', 'shipment_arranged_at' => now()]); // manual: tidak perlu disiapkan

        $this->artisan('labels:prefetch')->expectsOutputToContain('2 pesanan diantrekan');
        Queue::assertPushed(PrepareShippingLabels::class, fn (PrepareShippingLabels $job) => $job->orderIds === [$a->id, $b->id]);

        // Belum 30 menit: tidak diantrekan lagi.
        $this->artisan('labels:prefetch')->expectsOutputToContain('0 pesanan diantrekan');
        Queue::assertPushed(PrepareShippingLabels::class, 1);
    }

    public function test_prune_removes_labels_of_shipped_and_cancelled_orders(): void
    {
        $old = $this->shopeeOrder('C11');
        $recent = $this->shopeeOrder('C12');
        $this->fakeShopeeDocuments();
        $this->runJob([$old->id, $recent->id]);

        $old->update(['status' => 'shipped', 'shipped_at' => now()->subDays(40)]);
        $recent->update(['status' => 'shipped', 'shipped_at' => now()->subDays(2)]);
        $oldPath = $old->shipping_label_path;

        $this->artisan('labels:prefetch --prune')->expectsOutputToContain('1 file label lama dihapus');
        Storage::disk(ShippingLabelCache::DISK)->assertMissing($oldPath);
        Storage::disk(ShippingLabelCache::DISK)->assertExists($recent->fresh()->shipping_label_path);
        $this->assertNull($old->fresh()->shipping_label_path);
    }

    public function test_tiktok_label_is_served_from_storage(): void
    {
        $shop = TiktokShop::create(['shop_id' => '7495000000000000001', 'shop_cipher' => 'ROW_cipher1', 'shop_name' => 'Optima TikTok', 'region' => 'ID', 'open_id' => 'open-1',
            'warehouse_id' => $this->warehouse->id, 'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addDays(5)]);
        $order = $this->order(['tiktok_shop_id' => $shop->id, 'external_number' => '580001', 'tiktok_order_status' => 'AWAITING_COLLECTION', 'tiktok_package_id' => 'PKG1',
            'channel_name' => 'TikTok · Optima TikTok', 'tracking_number' => 'JX1', 'shipment_arranged_at' => now()]);

        app(ShippingLabelCache::class)->put($order, '%PDF-1.4 tiktok label');

        Http::fake();
        $this->get("/sales/orders/{$order->id}/shipping-label")->assertOk()->assertSee('%PDF-1.4 tiktok label', false);
        $this->getJson(route('sales.orders.shipping-labels.part', ['orders' => [$order->id]]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Http::assertNothingSent();
        $this->assertSame(2, $order->fresh()->shipping_label_print_count);
    }
}
