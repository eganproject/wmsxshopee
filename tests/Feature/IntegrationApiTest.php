<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\IntegrationClient;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\TiktokSetting;
use App\Models\TiktokShop;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** API antarsistem: kunci, batas toko, peminjaman token & stok jual. */
class IntegrationApiTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ShopeeShop $shop;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        ShopeeSetting::create(['environment' => 'test', 'test_partner_id' => 1000001, 'test_partner_key' => 'rahasia-test']);
        $this->warehouse = Warehouse::create(['code' => 'GK01', 'name' => 'Gudang Kecil', 'is_active' => true]);
        $this->shop = $this->shopee(555);
        [, $this->key] = IntegrationClient::issue('Otomasi', ['shopee:555']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function shopee(int $shopId, array $attributes = []): ShopeeShop
    {
        return ShopeeShop::create([
            'environment' => 'test', 'shop_id' => $shopId, 'shop_name' => "Toko {$shopId}", 'region' => 'ID', 'warehouse_id' => $this->warehouse->id,
            'status' => 'connected', 'is_active' => true, 'access_token' => 'akses-lama', 'refresh_token' => 'refresh-lama',
            'access_token_expires_at' => now()->addHours(3), 'last_refreshed_at' => now()->subHour(), ...$attributes,
        ]);
    }

    private function fakeRefresh(): void
    {
        Http::fake(['*/api/v2/auth/access_token/get*' => Http::response(['error' => '', 'access_token' => 'akses-baru', 'refresh_token' => 'refresh-baru', 'expire_in' => 14400])]);
    }

    /** @param  array<string, mixed>  $body */
    private function token(array $body = [], ?ShopeeShop $shop = null)
    {
        return $this->withToken($this->key)->postJson('/api/integration/v1/shops/shopee/'.($shop ?? $this->shop)->id.'/token', $body);
    }

    public function test_requests_without_a_valid_key_are_rejected(): void
    {
        $this->getJson('/api/integration/v1/shops')->assertUnauthorized()->assertJsonPath('code', 'invalid_key');
        $this->withToken('optk_salah')->getJson('/api/integration/v1/shops')->assertUnauthorized();

        IntegrationClient::first()->forceFill(['revoked_at' => now()])->save();
        $this->withToken($this->key)->getJson('/api/integration/v1/shops')->assertUnauthorized();
        $this->token()->assertUnauthorized();
        $this->withToken($this->key)->getJson('/api/integration/v1/stock?warehouse_id='.$this->warehouse->id)->assertUnauthorized();
    }

    public function test_key_does_not_open_other_api_routes(): void
    {
        $this->withToken($this->key)->getJson('/api/me')->assertUnauthorized();
        $this->withToken($this->key)->getJson('/api/marketplace/shops')->assertUnauthorized();
    }

    public function test_only_allowed_shops_are_listed_without_secrets(): void
    {
        $this->shopee(777);

        $response = $this->withToken($this->key)->getJson('/api/integration/v1/shops')->assertOk()->assertJsonCount(1, 'shops')
            ->assertJsonPath('shops.0.shop_id', '555')->assertJsonPath('shops.0.environment', 'test')
            ->assertJsonPath('shops.0.warehouse.code', 'GK01');

        $this->assertStringNotContainsString('akses-lama', $response->getContent());
        $this->assertStringNotContainsString('refresh-lama', $response->getContent());
        $this->assertNotNull(IntegrationClient::first()->last_used_at);
    }

    public function test_valid_token_is_lent_without_refresh_token(): void
    {
        $response = $this->token()->assertOk()->assertJsonPath('access_token', 'akses-lama')->assertJsonPath('app_id', '1000001')
            ->assertJsonPath('environment', 'test')->assertJsonPath('shop_cipher', null);

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('refresh', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_token_of_a_shop_outside_the_key_is_not_found(): void
    {
        $this->token(shop: $this->shopee(777))->assertNotFound()->assertJsonPath('code', 'shop_not_found');
    }

    public function test_expiring_token_is_refreshed_by_optima_first(): void
    {
        $this->fakeRefresh();
        $this->shop->update(['access_token_expires_at' => now()->addMinutes(20)]);

        $this->token(['min_valid_seconds' => 600])->assertOk()->assertJsonPath('access_token', 'akses-lama');
        Http::assertNothingSent();

        $this->token(['min_valid_seconds' => 1800])->assertOk()->assertJsonPath('access_token', 'akses-baru');
        $this->assertSame('refresh-baru', $this->shop->fresh()->refresh_token);
    }

    public function test_rejected_token_is_refreshed_only_when_it_is_still_the_latest(): void
    {
        $this->fakeRefresh();

        $this->token(['rejected_token_sha256' => hash('sha256', 'akses-lebih-lama')])->assertOk()->assertJsonPath('access_token', 'akses-lama');
        Http::assertNothingSent();

        $this->token(['rejected_token_sha256' => hash('sha256', 'akses-lama')])->assertOk()->assertJsonPath('access_token', 'akses-baru');
        // Laporan yang sama dari proses lain, dan token baru yang langsung ditolak lagi, tidak memicu pembaruan beruntun.
        $this->token(['rejected_token_sha256' => hash('sha256', 'akses-lama')])->assertOk()->assertJsonPath('access_token', 'akses-baru');
        $this->token(['rejected_token_sha256' => hash('sha256', 'akses-baru')])->assertOk();
        Http::assertSentCount(1);
    }

    public function test_temporary_failure_lends_a_still_valid_token_but_never_a_rejected_one(): void
    {
        config(['shopee.retries' => 0]);
        Http::fake(['*' => Http::response('gangguan', 500)]);
        $this->shop->update(['access_token_expires_at' => now()->addMinutes(10)]);

        $this->token()->assertOk()->assertJsonPath('access_token', 'akses-lama');
        $this->token(['rejected_token_sha256' => hash('sha256', 'akses-lama')])->assertStatus(503)->assertHeader('Retry-After');
        $this->assertSame('connected', $this->shop->fresh()->status);

        $this->shop->update(['access_token_expires_at' => now()->subMinute()]);
        $this->token()->assertStatus(503)->assertJsonPath('code', 'token_unavailable');
    }

    public function test_shop_that_needs_reauthorization_reports_not_connected(): void
    {
        Http::fake(['*' => Http::response(['error' => 'invalid_refresh_token', 'message' => 'Invalid refresh_token.'])]);
        $this->shop->update(['access_token_expires_at' => now()->addMinutes(2)]);

        $this->token()->assertConflict()->assertJsonPath('code', 'shop_not_connected');
        $this->assertSame('expired', $this->shop->fresh()->status);
        $this->token()->assertConflict();

        $this->shop->update(['status' => 'connected', 'is_active' => false]);
        $this->token()->assertConflict();
    }

    public function test_token_request_gives_up_when_another_refresh_holds_the_lock(): void
    {
        // Jangan menunggu 15 detik sungguhan: waktu dimajukan tiap kali kunci dicoba lagi.
        Sleep::fake(syncWithCarbon: true);
        $lock = Cache::lock("shopee:refresh:{$this->shop->id}", 60);
        $this->assertTrue($lock->get());

        $this->token()->assertStatus(503)->assertJsonPath('code', 'token_unavailable');
        Http::assertNothingSent();
    }

    public function test_tiktok_token_includes_cipher_and_app_key(): void
    {
        TiktokSetting::create(['app_key' => 'appkey123', 'app_secret' => 'rahasia', 'service_id' => '73']);
        $shop = TiktokShop::create(['shop_id' => '7495000000000000001', 'shop_cipher' => 'CIPHER', 'open_id' => 'o', 'status' => 'connected', 'is_active' => true,
            'access_token' => 'a1', 'refresh_token' => 'r1', 'access_token_expires_at' => now()->addDay(), 'last_refreshed_at' => now()->subHour()]);
        IntegrationClient::first()->update(['shops' => ['tiktok:7495000000000000001']]);
        Http::fake(['auth.tiktok-shops.com/*' => Http::response(['code' => 0, 'data' => ['access_token' => 'a2', 'refresh_token' => 'r2', 'access_token_expire_in' => now()->addDays(7)->getTimestamp()]])]);

        $url = "/api/integration/v1/shops/tiktok/{$shop->id}/token";
        $this->withToken($this->key)->postJson($url)->assertOk()->assertJson(['app_id' => 'appkey123', 'access_token' => 'a1', 'shop_cipher' => 'CIPHER', 'environment' => null]);
        $this->withToken($this->key)->postJson($url, ['rejected_token_sha256' => hash('sha256', 'a1')])->assertOk()->assertJsonPath('access_token', 'a2');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'refresh_token=r1'));
    }

    public function test_stock_matches_marketplace_stock_and_pages_through_variants_then_bundles(): void
    {
        $location = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Picking', 'type' => 'picking', 'is_active' => true])
            ->racks()->create(['code' => 'A01', 'levels' => 1, 'is_active' => true])
            ->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $kaos = $this->variant('KAOS');
        $this->variant('TOPI', active: false);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()],
            [['product_variant_id' => $kaos->id, 'to_location_id' => $location->id, 'qty' => 7]]);
        Bundle::create(['sku' => 'BUND-2', 'name' => 'Paket 2 Kaos', 'is_active' => true])->items()->create(['product_variant_id' => $kaos->id, 'qty' => 2]);

        $items = [];
        $cursor = null;
        do {
            $page = $this->withToken($this->key)->getJson('/api/integration/v1/stock?'.http_build_query(['warehouse_id' => $this->warehouse->id, 'limit' => 1, 'cursor' => $cursor]))->assertOk()->json();
            array_push($items, ...$page['items']);
        } while ($cursor = $page['next_cursor']);

        $this->assertSame([['KAOS', 'variant', true, 7], ['TOPI', 'variant', false, 0], ['BUND-2', 'bundle', true, 3]],
            array_map(fn ($i) => [$i['sku'], $i['type'], $i['is_active'], $i['sellable']], $items));
    }

    public function test_stock_of_other_warehouses_and_bad_cursors_are_refused(): void
    {
        $other = Warehouse::create(['code' => 'GX', 'name' => 'Gudang Lain', 'is_active' => true]);

        $this->withToken($this->key)->getJson("/api/integration/v1/stock?warehouse_id={$other->id}")->assertNotFound();
        $this->withToken($this->key)->getJson("/api/integration/v1/stock?warehouse_id={$this->warehouse->id}&cursor=x")->assertUnprocessable();
        $this->withToken($this->key)->getJson('/api/integration/v1/stock')->assertUnprocessable();
    }

    public function test_key_command_creates_limits_and_revokes(): void
    {
        $this->artisan('integration:key', ['action' => 'create', 'name' => 'Baru'])->assertFailed();
        $this->artisan('integration:key', ['action' => 'create', 'name' => 'Baru', '--shop' => ['555']])->assertFailed();
        $this->artisan('integration:key', ['action' => 'create', 'name' => 'Baru', '--shop' => ['shopee:999']])
            ->expectsOutputToContain('optk_')->expectsOutputToContain('belum terhubung')->assertSuccessful();
        $this->artisan('integration:key', ['action' => 'create', 'name' => 'Baru', '--shop' => ['shopee:555']])->assertFailed();

        $client = IntegrationClient::where('name', 'Baru')->first();
        $this->assertSame(64, strlen($client->key_hash));

        $this->artisan('integration:key', ['action' => 'shops', 'name' => 'Baru', '--shop' => ['shopee:555']])->assertSuccessful();
        $this->assertSame(['shopee:555'], $client->fresh()->shops);
        $this->artisan('integration:key', ['action' => 'list'])->assertSuccessful();
        $this->artisan('integration:key', ['action' => 'revoke', 'name' => 'Baru'])->assertSuccessful();
        $this->assertNotNull($client->fresh()->revoked_at);
    }

    /** @param  array<string, mixed>  $body */
    private function create(array $body)
    {
        return $this->withToken($this->key)->postJson('/api/integration/v1/products', $body);
    }

    private function allowProducts(): void
    {
        $this->artisan('integration:key', ['action' => 'products', 'name' => 'Otomasi'])->assertSuccessful();
    }

    public function test_creating_skus_needs_its_own_permission(): void
    {
        $body = ['name' => 'Tripod', 'variants' => [['sku' => 'TRIP1']]];

        $this->create($body)->assertForbidden()->assertJsonPath('code', 'products_not_allowed');
        $this->allowProducts();
        $this->create($body)->assertCreated();
        $this->artisan('integration:key', ['action' => 'products', 'name' => 'Otomasi', '--off' => true])->assertSuccessful();
        $this->create(['name' => 'Tripod', 'variants' => [['sku' => 'TRIP2']]])->assertForbidden();
        $this->artisan('integration:key', ['action' => 'products', 'name' => 'Tidak Ada'])->assertFailed();
        $this->assertSame(1, Product::count());
    }

    public function test_missing_sku_is_created_once_without_stock(): void
    {
        $this->allowProducts();
        $body = ['name' => 'Tripod Banner', 'brand' => 'MGA', 'description' => 'Besi', 'stock' => 9, 'variants' => [['sku' => ' trip1 ', 'name' => 'Default', 'weight_gram' => 1500, 'stock' => 9]]];

        $this->create($body)->assertCreated()->assertExactJson(['items' => [['sku' => 'TRIP1', 'created' => true]]]);
        $this->create([...$body, 'name' => 'Nama Lain'])->assertOk()->assertExactJson(['items' => [['sku' => 'TRIP1', 'created' => false]]]);

        $product = Product::sole();
        $this->assertSame(['TRIP1', 'Tripod Banner', false, true], [$product->sku, $product->name, $product->has_variants, $product->is_active]);
        $this->assertStringContainsString('Otomasi', $product->notes);
        $variant = ProductVariant::sole();
        $this->assertSame(['TRIP1', null, 1500], [$variant->sku, $variant->name, $variant->weight_gram]);
        $this->assertDatabaseCount('stock_ledgers', 0);
        $this->assertDatabaseHas('activity_logs', ['event' => 'created', 'module' => 'products', 'subject_id' => $product->id]);
        $this->withToken($this->key)->getJson('/api/integration/v1/stock?warehouse_id='.$this->warehouse->id)->assertOk()->assertJsonPath('items.0.sku', 'TRIP1')->assertJsonPath('items.0.sellable', 0);
    }

    public function test_sku_written_differently_is_recognised_as_existing(): void
    {
        $this->allowProducts();
        $this->variant('Trip1');

        $this->create(['name' => 'X', 'variants' => [['sku' => 'TRIP1']]])->assertOk()->assertJsonPath('items.0', ['sku' => 'Trip1', 'created' => false]);
        $this->assertSame(1, ProductVariant::count());
    }

    public function test_variants_become_one_product_and_later_ones_join_it(): void
    {
        $this->allowProducts();
        $rows = [['sku' => 'K-B', 'name' => 'Biru'], ['sku' => 'K-M', 'name' => 'Merah']];

        $this->create(['name' => 'Kaos', 'variants' => $rows])->assertCreated();
        $this->create(['name' => 'Kaos', 'variants' => [...$rows, ['sku' => 'K-H', 'name' => 'Hijau']]])->assertCreated()->assertJsonPath('items.*.created', [false, false, true]);

        $product = Product::sole();
        $this->assertTrue($product->has_variants);
        $this->assertSame(['K-B', 'K-M', 'K-H'], $product->variants()->pluck('sku')->all());
        $this->create(['name' => 'Kaos', 'variants' => [...$rows, ['sku' => 'K-X', 'name' => 'hijau']]])->assertConflict()->assertJsonPath('code', 'product_mismatch');
        $this->assertSame(3, ProductVariant::count());
    }

    public function test_conflicting_skus_are_refused_and_nothing_is_saved(): void
    {
        $this->allowProducts();
        $kaos = $this->variant('KAOS');
        $kaos->update(['barcode' => 'BAR-1']);
        $kaos->aliases()->create(['barcode' => 'ALIAS-1']);
        Bundle::create(['sku' => 'BUND', 'name' => 'Paket', 'is_active' => true]);

        $this->create(['name' => 'X', 'variants' => [['sku' => 'bar-1']]])->assertConflict()->assertJsonPath('code', 'sku_taken');
        $this->create(['name' => 'X', 'variants' => [['sku' => 'ALIAS-1']]])->assertConflict()->assertJsonPath('code', 'sku_taken');
        $this->create(['name' => 'X', 'variants' => [['sku' => 'BUND']]])->assertOk()->assertJsonPath('items.0.created', false);
        foreach (['KAOS', 'BUND'] as $sku) {
            $this->create(['name' => 'X', 'variants' => [['sku' => $sku, 'name' => 'A'], ['sku' => 'BARU', 'name' => 'B']]])->assertConflict()->assertJsonPath('code', 'product_mismatch');
        }
        $this->create(['name' => 'X', 'variants' => [['sku' => 'A B']]])->assertUnprocessable();
        $this->create(['name' => 'X', 'variants' => [['sku' => 'A1', 'name' => 'A'], ['sku' => 'a1', 'name' => 'B']]])->assertUnprocessable();
        $this->create(['name' => 'X', 'variants' => [['sku' => 'A1'], ['sku' => 'A2']]])->assertUnprocessable();
        $this->create(['name' => 'X', 'variants' => 'A1'])->assertUnprocessable();
        $this->assertSame(1, ProductVariant::count());
    }

    public function test_numeric_looking_skus_and_names_are_compared_as_text(): void
    {
        $this->allowProducts();
        $rows = [['sku' => '0123', 'name' => '100'], ['sku' => '123', 'name' => '1e2'], ['sku' => '1E2', 'name' => 'A']];

        $this->create(['name' => 'X', 'variants' => $rows])->assertCreated();
        $this->create(['name' => 'X', 'variants' => [...$rows, ['sku' => '100', 'name' => '0100']]])->assertCreated()->assertJsonPath('items.*.created', [false, false, false, true]);
        $this->assertSame(['0123', '123', '1E2', '100'], Product::sole()->variants()->pluck('sku')->all());
    }

    public function test_skus_the_database_treats_as_equal_are_a_clear_conflict(): void
    {
        $this->allowProducts();
        // MySQL menganggap RÉS = RES, SQLite tidak, jadi aturan uniknya ditiru di sini.
        ProductVariant::creating(function (ProductVariant $v) {
            if ($v->sku === 'RES') {
                throw new UniqueConstraintViolationException('sqlite', 'insert', [], new \Exception('duplicate'));
            }
        });

        $this->create(['name' => 'X', 'variants' => [['sku' => 'RÉS', 'name' => 'A'], ['sku' => 'RES', 'name' => 'B']]])->assertConflict()->assertJsonPath('code', 'product_mismatch');
        $this->assertSame(0, Product::count());
    }

    public function test_sku_creation_waits_for_its_turn(): void
    {
        $this->allowProducts();
        Sleep::fake(syncWithCarbon: true);
        $lock = Cache::lock('integration:products', 60);
        $this->assertTrue($lock->get());
        $body = ['name' => 'X', 'variants' => [['sku' => 'TRIP1']]];

        $this->create($body)->assertStatus(503)->assertJsonPath('code', 'busy');
        $this->assertSame(0, Product::count());
        $lock->release();
        $this->create($body)->assertCreated();
        $this->create($body)->assertOk();
    }

    private function variant(string $sku, bool $active = true): ProductVariant
    {
        $product = Product::create(['sku' => $sku, 'name' => $sku, 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => false, 'is_active' => true]);

        return $product->variants()->create(['sku' => $sku, 'is_active' => $active]);
    }
}
