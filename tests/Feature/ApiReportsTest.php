<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use App\Support\ReportsMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API Laporan untuk frontend Next.js (fase 4a): menu + isi tiap laporan dalam bentuk deklaratif. */
class ApiReportsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $bin;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->bin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'min_stock' => 10, 'is_active' => true]);
        $other = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'min_stock' => 2, 'is_active' => true]);

        $stock = app(StockService::class);
        $header = fn ($type, $date) => ['type' => $type, 'warehouse_id' => $this->warehouse->id, 'movement_date' => $date];
        $stock->record($header('in', now()->subMonth()->startOfMonth()->toDateString()), [
            ['product_variant_id' => $this->variant->id, 'to_location_id' => $this->bin->id, 'qty' => 12],
            ['product_variant_id' => $other->id, 'to_location_id' => null, 'qty' => 6],
        ]);
        $stock->record($header('out', now()->toDateString()), [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->bin->id, 'qty' => 5]]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    /** Nyalakan flag Next.js dengan peta halaman yang dipakai laporan (config pages kosong saat env NEXT_FRONTEND mati). */
    private function enableNext(): void
    {
        config(['frontend.enabled' => true, 'frontend.pages' => [
            'reports.index' => '/laporan', 'reports.stock-locations' => '/laporan/stok-per-lokasi', 'reports.balance' => '/laporan/saldo-per-tanggal',
            'reports.movements' => '/laporan/pergerakan-barang', 'reports.moving' => '/laporan/fast-slow-moving', 'reports.min-stock' => '/laporan/stok-minimum',
            'reports.reorder' => '/laporan/saran-pembelian', 'reports.runout' => '/laporan/prakiraan-stok-habis', 'reports.lost-items' => '/laporan/barang-hilang',
            'reports.request-fulfillment' => '/laporan/pemenuhan-permintaan', 'reports.receiving-queue' => '/laporan/antrean-penerimaan', 'reports.cartons' => '/laporan/koli-per-sku', 'reports.rework' => '/laporan/hasil-rework',
            'inventory.stocks.index' => '/inventori/stok', 'inventory.stock-card.index' => '/inventori/kartu-stok', 'inventory.sku-settings.index' => '/inventori/sku-gudang',
        ]]);
    }

    public function test_menu_and_every_report_render_for_next(): void
    {
        $this->enableNext();

        $menu = $this->getJson('/api/reports')->assertOk()->json();
        $this->assertCount(4, $menu['groups']);
        $this->assertSame('/app/laporan/stok-per-lokasi', $menu['groups'][0]['items'][0]['href']);

        foreach (ReportsMenu::items() as $item) {
            $res = $this->getJson('/api/reports/'.$item['slug'])->assertOk()->json();
            $this->assertSame($item['label'], $res['report']['title'], $item['slug']);
            $this->assertNotEmpty($res['columns'], $item['slug']);
            $this->assertNotEmpty($res['cards'], $item['slug']);
            $this->assertCount(12, $res['tabs']);
            $this->assertStringContainsString('export=xlsx', $res['urls']['export']);
            $this->assertSame('/app/laporan', $res['urls']['index']);
            // Setiap baris punya sel untuk tiap kolom.
            foreach ($res['rows'] as $row) {
                $this->assertSame(collect($res['columns'])->pluck('key')->sort()->values()->all(), collect(array_keys($row))->sort()->values()->all(), $item['slug']);
            }
        }
    }

    public function test_stock_locations_rows_and_filters(): void
    {
        $this->enableNext();

        $res = $this->getJson('/api/reports/stock-locations?warehouse='.$this->warehouse->id)->assertOk()->json();
        $this->assertSame('Total Stok', $res['cards'][0]['label']);
        $this->assertSame('13', $res['cards'][0]['value']);
        $this->assertSame('6', $res['cards'][3]['value']);
        $this->assertSame('amber', $res['cards'][3]['tone']);
        $this->assertTrue($res['filtered']);
        $this->assertSame(['zone'], collect($res['filters'])->firstWhere('name', 'warehouse')['clears']);
        $this->assertStringContainsString('JKT01 · A', collect($res['filters'])->firstWhere('name', 'zone')['options'][2]['text']);

        $rows = collect($res['rows']);
        $binRow = $rows->first(fn ($r) => $r['sku']['text'] === 'KAOS-M');
        $this->assertSame('A01-01-01', $binRow['location']['text']);
        $this->assertSame('7', $binRow['qty']['text']);
        $this->assertStringStartsWith('/app/inventori/kartu-stok?', $binRow['sku']['href']);
        $unbinned = $rows->first(fn ($r) => $r['sku']['text'] === 'KAOS-L');
        $this->assertSame('Tanpa bin', $unbinned['location']['text']);
        $this->assertSame('amber', $unbinned['location']['tone']);

        $this->getJson('/api/reports/stock-locations?zone=none')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/api/reports/stock-locations?search=KAOS-L&zone='.$this->bin->rack->zone->id)->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_min_stock_and_runout_cards_link_back_to_next_page(): void
    {
        $this->enableNext();

        $res = $this->getJson('/api/reports/stok-minimum')->assertOk()->json();
        $this->assertSame('1 SKU', $res['cards'][0]['value']);
        $this->assertSame('rose', $res['cards'][0]['tone']);
        $row = collect($res['rows'])->firstWhere('sku.text', 'KAOS-M');
        $this->assertSame('Menipis', $row['status']['badge']['label']);
        $this->assertStringStartsWith('/app/inventori/stok?', $row['sku']['href']);
        $this->assertSame('/app/inventori/sku-gudang', $res['actions'][0]['href']);

        $res = $this->getJson('/api/reports/prakiraan-stok-habis?status=out&warehouse='.$this->warehouse->id)->assertOk()->json();
        $out = collect($res['cards'])->firstWhere('label', 'Habis');
        $this->assertTrue($out['active']);
        // Klik kartu yang aktif = lepas filter status, tetap di halaman Next dan bawa filter lain.
        $this->assertSame('/app/laporan/prakiraan-stok-habis?warehouse='.$this->warehouse->id, $out['href']);
        $this->assertSame('/app/laporan/prakiraan-stok-habis?status=critical&warehouse='.$this->warehouse->id, collect($res['cards'])->firstWhere('label', 'Kritis')['href']);
    }

    public function test_movements_hides_seller_income_without_permission_and_reports_need_permission(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('reports.view');
        $this->actingAs($viewer);

        $res = $this->getJson('/api/reports/pergerakan-barang?from='.now()->startOfMonth()->toDateString())->assertOk()->json();
        $this->assertNotContains('received', collect($res['columns'])->pluck('key')->all());
        $this->assertSame('Omset', $res['cards'][5]['label']);
        $row = collect($res['rows'])->firstWhere('sku.text', 'KAOS-M');
        $this->assertSame('12', $row['opening']['text']);
        $this->assertSame('5', $row['qty_out']['text']);
        $this->assertSame('7', $row['closing']['text']);
        $this->assertNull($row['action']['action']);

        $this->getJson('/api/reports/tidak-ada')->assertNotFound();

        $this->actingAs(User::factory()->create(['is_active' => true]));
        $this->getJson('/api/reports')->assertForbidden();
        $this->getJson('/api/reports/stok-per-lokasi')->assertForbidden();
    }
}
