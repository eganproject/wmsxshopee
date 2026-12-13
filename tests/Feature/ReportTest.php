<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $bin;

    private ProductVariant $variant;

    private ProductVariant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->bin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'min_stock' => 10, 'is_active' => true]);
        $this->other = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'min_stock' => 2, 'is_active' => true]);

        $stock = app(StockService::class);
        $header = fn ($type, $date) => ['type' => $type, 'warehouse_id' => $this->warehouse->id, 'movement_date' => $date];

        // Bulan lalu: KAOS-M 12 masuk bin. Bulan ini: 5 keluar, -1 penyesuaian, transfer 3 ke tanpa bin.
        $stock->record($header('in', now()->subMonth()->startOfMonth()->toDateString()), [
            ['product_variant_id' => $this->variant->id, 'to_location_id' => $this->bin->id, 'qty' => 12],
            ['product_variant_id' => $this->other->id, 'to_location_id' => null, 'qty' => 6],
        ]);
        $stock->record($header('out', now()->toDateString()), [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->bin->id, 'qty' => 5]]);
        $stock->record($header('adjustment', now()->toDateString()), [['product_variant_id' => $this->variant->id, 'to_location_id' => $this->bin->id, 'qty' => -1]]);
        $stock->record($header('transfer', now()->toDateString()), [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->bin->id, 'to_location_id' => null, 'qty' => 3]]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    /** @return array<int, array<int, mixed>> */
    private function readXlsx(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
        file_put_contents($path, $content);
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        return $rows;
    }

    public function test_stock_per_location_includes_unbinned_and_exports(): void
    {
        $this->get(route('reports.stock-locations'))->assertOk()
            ->assertSee('A01-01-01')->assertSee('Tanpa bin')->assertSee('KAOS-L');

        $this->get(route('reports.stock-locations', ['zone' => 'none']))->assertOk()
            ->assertSee('KAOS-L')->assertDontSee('A01-01-01');

        $response = $this->get(route('reports.stock-locations', ['export' => 'xlsx']))->assertOk();
        $rows = $this->readXlsx($response->streamedContent());
        $this->assertSame(['Gudang', 'Zona', 'Rak', 'Lokasi', 'SKU', 'Produk', 'Varian', 'Satuan', 'Stok'], $rows[0]);
        $this->assertSame(['JKT01', 'A', 'A01', 'A01-01-01', 'KAOS-M', 'Kaos Polos', 'M', 'PCS', 3], $rows[1]);
        $this->assertCount(4, $rows);
    }

    public function test_min_stock_uses_available_quantity(): void
    {
        // KAOS-M fisik 6 (< 10) → di bawah minimum. KAOS-L fisik 6, cadangan 3 → tersedia 3 (> 2) → aman.
        $order = SalesOrder::create(['number' => 'SO-T1', 'status' => 'confirmed', 'warehouse_id' => $this->warehouse->id, 'order_date' => now(), 'customer_name' => 'Budi']);
        $order->items()->create(['product_variant_id' => $this->other->id, 'qty' => 3, 'price' => 0]);

        $this->get(route('reports.min-stock'))->assertOk()->assertSee('KAOS-M')->assertDontSee('KAOS-L');
        $this->get(route('reports.min-stock', ['show' => 'all']))->assertOk()->assertSee('KAOS-L');

        // Cadangan 5 → tersedia 1 (<= 2) → ikut muncul.
        $order->items()->first()->update(['qty' => 5]);
        $rows = $this->readXlsx($this->get(route('reports.min-stock', ['export' => 'xlsx']))->streamedContent());
        $this->assertSame(['KAOS-M', 'Kaos Polos', 'M', 'JKT01', 'PCS', 10, 'Master Produk', 6, 0, 6, 4], $rows[1]);
        $this->assertSame(['KAOS-L', 'Kaos Polos', 'L', 'JKT01', 'PCS', 2, 'Master Produk', 6, 5, 1, 1], $rows[2]);
    }

    public function test_movement_report_summarises_period(): void
    {
        $from = now()->startOfMonth()->toDateString();
        $to = now()->toDateString();

        $this->get(route('reports.movements', ['from' => $from, 'to' => $to]))->assertOk()
            ->assertSee('KAOS-M')->assertDontSee('KAOS-L');

        $rows = $this->readXlsx($this->get(route('reports.movements', ['from' => $from, 'to' => $to, 'export' => 'xlsx']))->streamedContent());
        $this->assertSame(['SKU', 'Produk', 'Varian', 'Satuan', 'Saldo Awal', 'Masuk', 'Keluar', 'Penyesuaian', 'Saldo Akhir', 'Omset', 'Dana Diterima'], $rows[0]);
        // Barang keluar tanpa pesanan: omset 0.
        $this->assertSame(['KAOS-M', 'Kaos Polos', 'M', 'PCS', 12, 0, 5, -1, 6, 0, 0], $rows[1]);
        $this->assertCount(2, $rows);

        // Termasuk yang tidak bergerak & rentang bulan lalu.
        $this->get(route('reports.movements', ['from' => $from, 'to' => $to, 'all' => 1]))->assertOk()->assertSee('KAOS-L');
        $last = $this->readXlsx($this->get(route('reports.movements', [
            'from' => now()->subMonth()->startOfMonth()->toDateString(), 'to' => now()->subMonth()->endOfMonth()->toDateString(), 'export' => 'xlsx',
        ]))->streamedContent());
        $this->assertSame(['KAOS-L', 0, 6, 0, 0, 6], [$last[1][0], ...array_slice($last[1], 4, 5)]);
        $this->assertSame(['KAOS-M', 0, 12, 0, 0, 12], [$last[2][0], ...array_slice($last[2], 4, 5)]);
    }

    public function test_movement_report_adds_revenue_and_seller_income_per_sku(): void
    {
        $stock = app(StockService::class);
        $today = now()->toDateString();
        $out = fn (string $number, array $items) => $stock->record(
            ['type' => 'out', 'warehouse_id' => $this->warehouse->id, 'movement_date' => $today, 'reference' => $number], $items, protectOrders: false);
        $order = fn (string $number, array $extra = []) => SalesOrder::create([
            'number' => $number, 'status' => 'shipped', 'warehouse_id' => $this->warehouse->id, 'order_date' => $today, 'customer_name' => 'Budi', ...$extra,
        ]);

        // Manual: 2 × 75.000, belum ada dana diterima.
        $manual = $order('SO-R1');
        $manual->items()->create(['product_variant_id' => $this->variant->id, 'qty' => 2, 'price' => 75000]);
        $out('SO-R1', [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->bin->id, 'qty' => 2]]);

        // Shopee: omset 150.000, escrow 120.000 → dibagi 80.000 (KAOS-M) dan 40.000 (KAOS-L).
        $shopee = $order('SO-R2', ['shopee_escrow_amount' => 120000]);
        $shopee->items()->create(['product_variant_id' => $this->variant->id, 'qty' => 1, 'price' => 100000]);
        $shopee->items()->create(['product_variant_id' => $this->other->id, 'qty' => 1, 'price' => 50000]);
        $out('SO-R2', [
            ['product_variant_id' => $this->variant->id, 'from_location_id' => $this->bin->id, 'qty' => 1],
            ['product_variant_id' => $this->other->id, 'from_location_id' => null, 'qty' => 1],
        ]);

        // Paket 90.000 berisi 2 KAOS-M + 1 KAOS-L → 60.000 dan 30.000 (isi paket berharga 0).
        $bundle = Bundle::create(['sku' => 'PAKET-KAOS', 'name' => 'Paket Kaos', 'price' => 90000, 'is_active' => true]);
        $packed = $order('SO-R3');
        $line = $packed->bundles()->create(['bundle_id' => $bundle->id, 'qty' => 1, 'price' => 90000]);
        $packed->items()->create(['sales_order_bundle_id' => $line->id, 'bundle_component_qty' => 2, 'product_variant_id' => $this->variant->id, 'qty' => 2, 'price' => 0]);
        $packed->items()->create(['sales_order_bundle_id' => $line->id, 'bundle_component_qty' => 1, 'product_variant_id' => $this->other->id, 'qty' => 1, 'price' => 0]);
        $out('SO-R3', [
            ['product_variant_id' => $this->variant->id, 'from_location_id' => null, 'qty' => 2],
            ['product_variant_id' => $this->other->id, 'from_location_id' => null, 'qty' => 1],
        ]);

        // Barang Keluar Manual bukan penjualan: tidak masuk omset.
        $bkm = $order('BKM-R4', ['kind' => 'outbound']);
        $bkm->items()->create(['product_variant_id' => $this->other->id, 'qty' => 1, 'price' => 999999]);
        $out('BKM-R4', [['product_variant_id' => $this->other->id, 'from_location_id' => null, 'qty' => 1]]);

        $params = ['from' => now()->startOfMonth()->toDateString(), 'to' => $today];
        $this->get(route('reports.movements', $params))->assertOk()
            ->assertSee('Rp 310.000')->assertSee('Rp 80.000')->assertSee('Rp 120.000')
            ->assertViewHas('totals', fn ($t) => round((float) $t->revenue) == 390000 && round((float) $t->received) == 120000 && round((float) $t->unsettled) == 240000);

        $rows = $this->readXlsx($this->get(route('reports.movements', [...$params, 'export' => 'xlsx']))->streamedContent());
        $this->assertSame(['SKU', 'Produk', 'Varian', 'Satuan', 'Saldo Awal', 'Masuk', 'Keluar', 'Penyesuaian', 'Saldo Akhir', 'Omset', 'Dana Diterima'], $rows[0]);
        $this->assertSame(['KAOS-L', 3, 80000, 40000], [$rows[1][0], $rows[1][6], $rows[1][9], $rows[1][10]]);
        $this->assertSame(['KAOS-M', 10, 310000, 80000], [$rows[2][0], $rows[2][6], $rows[2][9], $rows[2][10]]);

        // Filter gudang lain: tidak ada omset. Tanpa hak sales.income kolom dana diterima disembunyikan.
        $other = Warehouse::create(['code' => 'SBY01', 'name' => 'Gudang Surabaya', 'is_active' => true]);
        $this->get(route('reports.movements', [...$params, 'warehouse' => $other->id, 'all' => 1]))->assertOk()
            ->assertViewHas('totals', fn ($t) => (float) $t->revenue == 0);

        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['reports.view']);
        $rows = $this->readXlsx($this->actingAs($viewer)->get(route('reports.movements', [...$params, 'export' => 'xlsx']))->streamedContent());
        $this->assertSame('Omset', end($rows[0]));
        $this->assertCount(10, $rows[1]);
        $this->get(route('reports.movements', $params))->assertOk()->assertSee('Rp 310.000')->assertDontSee('Dana Diterima');
    }

    public function test_balance_report_shows_totals_as_of_date(): void
    {
        // Hari ini: KAOS-M 12 - 5 - 1 = 6 (transfer antar bin tidak mengubah saldo), KAOS-L 6. Per gudang (default) dan per SKU.
        $this->get(route('reports.balance'))->assertOk()
            ->assertSee('KAOS-M')->assertSee('KAOS-L')->assertSee('JKT01')
            ->assertViewHas('totals', fn ($totals) => (int) $totals->qty === 12 && (int) $totals->row_count === 2 && (int) $totals->skus === 2);

        $this->get(route('reports.balance', ['group' => 'sku', 'zero' => 1]))->assertOk()
            ->assertViewHas('totals', fn ($totals) => (int) $totals->qty === 12 && (int) $totals->row_count === 2);

        // Akhir bulan lalu: belum ada mutasi keluar.
        $lastMonth = now()->subMonth()->endOfMonth()->toDateString();
        $rows = $this->readXlsx($this->get(route('reports.balance', ['date' => $lastMonth, 'export' => 'xlsx']))->streamedContent());
        $this->assertSame(['SKU', 'Produk', 'Varian', 'Gudang', 'Satuan', 'Saldo '.now()->subMonth()->endOfMonth()->format('d/m/Y'), 'Mutasi Terakhir'], $rows[0]);
        $this->assertSame(['KAOS-L', 'JKT01', 6], [$rows[1][0], $rows[1][3], $rows[1][5]]);
        $this->assertSame(['KAOS-M', 'JKT01', 12], [$rows[2][0], $rows[2][3], $rows[2][5]]);
        $this->assertCount(3, $rows);

        // Sebelum ada mutasi: kosong.
        $this->get(route('reports.balance', ['date' => now()->subMonths(2)->toDateString()]))->assertOk()
            ->assertDontSee('KAOS-M')
            ->assertViewHas('totals', fn ($totals) => (int) $totals->qty === 0 && (int) $totals->row_count === 0);
    }

    public function test_moving_report_classifies_all_skus_before_search_and_ignores_manual_outbound(): void
    {
        $stock = app(StockService::class);
        $header = fn ($type, $date, $reference = null) => ['type' => $type, 'warehouse_id' => $this->warehouse->id, 'movement_date' => $date, 'reference' => $reference];
        $product = Product::create(['sku' => 'TOPI', 'name' => 'Topi Hitam', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => false, 'is_active' => true]);
        $topi = $product->variants()->create(['sku' => 'TOPI', 'name' => null, 'is_active' => true]);
        $celana = Product::create(['sku' => 'CELANA', 'name' => 'Celana Panjang', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => false, 'is_active' => true])
            ->variants()->create(['sku' => 'CELANA', 'name' => null, 'is_active' => true]);

        // TOPI: 100 masuk, 95 terjual lewat 2 pesanan → fast (95% pertama). KAOS-M (5 terjual) mulai di 95% → slow.
        $stock->record($header('in', now()->subMonth()->toDateString()), [
            ['product_variant_id' => $topi->id, 'to_location_id' => null, 'qty' => 100],
            ['product_variant_id' => $celana->id, 'to_location_id' => null, 'qty' => 50],
        ]);
        $stock->record($header('out', now()->toDateString()), [['product_variant_id' => $topi->id, 'from_location_id' => null, 'qty' => 60]]);
        $stock->record($header('out', now()->toDateString()), [['product_variant_id' => $topi->id, 'from_location_id' => null, 'qty' => 35]]);

        // CELANA: 40 keluar lewat Barang Keluar Manual (sampel) → bukan penjualan, tetap "Tidak Bergerak".
        SalesOrder::create(['number' => 'BKM2612-0001', 'kind' => 'outbound', 'outbound_purpose' => 'sample', 'status' => 'shipped',
            'warehouse_id' => $this->warehouse->id, 'order_date' => today(), 'customer_name' => 'Marketing', 'shipped_at' => now()]);
        $stock->record($header('out', now()->toDateString(), 'BKM2612-0001'), [['product_variant_id' => $celana->id, 'from_location_id' => null, 'qty' => 40]]);

        $byClass = fn ($response) => $response->viewData('rows')->mapWithKeys(fn ($row) => [$row->sku => $row->class])->all();

        $all = $this->get(route('reports.moving'))->assertOk();
        $this->assertSame(['TOPI' => 'fast', 'KAOS-M' => 'slow', 'CELANA' => 'dead', 'KAOS-L' => 'dead'], $byClass($all));
        $topiRow = $all->viewData('rows')->firstWhere('sku', 'TOPI');
        $this->assertSame(2, $topiRow->out_count);
        $this->assertSame(5, $topiRow->stock);
        $this->assertSame(10, $all->viewData('rows')->firstWhere('sku', 'CELANA')->stock);

        // Mencari "KAOS" tidak boleh mengubah KAOS-M jadi fast: kelas tetap dari semua SKU.
        $search = $this->get(route('reports.moving', ['search' => 'kaos']))->assertOk();
        $this->assertSame(['KAOS-M' => 'slow', 'KAOS-L' => 'dead'], $byClass($search));
        $this->assertEqualsWithDelta(5.0, $search->viewData('rows')->firstWhere('sku', 'KAOS-M')->share, 0.01);
        $this->assertSame(1, $search->viewData('summary')['slow']['skus']);
        $this->assertSame(0, $search->viewData('summary')['fast']['skus']);

        // Filter kelas menyaring, bukan menghitung ulang.
        $this->assertSame(['KAOS-M' => 'slow'], $byClass($this->get(route('reports.moving', ['class' => 'slow']))->assertOk()));

        // Periode lampau: hanya SKU yang sudah ada waktu itu; penjualan bulan ini tidak ikut.
        $past = $this->get(route('reports.moving', [
            'from' => now()->subMonths(3)->toDateString(), 'to' => now()->subMonths(2)->toDateString(),
        ]))->assertOk();
        $this->assertSame([], $byClass($past));

        // Qty terjual sama persis → kelas sama walau urutan abjad berbeda.
        $stock->record($header('out', now()->toDateString()), [['product_variant_id' => $this->other->id, 'from_location_id' => null, 'qty' => 5]]);
        $tie = $byClass($this->get(route('reports.moving', ['fast' => 90, 'medium' => 95]))->assertOk());
        $this->assertSame($tie['KAOS-L'], $tie['KAOS-M']);
        $this->assertSame('fast', $tie['TOPI']);
    }

    public function test_reports_need_permission(): void
    {
        $staff = User::create(['name' => 'Staff', 'username' => 'staff', 'email' => 'staff@wms.local', 'password' => 'password', 'is_active' => true]);
        $staff->assignRole('Staff Gudang');

        $this->actingAs($staff)->get(route('reports.stock-locations'))->assertForbidden();
    }
}
