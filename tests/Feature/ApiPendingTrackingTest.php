<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\ShopeeShop;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Saklar Instan / Reguler (speed=fast|regular) dan halaman Cek Resi Pending. */
class ApiPendingTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'is_active' => true]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    private function order(string $number, array $attributes = []): SalesOrder
    {
        $order = SalesOrder::create([
            'number' => $number, 'status' => 'confirmed', 'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(), 'customer_name' => 'Pembeli '.$number, 'delivery_type' => 'courier',
            'created_by' => auth()->id(),
        ]);
        $order->forceFill($attributes)->save();
        $order->items()->create(['product_variant_id' => $this->variant->id, 'qty' => 1, 'price' => 10000]);

        return $order;
    }

    public function test_expedition_chips_can_combine_several_services(): void
    {
        $jne = Courier::firstOrCreate(['code' => 'JNE'], ['name' => 'JNE', 'is_active' => true]);
        $this->order('SO-SD', ['courier_id' => $jne->id, 'courier_service' => 'SPX Sameday']);
        $this->order('SO-IN', ['courier_id' => $jne->id, 'courier_service' => 'GoSend Instant']);
        $this->order('SO-PR', ['courier_id' => $jne->id, 'courier_service' => 'Instan Prioritas']);
        $this->order('SO-RG', ['courier_id' => $jne->id, 'courier_service' => 'JNE REG']);
        $this->order('SO-PU', ['delivery_type' => 'self_pickup']);

        $numbers = fn (string $query) => collect($this->getJson('/api/sales/orders?'.$query)->assertOk()->json('orders'))->pluck('number')->sort()->values()->all();

        // Satu chip seperti biasa; beberapa chip dipisah koma = salah satunya cocok.
        $this->assertSame(['SO-RG'], $numbers('speed=regular'));
        $this->assertSame(['SO-IN', 'SO-PR', 'SO-SD'], $numbers('speed=same_day,instant,instant_priority'));
        $this->assertSame(['SO-PR', 'SO-RG'], $numbers('speed=instant_priority,regular'));
        // Nilai lama dari saklar yang sudah dihapus tetap dikenal; nilai asing diabaikan.
        $this->assertSame(['SO-IN', 'SO-PR', 'SO-SD'], $numbers('speed=fast'));
        $this->assertSame(['SO-IN', 'SO-PR', 'SO-PU', 'SO-RG', 'SO-SD'], $numbers('speed=ngawur'));
        $this->assertSame('Same Day, Reguler', SalesOrder::speedLabel('regular,same_day'));
        $this->assertSame(['same_day', 'regular'], SalesOrder::speedFilters('regular,same_day'));

        // Jumlah chip tidak terpengaruh chip ekspedisi yang sedang dipilih.
        $chips = collect($this->getJson('/api/sales/orders?speed=regular')->json('chips.expeditions'))->keyBy('value');
        $this->assertSame([1, 1, 1, 1], [$chips['same_day']['count'], $chips['instant']['count'], $chips['instant_priority']['count'], $chips['regular']['count']]);

        // Halaman Blade & ekspor juga menerima beberapa nilai.
        auth()->forgetGuards();
        auth()->shouldUse('web');
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->get('/sales/orders?speed=instant_priority,regular')->assertOk()->assertSee('SO-PR')->assertSee('SO-RG')->assertDontSee('SO-SD');
    }

    public function test_source_switch_groups_marketplace_and_manual(): void
    {
        $shop = ShopeeShop::create(['environment' => 'test', 'shop_id' => 778, 'shop_name' => 'Toko Hijau', 'warehouse_id' => $this->warehouse->id, 'status' => 'connected']);
        $this->order('SO-SP', ['shopee_shop_id' => $shop->id, 'channel_name' => 'Toko Hijau']);
        $this->order('SO-WA', []);
        $this->order('BKM-1', ['kind' => 'outbound', 'outbound_purpose' => 'sample']);

        $all = $this->getJson('/api/sales/orders')->assertOk();
        $groups = collect($all->json('source_groups'))->keyBy('key');
        $this->assertSame([3, 1, 2], [$groups['']['total'], $groups['marketplace']['total'], $groups['manual']['total']]);

        // Marketplace = Shopee atau TikTok; chip Platform di bawahnya hanya Semua (marketplace) / Shopee / TikTok.
        $marketplace = $this->getJson('/api/sales/orders?platform=marketplace')->assertOk();
        $this->assertSame(['SO-SP'], collect($marketplace->json('orders'))->pluck('number')->all());
        $this->assertSame(['marketplace', 'shopee', 'tiktok'], collect($marketplace->json('chips.platforms'))->pluck('value')->all());

        // Manual = bukan marketplace, termasuk barang keluar manual; chip Jenis memisahkannya.
        $manual = $this->getJson('/api/sales/orders?platform=manual')->assertOk();
        $this->assertEqualsCanonicalizing(['SO-WA', 'BKM-1'], collect($manual->json('orders'))->pluck('number')->all());
        $this->assertSame(['SO-WA'], collect($this->getJson('/api/sales/orders?platform=manual&kind=sale')->json('orders'))->pluck('number')->all());
        // Jumlah saklar tidak terpengaruh pilihan saklar itu sendiri.
        $this->assertSame(1, collect($manual->json('source_groups'))->firstWhere('key', 'marketplace')['total']);
    }

    public function test_pending_tracking_lists_unhanded_and_unscanned_orders_before_today(): void
    {
        $shop = ShopeeShop::create(['environment' => 'test', 'shop_id' => 777, 'shop_name' => 'Toko Oranye', 'warehouse_id' => $this->warehouse->id, 'status' => 'connected']);
        $jne = Courier::firstOrCreate(['code' => 'JNE'], ['name' => 'JNE', 'is_active' => true]);

        // A: resi terbit kemarin, masih Dikemas → belum diserahkan.
        $this->order('SO-A1', ['status' => 'packed', 'courier_id' => $jne->id, 'tracking_number' => 'RESI-A1', 'shipment_arranged_at' => now()->subDay()]);
        // Resi terbit hari ini → belum dianggap pending.
        $this->order('SO-A2', ['status' => 'packed', 'courier_id' => $jne->id, 'tracking_number' => 'RESI-A2', 'shipment_arranged_at' => now()]);
        // Belum ada resi sama sekali → bukan urusan halaman ini.
        $this->order('SO-A3', ['status' => 'confirmed']);
        // Resi dari sinkronisasi (tanpa shipment_arranged_at) tapi pesanan dibuat 2 hari lalu.
        $old = $this->order('SO-A4', ['status' => 'confirmed', 'tracking_number' => 'RESI-A4', 'shopee_shop_id' => $shop->id, 'shopee_order_status' => 'READY_TO_SHIP']);
        SalesOrder::whereKey($old->id)->update(['created_at' => now()->subDays(2)]);

        // B: diserahkan kemarin, Shopee masih PROCESSED → belum discan kurir.
        $this->order('SO-B1', ['status' => 'shipped', 'shipped_at' => now()->subDay(), 'shopee_shop_id' => $shop->id, 'shopee_order_status' => 'PROCESSED', 'tracking_number' => 'RESI-B1']);
        // Diserahkan kemarin dan sudah discan kurir → beres.
        $this->order('SO-B2', ['status' => 'shipped', 'shipped_at' => now()->subDay(), 'shopee_shop_id' => $shop->id, 'shopee_order_status' => 'SHIPPED', 'shopee_shipped_at' => now()->subDay(), 'tracking_number' => 'RESI-B2']);
        // Diserahkan hari ini → belum dianggap pending.
        $this->order('SO-B3', ['status' => 'shipped', 'shipped_at' => now(), 'shopee_shop_id' => $shop->id, 'shopee_order_status' => 'PROCESSED', 'tracking_number' => 'RESI-B3']);

        $response = $this->getJson('/api/sales/orders/pending-tracking')->assertOk();
        $this->assertSame(['SO-A4', 'SO-A1'], collect($response->json('sections.not_handed.orders'))->pluck('number')->all());
        $this->assertSame(2, $response->json('sections.not_handed.total'));
        $this->assertSame(['SO-B1'], collect($response->json('sections.not_scanned.orders'))->pluck('number')->all());
        $this->assertSame(1, $response->json('sections.not_scanned.orders.0.days'));
        $this->assertSame('RESI-B1', $response->json('sections.not_scanned.orders.0.tracking_number'));

        // Filter gudang lain → kosong.
        $other = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $empty = $this->getJson('/api/sales/orders/pending-tracking?warehouse='.$other->id)->assertOk();
        $this->assertSame([0, 0], [$empty->json('sections.not_handed.total'), $empty->json('sections.not_scanned.total')]);

        // Halaman web mengarah ke daftar Dikirim yang belum discan kurir bila Next tidak aktif.
        auth()->forgetGuards();
        auth()->shouldUse('web');
        $this->actingAs(User::where('username', 'superadmin')->first());
        $this->get('/sales/orders/pending-tracking')->assertRedirect(route('sales.orders.index', ['status' => 'shipped', 'shopee' => 'courier_pending', 'dates' => 'all']));
    }

    public function test_pending_tracking_requires_sales_view(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/sales/orders/pending-tracking')->assertForbidden();
    }
}
