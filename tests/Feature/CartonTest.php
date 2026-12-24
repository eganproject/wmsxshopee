<?php

namespace Tests\Feature;

use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Support\ScanCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Tahap 2 penerimaan per gudang: koli berlabel QR (cetak Optima / scan QR lama), halaman koli, ambil & pindah, impor koli lama. */
class CartonTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $binA;

    private WarehouseLocation $binB;

    private ProductVariant $variant;

    private Supplier $supplier;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true, 'receiving_unit' => 'carton', 'carton_label' => 'print', 'carton_storage' => 'whole']);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->binB = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);
    }

    /** @param array<string, mixed> $item */
    private function receive(array $item, string $action = 'receive'): GoodsReceipt
    {
        $this->post('/inventory/receipts', [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => now()->toDateString(),
            'action' => $action,
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_received' => 0, 'qty_damaged' => 0, ...$item]],
        ])->assertSessionHasNoErrors();

        return GoodsReceipt::latest('id')->firstOrFail();
    }

    /** Request API memindahkan guard default ke sanctum; kembalikan ke web sebelum request Blade. */
    private function web(?User $user = null): static
    {
        auth()->forgetGuards();
        auth()->shouldUse('web');

        return $this->actingAs($user ?? $this->admin);
    }

    private function qty(?WarehouseLocation $location): int
    {
        return (int) Stock::where('product_variant_id', $this->variant->id)->where('warehouse_location_id', $location?->id)->value('qty');
    }

    public function test_print_mode_creates_whole_cartons_with_optima_codes_and_qr_links(): void
    {
        $receipt = $this->receive(['carton_qtys' => [24, 24, 18], 'loose_qty' => 2]);

        // Stok tetap pcs; koli adalah lapisan pelacakan di atasnya. Pcs lepas tidak jadi koli.
        $this->assertSame(68, $this->qty($this->binA));
        $this->assertSame('print', $receipt->carton_label);
        $this->assertSame('whole', $receipt->carton_storage);
        $cartons = $receipt->cartons()->orderBy('id')->get();
        $this->assertCount(3, $cartons);
        $this->assertSame(["{$receipt->number}-K01", "{$receipt->number}-K02", "{$receipt->number}-K03"], $cartons->pluck('code')->all());
        $this->assertSame([24, 24, 18], $cartons->pluck('qty_current')->all());
        $this->assertSame(['stored', 'stored', 'stored'], $cartons->pluck('status')->all());
        $this->assertSame($this->binA->id, $cartons[0]->warehouse_location_id);
        $this->assertSame('received', $cartons[0]->events()->first()->type);

        // QR berisi tautan /k/KODE; scanner mengembalikannya jadi kode koli; tautan membuka halaman koli.
        $url = $cartons[0]->qrUrl();
        $this->assertStringContainsString('/k/'.$cartons[0]->code, $url);
        $this->assertSame($cartons[0]->code, ScanCode::normalize($url));
        $this->web()->get('/k/'.strtolower($cartons[0]->code))->assertOk()->assertSee('Riwayat koli');
        config(['frontend.enabled' => true, 'frontend.pages' => ['cartons.qr' => '/inventori/koli/{code}']]);
        $this->get('/k/'.$cartons[0]->code)->assertRedirect('/app/inventori/koli/'.$cartons[0]->code);
        config(['frontend.enabled' => false]);
        $this->getJson('/api/inventory/cartons/'.$cartons[0]->code)->assertOk()
            ->assertJsonPath('carton.code', $cartons[0]->code)
            ->assertJsonPath('carton.qty_current', 24)
            ->assertJsonPath('can.take', true)
            ->assertJsonPath('events.0.type.key', 'received');

        // Detail penerimaan membawa koli + tautan cetak label; halaman label koli tampil.
        $show = $this->getJson("/api/inventory/receipts/{$receipt->id}")->assertOk();
        $this->assertCount(3, $show->json('cartons'));
        $this->assertNotNull($show->json('urls.labels'));
        $this->web()->get($show->json('urls.labels'))->assertOk()->assertSee($cartons[0]->code)->assertSee('Isi 24 pcs');
        $this->get("/inventory/receipts/{$receipt->id}")->assertOk()->assertSee('Koli berlabel')->assertSee($cartons[2]->code);
    }

    public function test_pcs_storage_breaks_cartons_down_on_receipt(): void
    {
        $this->warehouse->update(['carton_storage' => 'pcs']);
        $receipt = $this->receive(['carton_qtys' => [10, 10]]);

        $cartons = $receipt->cartons()->orderBy('id')->get();
        $this->assertSame(['broken_down', 'broken_down'], $cartons->pluck('status')->all());
        $this->assertSame([0, 0], $cartons->pluck('qty_current')->all());
        $this->assertSame([10, 10], $cartons->pluck('qty_initial')->all());
        $this->assertSame(20, $this->qty($this->binA));
        $this->assertEqualsCanonicalizing(['received', 'broken_down'], $cartons[0]->events()->pluck('type')->all());
        $this->getJson('/api/inventory/cartons?status=active')->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson('/api/inventory/cartons')->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('summary.stored', 0);
    }

    public function test_scan_mode_requires_a_code_per_carton_and_rejects_duplicates(): void
    {
        $this->warehouse->update(['carton_label' => 'scan']);
        $base = ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'receipt_date' => now()->toDateString(), 'action' => 'receive'];
        $item = ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_received' => 0, 'qty_damaged' => 0, 'carton_qtys' => [12, 12]];

        // Kode kurang satu → ditolak per koli.
        $this->post('/inventory/receipts', [...$base, 'items' => [[...$item, 'carton_codes' => ['WMS-0001']]]])
            ->assertSessionHasErrors(['items.0.carton_codes.1']);
        // Kode dobel dalam satu dokumen → ditolak.
        $this->post('/inventory/receipts', [...$base, 'items' => [[...$item, 'carton_codes' => ['WMS-0001', 'wms-0001']]]])
            ->assertSessionHasErrors(['items.0.carton_codes.1']);

        $this->post('/inventory/receipts', [...$base, 'items' => [[...$item, 'carton_codes' => ['WMS-0001', 'WMS-0002']]]])->assertSessionHasNoErrors();
        $receipt = GoodsReceipt::firstOrFail();
        $this->assertSame(['WMS-0001', 'WMS-0002'], $receipt->cartons()->orderBy('id')->pluck('code')->all());
        $this->assertSame(['WMS-0001', 'WMS-0002'], $receipt->items->first()->carton_codes);
        $this->assertSame(24, $this->qty($this->binA));

        // Kode yang sudah terdaftar tidak boleh dipakai lagi di penerimaan lain.
        $this->post('/inventory/receipts', [...$base, 'items' => [[...$item, 'carton_qtys' => [5], 'carton_codes' => ['wms-0002']]]])
            ->assertSessionHasErrors(['items.0.carton_codes.0']);
        $this->assertSame(1, GoodsReceipt::count());

        // Form API menyebut mode label gudang supaya klien tahu harus minta kode.
        $this->assertSame('scan', collect($this->getJson('/api/inventory/receipts/form')->json('options.warehouses'))->firstWhere('id', $this->warehouse->id)['carton_label']);
    }

    public function test_take_reduces_carton_contents_and_move_transfers_stock_between_bins(): void
    {
        $receipt = $this->receive(['carton_qtys' => [24]]);
        $carton = $receipt->cartons()->firstOrFail();

        // Ambil sebagian: isi koli berkurang, stok pcs di bin tidak berubah.
        $this->postJson("/api/inventory/cartons/{$carton->id}/take", ['qty' => 30])->assertStatus(422);
        $this->postJson("/api/inventory/cartons/{$carton->id}/take", ['qty' => 4, 'notes' => 'untuk pesanan'])->assertOk()->assertJsonPath('type', 'success');
        $carton->refresh();
        $this->assertSame(20, $carton->qty_current);
        $this->assertSame('opened', $carton->status);
        $this->assertSame(24, $this->qty($this->binA));
        $this->assertSame(-4, $carton->events()->where('type', 'taken')->value('qty_delta'));

        // Pindah rak: isi koli (20) pindah bin sebagai Transfer Lokasi; stok mengikuti.
        $this->postJson("/api/inventory/cartons/{$carton->id}/move", ['to_location_id' => $this->binA->id])->assertStatus(422);
        $this->postJson("/api/inventory/cartons/{$carton->id}/move", ['to_location_id' => $this->binB->id])->assertOk()->assertJsonPath('type', 'success');
        $carton->refresh();
        $this->assertSame($this->binB->id, $carton->warehouse_location_id);
        $this->assertSame(4, $this->qty($this->binA));
        $this->assertSame(20, $this->qty($this->binB));
        $this->assertSame('transfer', StockMovement::latest('id')->first()->type);
        $event = $carton->events()->where('type', 'moved')->firstOrFail();
        $this->assertSame([$this->binA->id, $this->binB->id], [$event->from_location_id, $event->to_location_id]);

        // Habis diambil → kosong; tidak bisa diambil atau dipindah lagi.
        $this->postJson("/api/inventory/cartons/{$carton->id}/take", ['qty' => 20])->assertOk();
        $this->assertSame('empty', $carton->fresh()->status);
        $this->postJson("/api/inventory/cartons/{$carton->id}/take", ['qty' => 1])->assertStatus(422);
        $this->postJson("/api/inventory/cartons/{$carton->id}/move", ['to_location_id' => $this->binA->id])->assertStatus(422);
        $this->assertSame(20, $this->qty($this->binB));

        // Halaman daftar & detail Blade.
        $this->web()->get('/inventory/cartons')->assertOk()->assertSee($carton->code);
        $this->get("/inventory/cartons/{$carton->id}")->assertOk()->assertSee('Riwayat koli')->assertSee('Transfer Lokasi');
    }

    public function test_import_registers_old_cartons_without_changing_stock(): void
    {
        $this->get('/inventory/cartons/import')->assertOk()->assertSee('Impor Koli Lama');
        $this->assertStringContainsString('kode', strtolower($this->get('/inventory/cartons/import/template.csv')->assertOk()->streamedContent()));

        $csv = fn (string $rows) => UploadedFile::fake()->createWithContent('koli.csv', "kode;sku;isi;rak;catatan\n".$rows);

        // Satu kesalahan saja → tidak ada yang disimpan.
        $this->post('/inventory/cartons/import', ['warehouse_id' => $this->warehouse->id, 'file' => $csv("WMS-1;KAOS-M;24;A01-01-01;\nWMS-2;TIDAK-ADA;24;;\nWMS-3;8991001;abc;;\nWMS-4;KAOS-M;5;Z99;")])
            ->assertSessionHasErrors('file');
        $this->assertSame(0, Carton::count());

        $this->post('/inventory/cartons/import', ['warehouse_id' => $this->warehouse->id, 'file' => $csv("WMS-1;KAOS-M;24;A01-01-01;dari WMS24\nWMS-2;8991001;18;;")])
            ->assertSessionHasNoErrors()->assertSessionHas('import_result.count', 2);
        $one = Carton::findByCode('wms-1');
        $this->assertSame([24, 'stored', 'import', $this->binA->id, 'dari WMS24'], [$one->qty_current, $one->status, $one->source, $one->warehouse_location_id, $one->notes]);
        $this->assertNull(Carton::findByCode('WMS-2')->warehouse_location_id);
        $this->assertSame('imported', $one->events()->first()->type);
        $this->assertSame(0, $this->qty($this->binA));

        // Kode yang sudah ada ditolak saat impor ulang.
        $this->post('/inventory/cartons/import', ['warehouse_id' => $this->warehouse->id, 'file' => $csv('wms-1;KAOS-M;24;;')])->assertSessionHasErrors('file');
        $this->assertSame(2, Carton::count());
    }

    public function test_cartons_need_their_own_permissions_and_follow_warehouse_access(): void
    {
        $receipt = $this->receive(['carton_qtys' => [24]]);
        $carton = $receipt->cartons()->firstOrFail();

        $staff = User::factory()->create();
        $staff->assignRole('Staff Gudang');
        $this->actingAs($staff);
        $this->getJson('/api/inventory/cartons')->assertOk();
        $this->postJson("/api/inventory/cartons/{$carton->id}/take", ['qty' => 1])->assertOk();

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('cartons.view');
        $this->web($viewer);
        $this->getJson('/api/inventory/cartons')->assertOk();
        $this->postJson("/api/inventory/cartons/{$carton->id}/take", ['qty' => 1])->assertForbidden();
        $this->web($viewer)->get('/inventory/cartons/import')->assertForbidden();

        $none = User::factory()->create();
        $this->web($none);
        $this->get('/inventory/cartons')->assertForbidden();
        $this->get('/k/'.$carton->code)->assertForbidden();
    }

    public function test_warehouse_form_keeps_carton_settings_consistent(): void
    {
        $other = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        // Gudang satuan: label & simpan selalu kembali ke bawaan walau dikirim.
        $this->putJson("/api/master/warehouses/{$other->id}", ['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => '1', 'receiving_unit' => 'pcs', 'carton_label' => 'print', 'carton_storage' => 'whole'])->assertOk();
        $other->refresh();
        $this->assertSame(['none', 'pcs'], [$other->carton_label, $other->carton_storage]);
        $this->assertNull($other->receivingSummary());

        // Gudang koli tanpa label: simpan utuh tidak berlaku.
        $this->putJson("/api/master/warehouses/{$other->id}", ['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => '1', 'receiving_unit' => 'carton', 'carton_label' => 'none', 'carton_storage' => 'whole'])->assertOk();
        $this->assertSame(['none', 'pcs'], [$other->fresh()->carton_label, $other->fresh()->carton_storage]);
        $this->putJson("/api/master/warehouses/{$other->id}", ['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => '1', 'receiving_unit' => 'carton', 'carton_label' => 'scan', 'carton_storage' => 'whole'])->assertOk();
        $this->assertSame('Koli QR scan utuh', $other->fresh()->receivingSummary());
        $this->putJson("/api/master/warehouses/{$other->id}", ['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'receiving_unit' => 'carton', 'carton_label' => 'rfid'])->assertStatus(422)->assertJsonValidationErrors(['carton_label']);

        $form = $this->getJson("/api/master/warehouses/{$other->id}/form")->assertOk();
        $this->assertSame(['none', 'print', 'scan'], array_column($form->json('options.carton_labels'), 'value'));
        $this->assertSame(['pcs', 'whole'], array_column($form->json('options.carton_storages'), 'value'));
    }
}
