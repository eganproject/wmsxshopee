<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ShopeeProductCopy;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Salin produk dari satu toko Shopee ke toko Shopee lain. */
class ShopeeProductCopyTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private ShopeeShop $source;

    private ShopeeShop $target;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        ShopeeSetting::create(['environment' => 'live', 'live_partner_id' => 2000123, 'live_partner_key' => 'kunci-rahasia']);

        $warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $base = ['environment' => 'live', 'region' => 'ID', 'warehouse_id' => $warehouse->id, 'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3)];
        $this->source = ShopeeShop::create([...$base, 'shop_id' => 555, 'shop_name' => 'Toko Sumber']);
        $this->target = ShopeeShop::create([...$base, 'shop_id' => 777, 'shop_name' => 'Toko Tujuan']);

        $this->source->mappings()->createMany([
            ['item_id' => 11, 'model_id' => 101, 'shopee_sku' => 'KAOS-M', 'item_name' => 'Kaos Polos Premium', 'model_name' => 'Merah, M', 'channel_price' => 45000, 'channel_stock' => 7, 'channel_status' => 'NORMAL', 'image_url' => 'https://cf.shopee.co.id/file/kaos.jpg'],
            ['item_id' => 11, 'model_id' => 102, 'shopee_sku' => 'KAOS-XL', 'item_name' => 'Kaos Polos Premium', 'model_name' => 'Merah, XL', 'channel_price' => 47000, 'channel_stock' => 3, 'channel_status' => 'NORMAL'],
            ['item_id' => 22, 'model_id' => 0, 'shopee_sku' => 'TOPI-01', 'item_name' => 'Topi Baseball', 'channel_price' => 30000, 'channel_stock' => 5, 'channel_status' => 'UNLIST'],
            ['item_id' => 33, 'model_id' => 0, 'shopee_sku' => 'LAMA', 'item_name' => 'Produk Lama', 'removed_at' => now()],
        ]);
        $this->target->mappings()->create(['item_id' => 900, 'model_id' => 0, 'shopee_sku' => 'topi-01', 'item_name' => 'Topi Baseball (sudah ada)', 'channel_status' => 'NORMAL']);
    }

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    public function test_page_lists_source_products_and_flags_skus_already_in_target(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get('/marketplace/copy-products')->assertOk()->assertSee('Pilih toko sumber');

        $response = $this->get("/marketplace/copy-products?source={$this->source->id}&target={$this->target->id}")->assertOk()
            ->assertSee('Kaos Polos Premium')->assertSee('Topi Baseball')->assertDontSee('Produk Lama')
            ->assertSee('2 variasi')->assertSee('Merah, M, Merah, XL')
            ->assertSee('Rp 45.000 - Rp 47.000')
            ->assertSee('SKU sudah ada di toko tujuan')
            ->assertSee('Toko Tujuan');

        $this->assertSame(2, substr_count($response->getContent(), 'data-testid="copy-listing"'));

        $this->get("/marketplace/copy-products?source={$this->source->id}&listing=hidden")->assertOk()->assertSee('Topi Baseball')->assertDontSee('Kaos Polos Premium');
        $this->get("/marketplace/copy-products?source={$this->source->id}&search=KAOS-XL")->assertOk()->assertSee('Kaos Polos Premium')->assertDontSee('Topi Baseball');
    }

    public function test_copies_products_with_images_variations_and_logistics_to_the_target_shop(): void
    {
        $this->actingAs($this->superAdmin());

        Http::fake([
            'https://cf.shopee.co.id/*' => Http::response('gambar-biner', 200, ['Content-Type' => 'image/jpeg']),
            '*/media_space/upload_image*' => Http::sequence()
                ->push(['error' => '', 'response' => ['image_info' => ['image_id' => 'img-a', 'image_url_list' => []]]])
                ->push(['error' => '', 'response' => ['image_info_list' => [['image_info' => ['image_id' => 'img-b']]]]])
                ->push(['error' => '', 'response' => ['image_info' => ['image_id' => 'img-opsi']]])
                ->push(['error' => '', 'response' => ['image_info' => ['image_id' => 'img-topi']]]),
            '*/product/get_item_base_info*' => fn (Request $r) => str_contains($r->url(), 'item_id_list=11')
                ? Http::response(['error' => '', 'response' => ['item_list' => [[
                    'item_id' => 11, 'item_name' => 'Kaos Polos Premium', 'description' => 'Kaos katun combed 30s, nyaman dipakai sehari-hari.', 'item_sku' => 'KAOS',
                    'category_id' => 100636, 'item_status' => 'NORMAL', 'has_model' => true, 'weight' => '0.25', 'condition' => 'NEW',
                    'dimension' => ['package_length' => 20, 'package_width' => 15, 'package_height' => 3],
                    'image' => ['image_id_list' => ['src-a', 'src-b'], 'image_url_list' => ['https://cf.shopee.co.id/file/a.jpg', 'https://cf.shopee.co.id/file/b.jpg']],
                    'logistic_info' => [['logistic_id' => 8001, 'enabled' => true, 'logistic_name' => 'JNE'], ['logistic_id' => 8002, 'enabled' => true, 'logistic_name' => 'Kurir Lain'], ['logistic_id' => 8003, 'enabled' => false]],
                    'brand' => ['brand_id' => 0, 'original_brand_name' => 'NoBrand'],
                    'attribute_list' => [['attribute_id' => 100, 'original_attribute_name' => 'Bahan', 'attribute_value_list' => [['value_id' => 0, 'original_value_name' => 'Katun']]]],
                    'pre_order' => ['is_pre_order' => false, 'days_to_ship' => 2],
                    'video_info' => [['video_url' => 'https://cf.shopee.co.id/video.mp4']],
                    'price_info' => [['current_price' => 45000, 'original_price' => 45000]],
                ]]]])
                : Http::response(['error' => '', 'response' => ['item_list' => [[
                    'item_id' => 22, 'item_name' => 'Topi Baseball', 'description' => 'Topi baseball polos, bahan drill tebal.', 'item_sku' => 'TOPI-01',
                    'category_id' => 100700, 'item_status' => 'UNLIST', 'has_model' => false, 'weight' => '0.1',
                    'image' => ['image_url_list' => ['https://cf.shopee.co.id/file/topi.jpg']],
                    'logistic_info' => [['logistic_id' => 9999, 'enabled' => true]],
                    'price_info' => [['current_price' => 28000, 'original_price' => 30000]],
                    'stock_info_v2' => ['summary_info' => ['total_available_stock' => 5]],
                ]]]]),
            '*/product/get_model_list*' => Http::response(['error' => '', 'response' => [
                'tier_variation' => [['name' => 'Ukuran', 'option_list' => [['option' => 'M', 'image' => ['image_url' => 'https://cf.shopee.co.id/file/m.jpg']], ['option' => 'XL']]]],
                'model' => [
                    ['model_id' => 101, 'model_sku' => 'KAOS-M', 'tier_index' => [0], 'price_info' => [['original_price' => 45000]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 7]]],
                    ['model_id' => 102, 'model_sku' => 'KAOS-XL', 'tier_index' => [1], 'price_info' => [['original_price' => 47000]], 'stock_info_v2' => ['seller_stock' => [['stock' => 3]]]],
                ],
            ]]),
            '*/logistics/get_channel_list*' => Http::response(['error' => '', 'response' => ['logistics_channel_list' => [
                ['logistics_channel_id' => 8001, 'enabled' => true], ['logistics_channel_id' => 8005, 'enabled' => true], ['logistics_channel_id' => 8002, 'enabled' => false],
            ]]]),
            '*/product/add_item*' => Http::sequence()
                ->push(['error' => '', 'response' => ['item_id' => 5011], 'warning' => 'brand will be reviewed'])
                ->push(['error' => '', 'response' => ['item_id' => 5022]]),
            '*/product/init_tier_variation*' => Http::response(['error' => '', 'response' => ['model' => [['model_id' => 7001, 'tier_index' => [0]], ['model_id' => 7002, 'tier_index' => [1]]]]]),
        ]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'is_active' => true]);

        $this->post('/marketplace/copy-products', [
            'source' => $this->source->id, 'target' => $this->target->id, 'items' => [11, 22, 33],
            'item_status' => 'source', 'stock_mode' => 'source',
        ])->assertRedirect()->assertSessionHas('success');

        // Antrean sync: batch selesai saat request kembali. Produk 33 sudah tidak ada di toko (removed) dan diabaikan.
        $copy = ShopeeProductCopy::first();
        $this->assertSame('done', $copy->status);
        $this->assertSame([2, 2, 0], [$copy->total, $copy->succeeded, $copy->failed]);

        $items = $copy->items()->orderBy('item_id')->get();
        $this->assertSame([5011, 5022], $items->pluck('target_item_id')->all());
        $this->assertSame(2, $items[0]->models_count);
        $this->assertStringContainsString('Video tidak ikut disalin', $items[0]->message);
        $this->assertStringContainsString('brand will be reviewed', $items[0]->message);

        // add_item: gambar diunggah ulang (bukan image_id sumber), kurir = irisan sumber & tujuan, atribut & merek ikut.
        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), 'add_item') || $r['item_name'] !== 'Kaos Polos Premium') {
                return false;
            }

            return str_contains($r->url(), 'shop_id=777')
                && $r['image']['image_id_list'] === ['img-a', 'img-b']
                && $r['logistic_info'] === [['logistic_id' => 8001, 'enabled' => true]]
                && $r['original_price'] == 45000
                && $r['seller_stock'] === [['stock' => 10]]
                && $r['item_status'] === 'NORMAL'
                && $r['weight'] === 0.25
                && $r['dimension'] === ['package_length' => 20, 'package_width' => 15, 'package_height' => 3]
                && $r['attribute_list'] === [['attribute_id' => 100, 'attribute_value_list' => [['original_value_name' => 'Katun']]]]
                && $r['brand'] === ['brand_id' => 0, 'original_brand_name' => 'NoBrand']
                && $r['item_sku'] === 'KAOS'
                && ! isset($r['video_upload_id']);
        });
        // Kurir sumber tidak ada yang aktif di tujuan: semua kurir aktif tujuan dipakai; status UNLIST ikut sumber.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'add_item') && $r['item_name'] === 'Topi Baseball'
            && $r['logistic_info'] === [['logistic_id' => 8001, 'enabled' => true], ['logistic_id' => 8005, 'enabled' => true]]
            && $r['item_status'] === 'UNLIST' && $r['original_price'] == 30000 && $r['seller_stock'] === [['stock' => 5]]);
        // Variasi: nama tier, opsi dengan gambar yang diunggah ulang, model dengan SKU, harga & stok.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'init_tier_variation') && $r['item_id'] === 5011
            && $r['tier_variation'] === [['name' => 'Ukuran', 'option_list' => [['option' => 'M', 'image' => ['image_id' => 'img-opsi']], ['option' => 'XL']]]]
            && $r['model'] == [
                ['tier_index' => [0], 'original_price' => 45000, 'seller_stock' => [['stock' => 7]], 'model_sku' => 'KAOS-M'],
                ['tier_index' => [1], 'original_price' => 47000, 'seller_stock' => [['stock' => 3]], 'model_sku' => 'KAOS-XL'],
            ]);
        // Unggah gambar lewat API publik (tanpa shop_id), multipart.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'upload_image') && ! str_contains($r->url(), 'shop_id=') && $r->isMultipart());
        // Daftar kurir diambil sekali untuk seluruh batch.
        Http::assertSentCount(4 + 2 + 1 + 1 + 2 + 1 + 4);

        // Produk baru langsung masuk pemetaan toko tujuan dan SKU yang sama terpetakan otomatis.
        $mappings = $this->target->mappings()->where('item_id', 5011)->orderBy('model_id')->get();
        $this->assertSame([7001, 7002], $mappings->pluck('model_id')->all());
        $this->assertSame(['KAOS-M', 'KAOS-XL'], $mappings->pluck('shopee_sku')->all());
        $this->assertSame($kaosM->id, $mappings[0]->product_variant_id);
        $this->assertSame('M', $mappings[0]->model_name);
        $this->assertSame('45000.00', (string) $mappings[0]->channel_price);
        $topi = $this->target->mappings()->where('item_id', 5022)->first();
        $this->assertSame(['TOPI-01', 'UNLIST', 5], [$topi->shopee_sku, $topi->channel_status, $topi->channel_stock]);

        // Halaman hasil.
        $this->get("/marketplace/copy-products/{$copy->id}")->assertOk()
            ->assertSee('Toko Sumber → Toko Tujuan')->assertSee('Berhasil')->assertSee('ID 5011')->assertSee('2 variasi')
            ->assertSee('https://shopee.co.id/product/777/5011', false)->assertDontSee('data-auto-refresh', false);
    }

    public function test_failed_items_are_recorded_and_can_be_retried_with_forced_status_and_zero_stock(): void
    {
        $this->actingAs($this->superAdmin());

        Http::fake([
            'https://cf.shopee.co.id/*' => Http::response('gambar', 200, ['Content-Type' => 'image/png']),
            '*/media_space/upload_image*' => Http::response(['error' => '', 'response' => ['image_info' => ['image_id' => 'img-topi']]]),
            '*/product/get_item_base_info*' => Http::response(['error' => '', 'response' => ['item_list' => [[
                'item_id' => 22, 'item_name' => 'Topi Baseball', 'description' => 'Topi baseball polos.', 'item_sku' => 'TOPI-01', 'category_id' => 100700,
                'item_status' => 'NORMAL', 'has_model' => false, 'weight' => '0.1',
                'image' => ['image_url_list' => ['https://cf.shopee.co.id/file/topi.png']],
                'price_info' => [['original_price' => 30000]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 5]],
            ]]]]),
            '*/logistics/get_channel_list*' => Http::response(['error' => '', 'response' => ['logistics_channel_list' => [['logistics_channel_id' => 8001, 'enabled' => true]]]]),
            '*/product/add_item*' => Http::sequence()
                ->push(['error' => 'error_param', 'message' => 'description length should be more than 20', 'request_id' => 'req-1'], 400)
                ->push(['error' => '', 'response' => ['item_id' => 5022]]),
        ]);

        $this->post('/marketplace/copy-products', ['source' => $this->source->id, 'target' => $this->target->id, 'items' => [22], 'item_status' => 'UNLIST', 'stock_mode' => 'zero'])
            ->assertRedirect();

        $copy = ShopeeProductCopy::first();
        $this->assertSame([1, 0, 1], [$copy->total, $copy->succeeded, $copy->failed]);
        $item = $copy->items()->first();
        $this->assertSame('failed', $item->status);
        $this->assertStringContainsString('description length should be more than 20', $item->message);
        $this->assertNull($this->target->mappings()->where('item_id', 5022)->first());

        $this->get("/marketplace/copy-products/{$copy->id}")->assertOk()->assertSee('Gagal')->assertSee('Salin Ulang yang Gagal')->assertSee('description length should be more than 20');

        // Salin ulang: batch baru dengan opsi yang sama; status dipaksa UNLIST dan stok 0.
        $this->post("/marketplace/copy-products/{$copy->id}/retry")->assertRedirect()->assertSessionHas('success');
        $retry = ShopeeProductCopy::latest('id')->first();
        $this->assertNotSame($copy->id, $retry->id);
        $this->assertSame([1, 1, 0, 'UNLIST', 'zero'], [$retry->total, $retry->succeeded, $retry->failed, $retry->item_status, $retry->stock_mode]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'add_item') && $r['item_status'] === 'UNLIST' && $r['seller_stock'] === [['stock' => 0]]);
        $this->assertSame(0, $this->target->mappings()->where('item_id', 5022)->value('channel_stock'));
    }

    public function test_store_validates_shops_and_selection(): void
    {
        $this->actingAs($this->superAdmin());
        Http::fake();

        $this->post('/marketplace/copy-products', ['source' => $this->source->id, 'target' => $this->source->id, 'items' => [11], 'item_status' => 'source', 'stock_mode' => 'source'])
            ->assertSessionHasErrors('target');
        $this->post('/marketplace/copy-products', ['source' => $this->source->id, 'target' => $this->target->id, 'items' => [], 'item_status' => 'source', 'stock_mode' => 'source'])
            ->assertSessionHasErrors('items');

        $this->target->update(['region' => 'MY']);
        $this->post('/marketplace/copy-products', ['source' => $this->source->id, 'target' => $this->target->id, 'items' => [11], 'item_status' => 'source', 'stock_mode' => 'source'])
            ->assertSessionHas('error');

        $this->target->update(['region' => 'ID', 'status' => 'expired']);
        $this->post('/marketplace/copy-products', ['source' => $this->source->id, 'target' => $this->target->id, 'items' => [11], 'item_status' => 'source', 'stock_mode' => 'source'])
            ->assertSessionHas('error');

        $this->assertSame(0, ShopeeProductCopy::count());
        Http::assertNothingSent();
    }

    public function test_requires_shopee_copy_permission_and_admin_has_it_by_default(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole(Role::findByName('Staff Gudang'));
        $this->actingAs($staff)->get('/marketplace/copy-products')->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole(Role::findByName('Admin'));
        $this->actingAs($admin)->get('/marketplace/copy-products')->assertOk()->assertSee('Salin Produk');
    }
}
