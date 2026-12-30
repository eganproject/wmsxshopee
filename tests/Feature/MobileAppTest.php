<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Courier;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\QcManualCount;
use App\Models\QcSubstitution;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\ShipmentHandover;
use App\Models\Stock;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseVariantLocation;
use App\Models\WarehouseVariantSetting;
use App\Models\WarehouseZone;
use App\Services\SalesOrderService;
use App\Services\StockCountService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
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

        foreach (['/m', '/m/qc', '/m/handover', '/m/receipts', '/m/receipts/create', '/m/transfers', '/m/opname', '/m/stock-check', '/m/returns', '/m/print', '/m/outbox', '/m/account', '/m/offline', '/m/tidy', '/m/sku-location', '/m/locations'] as $url) {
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

    public function test_incoming_transfer_can_be_received_from_android_by_scanning_the_delivery_note(): void
    {
        // Bogor mengirim 15 M (Bogor berstok lewat mutasi masuk) ke Jakarta; Jakarta punya lokasi tetap M di A01-01-01.
        $bogor = Warehouse::create(['code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true]);
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $bogor->id, 'movement_date' => now()->toDateString()], [
            ['product_variant_id' => $this->kaosM->id, 'to_location_id' => null, 'qty' => 40],
        ]);
        WarehouseVariantLocation::create(['warehouse_id' => $this->warehouse->id, 'product_variant_id' => $this->kaosM->id, 'warehouse_location_id' => $this->bin->id, 'priority' => 1]);
        $this->post('/inventory/transfers', ['from_warehouse_id' => $bogor->id, 'to_warehouse_id' => $this->warehouse->id, 'transfer_date' => now()->toDateString(), 'items' => [
            ['product_variant_id' => $this->kaosM->id, 'from_location_id' => null, 'to_location_id' => null, 'qty' => 15],
        ]])->assertSessionHasNoErrors();
        $transfer = WarehouseTransfer::latest('id')->firstOrFail();

        // Gudang aktif di HP = Jakarta (gudang tujuan). Beranda: tile Transfer Masuk dengan hitungan; daftar menampilkan kiriman; scan nomor SJ membuka halaman terima.
        $this->withSession(['mobile_warehouse_id' => $this->warehouse->id]);
        $this->get('/m')->assertOk()->assertSee('Transfer Masuk')->assertSee('1 perlu diterima');
        $this->get('/m/transfers')->assertOk()->assertSee($transfer->number)->assertSee('BGR01');
        $this->get('/m/scan?code='.$transfer->deliveryNoteNumber())->assertRedirect(route('mobile.transfers.show', $transfer));
        $page = $this->get("/m/transfers/{$transfer->id}")->assertOk();
        $page->assertSee('Terima di JKT01')->assertSee('KAOS-M');
        // Bin saran dari lokasi tetap sudah terisi di konfigurasi baris.
        $page->assertSee('to_location_id\u0022:'.$this->bin->id, false); // @js() merender kutip sebagai \u0022

        // Terima 14 dari 15 dengan rak A01-01-01: stok masuk bin, transfer Selesai, kekurangan tercatat hilang.
        $itemId = $transfer->items()->value('id');
        $this->postJson("/m/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 14, 'to_location_id' => $this->bin->id]]])
            ->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('awaits_putaway', false);
        $this->assertSame(34, (int) Stock::withoutGlobalScope('warehouse_access')->where('warehouse_location_id', $this->bin->id)->where('product_variant_id', $this->kaosM->id)->sum('qty'));
        $this->assertSame(14, (int) $transfer->fresh()->items()->value('received_qty'));

        // Sudah diterima: tidak bisa diterima dua kali, pindah ke daftar "Sudah diterima".
        $this->postJson("/m/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 1, 'to_location_id' => $this->bin->id]]])->assertStatus(422);
        $this->get('/m/transfers')->assertOk()->assertSee('Sudah diterima')->assertDontSee('1 perlu diterima');

        // Staf tanpa inventory.create hanya melihat; tanpa inventory.view ditolak.
        $this->actingAs($this->staff(['mobile.access', 'inventory.view']))->get('/m/transfers')->assertOk();
        $this->actingAs($this->staff(['mobile.access']))->get('/m/transfers')->assertForbidden();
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

    public function test_manual_count_needs_permission_and_reason_and_is_logged(): void
    {
        $order = $this->order(['tracking_number' => 'RESI-MANUAL']);
        $packer = $this->staff(['mobile.access', 'sales.fulfill']);

        // Petugas biasa: tombol + / − tidak tampil dan server menolak hitungan tanpa scan.
        $this->actingAs($packer)->get('/m/qc')->assertOk()->assertSee('canManual: false', false)->assertSee('canSubstitute: false', false);
        $this->postJson("/m/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 2], 'manual' => [$this->kaosM->id => 1], 'manual_reason' => 'barcode rusak'])
            ->assertUnprocessable()->assertJsonValidationErrors('manual');
        $this->assertSame('picking', $order->fresh()->status);

        // Admin: wajib alasan, lalu tercatat per barang + log aktivitas.
        $this->actingAs($this->admin)->get('/m/qc')->assertOk()->assertSee('canManual: true', false);
        $this->postJson("/m/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 2], 'manual' => [$this->kaosM->id => 1]])
            ->assertUnprocessable()->assertJsonValidationErrors('manual_reason');
        $this->postJson("/m/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 2], 'manual' => [$this->kaosM->id => 3], 'manual_reason' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('manual');
        $this->postJson("/m/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 2], 'manual' => [$this->kaosM->id => 1], 'manual_reason' => 'Barcode sobek'])
            ->assertOk()->assertJsonPath('order', $order->number);

        $order->refresh();
        $this->assertSame('packed', $order->status);
        $manual = QcManualCount::sole();
        $this->assertSame($this->kaosM->id, $manual->product_variant_id);
        $this->assertSame(1, $manual->qty);
        $this->assertSame('mobile', $manual->source);
        $this->assertSame($this->admin->id, $manual->user_id);
        $this->assertTrue(ActivityLog::where('description', 'like', '%dihitung manual tanpa scan%')->exists());

        $this->get("/sales/orders/{$order->id}")->assertOk()->assertSee('dihitung manual tanpa scan')->assertSee('Barcode sobek');
        $this->get('/sales/qc-log/manual')->assertOk()->assertSee('Barcode sobek')->assertSee($this->admin->name);
        $this->get('/sales/qc-log/manual?export=xlsx')->assertOk();
    }

    public function test_substitution_from_the_app_replaces_the_line_and_qc_continues(): void
    {
        $order = $this->order(['tracking_number' => 'RESI-SUB']);
        $payload = ['from_variant_id' => $this->kaosM->id, 'to_code' => 'KAOS-L', 'qty' => 1, 'reason' => 'Ukuran M habis, pembeli setuju L'];

        $this->actingAs($this->staff(['mobile.access', 'sales.fulfill']))->postJson("/m/qc/{$order->id}/substitute", $payload)->assertForbidden();

        $this->actingAs($this->admin);
        $this->postJson("/m/qc/{$order->id}/substitute", ['to_code' => 'TIDAK-ADA'] + $payload)->assertUnprocessable()->assertJsonValidationErrors('to_code');

        $response = $this->postJson("/m/qc/{$order->id}/substitute", $payload)->assertOk()
            ->assertJsonPath('to_variant_id', $this->kaosL->id)
            ->assertJsonPath('order.substitute_url', route('mobile.qc.substitute', $order));
        $lines = collect($response->json('order.lines'))->keyBy('sku');
        $this->assertSame(1, $lines['KAOS-M']['qty']);
        $this->assertSame(1, $lines['KAOS-L']['qty']);
        $this->assertSame('Ukuran M habis, pembeli setuju L', QcSubstitution::sole()->reason);

        $this->postJson("/m/qc/{$order->id}", ['scanned' => [$this->kaosM->id => 1, $this->kaosL->id => 1]])->assertOk();
        $this->assertSame('packed', $order->fresh()->status);
    }

    public function test_handover_scan_and_courier_signature(): void
    {
        $spx = Courier::where('code', 'SPX')->firstOrFail();
        $order = $this->order(['tracking_number' => 'SPX-1', 'courier_id' => $spx->id]);
        app(SalesOrderService::class)->pack($order);

        $this->get('/m/handover')->assertOk()->assertSee($spx->name);
        $this->postJson('/m/handover/scan', ['code' => 'SPX-1'])->assertOk()->assertJsonPath('order.number', $order->number)->assertJsonPath('speech', 'Shopee');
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

    public function test_carton_warehouse_receipt_from_android_sums_cartons_and_loose_pcs(): void
    {
        $supplier = Supplier::create(['code' => 'SUP2', 'name' => 'PT Koli', 'is_active' => true]);
        $this->warehouse->update(['receiving_bin_required' => true]);

        // Form HP: tiap baris bisa diubah jadi koli (jumlah koli + isi per koli + pcs lepas); rak wajib.
        $this->get('/m/receipts/create')->assertOk()->assertSee('Isi tiap koli')->assertSee('Rak (wajib)');

        $payload = [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'action' => 'receive',
            'items' => [
                ['product_variant_id' => $this->kaosL->id, 'qty_received' => 0, 'qty_damaged' => 0, 'warehouse_location_id' => $this->bin->id, 'carton_qtys' => [12, 12, 10], 'loose_qty' => 3],
            ],
        ];
        // Rak wajib: baris tanpa rak ditolak.
        $this->postJson('/m/receipts', [...$payload, 'items' => [[...$payload['items'][0], 'warehouse_location_id' => '']]])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.warehouse_location_id']);

        $this->postJson('/m/receipts', $payload)->assertOk()->assertJsonPath('received', true);
        $receipt = GoodsReceipt::firstOrFail();
        $item = $receipt->items->first();
        $this->assertSame('carton', $receipt->receiving_unit);
        $this->assertSame([12, 12, 10], $item->carton_qtys);
        $this->assertSame(3, $item->loose_qty);
        $this->assertSame(37, $item->qty_received);
        $this->assertSame(37, (int) Stock::where('product_variant_id', $this->kaosL->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));
        $this->get("/m/receipts/{$receipt->id}")->assertOk()->assertSee('3 koli (12, 12, 10) + 3 pcs lepas');
    }

    public function test_labelled_cartons_from_android_can_be_scanned_taken_and_moved(): void
    {
        $supplier = Supplier::create(['code' => 'SUP2', 'name' => 'PT Koli', 'is_active' => true]);
        $this->warehouse->update(['carton_label' => 'scan', 'carton_storage' => 'whole']);
        $rack = $this->warehouse->zones()->first()->racks()->first();
        $binB = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);

        // Beranda punya menu Koli; form terima tahu mode scan QR koli.
        $this->get('/m')->assertOk()->assertSee('Koli');
        $this->get('/m/receipts/create')->assertOk()->assertSee('cartonLabel\u0022:\u0022scan', false);

        $payload = [
            'supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse->id, 'action' => 'receive',
            'items' => [['product_variant_id' => $this->kaosL->id, 'qty_received' => 0, 'qty_damaged' => 0, 'warehouse_location_id' => $this->bin->id, 'carton_qtys' => [12, 10], 'carton_codes' => ['WMS-A', '']]],
        ];
        $this->postJson('/m/receipts', $payload)->assertStatus(422)->assertJsonValidationErrors(['items.0.carton_codes.1']);
        $payload['items'][0]['carton_codes'] = ['WMS-A', 'WMS-B'];
        $response = $this->postJson('/m/receipts', $payload)->assertOk()->assertJsonPath('received', true)->assertJsonCount(2, 'cartons')->assertJsonPath('cartons.0.code', 'WMS-A');
        $this->assertNull($response->json('labels_url')); // label dari supplier sudah menempel, tidak perlu cetak
        $receipt = GoodsReceipt::firstOrFail();
        $this->get("/m/receipts/{$receipt->id}")->assertOk()->assertSee('WMS-B');

        // Scan umum: QR koli (tautan /k/KODE) mengarah ke menu Koli dengan kodenya.
        $this->get('/m/scan?code='.urlencode(url('/k/wms-a')))->assertRedirect(route('mobile.cartons', ['code' => 'WMS-A']));
        $this->get('/m/cartons?code=WMS-A')->assertOk()->assertSee('Scan QR koli');
        $find = $this->getJson('/m/cartons/find?code=WMS-A')->assertOk()->assertJsonPath('type', 'carton')->assertJsonPath('carton.qty_current', 12)->assertJsonPath('other_warehouse', false);
        $this->getJson('/m/cartons/find?code=A01-01-02')->assertOk()->assertJsonPath('type', 'location');
        $this->getJson('/m/cartons/find?code=NGAWUR')->assertNotFound();

        $id = $find->json('carton.id');
        $this->postJson("/m/cartons/{$id}/take", ['qty' => 2])->assertOk()->assertJsonPath('carton.qty_current', 10)->assertJsonPath('carton.status.key', 'opened');
        $this->postJson("/m/cartons/{$id}/move", ['to_code' => 'a01-01-02'])->assertOk()->assertJsonPath('carton.location.code', 'A01-01-02');
        $this->postJson("/m/cartons/{$id}/move", ['to_code' => 'Z99'])->assertStatus(422);
        $this->assertSame(10, (int) Stock::where('product_variant_id', $this->kaosL->id)->where('warehouse_location_id', $binB->id)->value('qty'));
        $this->assertSame(12, (int) Stock::where('product_variant_id', $this->kaosL->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));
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
        $this->assertSame('completed', $receipt->status);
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

    /** Cek Stok Rak: SKU yang tercatat Tanpa bin discan di rak -> dipindah dari Tanpa bin, bukan ditambah (stok tidak dobel). */
    public function test_stock_check_moves_unbinned_stock_into_the_bin_instead_of_doubling(): void
    {
        // KAOS-L: 20 tanpa bin, 0 di A01-01-01. Petugas menghitung 20 di rak itu.
        $this->postJson('/m/stock-check', [
            'reason' => 'found',
            'reference' => 'Cek rak A01-01-01',
            'items' => [['product_variant_id' => $this->kaosL->id, 'warehouse_location_id' => $this->bin->id, 'qty' => 20]],
        ])->assertOk()->assertJsonPath('pulled', 20);

        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame(2, $adjustment->items()->count());
        $this->assertSame(-20, $adjustment->items()->whereNull('warehouse_location_id')->value('qty'));

        $this->post(route('inventory.adjustments.approve', $adjustment))->assertSessionHasNoErrors();
        $this->assertSame(20, (int) Stock::where('product_variant_id', $this->kaosL->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));
        $this->assertSame(0, (int) Stock::where('product_variant_id', $this->kaosL->id)->whereNull('warehouse_location_id')->value('qty'));
        $this->assertSame(20, (int) Stock::where('product_variant_id', $this->kaosL->id)->sum('qty'));

        // Isi rak dari server menyebut stok Tanpa bin per SKU supaya HP bisa memberi petunjuk.
        $this->getJson('/m/stock-check/bin?code=A01-01-01')->assertOk()->assertJsonPath('items.0.unbinned', 0);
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

    public function test_tidy_tasks_follow_real_stock_positions_and_moves_record_transfers(): void
    {
        // Zona A (A01-01-01) ditandai area slow; zona F bertanda fast dengan dua bin kosong.
        $zoneA = $this->warehouse->zones()->first();
        $zoneA->update(['moving_area' => 'slow']);
        $rackA = $zoneA->racks()->first();
        $binA2 = $rackA->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);
        $zoneF = $this->warehouse->zones()->create(['code' => 'F', 'name' => 'Fast', 'type' => 'storage', 'moving_area' => 'fast', 'is_active' => true]);
        $rackF = $zoneF->racks()->create(['code' => 'F01', 'levels' => 1, 'is_active' => true]);
        $binF1 = $rackF->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'F01-01-01', 'type' => 'bin', 'is_active' => true]);
        $binF2 = $rackF->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'F01-01-02', 'type' => 'bin', 'is_active' => true]);
        $binOff = $rackF->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'F01-01-03', 'type' => 'bin', 'is_active' => false]);

        // KAOS-M terjual 2 (fast moving), sisa 18 di A01-01-01; pesanan kedua masih picking 2 pcs dari bin itu.
        $shipped = $this->order(['tracking_number' => 'RESI-RAPI']);
        app(SalesOrderService::class)->pack($shipped);
        app(SalesOrderService::class)->ship($shipped->fresh(), ['courier_id' => Courier::firstOrFail()->id, 'tracking_number' => 'RESI-RAPI'], $this->admin->id);
        $picking = $this->order();

        $this->get('/m')->assertOk()->assertSee('Rapikan Gudang')->assertDontSee('Penataan Fast/Slow');
        $this->get('/m/tidy')->assertOk()->assertDontSee('Zona belum ditandai');

        // Tugas: KAOS-M salah area (slow → fast) menuju bin kosong F01-01-01, hanya 16 yang bisa dipindah
        // (2 dialokasikan picking); KAOS-L (tidak bergerak) belum masuk rak dan tidak ada zona dead → tanpa tujuan.
        $this->getJson('/m/tidy/tasks')->assertOk()
            ->assertJsonPath('summary.total', 2)->assertJsonPath('summary.skus', 2)
            ->assertJsonPath('summary.reasons.area', 1)->assertJsonPath('summary.reasons.nobin', 1)->assertJsonPath('summary.reasons.fixed', 0)
            ->assertJsonPath('summary.without_to', 1)->assertJsonPath('summary.unslotted', 2)->assertJsonPath('summary.tagged', true)->assertJsonPath('summary.moved_today', 0)
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.variant.sku', 'KAOS-L')->assertJsonPath('rows.0.reason', 'nobin')->assertJsonPath('rows.0.from.code', 'Tanpa bin')->assertJsonPath('rows.0.to', null)->assertJsonPath('rows.0.qty', 20)
            ->assertJsonPath('rows.1.variant.sku', 'KAOS-M')->assertJsonPath('rows.1.variant.class', 'fast')->assertJsonPath('rows.1.reason', 'area')
            ->assertJsonPath('rows.1.from.code', 'A01-01-01')->assertJsonPath('rows.1.from.area', 'slow')->assertJsonPath('rows.1.from.qty', 18)->assertJsonPath('rows.1.from.movable', 16)
            ->assertJsonPath('rows.1.to.code', 'F01-01-01')->assertJsonPath('rows.1.to.empty', true)->assertJsonPath('rows.1.qty', 16)->assertJsonPath('rows.1.set_fixed', true);
        $this->getJson('/m/tidy/tasks?reason=area')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.variant.sku', 'KAOS-M');
        $this->getJson('/m/tidy/tasks?search=F01')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.variant.sku', 'KAOS-M');

        // Saran lokasi tetap: KAOS-M → bin kosong di Area Fast; KAOS-L belum ada saran.
        $this->getJson('/m/tidy/suggestions')->assertOk()->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.variant.sku', 'KAOS-M')->assertJsonPath('rows.0.suggested.code', 'F01-01-01')->assertJsonPath('rows.0.suggested.reason', 'Bin kosong di Area Fast Moving')
            ->assertJsonPath('rows.1.variant.sku', 'KAOS-L')->assertJsonPath('rows.1.suggested', null);

        // Scan SKU dan scan rak (Cek Rak).
        $this->getJson('/m/tidy/find?code=8991001')->assertOk()
            ->assertJsonPath('type', 'variant')->assertJsonPath('variant.sku', 'KAOS-M')->assertJsonPath('variant.on_hand', 18)
            ->assertJsonPath('home.code', 'F01-01-01')->assertJsonPath('home.set_fixed', true)->assertJsonCount(1, 'tasks')->assertJsonPath('bins.0.code', 'A01-01-01')->assertJsonPath('bins.0.movable', 16);
        $this->getJson('/m/tidy/find?code=A01-01-01')->assertOk()
            ->assertJsonPath('type', 'location')->assertJsonPath('location.area', 'slow')->assertJsonPath('location.total_qty', 18)->assertJsonPath('issues', 1)
            ->assertJsonPath('items.0.variant.sku', 'KAOS-M')->assertJsonPath('items.0.task.reason', 'area')->assertJsonPath('items.0.task.to.code', 'F01-01-01')->assertJsonPath('expected', []);
        $this->getJson('/m/tidy/find?code=ENTAH')->assertNotFound();

        // Pindah 16 KAOS-M ke F01-01-01 dan jadikan lokasi tetap: Transfer Lokasi tercatat, stok & lokasi tetap berubah, tugas hilang.
        $this->postJson('/m/tidy/move', ['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->bin->id, 'to_location_id' => $binF1->id, 'qty' => 16, 'set_fixed' => true, 'reason' => 'area'])->assertOk()
            ->assertJsonPath('message', '16 KAOS-M dipindah ke F01-01-01, jadi lokasi tetap.')->assertJsonPath('fixed_changed', true)
            ->assertJsonPath('tasks', [])->assertJsonPath('home.code', 'F01-01-01')->assertJsonPath('home.set_fixed', false)
            ->assertJsonPath('fixed.0.code', 'F01-01-01')->assertJsonPath('summary.total', 1)->assertJsonPath('summary.moved_today', 1)->assertJsonPath('summary.unslotted', 1);
        $this->assertSame(16, (int) Stock::where('product_variant_id', $this->kaosM->id)->where('warehouse_location_id', $binF1->id)->value('qty'));
        $this->assertSame(2, (int) Stock::where('product_variant_id', $this->kaosM->id)->where('warehouse_location_id', $this->bin->id)->value('qty'));
        $movement = StockMovement::where('type', 'transfer')->where('reference', 'Rapikan Gudang')->firstOrFail();
        $this->assertStringContainsString('Area tidak sesuai kelas', $movement->notes);
        $this->assertDatabaseHas('warehouse_variant_locations', ['product_variant_id' => $this->kaosM->id, 'warehouse_location_id' => $binF1->id, 'priority' => 1]);
        $this->assertDatabaseHas('warehouse_variant_settings', ['product_variant_id' => $this->kaosM->id, 'default_location_id' => $binF1->id]);
        // Sisa 2 pcs di A01-01-01 sedang di-picking: bukan tugas (tidak bisa dipindah).
        $this->getJson('/m/tidy/tasks')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.variant.sku', 'KAOS-L');

        // Pindah "Tanpa bin" ke rak lewat kode rak: KAOS-L kini di area slow padahal dead → tugas area tanpa tujuan.
        $this->postJson('/m/tidy/move', ['product_variant_id' => $this->kaosL->id, 'from_location_id' => null, 'to_code' => 'A01-01-02', 'qty' => 20, 'reason' => 'nobin'])->assertOk()
            ->assertJsonPath('fixed_changed', false)->assertJsonPath('bins.0.code', 'A01-01-02')->assertJsonCount(1, 'tasks')->assertJsonPath('tasks.0.reason', 'area')->assertJsonPath('tasks.0.to', null);
        $this->assertDatabaseMissing('stocks', ['product_variant_id' => $this->kaosL->id, 'warehouse_location_id' => null, 'qty' => 20]);

        // Tetapkan lokasi tetap KAOS-L di F01-01-02 tanpa memindah: Cek Rak F01-01-02 menampilkan "seharusnya di sini".
        $this->postJson('/m/tidy/fix', ['product_variant_id' => $this->kaosL->id, 'location_id' => $binF2->id])->assertOk()
            ->assertJsonPath('message', 'Lokasi tetap KAOS-L: F01-01-02.')->assertJsonPath('fixed.0.code', 'F01-01-02')->assertJsonPath('summary.unslotted', 0);
        $this->getJson('/m/tidy/find?code=F01-01-02')->assertOk()
            ->assertJsonPath('items', [])->assertJsonPath('expected.0.variant.sku', 'KAOS-L')->assertJsonPath('expected.0.bins.0.code', 'A01-01-02')->assertJsonPath('expected.0.on_hand', 20);
        // Lokasi tetap di area fast untuk SKU dead tidak cocok, jadi KAOS-L tetap tugas area; stoknya di luar lokasi tetap.
        $this->getJson('/m/tidy/tasks')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.variant.sku', 'KAOS-L')->assertJsonPath('rows.0.reason', 'area');

        // Penolakan: rak nonaktif, rak sama, stok tidak cukup / sedang di-picking.
        $this->postJson('/m/tidy/move', ['product_variant_id' => $this->kaosL->id, 'from_location_id' => $binA2->id, 'to_location_id' => $binOff->id, 'qty' => 1])->assertStatus(422);
        $this->postJson('/m/tidy/move', ['product_variant_id' => $this->kaosL->id, 'from_location_id' => $binA2->id, 'to_location_id' => $binA2->id, 'qty' => 1])->assertStatus(422);
        $this->postJson('/m/tidy/move', ['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->bin->id, 'to_location_id' => $binF1->id, 'qty' => 2])->assertStatus(422);
        $this->postJson('/m/tidy/move', ['product_variant_id' => $this->kaosL->id, 'from_location_id' => $binA2->id, 'to_code' => 'ENTAH', 'qty' => 1])->assertStatus(422);
        $this->assertSame(2, StockMovement::where('type', 'transfer')->where('reference', 'Rapikan Gudang')->count());

        // Tabel centang lama sudah tidak ada; butuh permission inventory.placement.
        $this->assertFalse(Schema::hasTable('moving_placements'));
        $this->actingAs($this->staff(['mobile.access', 'inventory.view']))->get('/m')->assertOk()->assertDontSee('Rapikan Gudang');
        $this->get('/m/tidy')->assertForbidden();
        $this->getJson('/m/tidy/tasks')->assertForbidden();
        $this->postJson('/m/tidy/move', ['product_variant_id' => $this->kaosM->id, 'to_location_id' => $binF1->id, 'qty' => 1])->assertForbidden();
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

    public function test_sku_location_shows_zone_and_area_of_each_bin(): void
    {
        $this->warehouse->zones()->first()->update(['moving_area' => 'fast']);
        $this->post('/m/warehouse', ['warehouse_id' => $this->warehouse->id]);

        $this->getJson('/m/sku-location/find?code=A01-01-01')->assertOk()
            ->assertJsonPath('location.zone', 'A · Penyimpanan A')->assertJsonPath('location.area', 'fast')->assertJsonPath('location.area_label', 'Fast');
        $this->postJson("/m/sku-location/{$this->kaosM->id}", ['action' => 'add', 'code' => 'A01-01-01'])->assertOk()
            ->assertJsonPath('fixed.0.zone', 'A · Penyimpanan A')->assertJsonPath('fixed.0.area_label', 'Fast')
            ->assertJsonPath('stock.0.zone', 'A')->assertJsonPath('stock.0.area_label', 'Fast');
    }

    public function test_locations_menu_manages_zones_racks_and_bins_of_the_active_warehouse(): void
    {
        $other = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $otherZone = $other->zones()->create(['code' => 'Z', 'name' => 'Zona Z', 'type' => 'storage', 'is_active' => true]);
        $otherRack = $otherZone->racks()->create(['code' => 'Z01', 'levels' => 1, 'is_active' => true]);

        $this->post('/m/warehouse', ['warehouse_id' => $this->warehouse->id]);
        $this->get('/m')->assertOk()->assertSee('Kelola Lokasi');
        $this->get('/m/locations')->assertOk()->assertSee('Tambah zona');

        // Daftar zona hanya gudang aktif, dengan jumlah rak & bin.
        $this->getJson('/m/locations/zones')->assertOk()->assertJsonCount(1, 'zones')
            ->assertJsonPath('zones.0.code', 'A')->assertJsonPath('zones.0.racks', 1)->assertJsonPath('zones.0.bins', 1)->assertJsonPath('zones.0.area_label', null);

        // Zona baru dengan area Slow; kode dinormalkan huruf besar; kode ganda & area asing ditolak.
        $this->postJson('/m/locations/zones', ['code' => 'b', 'name' => 'Slow B', 'type' => 'storage', 'moving_area' => 'slow'])->assertOk()
            ->assertJsonPath('zone.code', 'B')->assertJsonPath('zone.area_label', 'Slow')->assertJsonPath('zone.is_active', true);
        $this->postJson('/m/locations/zones', ['code' => 'A', 'name' => 'Dobel', 'type' => 'storage'])->assertStatus(422);
        $this->postJson('/m/locations/zones', ['code' => 'C', 'name' => 'C', 'type' => 'storage', 'moving_area' => 'medium'])->assertStatus(422);
        $zoneB = WarehouseZone::where('code', 'B')->firstOrFail();
        $this->assertSame($this->warehouse->id, $zoneB->warehouse_id);

        // Ubah zona: tandai area Fast dari Android (sebelumnya hanya di web), lalu lepas tandanya.
        $zoneA = $this->warehouse->zones()->where('code', 'A')->firstOrFail();
        $this->postJson("/m/locations/zones/{$zoneA->id}", ['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'moving_area' => 'fast', 'is_active' => true])->assertOk()
            ->assertJsonPath('zone.moving_area', 'fast');
        $this->assertSame('fast', $zoneA->fresh()->moving_area);
        $this->postJson("/m/locations/zones/{$zoneA->id}", ['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'moving_area' => null, 'is_active' => true])->assertOk();
        $this->assertNull($zoneA->fresh()->moving_area);

        // Zona gudang lain tidak bisa disentuh dari gudang aktif.
        $this->postJson("/m/locations/zones/{$otherZone->id}", ['code' => 'Z', 'name' => 'Z', 'type' => 'storage'])->assertNotFound();
        $this->getJson("/m/locations/racks?zone={$otherZone->id}")->assertNotFound();
        $this->postJson('/m/locations/racks', ['zone_id' => $otherZone->id, 'code' => 'Z02', 'levels' => 1])->assertNotFound();

        // Rak baru di zona B sekaligus 2 level × 3 bin otomatis; kode rak unik se-gudang (A01 sudah ada di zona A).
        $this->postJson('/m/locations/racks', ['zone_id' => $zoneB->id, 'code' => 'b01', 'levels' => 2, 'positions' => 3])->assertOk()
            ->assertJsonPath('rack.code', 'B01')->assertJsonPath('rack.bins', 6)->assertJsonPath('message', 'Rak B01 ditambahkan beserta 6 bin.');
        $this->postJson('/m/locations/racks', ['zone_id' => $zoneB->id, 'code' => 'A01', 'levels' => 1])->assertStatus(422);
        $this->postJson('/m/locations/racks', ['zone_id' => $zoneB->id, 'code' => 'B02', 'levels' => 0])->assertStatus(422);
        $rackB = WarehouseRack::where('code', 'B01')->firstOrFail();
        $this->assertDatabaseHas('warehouse_locations', ['warehouse_id' => $this->warehouse->id, 'code' => 'B01-02-03', 'level' => 2, 'position' => 3]);

        $this->getJson("/m/locations/racks?zone={$zoneB->id}")->assertOk()
            ->assertJsonPath('zone.racks', 1)->assertJsonPath('zone.bins', 6)->assertJsonCount(1, 'racks')->assertJsonPath('racks.0.bins', 6);

        // Tambah level lalu buat bin otomatis lagi: hanya level baru yang dibuat, yang sudah ada dilewati.
        $this->postJson("/m/locations/racks/{$rackB->id}", ['code' => 'B01', 'name' => 'Rak kabel', 'levels' => 3, 'is_active' => true])->assertOk()->assertJsonPath('rack.levels', 3);
        $this->postJson("/m/locations/racks/{$rackB->id}/generate", ['positions' => 3])->assertOk()->assertJsonPath('created', 3)->assertJsonPath('rack.bins', 9);
        $this->postJson("/m/locations/racks/{$rackB->id}/generate", ['positions' => 3])->assertOk()->assertJsonPath('created', 0);

        // Bin manual: kode unik se-gudang, level tidak boleh melebihi level rak; stok per bin ikut tampil.
        $this->postJson('/m/locations/bins', ['rack_id' => $rackB->id, 'code' => 'B01-LANTAI', 'type' => 'floor'])->assertOk()->assertJsonPath('bin.type_label', 'Lantai');
        $this->postJson('/m/locations/bins', ['rack_id' => $rackB->id, 'code' => 'A01-01-01', 'type' => 'bin'])->assertStatus(422);
        $this->postJson('/m/locations/bins', ['rack_id' => $rackB->id, 'code' => 'B01-09-01', 'level' => 9, 'position' => 1, 'type' => 'bin'])->assertStatus(422);
        $this->postJson('/m/locations/bins', ['rack_id' => $otherRack->id, 'code' => 'Z01-01-01', 'type' => 'bin'])->assertNotFound();
        $rackA = $this->bin->rack;
        $this->getJson("/m/locations/bins?rack={$rackA->id}")->assertOk()
            ->assertJsonPath('zone.code', 'A')->assertJsonPath('bins.0.code', 'A01-01-01')->assertJsonPath('bins.0.qty', 20)->assertJsonPath('bins.0.skus', 1);

        // Ubah bin: kapasitas & nonaktif. Bin berstok tidak bisa dihapus, bin kosong bisa.
        $this->postJson("/m/locations/bins/{$this->bin->id}", ['code' => 'A01-01-01', 'level' => 1, 'position' => 1, 'type' => 'bin', 'max_qty' => 100, 'is_active' => false])->assertOk()
            ->assertJsonPath('bin.max_qty', 100)->assertJsonPath('bin.is_active', false);
        $this->postJson("/m/locations/bins/{$this->bin->id}/delete")->assertStatus(422);
        $empty = WarehouseLocation::where('code', 'B01-LANTAI')->firstOrFail();
        $this->postJson("/m/locations/bins/{$empty->id}/delete")->assertOk();
        $this->assertDatabaseMissing('warehouse_locations', ['id' => $empty->id]);

        // Rak/zona yang masih berisi tidak bisa dihapus; setelah kosong bisa.
        $this->postJson("/m/locations/racks/{$rackB->id}/delete")->assertStatus(422);
        $this->postJson("/m/locations/zones/{$zoneB->id}/delete")->assertStatus(422);
        $rackB->locations()->delete();
        $this->postJson("/m/locations/racks/{$rackB->id}/delete")->assertOk();
        $this->postJson("/m/locations/zones/{$zoneB->id}/delete")->assertOk();
        $this->assertDatabaseMissing('warehouse_zones', ['id' => $zoneB->id]);

        // Scan: kode bin/rak/zona gudang aktif dikenali, gudang lain tidak.
        $this->getJson('/m/locations/find?code=a01-01-01')->assertOk()->assertJsonPath('type', 'bin')->assertJsonPath('rack_id', $rackA->id)->assertJsonPath('bin_id', $this->bin->id);
        $this->getJson('/m/locations/find?code=A01')->assertOk()->assertJsonPath('type', 'rack');
        $this->getJson('/m/locations/find?code=A')->assertOk()->assertJsonPath('type', 'zone')->assertJsonPath('zone_id', $zoneA->id);
        $this->getJson('/m/locations/find?code=Z01-01-01')->assertNotFound();

        // Permission mengikuti Master Gudang web: lihat saja tidak bisa menambah/mengubah/menghapus.
        $this->actingAs($this->staff(['mobile.access', 'warehouses.view']));
        $this->post('/m/warehouse', ['warehouse_id' => $this->warehouse->id]);
        $this->get('/m')->assertOk()->assertSee('Kelola Lokasi');
        $this->get('/m/locations')->assertOk()->assertDontSee('Tambah zona');
        $this->getJson('/m/locations/zones')->assertOk();
        $this->postJson('/m/locations/zones', ['code' => 'D', 'name' => 'D', 'type' => 'storage'])->assertForbidden();
        $this->postJson("/m/locations/zones/{$zoneA->id}", ['code' => 'A', 'name' => 'A', 'type' => 'storage'])->assertForbidden();
        $this->postJson("/m/locations/bins/{$this->bin->id}/delete")->assertForbidden();
        $this->actingAs($this->staff(['mobile.access', 'inventory.view']))->get('/m')->assertOk()->assertDontSee('Kelola Lokasi');
        $this->get('/m/locations')->assertForbidden();
    }
}
