<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $jakarta;

    private Warehouse $bandung;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->jakarta = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $this->bandung = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'min_stock' => 10, 'is_active' => true]);

        // Jakarta: masuk 20 kemarin, keluar 4 hari ini. Bandung: masuk 5 hari ini.
        $stock = app(StockService::class);
        $stock->record(['type' => 'in', 'warehouse_id' => $this->jakarta->id, 'movement_date' => today()->subDay()->toDateString()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => null, 'qty' => 20]]);
        $stock->record(['type' => 'out', 'warehouse_id' => $this->jakarta->id, 'movement_date' => today()->toDateString()],
            [['product_variant_id' => $this->variant->id, 'from_location_id' => null, 'qty' => 4]]);
        $stock->record(['type' => 'in', 'warehouse_id' => $this->bandung->id, 'movement_date' => today()->toDateString()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => null, 'qty' => 5]]);

        SalesOrder::create(['number' => 'SO-T1', 'status' => 'confirmed', 'warehouse_id' => $this->jakarta->id, 'order_date' => today(), 'customer_name' => 'Budi']);
        SalesOrder::create(['number' => 'SO-T2', 'status' => 'packed', 'warehouse_id' => $this->bandung->id, 'order_date' => today(), 'customer_name' => 'Sari']);
        SalesOrder::create(['number' => 'SO-T3', 'status' => 'shipped', 'warehouse_id' => $this->jakarta->id, 'order_date' => today(), 'customer_name' => 'Andi', 'shipped_at' => now()]);
    }

    public function test_dashboard_summarises_orders_stock_and_movements(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());

        $response = $this->get('/dashboard')->assertOk()
            ->assertSee('Pesanan per Status')->assertSee('Pergerakan Barang 14 Hari')
            ->assertSee('Penerimaan Hari Ini')->assertSee('Aktivitas Terbaru');

        $orders = $response->viewData('orders');
        $this->assertSame(2, $orders['open']);
        $this->assertSame(1, $orders['shipped_today']);
        $this->assertSame(1, $orders['counts']['packed']);

        // Dihitung per gudang: Jakarta 16 aman, Bandung 5 (<= 10) menipis.
        $this->assertSame(1, $response->viewData('lowStock')['count']);
        $this->assertSame('BDG01', $response->viewData('lowStock')['rows']->first()->warehouse_code);

        $chart = $response->viewData('chart');
        $this->assertCount(14, $chart['days']);
        $this->assertSame(25, $chart['in']);
        $this->assertSame(4, $chart['out']);
        $this->assertSame(['in' => 5, 'out' => 4], array_intersect_key($chart['days']->last(), ['in' => 0, 'out' => 0]));
    }

    public function test_warehouse_filter_narrows_every_panel(): void
    {
        $this->actingAs(User::where('username', 'superadmin')->first());

        $response = $this->get('/dashboard?warehouse='.$this->bandung->id)->assertOk();

        $this->assertSame(1, $response->viewData('orders')['open']);
        $this->assertSame(0, $response->viewData('orders')['shipped_today']);
        $this->assertSame(5, $response->viewData('chart')['in']);
        $this->assertSame(0, $response->viewData('chart')['out']);

        // Bandung hanya punya 5 (< 10), pesanan packed tanpa item tidak mencadangkan apa pun.
        $lowStock = $response->viewData('lowStock');
        $this->assertSame(1, $lowStock['count']);
        $this->assertSame('KAOS-M', $lowStock['rows']->first()->sku);
        $this->assertSame(5, (int) $lowStock['rows']->first()->available);
        $response->assertSee('KAOS-M');
    }

    public function test_panels_follow_permissions(): void
    {
        $role = Role::create(['name' => 'Penjualan', 'guard_name' => 'web']);
        $role->syncPermissions(['dashboard.view', 'sales.view']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $response = $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee('Pesanan per Status')
            ->assertDontSee('Stok Menipis')->assertDontSee('Pergerakan Barang')
            ->assertDontSee('Penerimaan Hari Ini')->assertDontSee('Aktivitas Terbaru');

        $this->assertNull($response->viewData('lowStock'));
        $this->assertNull($response->viewData('chart'));
        $this->assertNull($response->viewData('receipts'));
        $this->assertNull($response->viewData('activities'));
    }

    public function test_daily_shipment_recap_counts_shipped_couriers_per_day(): void
    {
        $jne = Courier::create(['code' => 'TJNE', 'name' => 'JNE Uji', 'is_active' => true]);
        $spx = Courier::create(['code' => 'TSPX', 'name' => 'SPX Uji', 'is_active' => true]);
        $make = fn (string $number, array $attrs) => SalesOrder::create(array_merge([
            'number' => $number, 'status' => 'shipped', 'warehouse_id' => $this->jakarta->id, 'order_date' => today(),
            'customer_name' => 'Pembeli', 'delivery_type' => 'courier', 'shipped_at' => now(),
        ], $attrs));

        $make('SO-R1', ['courier_id' => $jne->id]);
        $make('SO-R2', ['courier_id' => $jne->id, 'shipped_at' => now()->subDay()]);
        $make('SO-R3', ['courier_id' => $spx->id, 'warehouse_id' => $this->bandung->id]);
        // Belum diatur kurir tetap dihitung di baris sendiri.
        $make('SO-R4', ['courier_id' => null]);
        // Tidak ikut: diambil pembeli, belum dikirim, dan di luar rentang.
        $make('SO-R5', ['courier_id' => $jne->id, 'delivery_type' => 'self_pickup']);
        $make('SO-R6', ['courier_id' => $jne->id, 'status' => 'packed', 'shipped_at' => null]);
        $make('SO-R7', ['courier_id' => $spx->id, 'shipped_at' => now()->subDays(10)]);

        $this->actingAs(User::where('username', 'superadmin')->first());

        $response = $this->get('/dashboard')->assertOk()->assertSee('Rekap Resi Harian per Ekspedisi')->assertSee('JNE Uji');
        $resi = $response->viewData('resi');
        $this->assertCount(7, $resi['days']);
        $this->assertTrue($resi['days']->last()->isToday());
        // SO-T3 dari setUp (tanpa kurir, hari ini) ikut baris "Kurir belum diatur".
        $this->assertSame(5, $resi['total']);
        $rows = $resi['rows']->keyBy('name');
        $this->assertSame(2, $rows['JNE Uji']['total']);
        $this->assertSame(1, $rows['JNE Uji']['days']->last());
        $this->assertSame(1, $rows['JNE Uji']['days'][5]);
        $this->assertSame(1, $rows['SPX Uji']['total']);
        $this->assertSame(2, $rows['Kurir belum diatur']['total']);
        $this->assertSame(4, $resi['day_totals']->last());

        // Filter gudang & rentang tanggal.
        $resi = $this->get('/dashboard?warehouse='.$this->bandung->id)->assertOk()->viewData('resi');
        $this->assertSame(['SPX Uji' => 1], $resi['rows']->pluck('total', 'name')->all());

        $resi = $this->get('/dashboard?resi_from='.today()->subDays(13)->toDateString().'&resi_to='.today()->toDateString())->assertOk()->viewData('resi');
        $this->assertCount(14, $resi['days']);
        $this->assertSame(2, $resi['rows']->keyBy('name')['SPX Uji']['total']);

        // Rentang terbalik dibalik, lebih dari 31 hari dipotong, tanggal rusak diabaikan.
        $resi = $this->get('/dashboard?resi_from='.today()->toDateString().'&resi_to='.today()->subDays(2)->toDateString())->assertOk()->viewData('resi');
        $this->assertCount(3, $resi['days']);
        $resi = $this->get('/dashboard?resi_from='.today()->subDays(90)->toDateString())->assertOk()->viewData('resi');
        $this->assertCount(31, $resi['days']);
        $this->get('/dashboard?resi_from=bukan-tanggal')->assertOk();
    }

    public function test_daily_shipment_recap_links_to_filtered_order_list(): void
    {
        $jne = Courier::create(['code' => 'TJNE', 'name' => 'JNE Uji', 'is_active' => true]);
        SalesOrder::create(['number' => 'SO-R1', 'status' => 'shipped', 'warehouse_id' => $this->jakarta->id, 'order_date' => today(),
            'customer_name' => 'Pembeli', 'delivery_type' => 'courier', 'shipped_at' => now(), 'courier_id' => $jne->id, 'tracking_number' => 'JNE123']);

        $this->actingAs(User::where('username', 'superadmin')->first());

        $url = route('sales.orders.index', ['date_by' => 'shipped', 'courier' => $jne->id, 'from' => today()->toDateString(), 'to' => today()->toDateString()]);
        $this->get('/dashboard')->assertOk()->assertSee(e($url), false);
        $this->get($url)->assertOk()->assertSee('SO-R1')->assertDontSee('SO-T3');
    }
}
