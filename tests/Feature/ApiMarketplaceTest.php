<?php

namespace Tests\Feature;

use App\Jobs\RunMarketplaceTask;
use App\Models\MarketplaceSyncLog;
use App\Models\MarketplaceWebhookEvent;
use App\Models\Product;
use App\Models\ProductVariant;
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
        $this->postJson('/api/marketplace/sync-logs/retry-stock')->assertForbidden();
        $this->postJson('/api/marketplace/sync-logs/retry-push')->assertForbidden();
        $this->deleteJson('/api/marketplace/sync-logs/failed-jobs')->assertForbidden();

        $this->actingAs(User::factory()->create(['is_active' => true]));
        $this->getJson('/api/marketplace/shops')->assertForbidden();
        $this->getJson('/api/marketplace/products')->assertForbidden();
        $this->getJson('/api/marketplace/sync-logs')->assertForbidden();
    }
}
