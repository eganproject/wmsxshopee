<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\ShopeeShop;
use App\Models\ShopeeSkuMapping;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesOrderService;
use App\Services\StockService;
use App\Support\Frontend;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API detail Pesanan + aksi satu pesanan untuk frontend Next.js: hasilnya harus sama dengan halaman Blade /sales/orders/{id}. */
class ApiOrderDetailTest extends TestCase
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
        app(StockService::class)->record(
            ['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => null, 'qty' => 10]],
        );

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    private function order(string $number, array $attributes = [], int $qty = 2): SalesOrder
    {
        $order = SalesOrder::create([
            'number' => $number, 'status' => 'draft', 'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(), 'customer_name' => 'Pembeli '.$number, 'delivery_type' => 'courier',
            'created_by' => auth()->id(), 'shipping_fee' => 5000,
        ]);
        $order->forceFill($attributes)->save();
        $order->items()->create(['product_variant_id' => $this->variant->id, 'qty' => $qty, 'price' => 10000]);

        return $order->fresh();
    }

    public function test_detail_follows_status_and_actions_change_the_order(): void
    {
        $order = $this->order('SO-D1');

        $draft = $this->getJson("/api/sales/orders/{$order->id}")->assertOk();
        $this->assertSame('draft', $draft->json('order.status'));
        $this->assertSame('Pesanan Pembeli SO-D1', $draft->json('order.description'));
        $this->assertTrue($draft->json('items.show_availability'));
        $this->assertSame(10, $draft->json('items.rows.0.available'));
        $this->assertFalse($draft->json('items.rows.0.short'));
        $this->assertEquals(25000, $draft->json('items.grand_total'));
        $this->assertNotNull($draft->json('actions.confirm'));
        $this->assertNotNull($draft->json('actions.delete'));
        $this->assertNull($draft->json('actions.reopen'));
        $this->assertSame('current', collect($draft->json('steps'))->firstWhere('key', 'draft')['state']);
        $this->assertStringContainsString('Stok belum dicadangkan', $draft->json('hint'));

        // Konfirmasi lewat API: stok dicadangkan, tombol berubah.
        $confirm = $this->postJson($draft->json('actions.confirm'))->assertOk();
        $this->assertSame('success', $confirm->json('type'));
        $this->assertSame('confirmed', $order->fresh()->status);

        $confirmed = $this->getJson("/api/sales/orders/{$order->id}")->assertOk();
        $this->assertNull($confirmed->json('actions.confirm'));
        $this->assertNotNull($confirmed->json('actions.reopen'));
        $this->assertNotNull($confirmed->json('actions.pick_list'));
        $this->assertSame('picking', $confirmed->json('actions.next.kind'));
        $this->assertSame('done', collect($confirmed->json('steps'))->firstWhere('key', 'draft')['state']);
        $this->assertSame('Dikonfirmasi', $confirmed->json('info.timeline.0.label'));

        // Ke Draft mengarahkan ke form edit Blade.
        $reopen = $this->postJson($confirmed->json('actions.reopen'))->assertOk();
        $this->assertStringContainsString("/sales/orders/{$order->id}/edit", $reopen->json('redirect'));
        $this->assertSame('draft', $order->fresh()->status);

        // Batalkan dengan alasan.
        $cancel = $this->postJson("/api/sales/orders/{$order->id}/cancel", ['cancel_reason' => 'Pembeli berubah pikiran'])->assertOk();
        $this->assertSame('success', $cancel->json('type'));
        $cancelled = $this->getJson("/api/sales/orders/{$order->id}")->assertOk();
        $this->assertSame('Pembeli berubah pikiran', $cancelled->json('banners.cancelled.reason'));
        $this->assertNull($cancelled->json('steps'));
        $this->assertNull($cancelled->json('actions.cancel'));

        // Riwayat ikut tercatat.
        $this->assertNotEmpty($cancelled->json('history.logs'));
    }

    public function test_draft_delete_and_qc_skip_check_follow_blade_rules(): void
    {
        $confirmed = $this->order('SO-C', ['status' => 'confirmed']);
        $this->deleteJson("/api/sales/orders/{$confirmed->id}")->assertStatus(422)->assertJsonPath('message', 'SO-C bukan draft sehingga tidak bisa dihapus. Batalkan saja pesanannya.');

        $draft = $this->order('SO-DEL');
        $deleted = $this->deleteJson("/api/sales/orders/{$draft->id}")->assertOk();
        $this->assertStringContainsString('/sales/orders', $deleted->json('redirect'));
        $this->assertNull(SalesOrder::find($draft->id));

        // Tandai sudah dicek hanya untuk pesanan terlewat QC.
        $this->postJson("/api/sales/orders/{$confirmed->id}/qc-skip-check", ['qc_skip_note' => 'ok'])->assertStatus(422);

        $skipped = $this->order('SO-SKIP', ['status' => 'shipped', 'shipped_automatically' => true, 'shipped_at' => now()]);
        $detail = $this->getJson("/api/sales/orders/{$skipped->id}")->assertOk();
        $this->assertFalse($detail->json('banners.qc_skip.checked'));
        $this->postJson($detail->json('banners.qc_skip.check_url'), ['qc_skip_note' => 'Barang & bin sesuai'])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('Barang & bin sesuai', $skipped->fresh()->qc_skip_note);
        $after = $this->getJson("/api/sales/orders/{$skipped->id}")->assertOk();
        $this->assertTrue($after->json('banners.qc_skip.checked'));
        $this->assertNull($after->json('banners.qc_skip.check_url'));
    }

    public function test_ship_without_handover_and_hand_to_customer(): void
    {
        $service = app(SalesOrderService::class);
        $courier = Courier::firstOrCreate(['code' => 'JNE'], ['name' => 'JNE', 'is_active' => true]);

        $order = $this->order('SO-SHIP');
        $service->confirm($order);
        $service->pick($order->fresh(), [$order->items->first()->id => [['warehouse_location_id' => null, 'qty' => 2]]]);
        $service->pack($order->fresh());

        $packed = $this->getJson("/api/sales/orders/{$order->id}")->assertOk();
        $this->assertSame('handover', $packed->json('actions.next.kind'));
        $this->assertNotNull($packed->json('ship_form.url'));
        $this->assertNotNull($packed->json('banners.packed.handover_url'));
        $this->assertTrue($packed->json('items.show_picks'));
        $this->assertSame(2, $packed->json('items.rows.0.picks.0.qty'));

        $this->postJson($packed->json('ship_form.url'), ['courier_id' => $courier->id, 'tracking_number' => ''])->assertStatus(422);
        $ship = $this->postJson($packed->json('ship_form.url'), ['courier_id' => $courier->id, 'tracking_number' => 'JNE-001', 'courier_service' => 'REG'])->assertOk();
        $this->assertSame('success', $ship->json('type'));
        $order->refresh();
        $this->assertSame('shipped', $order->status);
        $this->assertSame('JNE-001', $order->tracking_number);

        $shipped = $this->getJson("/api/sales/orders/{$order->id}")->assertOk();
        $this->assertSame($order->movement->number, $shipped->json('info.movement.number'));
        $this->assertSame('JNE-001', $shipped->json('info.delivery.tracking_number'));
        $this->assertNull($shipped->json('ship_form'));
        $this->assertNotNull($shipped->json('actions.return_create'));

        // Diambil pembeli: tombol Serahkan ke Pembeli, bukan form kirim.
        $pickup = $this->order('SO-PICKUP', ['delivery_type' => 'self_pickup']);
        $service->confirm($pickup);
        $service->pick($pickup->fresh(), [$pickup->items->first()->id => [['warehouse_location_id' => null, 'qty' => 2]]]);
        $service->pack($pickup->fresh());
        $detail = $this->getJson("/api/sales/orders/{$pickup->id}")->assertOk();
        $this->assertSame('hand_to_customer', $detail->json('actions.next.kind'));
        $this->assertNull($detail->json('ship_form'));
        $this->postJson($detail->json('actions.next.url'))->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('shipped', $pickup->fresh()->status);

        // Pesanan kurir tidak bisa diserahkan langsung.
        $this->postJson("/api/sales/orders/{$order->id}/hand-to-customer")->assertStatus(403);
    }

    public function test_unmapped_shopee_sku_card_and_mapping_from_detail(): void
    {
        $shop = ShopeeShop::create(['environment' => 'test', 'shop_id' => 777, 'shop_name' => 'Toko Oranye', 'warehouse_id' => $this->warehouse->id, 'status' => 'connected']);
        $mapping = ShopeeSkuMapping::create(['shopee_shop_id' => $shop->id, 'item_id' => 11, 'model_id' => 0, 'shopee_sku' => 'KAOS-SHP', 'item_name' => 'Kaos Polos Shopee']);
        $order = $this->order('SO-UNMAP', [
            'channel_name' => 'Toko Oranye', 'shopee_shop_id' => $shop->id, 'external_number' => '2512ABC', 'shopee_order_status' => 'READY_TO_SHIP',
            'shopee_sync_error' => 'SKU belum dipetakan: KAOS-SHP', 'unmapped_skus' => ['KAOS-SHP'],
            'marketplace_lines' => [['item_id' => 11, 'model_id' => 0, 'item_name' => 'Kaos Polos Shopee', 'model_quantity_purchased' => 3]],
        ]);

        $detail = $this->getJson("/api/sales/orders/{$order->id}")->assertOk();
        $this->assertSame('shopee', $detail->json('banners.marketplace.platform'));
        $this->assertSame('SKU belum dipetakan: KAOS-SHP', $detail->json('banners.marketplace.sync_error'));
        $this->assertTrue($detail->json('banners.marketplace.unmapped.has_card'));
        $this->assertSame('KAOS-SHP', $detail->json('sku_mapping.rows.0.sku'));
        $this->assertSame(3, $detail->json('sku_mapping.rows.0.qty'));
        $this->assertSame('variant:'.$this->variant->id, $detail->json('sku_mapping.rows.0.suggestions.0.target'));
        $this->assertTrue($detail->json('sku_mapping.can_map'));

        $targets = $this->getJson($detail->json('sku_mapping.lookup_url').'?q=kaos')->assertOk();
        $this->assertSame('variant:'.$this->variant->id, $targets->json('0.value'));

        $this->postJson($detail->json('sku_mapping.map_url'), ['mapping_id' => $mapping->id, 'target' => ''])->assertStatus(422);
        $mapped = $this->postJson($detail->json('sku_mapping.map_url'), ['mapping_id' => $mapping->id, 'target' => 'variant:'.$this->variant->id])->assertOk();
        $this->assertStringContainsString('KAOS-SHP dipetakan.', $mapped->json('message'));
        $this->assertSame($this->variant->id, $mapping->fresh()->product_variant_id);
    }

    public function test_actions_follow_permissions_and_links_switch_to_nextjs_when_enabled(): void
    {
        $order = $this->order('SO-PERM');

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('sales.view');
        $this->actingAs($viewer);

        $detail = $this->getJson("/api/sales/orders/{$order->id}")->assertOk();
        $this->assertNull($detail->json('actions.confirm'));
        $this->assertNull($detail->json('actions.cancel'));
        $this->assertNull($detail->json('actions.delete'));
        $this->assertNull($detail->json('actions.edit'));
        $this->assertNull($detail->json('info.movement'));
        $this->postJson("/api/sales/orders/{$order->id}/confirm")->assertForbidden();
        $this->deleteJson("/api/sales/orders/{$order->id}")->assertForbidden();
        $this->postJson("/api/sales/orders/{$order->id}/cancel")->assertForbidden();
        $this->getJson("/api/sales/orders/{$order->id}/sku-targets?q=k")->assertNotFound();
        $this->assertSame('draft', $order->fresh()->status);

        // Tautan ke detail mengarah ke Blade selama NEXT_FRONTEND mati, ke /app bila menyala.
        $this->assertSame(route('sales.orders.show', $order), Frontend::url('sales.orders.show', $order));
        config(['frontend.enabled' => true, 'frontend.pages' => ['sales.orders.index' => '/pesanan', 'sales.orders.show' => '/pesanan/{order}']]);
        $this->assertSame('/app/pesanan/'.$order->id, Frontend::url('sales.orders.show', $order));
        $this->assertSame('/app/pesanan?kind=outbound', Frontend::url('sales.orders.index', ['kind' => 'outbound']));
        $row = collect($this->getJson('/api/sales/orders?dates=all')->json('orders'))->firstWhere('number', 'SO-PERM');
        $this->assertSame('/app/pesanan/'.$order->id, $row['actions']['show']);
    }
}
