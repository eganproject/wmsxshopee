<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\DamagedStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\ShipmentHandover;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\SalesOrderService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** API Retur Penjualan dan Serah Terima untuk halaman Next.js (/app/retur, /app/serah-terima). */
class ApiSalesReturnsHandoversTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $bin;

    private ProductVariant $variant;

    private ProductVariant $other;

    private SalesOrder $order;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['frontend.enabled' => true, 'frontend.pages' => [
            'sales.orders.show' => '/pesanan/{order}',
            'sales.returns.index' => '/retur', 'sales.returns.create' => '/retur/baru', 'sales.returns.show' => '/retur/{return}', 'sales.returns.edit' => '/retur/{return}/edit', 'sales.returns.inspect' => '/retur/{return}/inspeksi',
            'sales.handovers.index' => '/serah-terima', 'sales.handovers.show' => '/serah-terima/{handover}',
        ]]);

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->bin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->other = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);

        $this->order = SalesOrder::create([
            'number' => 'SO2610-001', 'status' => 'shipped', 'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(),
            'channel_name' => 'Shopee Toko A', 'external_number' => '241013ABC', 'customer_name' => 'Budi', 'customer_phone' => '0812',
            'tracking_number' => 'JX123', 'shipped_at' => now(),
        ]);
        $this->order->items()->createMany([
            ['product_variant_id' => $this->variant->id, 'qty' => 3, 'price' => 75000],
            ['product_variant_id' => $this->other->id, 'qty' => 1, 'price' => 70000],
        ]);

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);
    }

    public function test_lookup_and_form_serve_the_order_payload(): void
    {
        $this->getJson('/api/sales/returns/lookup?code=NOPE')->assertNotFound();
        $this->order->update(['status' => 'packed']);
        $this->getJson('/api/sales/returns/lookup?code=JX123')->assertUnprocessable()->assertJsonFragment(['message' => 'Pesanan SO2610-001 masih berstatus Sudah Dikemas. Hanya pesanan yang sudah dikirim yang bisa diretur.']);
        $this->order->update(['status' => 'shipped']);

        $lookup = $this->getJson('/api/sales/returns/lookup?code=JX123')->assertOk()->json();
        $this->assertTrue($lookup['matched_tracking']);
        $this->assertSame('/app/pesanan/'.$this->order->id, $lookup['orders'][0]['url']);
        $this->assertSame([3, 0, 3], [$lookup['orders'][0]['items'][0]['shipped'], $lookup['orders'][0]['items'][0]['returned'], $lookup['orders'][0]['items'][0]['remaining']]);

        $form = $this->getJson('/api/sales/returns/form?order='.$this->order->id)->assertOk()->json();
        $this->assertFalse($form['locked']);
        $this->assertSame(['order', $this->warehouse->id, $this->order->id], [$form['record']['source'], $form['record']['warehouse_id'], $form['order']['id']]);
        $this->assertSame('/app/retur', $form['urls']['back']);
        $this->assertSame(['arrival', true, true], [$form['stage'], $form['can']['inspect'], $form['can']['finalize']]);
        $this->assertSame('KAOS-L', $form['options']['variants'][0]['sku'], 'urut SKU');

        $manual = $this->getJson('/api/sales/returns/form?source=manual')->assertOk()->json();
        $this->assertSame('manual', $manual['record']['source']);
        $this->assertNull($manual['order']);
    }

    public function test_store_update_receive_show_and_destroy_via_api(): void
    {
        Storage::fake('public');
        $line = $this->order->items()->where('product_variant_id', $this->variant->id)->value('id');
        $otherLine = $this->order->items()->where('product_variant_id', $this->other->id)->value('id');

        // Draft dari pesanan dengan foto (multipart seperti ResourceForm).
        $res = $this->post('/api/sales/returns', [
            'source' => 'order', 'sales_order_id' => $this->order->id, 'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(), 'action' => 'draft',
            'items' => [
                ['sales_order_item_id' => $line, 'qty_good' => 2, 'warehouse_location_id' => $this->bin->id, 'reason' => 'wrong_item', 'photo' => UploadedFile::fake()->image('a.jpg')],
                ['sales_order_item_id' => $otherLine, 'qty_damaged' => 1, 'reason' => 'damaged'],
            ],
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $return = SalesReturn::sole();
        $this->assertSame(['success', "/app/retur/{$return->id}"], [$res['type'], $res['redirect']]);
        $this->assertSame('draft', $return->status);
        $photo = $return->items()->whereNotNull('photo_path')->value('photo_path');
        Storage::disk('public')->assertExists($photo);

        // Validasi 422 bentuk JSON per baris.
        $this->putJson("/api/sales/returns/{$return->id}", [
            'source' => 'order', 'sales_order_id' => $this->order->id, 'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(),
            'items' => [['sales_order_item_id' => $line, 'qty_good' => 5, 'reason' => 'wrong_item']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.qty_good']);

        // Form edit menyertakan baris & foto lama; Simpan & Terima langsung memposting stok.
        $edit = $this->getJson("/api/sales/returns/{$return->id}/form")->assertOk()->json();
        $this->assertSame((string) $line, $edit['record']['items'][0]['sales_order_item_id']);
        $this->assertSame(Storage::url($photo), $edit['record']['items'][0]['photo_url']);
        $this->assertSame($this->order->id, $edit['order']['id']);
        $this->assertSame(3, $edit['order']['items'][0]['remaining'], 'sisa dihitung tanpa retur ini sendiri');

        $res = $this->put("/api/sales/returns/{$return->id}", [
            'source' => 'order', 'sales_order_id' => $this->order->id, 'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(), 'action' => 'receive',
            'items' => [
                ['sales_order_item_id' => $line, 'qty_good' => 2, 'warehouse_location_id' => $this->bin->id, 'reason' => 'wrong_item', 'photo_path' => $photo],
                ['sales_order_item_id' => $otherLine, 'qty_damaged' => 1, 'reason' => 'damaged'],
            ],
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame('success', $res['type']);
        $this->assertStringContainsString('difinalisasi', $res['message']);
        $this->assertSame(2, (int) Stock::where('product_variant_id', $this->variant->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));

        $show = $this->getJson("/api/sales/returns/{$return->id}")->assertOk()->json();
        $this->assertSame(['received', false, true, ['received' => 3, 'good' => 2, 'packaging_damaged' => 0, 'damaged' => 1, 'missing' => 0]], [$show['return']['status']['key'], $show['return']['is_draft'], $show['return']['is_final'], $show['return']['totals']]);
        $this->assertSame('/app/pesanan/'.$this->order->id, $show['return']['order']['url']);
        $this->assertNotNull($show['return']['movement']['number']);
        $this->assertSame(['A01-01-01', null], [$show['items'][0]['location'], $show['items'][1]['location']]);
        $this->assertSame(Storage::url($photo), $show['items'][0]['photo_url']);
        $this->assertFalse($show['can']['edit']);

        // Sudah diterima: form terkunci, hapus ditolak, terima ulang 422.
        $this->getJson("/api/sales/returns/{$return->id}/form")->assertOk()->assertJsonPath('locked', true)->assertJsonPath('redirect', "/app/retur/{$return->id}");
        $this->deleteJson("/api/sales/returns/{$return->id}")->assertOk()->assertJsonPath('type', 'error');
        $this->postJson("/api/sales/returns/{$return->id}/receive")->assertUnprocessable();

        // Draft manual lalu dihapus.
        $this->postJson('/api/sales/returns', [
            'source' => 'manual', 'sender_name' => 'Reseller Ani', 'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(),
            'items' => [['product_variant_id' => $this->other->id, 'qty_good' => 1, 'reason' => 'other']],
        ])->assertOk()->assertJsonPath('type', 'success');
        $draft = SalesReturn::where('source', 'manual')->sole();
        $list = $this->getJson('/api/sales/returns?source=manual')->assertOk()->json();
        $this->assertSame([1, 'Reseller Ani', true, "/app/retur/{$draft->id}/edit"], [count($list['rows']), $list['rows'][0]['sender'], $list['rows'][0]['is_draft'], $list['rows'][0]['edit_url']]);
        $this->assertTrue($list['filtered']);
        $this->assertStringContainsString('export=xlsx', $list['urls']['export']);
        $this->deleteJson("/api/sales/returns/{$draft->id}")->assertOk()->assertJsonPath('redirect', '/app/retur');
        $this->assertSame(1, SalesReturn::count());
    }

    public function test_handover_scan_ships_packed_orders_and_lists_manifests(): void
    {
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->variant->id, 'to_location_id' => null, 'qty' => 20],
        ]);
        $courier = Courier::where('code', 'JNE')->firstOrFail();
        $packed = $this->packedOrder(['tracking_number' => 'JNE-A', 'courier_id' => $courier->id]);
        $this->packedOrder(['tracking_number' => 'JNE-B', 'courier_id' => $courier->id], pack: false);

        $before = $this->getJson('/api/sales/handovers')->assertOk()->json();
        $this->assertSame([['courier' => 'JNE Express', 'count' => 1]], $before['ready']);
        $this->assertSame([0, []], [$before['today_count'], $before['rows']]);

        $this->postJson('/api/sales/handovers/scan', ['code' => 'JNE-A'])->assertOk()->assertJsonPath('type', 'success')->assertJsonPath('speech', 'J N E');
        $this->postJson('/api/sales/handovers/scan', ['code' => 'JNE-A'])->assertOk()->assertJsonPath('type', 'error')->assertJsonPath('speech', null)->assertJsonPath('message', fn ($m) => str_contains($m, 'sudah dikirim'));
        $this->postJson('/api/sales/handovers/scan', ['code' => 'JNE-B'])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'QC'));
        $this->postJson('/api/sales/handovers/scan', ['code' => ''])->assertUnprocessable();

        $this->assertSame('shipped', $packed->fresh()->status);
        $handover = ShipmentHandover::sole();
        $after = $this->getJson('/api/sales/handovers')->assertOk()->json();
        $this->assertSame([1, 'JNE-A', "/app/pesanan/{$packed->id}"], [$after['today_count'], $after['recent'][0]['code'], $after['recent'][0]['url']]);
        $this->assertSame([$handover->number, 1, true, "/app/serah-terima/{$handover->id}"], [$after['rows'][0]['number'], $after['rows'][0]['orders_count'], $after['rows'][0]['is_open'], $after['rows'][0]['url']]);
        $this->assertSame([], $after['ready']);

        $show = $this->getJson("/api/sales/handovers/{$handover->id}")->assertOk()->json();
        $this->assertSame(['JNE Express', 1, 'JNE-A'], [$show['handover']['courier'], $show['handover']['orders_count'], $show['orders'][0]['code']]);
        $this->assertStringContainsString("/sales/handovers/{$handover->id}/manifest", $show['urls']['manifest']);
    }

    /** Alur 3 tahap: Barang Datang (jumlah) → Inspeksi (kondisi, termasuk kemasan rusak) → Finalisasi massal dari daftar. */
    public function test_three_stage_return_flow_with_packaging_damage_and_bulk_finalize(): void
    {
        $line = $this->order->items()->where('product_variant_id', $this->variant->id)->value('id');

        // Tahap 1: hanya jumlah datang; kondisi & alasan belum perlu.
        $res = $this->postJson('/api/sales/returns', [
            'source' => 'order', 'sales_order_id' => $this->order->id, 'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(), 'stage' => 'arrival',
            'items' => [['sales_order_item_id' => $line, 'qty_received' => 3]],
        ])->assertOk()->json();
        $this->assertSame('success', $res['type']);
        $return = SalesReturn::sole();
        $this->assertSame(['draft', 3, 0, null], [$return->status, $return->items->sum('qty_received'), $return->items->sum('qty_good'), $return->items->first()->reason]);

        $list = $this->getJson('/api/sales/returns')->assertOk()->json();
        $this->assertSame([3, 1, false, "/app/retur/{$return->id}/inspeksi"], [$list['rows'][0]['received'], $list['rows'][0]['stage'], $list['rows'][0]['is_inspected'], $list['rows'][0]['inspect_url']]);
        $this->assertSame(['draft', 'inspected', 'received'], array_column($list['stages'], 'key'));

        // Tahap 2: form inspeksi; jumlah kondisi harus sama dengan jumlah datang.
        $form = $this->getJson("/api/sales/returns/{$return->id}/form?stage=inspection")->assertOk()->json();
        $this->assertSame(['inspection', 3], [$form['stage'], $form['record']['items'][0]['qty_received']]);

        $payload = fn (array $item, string $action = 'inspect') => [
            'source' => 'order', 'sales_order_id' => $this->order->id, 'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(), 'stage' => 'inspection', 'action' => $action,
            'items' => [['sales_order_item_id' => $line, 'qty_received' => 3, 'reason' => 'damaged', 'warehouse_location_id' => $this->bin->id, ...$item]],
        ];
        $this->putJson("/api/sales/returns/{$return->id}/inspect", $payload(['qty_good' => 1, 'qty_packaging_damaged' => 1]))->assertUnprocessable()->assertJsonValidationErrors(['items.0.qty_good']);

        $res = $this->putJson("/api/sales/returns/{$return->id}/inspect", $payload(['qty_good' => 1, 'qty_packaging_damaged' => 1, 'qty_damaged' => 1]))->assertOk()->json();
        $this->assertSame(['success', "/app/retur/{$return->id}"], [$res['type'], $res['redirect']]);
        $return->refresh();
        $this->assertSame(['inspected', 1, 1, 1], [$return->status, $return->items()->sum('qty_good'), $return->items()->sum('qty_packaging_damaged'), $return->items()->sum('qty_damaged')]);
        $this->assertNotNull($return->inspected_at);
        $this->assertSame(0, (int) Stock::where('product_variant_id', $this->variant->id)->sum('qty'), 'stok belum berubah sebelum finalisasi');

        // Form tahap 1 terkunci setelah dicek: arahkan ke Inspeksi.
        $this->getJson("/api/sales/returns/{$return->id}/form")->assertOk()->assertJsonPath('locked', true)->assertJsonPath('redirect', "/app/retur/{$return->id}/inspeksi");
        $show = $this->getJson("/api/sales/returns/{$return->id}")->assertOk()->json();
        $this->assertSame([2, true, true, false], [$show['return']['stage'], $show['can']['inspect'], $show['can']['finalize'], $show['can']['edit']]);
        $this->assertTrue($show['items'][0]['checked']);

        // Staf dengan izin inspeksi tapi tanpa izin finalisasi: boleh inspeksi, tidak boleh finalisasi.
        $staff = User::create(['name' => 'Staf', 'username' => 'staf', 'email' => 'staf@example.com', 'password' => 'password', 'is_active' => true]);
        $staff->givePermissionTo(['returns.view', 'returns.create', 'returns.receive']);
        $this->actingAs($staff)->postJson("/api/sales/returns/{$return->id}/finalize")->assertForbidden();
        $this->postJson('/api/sales/returns/finalize', ['returns' => [$return->id]])->assertForbidden();
        $this->putJson("/api/sales/returns/{$return->id}/inspect", $payload(['qty_good' => 1, 'qty_packaging_damaged' => 1, 'qty_damaged' => 1], 'finalize'))->assertForbidden();
        $this->assertSame('inspected', $return->fresh()->status);

        // Tahap 3: finalisasi massal oleh admin; layak jual ke bin, kemasan rusak + rusak ke Stok Rusak.
        $this->actingAs($this->admin);
        $other = SalesReturn::create(['number' => 'RT-LAIN', 'status' => 'draft', 'source' => 'manual', 'warehouse_id' => $this->warehouse->id, 'return_date' => now()->toDateString(), 'sender_name' => 'Ani']);
        $res = $this->postJson('/api/sales/returns/finalize', ['returns' => [$return->id, $other->id]])->assertOk()->json();
        $this->assertSame(['warning', ['RT-LAIN' => 'belum diinspeksi']], [$res['type'], $res['failures']], 'yang belum diinspeksi dilewati');
        $return->refresh();
        $this->assertSame(['received', true], [$return->status, $return->isFinal()]);
        $this->assertSame(1, (int) Stock::where('product_variant_id', $this->variant->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));
        $this->assertSame(2, (int) DamagedStock::where('product_variant_id', $this->variant->id)->sum('qty'), 'kemasan rusak ikut ke Stok Rusak');
        $this->postJson('/api/sales/returns/finalize', ['returns' => [$return->id]])->assertOk()->assertJsonPath('type', 'error');
    }

    public function test_permissions_are_enforced(): void
    {
        $staff = User::create(['name' => 'Staf', 'username' => 'staf', 'email' => 'staf@example.com', 'password' => 'password', 'is_active' => true]);
        $staff->givePermissionTo(['returns.view']);

        $this->actingAs($staff)->getJson('/api/sales/returns')->assertOk();
        $this->getJson('/api/sales/returns/form')->assertForbidden();
        $this->getJson('/api/sales/handovers')->assertForbidden();
        $this->postJson('/api/sales/handovers/scan', ['code' => 'X'])->assertForbidden();
    }

    private function packedOrder(array $attributes, bool $pack = true): SalesOrder
    {
        $this->post('/sales/orders', [
            'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(), 'customer_name' => 'Sari', 'shipping_address' => 'Jl. Merdeka 1',
            'items' => [['product_variant_id' => $this->variant->id, 'qty' => 2, 'price' => 75000]], 'action' => 'confirm',
        ])->assertSessionHasNoErrors();
        $order = SalesOrder::latest('id')->firstOrFail();
        $order->update($attributes);
        $this->post("/sales/orders/{$order->id}/pick", ['picks' => $order->items->mapWithKeys(fn ($item) => [$item->id => [['warehouse_location_id' => '', 'qty' => $item->qty]]])->all()])->assertSessionHasNoErrors();
        if ($pack) {
            app(SalesOrderService::class)->pack($order);
        }

        return $order->fresh();
    }
}
