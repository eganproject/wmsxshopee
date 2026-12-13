<?php

namespace Tests\Feature;

use App\Models\Courier;
use App\Models\GoodsReceipt;
use App\Models\MovingPlacement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\ShipmentHandover;
use App\Models\Stock;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseVariantLocation;
use App\Models\WarehouseVariantSetting;
use App\Services\SalesOrderService;
use App\Services\StockCountService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Halaman & endpoint aplikasi Android (/m). */
class MobileAppTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const APP_UA = 'Mozilla/5.0 (Linux; Android 14) OptimaGudang/1.0.0 (1)';

    private Warehouse $warehouse;

    private WarehouseLocation $bin;

    private ProductVariant $kaosM;

    private ProductVariant $kaosL;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->bin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->kaosL = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);

        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->kaosM->id, 'to_location_id' => $this->bin->id, 'qty' => 20],
            ['product_variant_id' => $this->kaosL->id, 'to_location_id' => null, 'qty' => 20],
        ]);

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);
    }

    private function order(array $attributes = []): SalesOrder
    {
        $this->post('/sales/orders', [
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'customer_name' => 'Budi',
            'shipping_address' => 'Jl. Merdeka 1, Bandung',
            'items' => [['product_variant_id' => $this->kaosM->id, 'qty' => 2, 'price' => 75000]],
            'action' => 'confirm',
        ])->assertSessionHasNoErrors();

        $order = SalesOrder::latest('id')->firstOrFail();
        $order->update($attributes);
        $order = $order->fresh();

        $this->post("/sales/orders/{$order->id}/pick", ['picks' => $order->items->mapWithKeys(fn ($item) => [
            $item->id => [['warehouse_location_id' => $this->bin->id, 'qty' => $item->qty]],
        ])->all()])->assertSessionHasNoErrors();

        return $order->fresh();
    }

    private function staff(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_every_mobile_page_renders(): void
    {
        $order = $this->order(['tracking_number' => 'RESI-1']);

        foreach (['/m', '/m/qc', '/m/handover', '/m/receipts', '/m/receipts/create', '/m/opname', '/m/stock-check', '/m/returns', '/m/print', '/m/outbox', '/m/account', '/m/offline', '/m/placement', '/m/sku-location'] as $url) {
            $this->get($url)->assertOk()->assertSee('name="warehouse-id" content="'.$this->warehouse->id.'"', false);
        }

        $this->get('/m/scan?code=RESI-1')->assertOk()->assertSee($order->number);
        $this->get('/m/scan?code=A01-01-01')->assertOk()->assertSee('KAOS-M');
        $this->get('/m/scan?code=8991001')->assertOk()->assertSee('A01-01-01');
        $this->get('/m/scan?code=ENTAH')->assertOk()->assertSee('Kode tidak dikenal');

        $this->getJson('/m/catalog')->assertOk()
            ->assertJsonPath('warehouse_id', $this->warehouse->id)
            ->assertJsonFragment(['sku' => 'KAOS-M', 'barcode' => '8991001'])
            ->assertJsonFragment(['code' => 'A01-01-01']);
        $this->getJson('/m/session')->assertOk()->assertJsonStructure(['csrf', 'user', 'warehouse_id', 'app' => ['versionCode', 'versionName', 'url']]);
    }

    public function test_download_page_links_the_latest_apk(): void
    {
        $this->get('/aplikasi-android')->assertOk()
            ->assertSee('releases/download/android-v', false)
            ->assertSee('Download APK')
            ->assertSee('<svg', false);
        // Menu Aplikasi Android ada di halaman Pengaturan (grup Sistem), bukan di sidebar.
        $this->get(route('settings'))->assertSee('href="'.route('mobile.app').'"', false);
    }

    public function test_menus_follow_each_role_permission(): void
    {
        $packer = $this->staff(['mobile.access', 'sales.fulfill']);
        $this->actingAs($packer)->get('/m')->assertOk()->assertSee('QC Kemas')->assertSee('Serah Terima')->assertDontSee('Penerimaan')->assertDontSee('Stock Opname');
        $this->get('/m/receipts')->assertForbidden();
        $this->get('/m/qc')->assertOk();

        $this->actingAs($this->staff(['sales.fulfill']))->get('/m')->assertForbidden();
        $this->get('/aplikasi-android')->assertForbidden();
    }

    public function test_app_login_requires_android_permission(): void
    {
        $password = 'rahasia123';
        $without = User::factory()->create(['password' => bcrypt($password)]);
        $with = User::factory()->create(['password' => bcrypt($password)]);
        $with->givePermissionTo('mobile.access');
        auth()->logout();

        $this->withHeader('User-Agent', self::APP_UA)
            ->post('/login', ['login' => $without->username, 'password' => $password])
            ->assertSessionHasErrors();
        $this->assertGuest();

        $this->withHeader('User-Agent', self::APP_UA)
            ->post('/login', ['login' => $with->username, 'password' => $password])
            ->assertRedirect(route('mobile.home'));

        auth()->logout();
        $this->withHeader('User-Agent', 'Mozilla/5.0')
            ->post('/login', ['login' => $without->username, 'password' => $password])
            ->assertRedirect(route('dashboard'));
    }

    public function test_qc_starts_from_the_receipt_then_checks_items(): void
    {
        $order = $this->order(['tracking_number' => 'RESI-QC']);

        $this->getJson('/m/qc/queue')->assertOk()->assertJsonPath('orders.0.tracking', 'RESI-QC');
        $this->getJson('/m/qc/find?code=TIDAK-ADA')->assertNotFound();
        $this->getJson('/m/qc/find?code=RESI-QC')->assertOk()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.lines.0.sku', 'KAOS-M')
            ->assertJsonPath('order.lines.0.qty', 2);

        $this->postJson("/m/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 1]])->assertUnprocessable();
        $this->assertSame('picking', $order->fresh()->status);

        $this->post("/m/qc/{$order->id}", [
            'scanned' => [$this->kaosM->id => 2],
            'photo' => UploadedFile::fake()->image('paket.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('order', $order->number);

        $order->refresh();
        $this->assertSame('packed', $order->status);
        $this->assertNotNull($order->packing_photo_path);
        Storage::disk('public')->assertExists($order->packing_photo_path);

        // Antrean offline yang terkirim dua kali tidak dianggap gagal.
        $this->postJson("/m/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 2]])->assertOk()->assertJsonPath('duplicate', true);
        $this->getJson('/m/qc/find?code=RESI-QC')->assertUnprocessable();
    }

    public function test_handover_scan_and_courier_signature(): void
    {
        $spx = Courier::where('code', 'SPX')->firstOrFail();
        $order = $this->order(['tracking_number' => 'SPX-1', 'courier_id' => $spx->id]);
        app(SalesOrderService::class)->pack($order);

        $this->get('/m/handover')->assertOk()->assertSee($spx->name);
        $this->postJson('/m/handover/scan', ['code' => 'SPX-1'])->assertOk()->assertJsonPath('order.number', $order->number);
        $this->postJson('/m/handover/scan', ['code' => 'SPX-1'])->assertUnprocessable()->assertJsonPath('duplicate', true);

        $handover = ShipmentHandover::firstOrFail();
        $this->get("/m/handover/{$handover->id}")->assertOk()->assertSee('SPX-1');

        $png = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('ttd.png', 20, 10)->getContent());
        $this->postJson("/m/handover/{$handover->id}/sign", ['receiver_name' => 'Andi SPX', 'signature' => $png])
            ->assertOk()
            ->assertJsonPath('manifest.receiver', 'Andi SPX')
            ->assertJsonPath('manifest.orders.0.tracking', 'SPX-1');

        $handover->refresh();
        $this->assertNotNull($handover->signed_at);
        Storage::disk('public')->assertExists($handover->receiver_signature_path);
        $this->postJson("/m/handover/{$handover->id}/sign", ['receiver_name' => 'X', 'signature' => 'data:image/png;base64,bukan-gambar'])->assertUnprocessable();
    }

    public function test_receipt_can_be_received_without_a_bin(): void
    {
        $supplier = Supplier::create(['code' => 'SUP1', 'name' => 'PT Kain', 'is_active' => true]);

        $this->post('/m/receipts', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'action' => 'receive',
            'attachment' => UploadedFile::fake()->image('sj.jpg'),
            'items' => [
                ['product_variant_id' => $this->kaosL->id, 'qty_received' => 5, 'qty_damaged' => 0, 'warehouse_location_id' => ''],
                ['product_variant_id' => $this->kaosM->id, 'qty_received' => 3, 'qty_damaged' => 1, 'warehouse_location_id' => $this->bin->id],
            ],
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('received', true)
            ->assertJsonCount(1, 'putaway')
            ->assertJsonPath('putaway.0.location', 'A01-01-01');

        $receipt = GoodsReceipt::firstOrFail();
        $this->assertSame('received', $receipt->status);
        $this->assertSame(25, (int) Stock::where('product_variant_id', $this->kaosL->id)->whereNull('warehouse_location_id')->value('qty'));
        $this->assertSame(23, (int) Stock::where('product_variant_id', $this->kaosM->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));
        $this->get("/m/receipts/{$receipt->id}")->assertOk()->assertSee('Tanpa bin');

        // Staf tanpa hak "terima" hanya bisa menyimpan draft; tidak ada draft setengah jadi saat ditolak.
        $staff = $this->staff(['mobile.access', 'receipts.create']);
        $payload = ['supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse->id, 'items' => [['product_variant_id' => $this->kaosL->id, 'qty_received' => 1]]];
        $this->actingAs($staff)->postJson('/m/receipts', [...$payload, 'action' => 'receive'])->assertForbidden();
        $this->assertSame(1, GoodsReceipt::count());
        $this->postJson('/m/receipts', [...$payload, 'action' => 'save'])->assertOk()->assertJsonPath('received', false);
        $this->assertSame('draft', GoodsReceipt::latest('id')->value('status'));
    }

    public function test_offline_resend_with_same_key_does_not_receive_twice(): void
    {
        $supplier = Supplier::create(['code' => 'SUP1', 'name' => 'PT Kain', 'is_active' => true]);
        $payload = [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'action' => 'receive',
            'items' => [['product_variant_id' => $this->kaosL->id, 'qty_received' => 5, 'qty_damaged' => 0]],
        ];

        // Jawaban pertama tidak sampai ke HP, antrean offline mengirim ulang dengan kunci yang sama.
        $first = $this->postJson('/m/receipts', $payload, ['X-Idempotency-Key' => 'hp-1'])->assertOk()->json('number');
        $this->postJson('/m/receipts', $payload, ['X-Idempotency-Key' => 'hp-1'])->assertOk()
            ->assertJsonPath('number', $first)
            ->assertJsonPath('duplicate', true);

        $this->assertSame(1, GoodsReceipt::count());
        $this->assertSame(25, (int) Stock::where('product_variant_id', $this->kaosL->id)->whereNull('warehouse_location_id')->value('qty'));

        // Kunci lain = aksi baru; kunci sama dari akun lain tidak memakai jawaban akun ini.
        $this->postJson('/m/receipts', $payload, ['X-Idempotency-Key' => 'hp-2'])->assertOk();
        $this->actingAs($this->staff(['mobile.access', 'receipts.create', 'receipts.receive']))
            ->postJson('/m/receipts', $payload, ['X-Idempotency-Key' => 'hp-1'])->assertOk()->assertJsonMissing(['duplicate' => true]);
        $this->assertSame(3, GoodsReceipt::count());

        // Stock check & retur juga terlindungi.
        $this->actingAs($this->admin);
        $check = ['reason' => 'lost', 'items' => [['product_variant_id' => $this->kaosM->id, 'warehouse_location_id' => $this->bin->id, 'qty' => -1]]];
        $this->postJson('/m/stock-check', $check, ['X-Idempotency-Key' => 'hp-3'])->assertOk();
        $this->postJson('/m/stock-check', $check, ['X-Idempotency-Key' => 'hp-3'])->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, StockAdjustment::count());
    }

    public function test_two_counters_can_save_the_same_opname_sheet(): void
    {
        $this->post(route('inventory.counts.store'), [
            'warehouse_id' => $this->warehouse->id, 'scope' => 'all', 'count_date' => now()->toDateString(),
        ])->assertRedirect();
        $count = StockCount::firstOrFail();
        $lines = collect($this->getJson("/m/opname/{$count->id}/lines")->assertOk()->json('lines'));
        $this->get("/m/opname/{$count->id}")->assertOk();

        $m = $lines->firstWhere('sku', 'KAOS-M');
        $l = $lines->firstWhere('sku', 'KAOS-L');

        // Petugas A hanya mengirim baris rak A01, petugas B hanya baris tanpa bin.
        $this->postJson("/m/opname/{$count->id}", ['lines' => [['id' => $m['id'], 'counted_qty' => 19]]])->assertOk();
        $this->postJson("/m/opname/{$count->id}", ['lines' => [
            ['id' => $l['id'], 'counted_qty' => 20],
            ['product_variant_id' => $this->kaosL->id, 'warehouse_location_id' => $this->bin->id, 'counted_qty' => 2],
        ]])->assertOk();

        $items = $count->items()->get();
        $this->assertCount(3, $items);
        $this->assertSame(19, $items->firstWhere('id', $m['id'])->counted_qty);
        $this->assertSame(20, $items->firstWhere('id', $l['id'])->counted_qty);

        // Mengirim ulang baris baru (antrean offline) tidak membuat baris dobel.
        $this->postJson("/m/opname/{$count->id}", ['lines' => [
            ['product_variant_id' => $this->kaosL->id, 'warehouse_location_id' => $this->bin->id, 'counted_qty' => 3],
        ]])->assertOk();
        $this->assertSame(3, $count->items()->count());
        $this->assertSame(3, $count->items()->where('warehouse_location_id', $this->bin->id)->where('product_variant_id', $this->kaosL->id)->value('counted_qty'));

        $this->actingAs($this->staff(['mobile.access', 'opname.create']))->postJson("/m/opname/{$count->id}", ['action' => 'post', 'lines' => [['id' => $m['id'], 'counted_qty' => 19]]])->assertForbidden();
    }

    public function test_opname_can_be_posted_after_all_counts_were_sent(): void
    {
        $count = app(StockCountService::class)->create(['warehouse_id' => $this->warehouse->id, 'scope' => 'all', 'count_date' => now()->toDateString()]);
        $m = $count->items()->where('product_variant_id', $this->kaosM->id)->firstOrFail();

        // Alur di HP: "Kirim hitungan" dulu, lalu tombol Posting tanpa hitungan baru.
        $this->postJson("/m/opname/{$count->id}", ['lines' => [['id' => $m->id, 'counted_qty' => 18]]])->assertOk();
        $this->postJson("/m/opname/{$count->id}", ['action' => 'post', 'lines' => []])->assertOk()->assertJsonPath('posted', true);

        $this->assertSame('posted', $count->fresh()->status);
        $this->assertSame(18, (int) Stock::where('warehouse_location_id', $this->bin->id)->where('product_variant_id', $this->kaosM->id)->value('qty'));
        // Baris yang tidak dihitung tidak disentuh.
        $this->assertSame(20, (int) Stock::where('product_variant_id', $this->kaosL->id)->whereNull('warehouse_location_id')->value('qty'));

        // Tanpa hitungan sama sekali tetap ditolak, dan "Kirim" tanpa baris juga.
        $empty = app(StockCountService::class)->create(['warehouse_id' => $this->warehouse->id, 'scope' => 'all', 'count_date' => now()->toDateString()]);
        $this->postJson("/m/opname/{$empty->id}", ['action' => 'post', 'lines' => []])->assertUnprocessable()->assertJsonPath('errors.count.0', 'Belum ada baris yang dihitung.');
        $this->postJson("/m/opname/{$empty->id}", ['lines' => []])->assertUnprocessable()->assertJsonPath('errors.lines.0', 'Belum ada hitungan yang dikirim.');
    }

    public function test_opname_lines_carry_sheet_scope_and_other_warehouse_sheets_are_hidden(): void
    {
        $zone = $this->warehouse->zones()->first();
        $otherRack = $this->warehouse->zones()->create(['code' => 'B', 'name' => 'Zona B', 'type' => 'storage', 'is_active' => true])
            ->racks()->create(['code' => 'B01', 'levels' => 1, 'is_active' => true]);
        $otherBin = $otherRack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'B01-01-01', 'type' => 'bin', 'is_active' => true]);

        $zoned = app(StockCountService::class)->create(['warehouse_id' => $this->warehouse->id, 'scope' => 'zone', 'warehouse_zone_id' => $zone->id, 'count_date' => now()->toDateString()]);
        $this->getJson("/m/opname/{$zoned->id}/lines")->assertOk()
            ->assertJsonPath('scope', 'zone')
            ->assertJsonPath('allow_unbinned', false)
            ->assertJsonPath('allowed_location_ids', [$this->bin->id]);

        $all = app(StockCountService::class)->create(['warehouse_id' => $this->warehouse->id, 'scope' => 'all', 'count_date' => now()->toDateString()]);
        $this->getJson("/m/opname/{$all->id}/lines")->assertOk()
            ->assertJsonPath('scope', 'all')
            ->assertJsonPath('allow_unbinned', true)
            ->assertJsonPath('allowed_location_ids', null);

        // Rak zona lain tetap ditolak server bila HP mengirimnya.
        $this->postJson("/m/opname/{$zoned->id}", ['lines' => [['product_variant_id' => $this->kaosL->id, 'warehouse_location_id' => $otherBin->id, 'counted_qty' => 1]]])
            ->assertUnprocessable()->assertJsonFragment(['lines.0.warehouse_location_id' => ['Lokasi di luar cakupan opname ini.']]);

        // Lembar gudang lain tidak dibuka dari gudang aktif aplikasi.
        $other = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $foreign = app(StockCountService::class)->create(['warehouse_id' => $other->id, 'scope' => 'all', 'count_date' => now()->toDateString()]);
        $this->withSession(['mobile_warehouse_id' => $this->warehouse->id])->get("/m/opname/{$foreign->id}")->assertNotFound();
        $this->withSession(['mobile_warehouse_id' => $this->warehouse->id])->get('/m/opname')->assertOk()->assertSee($zoned->number)->assertDontSee($foreign->number);
        $this->withSession(['mobile_warehouse_id' => $other->id])->get("/m/opname/{$foreign->id}")->assertOk();
    }

    public function test_stock_check_submits_adjustment_for_approval(): void
    {
        $this->getJson('/m/stock-check/bin?code=A01-01-01')->assertOk()
            ->assertJsonPath('location.id', $this->bin->id)
            ->assertJsonPath('items.0.sku', 'KAOS-M')
            ->assertJsonPath('items.0.system_qty', 20);
        $this->getJson('/m/stock-check/bin?code=Z99')->assertNotFound();

        $this->postJson('/m/stock-check', [
            'reason' => 'lost',
            'reference' => 'Cek rak A01-01-01',
            'items' => [['product_variant_id' => $this->kaosM->id, 'warehouse_location_id' => $this->bin->id, 'qty' => -2]],
        ])->assertOk();

        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame('pending', $adjustment->status);
        $this->assertSame(20, (int) Stock::where('product_variant_id', $this->kaosM->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));
    }

    public function test_return_from_order_with_condition_and_photo(): void
    {
        $order = $this->order(['tracking_number' => 'RESI-RT']);
        app(SalesOrderService::class)->pack($order);
        $order->update(['status' => 'shipped', 'shipped_at' => now()]);

        $item = $order->items()->first();
        $this->post('/m/returns', [
            'sales_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'tracking_number' => 'RESI-RT',
            'action' => 'receive',
            'items' => [[
                'sales_order_item_id' => $item->id, 'qty_good' => 1, 'qty_damaged' => 0, 'qty_missing' => 0,
                'reason' => 'changed_mind', 'warehouse_location_id' => $this->bin->id,
                'photo' => UploadedFile::fake()->image('retur.jpg'),
            ]],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('received', true);

        $return = SalesReturn::firstOrFail();
        $this->assertSame('received', $return->status);
        $this->assertNotNull($return->items()->value('photo_path'));
    }

    public function test_stock_check_page_lists_variants_with_levels_and_detail(): void
    {
        $this->order();

        $this->get('/m/stock')->assertOk()->assertSee('Cek Stok');
        $this->get('/m')->assertOk()->assertSee('Cek Stok')->assertSee('Laporan');

        $this->getJson('/m/stock/search?q=KAOS-M')
            ->assertOk()
            ->assertJsonPath('rows.0.sku', 'KAOS-M')
            ->assertJsonPath('rows.0.on_hand', 20)
            ->assertJsonPath('rows.0.reserved', 2)
            ->assertJsonPath('rows.0.available', 18)
            ->assertJsonPath('rows.0.status', 'ok')
            ->assertJsonPath('totals.skus', 1)
            ->assertJsonPath('has_more', false);

        // Barcode dicari persis; filter status "Ada pesanan" hanya menampilkan SKU yang dipesan.
        $this->getJson('/m/stock/search?q=8991001')->assertOk()->assertJsonPath('rows.0.sku', 'KAOS-M');
        $this->getJson('/m/stock/search?status=ordered')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/m/stock/search')->assertOk()->assertJsonCount(2, 'rows');

        $this->getJson("/m/stock/{$this->kaosM->id}")
            ->assertOk()
            ->assertJsonPath('variant.available', 18)
            ->assertJsonPath('bins.0.location', 'A01-01-01')
            ->assertJsonPath('bins.0.qty', 20)
            ->assertJsonPath('recent.0.in', 20)
            ->assertJsonPath('others', []);
    }

    public function test_stock_and_reports_only_show_the_active_warehouse(): void
    {
        $other = Warehouse::create(['code' => 'SBY01', 'name' => 'Gudang Surabaya', 'is_active' => true]);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $other->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->kaosL->id, 'to_location_id' => null, 'qty' => 7],
        ]);

        $this->getJson("/m/stock/{$this->kaosL->id}")->assertOk()->assertJsonPath('variant.on_hand', 20)->assertJsonPath('others.0.code', 'SBY01')->assertJsonPath('others.0.qty', 7);

        // User yang hanya punya akses Surabaya: gudang aktifnya Surabaya dan Jakarta tidak terlihat.
        $viewer = $this->staff(['mobile.access', 'inventory.view', 'reports.view']);
        $viewer->update(['all_warehouses' => false]);
        $viewer->warehouses()->attach($other);

        $this->actingAs($viewer)->getJson('/m/stock/search')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.on_hand', 7);
        $this->getJson("/m/stock/{$this->kaosL->id}")->assertOk()->assertJsonPath('variant.on_hand', 7)->assertJsonPath('others', []);
        $this->getJson('/m/reports/stock-locations/data')->assertOk()->assertJsonPath('summary.0.value', '7')->assertJsonCount(1, 'rows');
    }

    public function test_reports_mirror_the_web_reports_for_the_active_warehouse(): void
    {
        $order = $this->order(['tracking_number' => 'RESI-LAP']);
        app(SalesOrderService::class)->pack($order);
        app(SalesOrderService::class)->ship($order->fresh(), ['courier_id' => Courier::firstOrFail()->id, 'tracking_number' => 'RESI-LAP'], $this->admin->id);
        $this->kaosM->update(['min_stock' => 50]);

        $this->get('/m/reports')->assertOk()->assertSee('Stok per Lokasi')->assertSee('Fast / Slow Moving')->assertSee('Barang Hilang');
        $this->get('/m/reports/balance')->assertOk()->assertSee('Saldo per Tanggal');
        $this->get('/m/reports/tidak-ada')->assertNotFound();

        $this->getJson('/m/reports/stock-locations/data')->assertOk()->assertJsonPath('summary.0.value', '38')->assertJsonCount(2, 'rows');
        $this->getJson('/m/reports/stock-locations/data?zone=none')->assertOk()->assertJsonPath('rows.0.title', 'KAOS-L')->assertJsonPath('rows.0.badge', 'Tanpa bin');
        $this->getJson('/m/reports/balance/data')->assertOk()->assertJsonPath('summary.0.value', '38');
        $this->getJson('/m/reports/balance/data?date='.now()->subDay()->toDateString())->assertOk()->assertJsonPath('summary.0.value', '0');
        $this->getJson('/m/reports/movements/data?search=KAOS-M')->assertOk()->assertJsonPath('rows.0.value', '18')->assertJsonPath('summary.1.value', '20')->assertJsonPath('summary.2.value', '2')
            ->assertJsonPath('summary.5.label', 'Omset')->assertJsonPath('summary.5.value', 'Rp 150.000')->assertJsonPath('summary.6.value', 'Rp 0')
            ->assertJsonPath('rows.0.meta.4', ['Omset', 'Rp 150.000']);
        $this->getJson('/m/reports/moving/data')->assertOk()->assertJsonPath('rows.0.title', 'KAOS-M')->assertJsonPath('rows.0.badge', 'Fast Moving');
        $this->getJson('/m/reports/moving/data?class=dead')->assertOk()->assertJsonPath('rows.0.title', 'KAOS-L');
        $this->getJson('/m/reports/moving/data?search=KAOS-L')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.badge', 'Tidak Bergerak');
        $this->get('/m/reports/moving')->assertOk()->assertSee('u0022search', false);
        $this->getJson('/m/reports/min-stock/data')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.value', '18')->assertJsonPath('rows.0.badge', 'Kurang 32');
        $this->getJson('/m/reports/reorder/data')->assertOk()->assertJsonPath('rows.0.title', 'KAOS-M');
        $this->getJson('/m/reports/runout/data')->assertOk()->assertJsonPath('rows.0.title', 'KAOS-M')->assertJsonPath('rows.0.value_label', 'hari lagi');
        $this->getJson('/m/reports/lost-items/data')->assertOk()->assertJsonPath('summary.1.value', '0')->assertJsonCount(0, 'rows');

        // Tanpa reports.view / inventory.view menu dan endpoint tertutup.
        $packer = $this->staff(['mobile.access', 'sales.fulfill']);
        $this->actingAs($packer)->get('/m')->assertOk()->assertDontSee('Cek Stok')->assertDontSee('>Laporan<', false);
        $this->get('/m/stock')->assertForbidden();
        $this->getJson('/m/stock/search')->assertForbidden();
        $this->get('/m/reports')->assertForbidden();
        $this->getJson('/m/reports/balance/data')->assertForbidden();
    }

    public function test_placement_checklist_tracks_fast_and_slow_moving_skus(): void
    {
        // KAOS-M terjual (fast), KAOS-L tidak bergerak (dead stock). Zona A ditandai area slow,
        // jadi stok KAOS-M di A01-01-01 tercatat masih di area yang salah.
        $order = $this->order(['tracking_number' => 'RESI-TATA']);
        app(SalesOrderService::class)->pack($order);
        app(SalesOrderService::class)->ship($order->fresh(), ['courier_id' => Courier::firstOrFail()->id, 'tracking_number' => 'RESI-TATA'], $this->admin->id);

        $this->get('/m')->assertOk()->assertSee('Penataan Fast/Slow');
        $this->get('/m/placement')->assertOk()->assertSee('Zona belum ditandai');

        $this->warehouse->zones()->first()->update(['moving_area' => 'slow']);
        $this->get('/m/placement')->assertOk()->assertDontSee('Zona belum ditandai');

        $this->getJson('/m/placement/data')->assertOk()
            ->assertJsonPath('progress.total', 2)->assertJsonPath('progress.done', 0)
            ->assertJsonPath('progress.areas.fast.total', 1)->assertJsonPath('progress.areas.slow.total', 0)->assertJsonPath('progress.areas.dead.total', 1)
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.sku', 'KAOS-M')->assertJsonPath('rows.0.class', 'fast')->assertJsonPath('rows.0.target', 'fast')
            ->assertJsonPath('rows.0.stock_area', 'slow')->assertJsonPath('rows.0.misplaced', true)
            ->assertJsonPath('rows.0.bins.0.location', 'A01-01-01')->assertJsonPath('rows.0.bins.0.area', 'slow')
            ->assertJsonPath('rows.1.sku', 'KAOS-L')->assertJsonPath('rows.1.class', 'dead')->assertJsonPath('rows.1.target', 'dead')
            ->assertJsonPath('rows.1.stock_area', null)->assertJsonPath('rows.1.misplaced', false);

        $this->getJson('/m/placement/data?area=dead')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.sku', 'KAOS-L');
        $this->getJson('/m/placement/data?area=slow')->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson('/m/placement/data?search=A01-01')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.sku', 'KAOS-M');

        // Centang KAOS-M: tersimpan dengan kelas & area saat itu, hilang dari daftar "belum ditata".
        $this->postJson("/m/placement/{$this->kaosM->id}", ['done' => true, 'note' => 'Pindah ke B01'])->assertOk()
            ->assertJsonPath('row.done', true)->assertJsonPath('row.status', 'done')
            ->assertJsonPath('row.placement.note', 'Pindah ke B01')->assertJsonPath('progress.done', 1)->assertJsonPath('progress.percent', 50);
        $this->assertDatabaseHas('moving_placements', ['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->kaosM->id, 'moving_class' => 'fast', 'area' => 'fast', 'placed_by' => $this->admin->id]);

        $this->getJson('/m/placement/data')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.sku', 'KAOS-L');
        $this->getJson('/m/placement/data?status=done')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.sku', 'KAOS-M');

        // Kelas berubah setelah dicentang (centang lama untuk area fast, kini targetnya slow) → status "Kelas berubah".
        MovingPlacement::query()->update(['area' => 'slow', 'moving_class' => 'slow']);
        $this->getJson('/m/placement/data?status=changed')->assertOk()->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.sku', 'KAOS-M')->assertJsonPath('rows.0.status_label', 'Kelas berubah');
        $this->getJson('/m/placement/data')->assertOk()->assertJsonCount(2, 'rows');

        // Batalkan centang.
        $this->postJson("/m/placement/{$this->kaosM->id}", ['done' => false])->assertOk()->assertJsonPath('row.done', false)->assertJsonPath('progress.done', 0);
        $this->assertDatabaseCount('moving_placements', 0);

        // Butuh permission inventory.placement.
        $this->actingAs($this->staff(['mobile.access', 'inventory.view']))->get('/m')->assertOk()->assertDontSee('Penataan Fast/Slow');
        $this->get('/m/placement')->assertForbidden();
        $this->postJson("/m/placement/{$this->kaosM->id}", ['done' => true])->assertForbidden();
    }

    public function test_sku_location_sets_fixed_bins_by_scanning(): void
    {
        $rack = $this->warehouse->zones()->first()->racks()->first();
        $binB = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);
        $binOff = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-03', 'type' => 'bin', 'is_active' => false]);
        $other = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $otherBin = $other->zones()->create(['code' => 'Z', 'name' => 'Zona Z', 'type' => 'storage', 'is_active' => true])
            ->racks()->create(['code' => 'Z01', 'levels' => 1, 'is_active' => true])
            ->locations()->create(['warehouse_id' => $other->id, 'code' => 'Z01-01-01', 'type' => 'bin', 'is_active' => true]);

        $this->post('/m/warehouse', ['warehouse_id' => $this->warehouse->id]);
        $this->get('/m')->assertOk()->assertSee('Set Lokasi SKU');

        // Scan SKU (lewat barcode): rincian barang, belum ada lokasi tetap, stok di A01-01-01.
        $this->getJson('/m/sku-location/find?code=8991001')->assertOk()
            ->assertJsonPath('type', 'variant')->assertJsonPath('variant.sku', 'KAOS-M')->assertJsonPath('variant.on_hand', 20)
            ->assertJsonPath('fixed', [])->assertJsonPath('stock.0.code', 'A01-01-01')->assertJsonPath('stock.0.fixed', false);
        // Scan rak: dikenali sebagai rak gudang aktif; rak gudang lain dan kode asing tidak.
        $this->getJson('/m/sku-location/find?code=A01-01-02')->assertOk()->assertJsonPath('type', 'location')->assertJsonPath('location.id', $binB->id);
        $this->getJson('/m/sku-location/find?code=Z01-01-01')->assertNotFound();
        $this->getJson('/m/sku-location/find?code=ENTAH')->assertNotFound();

        // Rak pertama jadi bin utama + default_location_id di pengaturan SKU per gudang.
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'code' => 'A01-01-01'])->assertOk()
            ->assertJsonPath('message', 'Lokasi tetap KAOS-M: A01-01-01.')
            ->assertJsonPath('fixed.0.code', 'A01-01-01')->assertJsonPath('fixed.0.qty', 20)->assertJsonPath('stock.0.fixed', true);
        $this->assertDatabaseHas('warehouse_variant_settings', ['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->kaosM->id, 'default_location_id' => $this->bin->id]);

        // Rak kedua sebagai cadangan; rak yang sama dua kali, rak nonaktif, rak gudang lain ditolak.
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'location_id' => $binB->id])->assertOk()
            ->assertJsonCount(2, 'fixed')->assertJsonPath('fixed.1.code', 'A01-01-02')->assertJsonPath('fixed.1.priority', 2);
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'location_id' => $binB->id])->assertStatus(422);
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'location_id' => $binOff->id])->assertStatus(422);
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'location_id' => $otherBin->id])->assertStatus(422);
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'code' => 'ENTAH'])->assertStatus(422);

        // Jadikan cadangan sebagai utama, lalu kapasitas, lalu ganti utama dengan rak baru (cadangan tetap).
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'primary', 'location_id' => $binB->id])->assertOk()
            ->assertJsonPath('fixed.0.code', 'A01-01-02')->assertJsonPath('fixed.1.code', 'A01-01-01');
        $this->assertDatabaseHas('warehouse_variant_settings', ['product_variant_id' => $this->kaosM->id, 'default_location_id' => $binB->id]);
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'capacity', 'location_id' => $binB->id, 'capacity' => 50])->assertOk()
            ->assertJsonPath('fixed.0.capacity', 50);
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'remove', 'location_id' => $this->bin->id])->assertOk()->assertJsonCount(1, 'fixed');
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'replace', 'code' => 'A01-01-01'])->assertOk()
            ->assertJsonPath('message', 'Lokasi tetap KAOS-M diganti ke A01-01-01.')
            ->assertJsonCount(1, 'fixed')->assertJsonPath('fixed.0.code', 'A01-01-01')->assertJsonPath('previous', ['A01-01-02']);
        $this->assertSame([$this->bin->id], WarehouseVariantLocation::where('product_variant_id', $this->kaosM->id)->pluck('warehouse_location_id')->all());

        // Hapus semua: baris pengaturan ikut hilang (tidak ada min/maks), tapi min_qty yang ada tetap dipertahankan.
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'clear'])->assertOk()->assertJsonPath('fixed', []);
        $this->assertDatabaseMissing('warehouse_variant_settings', ['product_variant_id' => $this->kaosM->id]);
        WarehouseVariantSetting::create(['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->kaosL->id, 'min_qty' => 5]);
        $this->postJson("/m/sku-location/{$this->kaosL->id}", ['action' => 'add', 'code' => 'A01-01-02'])->assertOk();
        $this->postJson("/m/sku-location/{$this->kaosL->id}", ['action' => 'clear'])->assertOk();
        $this->assertDatabaseHas('warehouse_variant_settings', ['product_variant_id' => $this->kaosL->id, 'min_qty' => 5, 'default_location_id' => null]);

        // Stok tidak berubah sama sekali: hanya penugasan bin.
        $this->assertSame(20, (int) Stock::where('product_variant_id', $this->kaosM->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));

        // Butuh permission inventory.fixed_location.
        $this->actingAs($this->staff(['mobile.access', 'inventory.view']))->get('/m')->assertOk()->assertDontSee('Set Lokasi SKU');
        $this->get('/m/sku-location')->assertForbidden();
        $this->getJson('/m/sku-location/find?code=KAOS-M')->assertForbidden();
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'code' => 'A01-01-01'])->assertForbidden();
    }
}
