<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\ShopeeShop;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\SearchTerms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kotak cari banyak SKU sekaligus (gaya Ginee) di semua daftar yang berhubungan dengan produk:
 * isi dipecah per baris / koma / titik koma, banyak kata dicocokkan persis.
 */
class MultiSkuSearchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ProductVariant $m;

    private ProductVariant $l;

    private ProductVariant $xl;

    private ShopeeShop $shop;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $pcs = Unit::where('code', 'PCS')->value('id');

        $kaos = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => $pcs, 'has_variants' => true, 'is_active' => true]);
        $this->m = $kaos->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991000001', 'is_active' => true, 'min_stock' => 5]);
        $this->l = $kaos->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'barcode' => '8991000002', 'is_active' => true, 'min_stock' => 5]);
        $this->xl = $kaos->variants()->create(['sku' => 'KAOS-XL', 'name' => 'XL', 'is_active' => true, 'min_stock' => 5]);
        $topi = Product::create(['sku' => 'TOPI', 'name' => 'Topi Baseball', 'unit_id' => $pcs, 'is_active' => true]);
        $topi->variants()->create(['sku' => 'TOPI', 'name' => null, 'is_active' => true, 'min_stock' => 5]);
        Product::create(['sku' => 'JAKET', 'name' => 'Jaket Hoodie', 'unit_id' => $pcs, 'is_active' => true])
            ->variants()->create(['sku' => 'JAKET', 'is_active' => true]);
        ProductBarcode::create(['product_variant_id' => $this->xl->id, 'barcode' => 'ALIAS-XL']);

        $paket = Bundle::create(['sku' => 'PAKET-ML', 'name' => 'Paket M+L', 'price' => 1, 'is_active' => true]);
        $paket->items()->createMany([['product_variant_id' => $this->m->id, 'qty' => 1], ['product_variant_id' => $this->l->id, 'qty' => 1]]);
        Bundle::create(['sku' => 'PAKET-TOPI', 'name' => 'Paket Topi', 'price' => 1, 'is_active' => true]);
        Bundle::create(['sku' => 'PAKET-LAIN', 'name' => 'Paket Lain', 'price' => 1, 'is_active' => true]);

        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->m->id, 'to_location_id' => null, 'qty' => 1],
            ['product_variant_id' => $this->l->id, 'to_location_id' => null, 'qty' => 2],
            ['product_variant_id' => $this->xl->id, 'to_location_id' => null, 'qty' => 3],
        ]);

        $this->shop = ShopeeShop::create([
            'environment' => 'live', 'shop_id' => 555, 'shop_name' => 'Toko Oranye', 'region' => 'ID', 'warehouse_id' => $this->warehouse->id,
            'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3),
        ]);
        $this->shop->mappings()->createMany([
            ['item_id' => 11, 'model_id' => 101, 'shopee_sku' => 'SHP-M', 'item_name' => 'Kaos Premium', 'model_name' => 'M', 'product_variant_id' => $this->m->id, 'channel_status' => 'NORMAL'],
            ['item_id' => 22, 'model_id' => 0, 'shopee_sku' => 'SHP-TOPI', 'item_name' => 'Topi Keren', 'channel_status' => 'NORMAL'],
            ['item_id' => 33, 'model_id' => 0, 'shopee_sku' => 'SHP-JAKET', 'item_name' => 'Jaket Hangat', 'channel_status' => 'NORMAL'],
        ]);
    }

    /** @return list<string> */
    private function skus(string $url, string $key = 'sku'): array
    {
        return collect($this->getJson($url)->assertOk()->json('rows'))
            ->map(fn ($row) => is_array($row[$key] ?? null) ? $row[$key]['text'] : ($row[$key] ?? null))->sort()->values()->all();
    }

    private function q(string ...$terms): string
    {
        return urlencode(implode("\n", $terms));
    }

    public function test_terms_split_on_newline_comma_semicolon_and_dedupe(): void
    {
        $this->assertSame(['KAOS-M', 'KAOS-L', 'Kaos Polos', 'TOPI'], SearchTerms::parse("KAOS-M, KAOS-L;\r\n Kaos Polos \n\nTOPI, KAOS-M"));
        $this->assertSame([], SearchTerms::parse(" ,;\n"));
        $this->assertSame(['a', 'b'], SearchTerms::parse('a,b,c', 2));
        $this->assertSame('%50\%\_off%', SearchTerms::like('50%_off'));
    }

    public function test_product_lists_match_many_skus_exactly(): void
    {
        // Produk: SKU produk, SKU varian, barcode, alias barcode, nama — satu kata tetap "mengandung".
        $this->assertSame(['KAOS', 'TOPI'], $this->skus('/api/master/products?search='.$this->q('KAOS-M', 'Topi Baseball')));
        $this->assertSame(['KAOS'], $this->skus('/api/master/products?search='.$this->q('8991000002', 'ALIAS-XL')));
        $this->assertSame(['KAOS'], $this->skus('/api/master/products?search='.urlencode('olos')));

        // Produk Paket: SKU / nama paket atau SKU barang isi.
        $this->assertSame(['PAKET-ML', 'PAKET-TOPI'], $this->skus('/api/master/bundles?search='.$this->q('KAOS-L', 'PAKET-TOPI')));
        $this->assertSame(['PAKET-LAIN', 'PAKET-ML', 'PAKET-TOPI'], $this->skus('/api/master/bundles?search=paket'));

        // Barcode alias: alias, SKU, atau barcode utama varian.
        $this->assertSame(['KAOS-XL'], $this->skus('/api/master/barcodes?search='.$this->q('ALIAS-XL', 'TIDAK-ADA')));
        $this->assertSame(['KAOS-XL'], $this->skus('/api/master/barcodes?search='.$this->q('KAOS-XL', 'X')));

        // SKU per Gudang.
        $this->assertSame(['KAOS-L', 'TOPI'], $this->skus("/api/inventory/sku-settings?warehouse={$this->warehouse->id}&search=".$this->q('KAOS-L', 'TOPI')));
        $this->assertSame(['KAOS-M'], $this->skus("/api/inventory/sku-settings?warehouse={$this->warehouse->id}&search=".$this->q('8991000001', 'nama-tak-ada')));
    }

    public function test_marketplace_lists_match_many_skus_exactly(): void
    {
        // Produk Channel: SKU channel / ID produk / nama, persis.
        $names = fn (string $search) => collect($this->getJson('/api/marketplace/channel-products?search='.$search)->assertOk()->json('rows'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Jaket Hangat', 'Kaos Premium'], $names($this->q('SHP-M', '33')));
        $this->assertSame(['Jaket Hangat', 'Kaos Premium', 'Topi Keren'], $names(urlencode('SHP')));

        // Status Produk marketplace (varian & paket).
        $this->assertSame(['KAOS-M', 'TOPI'], $this->skus('/api/marketplace/products?search='.$this->q('KAOS-M', 'TOPI')));
        $this->assertSame(['PAKET-ML'], $this->skus('/api/marketplace/products?type=bundle&search='.$this->q('PAKET-ML', 'KAOS-M')));

        // Pemetaan SKU per toko: SKU channel, item ID, atau SKU Optima yang dipetakan.
        $base = "/api/marketplace/shops/shopee/{$this->shop->id}/mappings?search=";
        $this->assertSame(['SHP-JAKET', 'SHP-TOPI'], $this->skus($base.$this->q('SHP-TOPI', '33')));
        $this->assertSame(['SHP-M'], $this->skus($base.$this->q('KAOS-M', 'TIDAK-ADA')));
    }

    public function test_reports_match_many_skus_exactly(): void
    {
        $minStock = fn (string $search) => $this->skus('/api/reports/min-stock?show=all&search='.$search);
        $this->assertSame(['KAOS-L', 'KAOS-M'], $minStock($this->q('KAOS-M', '8991000002')));
        $this->assertSame(['KAOS-L', 'KAOS-M', 'KAOS-XL'], $minStock(urlencode('kaos')));

        // Filter cari laporan ditandai sebagai kotak banyak baris di Next.js.
        $this->getJson('/api/reports/min-stock')->assertOk()->assertJsonPath('filters.0.multi_placeholder', 'Satu SKU / barcode per baris.');

        // Laporan yang disaring di PHP (Fast/Slow Moving) dan saldo per tanggal.
        $this->assertSame(['KAOS-L', 'KAOS-M'], $this->skus('/api/reports/moving?search='.$this->q('kaos-m', 'KAOS-L')));
        $this->assertSame(['KAOS-L', 'KAOS-XL'], $this->skus('/api/reports/balance?group=sku&search='.$this->q('KAOS-L', 'KAOS-XL')));
        $this->assertSame(['KAOS-L', 'KAOS-XL'], $this->skus('/api/reports/stock-locations?search='.$this->q('KAOS-L', 'KAOS-XL')));
    }
}
