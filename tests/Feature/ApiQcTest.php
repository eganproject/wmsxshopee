<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\QcExemptVariant;
use App\Models\QcSubstitution;
use App\Models\SalesOrder;
use App\Models\ScanDuplicateAttempt;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesOrderService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API QC kemas untuk frontend Next.js: antrean, scan resi, scan barang, tahan, ganti SKU, tab riwayat & SKU tanpa scan. */
class ApiQcTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private ProductVariant $kaosM;

    private ProductVariant $kaosL;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->kaosL = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->kaosM->id, 'to_location_id' => null, 'qty' => 20],
            ['product_variant_id' => $this->kaosL->id, 'to_location_id' => null, 'qty' => 20],
        ]);

        $this->actingAs(User::where('username', 'superadmin')->first());
    }

    private function picked(string $tracking, int $qty = 2): SalesOrder
    {
        $service = app(SalesOrderService::class);
        $order = SalesOrder::create(['number' => 'SO-'.$tracking, 'status' => 'draft', 'warehouse_id' => $this->warehouse->id, 'order_date' => now()->toDateString(),
            'customer_name' => 'Budi', 'tracking_number' => $tracking, 'delivery_type' => 'courier', 'created_by' => auth()->id()]);
        $order->items()->create(['product_variant_id' => $this->kaosM->id, 'qty' => $qty, 'price' => 10000]);
        $service->confirm($order->fresh());
        $service->pick($order->fresh(), [$order->items()->first()->id => [['warehouse_location_id' => null, 'qty' => $qty]]]);

        return $order->fresh();
    }

    public function test_queue_lookup_and_scan_flow(): void
    {
        $order = $this->picked('RESI-1');
        $this->picked('RESI-2');

        $queue = $this->getJson('/api/sales/qc')->assertOk();
        $this->assertSame(2, $queue->json('pagination.total'));
        $this->assertSame('SO-RESI-1', $queue->json('rows.0.number'));
        $this->assertSame('ok', $queue->json('rows.0.age'));
        $this->assertStringContainsString("/sales/qc/{$order->id}", $queue->json('rows.0.url'));
        $this->assertSame(['SO-RESI-2'], collect($this->getJson('/api/sales/qc?search=RESI-2')->json('rows'))->pluck('number')->all());

        // Scan resi: ke halaman QC pesanan; yang tidak ada / tidak boleh diberi pesan.
        $this->postJson('/api/sales/qc/lookup', ['code' => 'RESI-1'])->assertOk()->assertJsonPath('redirect', route('sales.qc.show', $order));
        $this->postJson('/api/sales/qc/lookup', ['code' => 'NGAWUR'])->assertStatus(422)->assertJsonPath('message', 'Resi / pesanan "NGAWUR" tidak ditemukan.');

        ProductBarcode::create(['product_variant_id' => $this->kaosM->id, 'barcode' => 'ALIAS-1']);
        $show = $this->getJson("/api/sales/qc/{$order->id}")->assertOk();
        $this->assertNull($show->json('not_picking'));
        $this->assertSame('KAOS-M', $show->json('lines.0.sku'));
        $this->assertSame(['ALIAS-1'], $show->json('lines.0.aliases'));
        $this->assertSame(2, $show->json('lines.0.qty'));
        $this->assertTrue($show->json('can.substitute'));

        // Jumlah belum cocok ditolak; cocok → Sudah Dikemas dan kembali ke antrean.
        $this->postJson($show->json('urls.complete'), ['scanned' => [$this->kaosM->id => 1]])->assertStatus(422);
        $done = $this->postJson($show->json('urls.complete'), ['scanned' => [$this->kaosM->id => 2]])->assertOk();
        $this->assertSame('success', $done->json('type'));
        $this->assertSame(route('sales.qc.index'), $done->json('redirect'));
        $this->assertSame('packed', $order->fresh()->status);

        // Scan ulang resi yang sudah lolos QC dicatat sebagai scan ganda.
        $this->postJson('/api/sales/qc/lookup', ['code' => 'RESI-1'])->assertStatus(422);
        $this->assertSame('qc', ScanDuplicateAttempt::sole()->context);
        $this->assertSame('SO-RESI-1', $this->getJson('/api/sales/qc-log/duplicates')->assertOk()->json('rows.0.order.number'));
        $this->assertNotNull($this->getJson("/api/sales/qc/{$order->id}")->assertOk()->json('not_picking'));
    }

    public function test_hold_release_and_substitute(): void
    {
        $order = $this->picked('RESI-HOLD', 3);

        $this->postJson("/api/sales/qc/{$order->id}/hold", ['reason' => ''])->assertStatus(422);
        $hold = $this->postJson("/api/sales/qc/{$order->id}/hold", ['reason' => 'Barang penyok'])->assertOk();
        $this->assertSame(route('sales.qc.index'), $hold->json('redirect'));
        $this->assertTrue($order->fresh()->isQcHeld());
        $this->assertSame('Barang penyok', $this->getJson('/api/sales/qc?hold=1')->json('rows.0.hold.reason'));
        $this->assertSame(1, $this->getJson('/api/sales/qc')->json('held_count'));
        $this->assertSame('Barang penyok', $this->getJson("/api/sales/qc/{$order->id}")->json('hold.reason'));

        $this->postJson("/api/sales/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 3]])->assertStatus(422);
        $this->postJson("/api/sales/qc/{$order->id}/release")->assertOk()->assertJsonPath('type', 'success');
        $this->assertFalse($order->fresh()->isQcHeld());

        // Ganti 1 KAOS-M dengan KAOS-L lewat barcode / SKU; yang tidak dikenal ditolak.
        $this->postJson("/api/sales/qc/{$order->id}/substitute", ['from_variant_id' => $this->kaosM->id, 'to_code' => 'TIDAK-ADA', 'qty' => 1, 'reason' => 'habis'])->assertStatus(422);
        $sub = $this->postJson("/api/sales/qc/{$order->id}/substitute", ['from_variant_id' => $this->kaosM->id, 'to_code' => 'KAOS-L', 'qty' => 1, 'reason' => 'warna M habis'])->assertOk();
        $this->assertStringContainsString('diganti KAOS-L', $sub->json('message'));
        $show = $this->getJson("/api/sales/qc/{$order->id}")->assertOk();
        $this->assertSame(['KAOS-L' => 1, 'KAOS-M' => 2], collect($show->json('lines'))->pluck('qty', 'sku')->sortKeys()->all());
        $this->assertSame('KAOS-L', $show->json('substitutions.0.to'));
        $this->assertSame(1, QcSubstitution::count());
        $this->assertSame('KAOS-L', $this->getJson('/api/sales/qc-log/substitutions')->assertOk()->json('rows.0.to.sku'));

        $this->postJson("/api/sales/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 2, $this->kaosL->id => 1]])->assertOk();
        $this->assertSame('packed', $order->fresh()->status);
    }

    public function test_exempt_list_and_permissions(): void
    {
        $order = $this->picked('RESI-EX');

        $variants = $this->getJson('/api/sales/qc-exempt/variants?q=kaos')->assertOk();
        $this->assertEqualsCanonicalizing([$this->kaosM->id, $this->kaosL->id], collect($variants->json())->pluck('value')->all());

        $this->postJson('/api/sales/qc-exempt', ['product_variant_id' => $this->kaosM->id, 'reason' => 'Hadiah'])->assertOk()->assertJsonPath('type', 'success');
        $this->postJson('/api/sales/qc-exempt', ['product_variant_id' => $this->kaosM->id])->assertStatus(422);
        $list = $this->getJson('/api/sales/qc-exempt')->assertOk();
        $this->assertSame('KAOS-M', $list->json('rows.0.sku'));
        $this->assertTrue($list->json('can.qc_settings'));

        // Baris yang dikecualikan otomatis cocok.
        $this->assertTrue($this->getJson("/api/sales/qc/{$order->id}")->json('lines.0.exempt'));
        $this->postJson("/api/sales/qc/{$order->id}", ['scanned' => []])->assertOk();
        $this->assertSame('packed', $order->fresh()->status);

        $this->deleteJson($list->json('rows.0.delete_url'))->assertOk();
        $this->assertSame(0, QcExemptVariant::count());

        // Petugas tanpa hak pengaturan QC hanya melihat daftar; tanpa sales.fulfill tidak bisa masuk sama sekali.
        $staff = User::factory()->create(['is_active' => true]);
        $staff->givePermissionTo('sales.fulfill');
        $this->actingAs($staff);
        $this->assertFalse($this->getJson('/api/sales/qc-exempt')->assertOk()->json('can.qc_settings'));
        $this->postJson('/api/sales/qc-exempt', ['product_variant_id' => $this->kaosL->id])->assertForbidden();
        $this->assertFalse($this->getJson("/api/sales/qc/{$order->id}")->assertOk()->json('can.substitute'));
        $this->postJson("/api/sales/qc/{$order->id}/substitute", ['from_variant_id' => $this->kaosM->id, 'to_code' => 'KAOS-L', 'qty' => 1, 'reason' => 'x'])->assertForbidden();

        $nobody = User::factory()->create(['is_active' => true]);
        $this->actingAs($nobody)->getJson('/api/sales/qc')->assertForbidden();
    }
}
