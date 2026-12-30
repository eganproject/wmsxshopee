<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Carton;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API Inventori untuk frontend Next.js: Stok (per SKU / lokasi / paket), Kartu Stok, Mutasi Stok. */
class ApiInventoryStockTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $binA;

    private ProductVariant $medium;

    private ProductVariant $large;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $binB = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->medium = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991000001', 'is_active' => true]);
        $this->large = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true, 'min_stock' => 5]);

        app(StockService::class)->record(
            ['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'reference' => 'PO-1'],
            [
                ['product_variant_id' => $this->medium->id, 'to_location_id' => $this->binA->id, 'qty' => 6],
                ['product_variant_id' => $this->medium->id, 'to_location_id' => $binB->id, 'qty' => 4],
                ['product_variant_id' => $this->large->id, 'to_location_id' => null, 'qty' => 5],
            ],
        );

        $this->actingAs(User::where('username', 'superadmin')->first());

        // Pesanan 1: 3 KAOS-M dikonfirmasi lalu diambil dari bin A; pesanan 2: draft 8 KAOS-M.
        $this->order('ORD-1', 'confirm', [[$this->medium, 3]]);
        $first = SalesOrder::where('external_number', 'ORD-1')->with('items')->firstOrFail();
        $this->post("/sales/orders/{$first->id}/pick", ['picks' => [$first->items[0]->id => [['warehouse_location_id' => $this->binA->id, 'qty' => 3]]]])->assertSessionHasNoErrors();
        $this->order('ORD-2', 'draft', [[$this->medium, 8]]);
    }

    /** @param  list<array{0: ProductVariant, 1: int}>  $lines */
    private function order(string $number, string $action, array $lines): void
    {
        $this->post('/sales/orders', [
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'channel_name' => 'Shopee Toko A',
            'external_number' => $number,
            'customer_name' => 'Budi',
            'action' => $action,
            'items' => array_map(fn ($line) => ['product_variant_id' => $line[0]->id, 'qty' => $line[1], 'price' => 10000], $lines),
        ])->assertSessionHasNoErrors();
    }

    public function test_stock_per_sku_with_filters_and_search(): void
    {
        $response = $this->getJson('/api/inventory/stocks')->assertOk();
        $this->assertSame('variant', $response->json('mode'));
        $rows = collect($response->json('rows'))->keyBy('sku');
        $this->assertSame([10, 3, 7, 8, 2], [$rows['KAOS-M']['on_hand'], $rows['KAOS-M']['reserved'], $rows['KAOS-M']['available'], $rows['KAOS-M']['held'], $rows['KAOS-M']['location_count']]);
        $this->assertSame('short', $rows['KAOS-M']['status']['key']);
        $this->assertSame('Kurang', $rows['KAOS-M']['status']['label']);
        $this->assertNull($rows['KAOS-M']['sellable']);
        $this->assertStringContainsString('search=KAOS-M', $rows['KAOS-M']['orders_url']);
        $this->assertStringContainsString('status=draft', $rows['KAOS-M']['drafts_url']);
        $this->assertArrayNotHasKey('totals', $response->json());
        $this->assertSame(2, $response->json('pagination.total'));
        $this->assertSame(25, $response->json('pagination.per_page'));
        $this->assertSame([25, 50, 100], $response->json('options.per_page'));
        $this->assertSame(50, $this->getJson('/api/inventory/stocks?per_page=50')->json('pagination.per_page'));
        $this->assertSame(25, $this->getJson('/api/inventory/stocks?per_page=7')->json('pagination.per_page'));
        $this->assertSame(['ordered', 'short', 'low', 'out'], collect($response->json('options.filters'))->pluck('value')->all());
        $this->assertStringContainsString('export=xlsx', $response->json('urls.export'));
        // Belum ada koli nyata & Isi per Koli kosong → tidak ada info koli.
        $this->assertNull($rows['KAOS-M']['carton']);
        $this->assertArrayNotHasKey('cartons', $rows['KAOS-M']);

        // Filter cepat + satu gudang → kolom stok jual.
        $short = $this->getJson("/api/inventory/stocks?status=short&warehouse={$this->warehouse->id}")->assertOk();
        $this->assertSame(['KAOS-M'], collect($short->json('rows'))->pluck('sku')->all());
        $this->assertTrue($short->json('show_sellable'));
        $this->assertIsInt($short->json('rows.0.sellable'));
        $this->assertSame('short', $short->json('filter'));

        // Cari barcode & banyak kata sekaligus.
        $this->assertSame(['KAOS-M'], collect($this->getJson('/api/inventory/stocks?search=8991000001')->json('rows'))->pluck('sku')->all());
        $multi = $this->getJson('/api/inventory/stocks?search='.urlencode("KAOS-M\nKAOS-L"))->assertOk();
        $this->assertSame(2, $multi->json('search_terms'));
        $this->assertSame(2, $multi->json('pagination.total'));
    }

    public function test_carton_info_per_sku_and_per_location(): void
    {
        // Perkiraan dari Isi per Koli bila belum ada koli nyata: ditandai ≈, tanpa tautan.
        $this->large->update(['pcs_per_carton' => 2]);
        $estimate = collect($this->getJson('/api/inventory/stocks')->json('rows'))->firstWhere('sku', 'KAOS-L')['carton'];
        $this->assertSame([0, 5, '≈ 2 koli + 1 pcs', null], [$estimate['count'], $estimate['loose'], $estimate['text'], $estimate['url']]);

        // Dua koli nyata KAOS-M di bin A (isi 2 + 3 pcs) → 5 pcs dari 10 fisik di luar koli.
        foreach ([['K-01', 2], ['K-02', 3]] as [$code, $qty]) {
            Carton::create(['code' => $code, 'warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->medium->id, 'warehouse_location_id' => $this->binA->id,
                'qty_initial' => $qty, 'qty_current' => $qty, 'status' => 'stored', 'source' => 'import', 'received_at' => now()]);
        }
        // Koli kosong tidak dihitung.
        Carton::create(['code' => 'K-00', 'warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->medium->id, 'warehouse_location_id' => $this->binA->id,
            'qty_initial' => 4, 'qty_current' => 0, 'status' => 'empty', 'source' => 'import', 'received_at' => now()]);

        $row = collect($this->getJson('/api/inventory/stocks')->json('rows'))->firstWhere('sku', 'KAOS-M')['carton'];
        $this->assertSame([2, 5, 5, '2 koli (5 pcs) · 5 pcs lepas'], [$row['count'], $row['pcs'], $row['loose'], $row['text']]);
        $this->assertStringContainsString("variant={$this->medium->id}", $row['url']);
        $this->assertStringContainsString('status=active', $row['url']);

        // Per lokasi: hanya bin A yang berkoli; bin B tetap tanpa info.
        $rows = collect($this->getJson("/api/inventory/stocks?view=location&warehouse={$this->warehouse->id}")->json('rows'));
        $binA = $rows->firstWhere('location', 'A01-01-01')['carton'];
        $this->assertSame([2, 5, 1, '2 koli (5 pcs) · 1 pcs lepas'], [$binA['count'], $binA['pcs'], $binA['loose'], $binA['text']]);
        $this->assertStringContainsString("location={$this->binA->id}", $binA['url']);
        $this->assertNull($rows->firstWhere('location', 'A01-01-02')['carton']);

        // Halaman Blade memakai data yang sama.
        auth()->forgetGuards();
        auth()->shouldUse('web');
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->get('/inventory/stocks')->assertOk()->assertSee('2 koli (5 pcs) · 5 pcs lepas');
        $this->get('/inventory/stocks?view=location')->assertOk()->assertSee('2 koli (5 pcs) · 1 pcs lepas');
    }

    public function test_stock_per_location_and_bundle(): void
    {
        $location = $this->getJson('/api/inventory/stocks?view=location')->assertOk();
        $this->assertSame(15, $location->json('total_qty'));
        $binA = collect($location->json('rows'))->firstWhere('location', 'A01-01-01');
        $this->assertSame([6, 3, 3], [$binA['qty'], $binA['picked'], $binA['free']]);
        $this->assertNull(collect($location->json('rows'))->firstWhere('sku', 'KAOS-L')['location']);
        $this->assertStringContainsString('location=none', collect($location->json('rows'))->firstWhere('sku', 'KAOS-L')['card_url']);

        $bundle = Bundle::create(['sku' => 'PAKET-ML', 'name' => 'Paket M+L', 'is_active' => true]);
        $bundle->items()->create(['product_variant_id' => $this->medium->id, 'qty' => 1]);
        $bundle->items()->create(['product_variant_id' => $this->large->id, 'qty' => 2]);

        $bundles = $this->getJson('/api/inventory/stocks?view=bundle')->assertOk();
        $row = $bundles->json('rows.0');
        $this->assertSame('PAKET-ML', $row['sku']);
        // KAOS-M tersedia 7 → 7 paket; KAOS-L tersedia 5 / 2 → 2 paket: KAOS-L pembatas.
        $this->assertSame(2, $row['available']);
        $this->assertSame([false, true], collect($row['items'])->pluck('limiting')->all());
        $this->assertNotNull($row['edit_url']);
    }

    public function test_stock_card_and_scan_code(): void
    {
        $empty = $this->getJson('/api/inventory/stock-card')->assertOk();
        $this->assertNull($empty->json('variant'));
        $this->assertNull($empty->json('missing_code'));

        $card = $this->getJson("/api/inventory/stock-card?variant={$this->medium->id}&warehouse={$this->warehouse->id}")->assertOk();
        $this->assertSame('KAOS-M', $card->json('variant.sku'));
        // Picking belum mengurangi stok fisik (baru saat dikirim), jadi hanya ada barang masuk.
        $this->assertSame([0, 10, 0, 10], [$card->json('summary.opening'), $card->json('summary.in'), $card->json('summary.out'), $card->json('summary.closing')]);
        $rows = $card->json('rows');
        $this->assertCount(2, $rows);
        $this->assertSame('Barang Masuk', $rows[0]['type_label']);
        $this->assertSame('PO-1', $rows[0]['reference']);
        $this->assertSame(10, end($rows)['balance']);
        $this->assertSame(['A01-01-01', 'A01-01-02'], collect($card->json('options.locations'))->pluck('code')->all());

        $this->assertSame('KAOS-M', $this->getJson('/api/inventory/stock-card?code=8991000001')->json('variant.sku'));
        $miss = $this->getJson('/api/inventory/stock-card?code=NGAWUR')->assertOk();
        $this->assertNull($miss->json('variant'));
        $this->assertSame('NGAWUR', $miss->json('missing_code'));
    }

    public function test_movements_list_and_detail(): void
    {
        app(StockService::class)->record(
            ['type' => 'transfer', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()],
            [['product_variant_id' => $this->large->id, 'from_location_id' => null, 'to_location_id' => $this->binA->id, 'qty' => 2]],
        );

        $list = $this->getJson('/api/inventory/movements')->assertOk();
        $this->assertSame(2, $list->json('pagination.total'));
        $this->assertSame(['transfer', 'in'], collect($list->json('rows'))->pluck('type.key')->all());
        $this->assertSame('Transfer Lokasi', $list->json('rows.0.type.label'));
        $this->assertSame(['in'], collect($this->getJson('/api/inventory/movements?type=in')->json('rows'))->pluck('type.key')->all());
        $this->assertSame(1, $this->getJson('/api/inventory/movements?search=PO-1')->json('pagination.total'));
        $this->assertTrue($this->getJson('/api/inventory/movements?search=PO-1')->json('filtered'));

        $movement = StockMovement::where('type', 'in')->firstOrFail();
        $detail = $this->getJson("/api/inventory/movements/{$movement->id}")->assertOk();
        $this->assertSame($movement->number, $detail->json('movement.number'));
        $this->assertFalse($detail->json('movement.show_from'));
        $this->assertTrue($detail->json('movement.show_to'));
        $this->assertCount(3, $detail->json('items'));
        $this->assertSame(['A01-01-01', 'A01-01-02', 'Tanpa bin'], collect($detail->json('items'))->pluck('to')->all());
        $this->assertArrayHasKey('logs', $detail->json('history'));

        // Tanpa hak inventori: ditolak.
        $nobody = User::factory()->create(['is_active' => true]);
        $this->actingAs($nobody)->getJson('/api/inventory/stocks')->assertForbidden();
        $this->actingAs($nobody)->getJson("/api/inventory/movements/{$movement->id}")->assertForbidden();
    }

    public function test_pages_do_not_change_stock_or_orders(): void
    {
        $before = [Stock::sum('qty'), SalesOrder::pluck('status', 'id')->all()];
        foreach (['/api/inventory/stocks', '/api/inventory/stocks?view=location', '/api/inventory/stocks?view=bundle', "/api/inventory/stock-card?variant={$this->medium->id}", '/api/inventory/movements'] as $url) {
            $this->getJson($url)->assertOk();
        }
        $this->assertSame($before, [Stock::sum('qty'), SalesOrder::pluck('status', 'id')->all()]);
    }
}
