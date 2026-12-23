<?php

namespace Tests\Feature;

use App\Jobs\RunMarketplaceTask;
use App\Models\MarketplaceSyncLog;
use App\Models\MarketplaceWebhookEvent;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShopeeProductCopy;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** API Marketplace untuk frontend Next.js (fase 4b-1): Toko Marketplace, Status Produk, Riwayat Sinkron. */
class ApiMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ProductVariant $kaosM;

    private ProductVariant $kaosL;

    private ShopeeShop $shopee;

    private TiktokShop $tiktok;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'is_active' => true]);
        $this->kaosL = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);

        $this->shopee = ShopeeShop::create([
            'environment' => 'test', 'shop_id' => 555, 'shop_name' => 'Toko Uji', 'warehouse_id' => $this->warehouse->id, 'status' => 'connected', 'is_active' => true,
            'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3), 'process_orders' => true, 'stock_push' => true,
        ]);
        $this->shopee->mappings()->createMany([
            ['item_id' => 1, 'model_id' => 11, 'shopee_sku' => 'KAOS-M', 'product_variant_id' => $this->kaosM->id, 'stock_error' => 'Gagal kirim stok', 'stock_pushed' => 7, 'stock_pushed_at' => now()->subHour()],
            ['item_id' => 1, 'model_id' => 12, 'shopee_sku' => 'XX-BELUM', 'product_variant_id' => null],
        ]);
        $this->tiktok = TiktokShop::create([
            'shop_id' => '7495000000000000001', 'shop_cipher' => 'ROW_cipher1', 'shop_name' => 'Optima TikTok', 'region' => 'ID', 'open_id' => 'open-1',
            'warehouse_id' => null, 'status' => 'expired', 'is_active' => false, 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->subHour(),
        ]);
        $this->tiktok->mappings()->create(['product_id' => '1001', 'sku_id' => '2002', 'seller_sku' => 'KAOS-L', 'product_variant_id' => $this->kaosL->id, 'stock_pushed' => 4, 'stock_pushed_at' => now()->subHour()]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    private function enableNext(): void
    {
        config(['frontend.enabled' => true, 'frontend.pages' => [
            'marketplace.shops' => '/marketplace/toko', 'marketplace.products' => '/marketplace/status-produk', 'marketplace.sync-logs' => '/marketplace/riwayat-sinkron',
            'shopee.mappings.index' => '/marketplace/pemetaan/shopee/{shop}', 'tiktok.mappings.index' => '/marketplace/pemetaan/tiktok/{shop}',
            'marketplace.channel-products' => '/marketplace/produk-channel', 'marketplace.copy-products.index' => '/marketplace/salin-produk',
            'marketplace.copy-products.show' => '/marketplace/salin-produk/{copy}', 'marketplace.settings' => '/pengaturan/marketplace',
        ]]);
    }

    public function test_shops_list_filters_and_flags_attention(): void
    {
        $this->enableNext();
        $res = $this->getJson('/api/marketplace/shops')->assertOk()->json();

        $this->assertSame(2, $res['total']);
        $this->assertSame(2, $res['attention']); // Shopee: SKU belum dipetakan + stok gagal; TikTok: expired.
        $this->assertSame(['shopee', 'tiktok'], collect($res['platforms'])->pluck('key')->all());
        $this->assertSame('/app/marketplace/status-produk', $res['urls']['products']);
        $this->assertSame('/api/marketplace/sync-products', $res['sync_products']['url']);

        $shopee = collect($res['rows'])->firstWhere('key', 'shopee-'.$this->shopee->id);
        $this->assertSame('Toko Uji', $shopee['name']);
        $this->assertSame('Test', $shopee['environment']);
        $this->assertSame(1, $shopee['unmapped_count']);
        $this->assertSame(1, $shopee['stock_error_count']);
        $this->assertSame(2, $shopee['mappings_count']);
        $this->assertTrue($shopee['syncable']);
        $this->assertTrue($shopee['stock_push']);
        $this->assertNotNull($shopee['stock_error_hint']['title']);
        $this->assertSame("/api/marketplace/shops/shopee/{$this->shopee->id}/sync", $shopee['urls']['sync']);
        $this->assertSame('/app/marketplace/pemetaan/shopee/'.$this->shopee->id, $shopee['urls']['mappings']);

        $tiktok = collect($res['rows'])->firstWhere('key', 'tiktok-'.$this->tiktok->id);
        $this->assertFalse($tiktok['is_active']);
        $this->assertFalse($tiktok['syncable']);
        $this->assertSame('Perlu otorisasi ulang', $tiktok['status']['label']);

        $this->assertCount(1, $this->getJson('/api/marketplace/shops?platform=tiktok')->assertOk()->json('rows'));
        $this->assertCount(1, $this->getJson('/api/marketplace/shops?status=inactive')->assertOk()->json('rows'));
        $this->assertCount(1, $this->getJson('/api/marketplace/shops?status=attention')->assertOk()->json('rows'));
        $this->assertCount(1, $this->getJson('/api/marketplace/shops?search=optima')->assertOk()->json('rows'));
        $this->assertSame('tiktok', $this->getJson('/api/marketplace/shops?search=optima')->json('rows.0.platform'));
        $this->assertSame('tiktok', $this->getJson('/api/marketplace/shops?platform=tiktok')->json('connect.default'));
        $this->assertSame(['shopee', 'tiktok'], array_keys($res['connect']['actions']));
    }

    public function test_shop_actions_update_sync_order_processing_and_destroy(): void
    {
        Queue::fake();
        $base = "/api/marketplace/shops/shopee/{$this->shopee->id}";

        $this->putJson($base, ['warehouse_id' => 999])->assertUnprocessable()->assertJsonValidationErrors('warehouse_id');
        $this->putJson($base, ['warehouse_id' => $this->warehouse->id, 'is_active' => true, 'stock_push' => false])->assertOk()->assertJsonPath('type', 'success');
        $this->assertFalse($this->shopee->fresh()->stock_push);

        $this->postJson("{$base}/sync")->assertOk()->assertJsonPath('type', 'success');
        Queue::assertPushed(RunMarketplaceTask::class, 1);
        // Tugas yang sama masih berjalan → peringatan, tidak diantrekan dua kali.
        $this->postJson("{$base}/sync")->assertOk()->assertJsonPath('type', 'warning');
        Queue::assertPushed(RunMarketplaceTask::class, 1);

        // Toko tanpa gudang / nonaktif tidak bisa disinkron.
        $this->postJson("/api/marketplace/shops/tiktok/{$this->tiktok->id}/sync")->assertOk()->assertJsonPath('type', 'error');

        $this->putJson("{$base}/order-processing", ['process_orders' => false])->assertOk()->assertJsonPath('type', 'success');
        $this->assertFalse($this->shopee->fresh()->process_orders);
        $this->assertFalse($this->shopee->fresh()->stock_push);
        $this->putJson("{$base}/order-processing", ['process_orders' => false])->assertOk()->assertJsonPath('type', 'info');
        $this->putJson("{$base}/order-processing", ['process_orders' => true])->assertOk()->assertJsonPath('type', 'success');
        $this->assertTrue($this->shopee->fresh()->process_orders);

        $this->postJson('/api/marketplace/sync-products')->assertOk()->assertJsonPath('type', 'success');
        Queue::assertPushed(RunMarketplaceTask::class, 2);

        $this->deleteJson("/api/marketplace/shops/tiktok/{$this->tiktok->id}")->assertOk()->assertJsonPath('type', 'success');
        $this->assertDatabaseMissing('tiktok_shops', ['id' => $this->tiktok->id]);
        $this->deleteJson('/api/marketplace/shops/lazada/1')->assertNotFound();
    }

    public function test_product_status_matrix_summary_and_filters(): void
    {
        $res = $this->getJson('/api/marketplace/products')->assertOk()->json();

        $this->assertSame(['total' => 2, 'linked' => 2, 'unlinked' => 0, 'error' => 1], $res['summary']);
        $this->assertSame(['shopee-'.$this->shopee->id, 'tiktok-'.$this->tiktok->id], collect($res['columns'])->pluck('key')->all());
        $this->assertTrue($res['columns'][0]['test']);

        $kaosL = collect($res['rows'])->firstWhere('sku', 'KAOS-L');
        $this->assertSame('Kaos Polos · L', $kaosL['name']);
        $this->assertSame('none', $kaosL['cells']['shopee-'.$this->shopee->id]['state']);
        $this->assertSame('ok', $kaosL['cells']['tiktok-'.$this->tiktok->id]['state']);
        $this->assertSame(4, $kaosL['cells']['tiktok-'.$this->tiktok->id]['pushed']);

        $kaosM = collect($res['rows'])->firstWhere('sku', 'KAOS-M');
        $this->assertSame('error', $kaosM['cells']['shopee-'.$this->shopee->id]['state']);
        $this->assertSame('Gagal kirim stok', $kaosM['cells']['shopee-'.$this->shopee->id]['error']);

        $this->assertSame(['KAOS-M'], collect($this->getJson('/api/marketplace/products?status=error')->json('rows'))->pluck('sku')->all());
        // Pencarian hanya menyaring baris; kartu ringkasan tetap total seluruh cakupan.
        $search = $this->getJson('/api/marketplace/products?search=KAOS-L')->assertOk()->json();
        $this->assertSame(['KAOS-L'], collect($search['rows'])->pluck('sku')->all());
        $this->assertSame(['total' => 2, 'linked' => 2, 'unlinked' => 0, 'error' => 1], $search['summary']);
        // Cakupan satu toko: KAOS-L belum terhubung di Shopee.
        $res = $this->getJson('/api/marketplace/products?shop=shopee-'.$this->shopee->id.'&status=unlinked')->assertOk()->json();
        $this->assertSame(['KAOS-L'], collect($res['rows'])->pluck('sku')->all());
        $this->assertCount(2, $res['columns']); // kolom tetap semua toko, hanya cakupan status yang menyempit
        $this->assertSame(['total' => 2, 'linked' => 1, 'unlinked' => 1, 'error' => 1], $res['summary']);
        $this->assertSame('bundle', $this->getJson('/api/marketplace/products?type=bundle')->json('type'));
        $this->assertStringContainsString('export=xlsx', $res['urls']['export']);
    }

    public function test_sync_logs_tabs_summary_and_retry(): void
    {
        Queue::fake();
        MarketplaceSyncLog::create(['platform' => 'shopee', 'shop_ref' => $this->shopee->id, 'shop_name' => 'Toko Uji', 'part' => 'orders', 'trigger' => 'manual', 'status' => 'failed', 'error' => 'Timeout', 'started_at' => now(), 'duration_ms' => 1500]);
        MarketplaceSyncLog::create(['platform' => 'shopee', 'shop_ref' => $this->shopee->id, 'shop_name' => 'Toko Uji', 'part' => 'stock', 'trigger' => 'jadwal', 'status' => 'success', 'summary' => '2 SKU', 'started_at' => now()->subDay(), 'duration_ms' => 70000]);
        MarketplaceWebhookEvent::create(['platform' => 'shopee', 'shop_id' => '555', 'shop_ref' => $this->shopee->id, 'event_type' => 3, 'order_id' => 'Z9', 'payload' => [], 'fingerprint' => sha1('z'), 'status' => 'failed', 'error' => 'Sistem sibuk']);

        $res = $this->getJson('/api/marketplace/sync-logs')->assertOk()->json();
        $this->assertSame('logs', $res['tab']);
        $this->assertTrue($res['jobs_visible']);
        $this->assertSame(1, $res['summary']['failed_today']);
        $this->assertSame(1, $res['summary']['failed_stock']);
        $this->assertSame(1, $res['summary']['failed_push']);
        $this->assertNotNull($res['summary']['last_push']['human']);
        $this->assertCount(2, $res['rows']);
        $this->assertSame('Pesanan', $res['rows'][0]['part']);
        $this->assertSame('Toko Uji', $res['rows'][0]['shop']);
        $this->assertSame('1.5 dtk', $res['rows'][0]['duration']);
        $this->assertSame('1.2 mnt', $res['rows'][1]['duration']);
        $this->assertSame(['shopee-'.$this->shopee->id, 'tiktok-'.$this->tiktok->id], collect($res['options']['shops'])->pluck('value')->all());

        $this->assertCount(1, $this->getJson('/api/marketplace/sync-logs?status=failed')->json('rows'));
        $this->assertCount(1, $this->getJson('/api/marketplace/sync-logs?part=stock')->json('rows'));
        $this->assertCount(0, $this->getJson('/api/marketplace/sync-logs?shop=tiktok-'.$this->tiktok->id)->json('rows'));

        $push = $this->getJson('/api/marketplace/sync-logs?tab=push')->assertOk()->json();
        $this->assertSame('push', $push['tab']);
        $this->assertSame('Z9', $push['rows'][0]['order_id']);
        $this->assertSame('Gagal', $push['rows'][0]['status']['label']);
        $this->assertSame('failed', collect($push['options']['statuses'])->last()['value']);
        $this->assertCount(0, $this->getJson('/api/marketplace/sync-logs?tab=push&search=TIDAK-ADA')->json('rows'));

        $jobs = $this->getJson('/api/marketplace/sync-logs?tab=jobs')->assertOk()->json();
        $this->assertSame('jobs', $jobs['tab']);
        $this->assertSame([], $jobs['rows']);

        $this->postJson('/api/marketplace/sync-logs/retry-push')->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('pending', MarketplaceWebhookEvent::first()->status);
        $this->postJson('/api/marketplace/sync-logs/failed-jobs/retry')->assertOk()->assertJsonPath('type', 'success');
        $this->deleteJson('/api/marketplace/sync-logs/failed-jobs')->assertOk()->assertJsonPath('type', 'success');
    }

    public function test_sku_mappings_page_actions_and_links(): void
    {
        Queue::fake();
        $this->enableNext();
        $base = "/api/marketplace/shops/shopee/{$this->shopee->id}/mappings";

        $res = $this->getJson($base)->assertOk()->json();
        $this->assertSame('Toko Uji', $res['shop']['name']);
        $this->assertSame(['total' => 2, 'unmapped' => 1, 'failed' => 1, 'removed' => 0, 'bundleLike' => 0, 'mapped' => 1], $res['summary']);
        $this->assertCount(2, $res['rows']);
        $this->assertSame(['failed', 'unmapped'], collect($res['problems'])->pluck('key')->all());
        $retry = collect($res['problems'][0]['actions'])->firstWhere('method', 'POST');
        $this->assertSame("{$base}/retry-stock", $retry['href']);
        $this->assertSame('/app/marketplace/pemetaan/shopee/'.$this->shopee->id.'?status=failed', collect($res['problems'][0]['actions'])->firstWhere('method', 'GET')['href']);
        $this->assertSame('/app/marketplace/toko?platform=shopee', $res['urls']['shops']);
        $kaosM = collect($res['rows'])->firstWhere('sku', 'KAOS-M');
        $this->assertSame('variant:'.$this->kaosM->id, $kaosM['target']['value']);
        $this->assertSame('Gagal kirim stok', $kaosM['stock_error']['detail']);
        $this->assertSame(7, $kaosM['stock_pushed']);
        $this->assertSame('item_id', $res['fields'][0]['name']);

        $this->assertCount(1, $this->getJson("{$base}?status=unmapped")->json('rows'));
        $this->assertCount(1, $this->getJson("{$base}?search=belum")->json('rows'));
        $this->assertSame('/app/marketplace/pemetaan/shopee/'.$this->shopee->id, $this->getJson('/api/marketplace/shops')->json('rows.0.urls.mappings'));

        // Petakan manual lewat target "variant:ID", lalu kosongkan.
        $unmapped = collect($res['rows'])->firstWhere('sku', 'XX-BELUM');
        $this->putJson($unmapped['urls']['update'], ['target' => 'variant:'.$this->kaosL->id])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame($this->kaosL->id, $this->shopee->mappings()->find($unmapped['id'])->product_variant_id);
        $this->putJson($unmapped['urls']['update'], ['target' => 'variant:999999'])->assertUnprocessable()->assertJsonValidationErrors('target');
        $this->putJson($unmapped['urls']['update'], ['target' => ''])->assertOk()->assertJsonPath('message', 'Pemetaan SKU dikosongkan.');

        // Tambah baris manual + validasi unik, cocokkan otomatis, tarik produk (antrean), hapus.
        $this->postJson($base, ['item_id' => 1, 'model_id' => 11])->assertUnprocessable()->assertJsonValidationErrors('item_id');
        $this->postJson($base, ['item_id' => 9, 'model_id' => 0, 'shopee_sku' => 'KAOS-L'])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame($this->kaosL->id, $this->shopee->mappings()->where('item_id', 9)->value('product_variant_id'));
        $this->postJson("{$base}/auto-match")->assertOk()->assertJsonPath('type', 'success');
        $this->postJson("{$base}/pull")->assertOk()->assertJsonPath('type', 'success');
        Queue::assertPushed(RunMarketplaceTask::class, 1);
        $this->postJson("{$base}/fix", ['problem' => 'lainnya'])->assertUnprocessable();
        $this->deleteJson($unmapped['urls']['destroy'])->assertOk();
        $this->assertDatabaseMissing('shopee_sku_mappings', ['id' => $unmapped['id']]);
        // Baris toko lain tidak bisa dijangkau lewat toko ini.
        $this->deleteJson("/api/marketplace/shops/tiktok/{$this->tiktok->id}/mappings/999999")->assertNotFound();

        $this->assertSame(['value' => 'variant:'.$this->kaosM->id, 'text' => $this->kaosM->displayName()], $this->getJson('/api/marketplace/mapping-targets?q=KAOS-M')->assertOk()->json('0'));
        $tiktok = $this->getJson("/api/marketplace/shops/tiktok/{$this->tiktok->id}/mappings")->assertOk()->json();
        $this->assertSame('product_id', $tiktok['fields'][0]['name']);
        $this->assertSame('1001/2002', $tiktok['rows'][0]['ids']);
    }

    public function test_permissions_per_platform(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('shopee.view');
        $this->actingAs($viewer);

        $res = $this->getJson('/api/marketplace/shops')->assertOk()->json();
        $this->assertSame(['shopee'], collect($res['platforms'])->pluck('key')->all());
        $this->assertCount(1, $res['rows']);
        $this->assertFalse($res['rows'][0]['can']['sync']);
        $this->assertNull($res['connect']);
        $this->assertNull($res['sync_products']);
        $this->assertSame(['shopee-'.$this->shopee->id], collect($this->getJson('/api/marketplace/products')->json('columns'))->pluck('key')->all());

        $logs = $this->getJson('/api/marketplace/sync-logs?tab=jobs')->assertOk()->json();
        $this->assertSame('jobs', $logs['tab']); // user tanpa batas gudang & toko boleh melihat job gagal
        $this->assertFalse($logs['can']['retry']);
        $viewer->update(['all_shops' => false]);
        $this->assertSame('logs', $this->getJson('/api/marketplace/sync-logs?tab=jobs')->assertOk()->json('tab'));
        $viewer->update(['all_shops' => true]);

        $this->putJson("/api/marketplace/shops/shopee/{$this->shopee->id}", ['warehouse_id' => $this->warehouse->id])->assertForbidden();
        $this->postJson("/api/marketplace/shops/shopee/{$this->shopee->id}/sync")->assertForbidden();
        $this->putJson("/api/marketplace/shops/shopee/{$this->shopee->id}/order-processing", ['process_orders' => false])->assertForbidden();
        // Bukan Super Admin: 403 juga untuk id yang tidak ada (tidak membocorkan toko di luar cakupan).
        $this->putJson('/api/marketplace/shops/shopee/999999/order-processing', ['process_orders' => false])->assertForbidden();
        $this->postJson('/api/marketplace/sync-products')->assertForbidden();
        $this->getJson("/api/marketplace/shops/shopee/{$this->shopee->id}/mappings")->assertOk()->assertJsonPath('can.map', false);
        $this->getJson("/api/marketplace/shops/tiktok/{$this->tiktok->id}/mappings")->assertForbidden();
        $this->postJson("/api/marketplace/shops/shopee/{$this->shopee->id}/mappings/auto-match")->assertForbidden();
        $this->getJson('/api/marketplace/mapping-targets?q=KAOS')->assertForbidden();
        $this->getJson('/api/marketplace/channel-products')->assertOk()->assertJsonPath('can.map', false)->assertJsonPath('platforms.0.value', 'shopee')->assertJsonCount(1, 'platforms');
        $this->postJson('/api/marketplace/channel-products/auto-match')->assertForbidden();
        $this->getJson('/api/marketplace/copy-products')->assertForbidden();
        $this->getJson('/api/marketplace/settings')->assertForbidden();
        $this->putJson('/api/marketplace/settings/shopee', ['environment' => 'test'])->assertForbidden();
        $this->postJson('/api/marketplace/sync-logs/retry-stock')->assertForbidden();
        $this->postJson('/api/marketplace/sync-logs/retry-push')->assertForbidden();
        $this->deleteJson('/api/marketplace/sync-logs/failed-jobs')->assertForbidden();

        $this->actingAs(User::factory()->create(['is_active' => true]));
        $this->getJson('/api/marketplace/shops')->assertForbidden();
        $this->getJson('/api/marketplace/products')->assertForbidden();
        $this->getJson('/api/marketplace/sync-logs')->assertForbidden();
        $this->getJson('/api/marketplace/channel-products')->assertForbidden();

        // Pengaturan: shopee.settings saja cukup untuk membuka halaman (gate marketplace.settings), tab TikTok tidak ikut.
        $settings = User::factory()->create(['is_active' => true]);
        $settings->givePermissionTo('shopee.settings');
        $this->actingAs($settings);
        $res = $this->getJson('/api/marketplace/settings')->assertOk()->json();
        $this->assertSame(['shopee'], collect($res['tabs'])->pluck('value')->all());
        $this->assertNull($res['tiktok']);
        $this->putJson('/api/marketplace/settings/tiktok', ['app_key' => 'x'])->assertForbidden();
    }

    public function test_channel_products_groups_variants_per_listing_with_mapping_links(): void
    {
        $this->enableNext();
        $res = $this->getJson('/api/marketplace/channel-products')->assertOk()->json();

        $this->assertSame(2, $res['summary']['listings']);
        $this->assertSame(3, $res['summary']['skus']);
        $this->assertSame(1, $res['summary']['unmapped']);
        $this->assertSame(1, $res['summary']['failed']);
        $this->assertSame(['shopee', 'tiktok'], collect($res['platforms'])->pluck('value')->all());
        $this->assertSame(['shopee-'.$this->shopee->id, 'tiktok-'.$this->tiktok->id], collect($res['shops'])->pluck('value')->all());
        $this->assertTrue($res['can']['map']);
        $this->assertSame('/api/marketplace/channel-products/auto-match', $res['urls']['auto_match']);
        $this->assertSame(2, $res['pagination']['total']);

        $kaos = collect($res['rows'])->firstWhere('platform', 'shopee');
        $this->assertSame('shopee-'.$this->shopee->id.'-1', $kaos['key']);
        $this->assertSame(2, $kaos['skus']);
        $this->assertSame(1, $kaos['unmapped']);
        $this->assertSame(1, $kaos['failed']);
        $this->assertSame('Toko Uji', $kaos['shop']['name']);
        $this->assertTrue($kaos['shop']['test']);
        $this->assertSame('/app/marketplace/pemetaan/shopee/'.$this->shopee->id, $kaos['shop']['mappings_url']);
        $this->assertCount(2, $kaos['variants']);
        $mapped = collect($kaos['variants'])->firstWhere('sku', 'KAOS-M');
        $this->assertSame('variant:'.$this->kaosM->id, $mapped['target']['value']);
        $this->assertSame('Ditolak Shopee', $mapped['stock_error']['title']);
        $this->assertSame("/api/marketplace/shops/shopee/{$this->shopee->id}/mappings/{$mapped['id']}", $mapped['update_url']);
        $this->assertNull(collect($kaos['variants'])->firstWhere('sku', 'XX-BELUM')['target']);

        $this->assertCount(1, $this->getJson('/api/marketplace/channel-products?platform=tiktok')->assertOk()->json('rows'));
        $this->assertCount(1, $this->getJson('/api/marketplace/channel-products?status=unmapped')->assertOk()->json('rows'));
        $this->assertCount(1, $this->getJson('/api/marketplace/channel-products?status=mapped')->assertOk()->json('rows'));
        $this->assertCount(0, $this->getJson('/api/marketplace/channel-products?status=removed')->assertOk()->json('rows'));
        $this->assertCount(1, $this->getJson('/api/marketplace/channel-products?search=XX-BELUM')->assertOk()->json('rows'));
        $this->assertTrue($this->getJson('/api/marketplace/channel-products?search=XX-BELUM')->json('filtered'));

        // Cocokkan Otomatis: XX-BELUM tidak cocok dengan SKU mana pun.
        $this->postJson('/api/marketplace/channel-products/auto-match')->assertOk()->assertJsonPath('type', 'success');
        $this->assertNull($this->shopee->mappings()->where('shopee_sku', 'XX-BELUM')->value('product_variant_id'));
    }

    public function test_copy_products_lists_source_items_creates_batch_and_shows_result(): void
    {
        Queue::fake();
        $this->enableNext();
        ShopeeSetting::create(['environment' => 'test', 'test_partner_id' => 1, 'test_partner_key' => 'k']);
        $target = ShopeeShop::create([
            'environment' => 'test', 'shop_id' => 777, 'shop_name' => 'Toko Tujuan', 'warehouse_id' => $this->warehouse->id, 'status' => 'connected', 'is_active' => true,
            'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3),
        ]);
        $target->mappings()->create(['item_id' => 900, 'model_id' => 0, 'shopee_sku' => 'kaos-m', 'item_name' => 'Kaos (sudah ada)']);
        $this->shopee->mappings()->create(['item_id' => 2, 'model_id' => 0, 'shopee_sku' => 'TOPI', 'item_name' => 'Topi', 'channel_price' => 30000, 'channel_stock' => 5, 'channel_status' => 'UNLIST']);

        $empty = $this->getJson('/api/marketplace/copy-products')->assertOk()->json();
        $this->assertNull($empty['source']);
        $this->assertSame([], $empty['rows']);
        $this->assertNull($empty['pagination']);
        $this->assertCount(2, $empty['shops']);

        $res = $this->getJson("/api/marketplace/copy-products?source={$this->shopee->id}&target={$target->id}")->assertOk()->json();
        $this->assertSame('Toko Uji', $res['source']['name']);
        $this->assertTrue($res['target']['connected']);
        $this->assertTrue($res['ready']);
        $this->assertSame([(string) $target->id], collect($res['targets'])->pluck('value')->all());
        $this->assertSame([1, 2], collect($res['rows'])->pluck('item_id')->all());
        $kaos = $res['rows'][0];
        $this->assertSame(1, $kaos['existing']); // KAOS-M sudah ada di toko tujuan (tanpa beda huruf besar/kecil)
        $this->assertTrue($kaos['has_variants']);
        $this->assertSame(2, $kaos['sku_count']);
        $this->assertSame(0, $res['rows'][1]['existing']);
        $this->assertFalse($res['rows'][1]['live']);
        $this->assertSame(2, $res['pagination']['total']);
        $this->assertCount(1, $this->getJson("/api/marketplace/copy-products?source={$this->shopee->id}&listing=hidden")->json('rows'));

        $this->postJson('/api/marketplace/copy-products', ['source' => $this->shopee->id, 'target' => $target->id, 'items' => [], 'item_status' => 'source', 'stock_mode' => 'zero'])
            ->assertUnprocessable()->assertJsonValidationErrors('items');

        $store = $this->postJson('/api/marketplace/copy-products', ['source' => $this->shopee->id, 'target' => $target->id, 'items' => [1, 2], 'item_status' => 'UNLIST', 'stock_mode' => 'zero'])
            ->assertOk()->assertJsonPath('type', 'success')->json();
        $copy = ShopeeProductCopy::latest('id')->first();
        $this->assertSame('/app/marketplace/salin-produk/'.$copy->id, $store['redirect']);
        $this->assertSame(2, $copy->total);
        $this->assertSame('UNLIST', $copy->item_status);

        $show = $this->getJson("/api/marketplace/copy-products/{$copy->id}")->assertOk()->json();
        $this->assertSame('Toko Uji', $show['source']['name']);
        $this->assertSame('Toko Tujuan', $show['target']['name']);
        $this->assertFalse($show['done']);
        $this->assertSame(2, $show['pending']);
        $this->assertCount(2, $show['items']);
        $this->assertSame('Topi', $show['items'][1]['name']);
        $this->assertFalse($show['can_retry']);
        $this->assertSame("/app/marketplace/salin-produk?source={$this->shopee->id}&target={$target->id}", $show['urls']['index']);
        $this->assertSame("/app/marketplace/produk-channel?platform=shopee&shop=shopee-{$target->id}", $show['urls']['channel_products']);

        // Riwayat memuat batch ini; salin ulang hanya untuk batch selesai dengan produk gagal.
        $this->assertSame($copy->id, $this->getJson('/api/marketplace/copy-products')->json('history.0.id'));
        $this->postJson("/api/marketplace/copy-products/{$copy->id}/retry")->assertOk()->assertJsonPath('type', 'warning');
        $copy->update(['status' => 'done', 'failed' => 1, 'succeeded' => 1]);
        $copy->items()->where('item_id', 2)->update(['status' => 'failed', 'message' => 'Kategori tidak cocok']);
        $this->assertTrue($this->getJson("/api/marketplace/copy-products/{$copy->id}")->json('can_retry'));
        $retry = $this->postJson("/api/marketplace/copy-products/{$copy->id}/retry")->assertOk()->assertJsonPath('type', 'success')->json('redirect');
        $this->assertSame('/app/marketplace/salin-produk/'.ShopeeProductCopy::latest('id')->first()->id, $retry);
        $this->assertSame(1, ShopeeProductCopy::latest('id')->first()->total);
    }

    public function test_settings_page_and_updates_keep_secrets_hidden(): void
    {
        $this->enableNext();
        ShopeeSetting::create(['environment' => 'test', 'test_partner_id' => 1000001, 'test_partner_key' => 'rahasia', 'test_push_key' => 'push']);

        $res = $this->getJson('/api/marketplace/settings')->assertOk()->json();
        $this->assertSame(['shopee', 'tiktok'], collect($res['tabs'])->pluck('value')->all());
        $this->assertSame('shopee', $res['tab']);
        $this->assertTrue($res['tabs'][0]['configured']);
        $this->assertFalse($res['tabs'][1]['configured']);
        $this->assertSame(1, $res['tabs'][0]['shops']);
        $this->assertSame('test', $res['shopee']['environment']);
        $this->assertSame(1000001, $res['shopee']['credentials'][0]['partner_id']);
        $this->assertTrue($res['shopee']['credentials'][0]['has_partner_key']);
        $this->assertTrue($res['shopee']['credentials'][0]['has_push_key']);
        $this->assertFalse($res['shopee']['credentials'][1]['configured']);
        $this->assertStringNotContainsString('rahasia', json_encode($res));
        $this->assertStringContainsString('/shopee/webhook', $res['shopee']['webhook_url']);
        $this->assertFalse($res['tiktok']['has_app_secret']);
        $this->assertSame('/app/marketplace/toko?platform=shopee', $res['urls']['shops']);
        $this->assertSame('tiktok', $this->getJson('/api/marketplace/settings?tab=tiktok')->json('tab'));

        // Live dipilih tanpa kredensial live → 422 pada live_partner_id.
        $this->putJson('/api/marketplace/settings/shopee', ['environment' => 'live'])->assertUnprocessable()->assertJsonValidationErrors('live_partner_id');
        // Kosong = tetap pakai key tersimpan; redirect_base_url tersimpan.
        $this->putJson('/api/marketplace/settings/shopee', ['environment' => 'test', 'test_partner_id' => 1000001, 'redirect_base_url' => 'https://optima.contoh.id'])->assertOk()->assertJsonPath('type', 'success');
        $setting = ShopeeSetting::current();
        $this->assertSame('rahasia', $setting->test_partner_key);
        $this->assertSame('https://optima.contoh.id', $setting->redirect_base_url);
        // Hapus push key lewat centang clear_*.
        $this->putJson('/api/marketplace/settings/shopee', ['environment' => 'test', 'test_partner_id' => 1000001, 'clear_test_push_key' => true])->assertOk();
        $this->assertNull(ShopeeSetting::current()->test_push_key);

        $this->putJson('/api/marketplace/settings/tiktok', ['app_key' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('app_secret');
        $this->putJson('/api/marketplace/settings/tiktok', ['app_key' => 'abc', 'app_secret' => 'rahasia-tiktok', 'service_id' => '731'])->assertOk()->assertJsonPath('type', 'success');
        $tiktok = $this->getJson('/api/marketplace/settings?tab=tiktok')->json('tiktok');
        $this->assertSame('abc', $tiktok['app_key']);
        $this->assertTrue($tiktok['has_app_secret']);
        $this->assertTrue($tiktok['configured']);
        $this->assertStringNotContainsString('rahasia-tiktok', json_encode($tiktok));
    }
}
