<?php

namespace Tests\Feature;

use App\Models\DamagedStock;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShopeeSetting;
use App\Models\ShopeeShop;
use App\Models\Stock;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GoodsReceiptTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $binA;

    private WarehouseLocation $binB;

    private ProductVariant $variant;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->binB = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);

        $this->supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);
    }

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => now()->toDateString(),
            'supplier_reference' => 'SJ-0912',
            'items' => [
                ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_ordered' => 12, 'qty_received' => 10, 'qty_damaged' => 1],
                ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binB->id, 'qty_received' => 5],
            ],
            ...$overrides,
        ];
    }

    private function qty(WarehouseLocation $location): int
    {
        return (int) Stock::where('product_variant_id', $this->variant->id)->where('warehouse_location_id', $location->id)->value('qty');
    }

    public function test_draft_does_not_change_stock_and_gets_short_number(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get('/inventory/receipts/create')->assertOk();

        $this->post('/inventory/receipts', $this->payload(['action' => 'draft']))->assertSessionHasNoErrors();
        $this->post('/inventory/receipts', $this->payload(['action' => 'draft']))->assertSessionHasNoErrors();

        $numbers = GoodsReceipt::orderBy('id')->pluck('number')->all();
        $prefix = 'GR'.now()->format('ym').'-';
        $this->assertSame([$prefix.'001', $prefix.'002'], $numbers);
        $this->assertLessThanOrEqual(10, strlen($numbers[0]));

        $receipt = GoodsReceipt::first();
        $this->assertTrue($receipt->isDraft());
        $this->assertCount(2, $receipt->items);
        $this->assertSame(0, $this->qty($this->binA));
        $this->assertSame(0, StockLedger::count());

        $this->get('/inventory/receipts')->assertOk()->assertSee($receipt->number)->assertSee('CV Sumber Textile');
        $this->get("/inventory/receipts/{$receipt->id}")->assertOk()->assertSee('SJ-0912')->assertSee('-1');
        $this->get("/inventory/receipts/{$receipt->id}/edit")->assertOk();
    }

    public function test_receiving_posts_good_qty_to_stock_card_and_locks_document(): void
    {
        $this->actingAs($this->superAdmin());
        $this->post('/inventory/receipts', $this->payload(['action' => 'draft']));
        $receipt = GoodsReceipt::first();

        $this->post("/inventory/receipts/{$receipt->id}/receive")->assertRedirect("/inventory/receipts/{$receipt->id}");

        $receipt->refresh();
        $this->assertSame('received', $receipt->status);
        $this->assertNotNull($receipt->received_at);
        $this->assertSame(10, $this->qty($this->binA)); // yang rusak tidak masuk stok
        $this->assertSame(5, $this->qty($this->binB));
        $this->assertSame('in', $receipt->movement->type);
        $this->assertSame($receipt->number, $receipt->movement->reference);
        $this->assertSame(15, (int) StockLedger::where('stock_movement_id', $receipt->stock_movement_id)->sum('qty_in'));

        // Terkunci: tidak bisa diterima ulang, diubah atau dihapus.
        $this->post("/inventory/receipts/{$receipt->id}/receive")->assertSessionHasErrors('receipt');
        $this->assertSame(10, $this->qty($this->binA));
        $this->put("/inventory/receipts/{$receipt->id}", $this->payload())->assertForbidden();
        $this->get("/inventory/receipts/{$receipt->id}/edit")->assertRedirect("/inventory/receipts/{$receipt->id}");
        $this->delete("/inventory/receipts/{$receipt->id}")->assertSessionHas('error');
        $this->assertModelExists($receipt);

        $this->get("/inventory/stock-card?variant={$this->variant->id}")->assertOk()->assertSee($receipt->movement->number);
    }

    public function test_save_and_receive_in_one_step_with_attachment(): void
    {
        Storage::fake('public');
        $this->actingAs($this->superAdmin());

        $this->post('/inventory/receipts', $this->payload([
            'action' => 'receive',
            'attachment' => UploadedFile::fake()->image('surat-jalan.jpg'),
        ]))->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::first();
        $this->assertSame('received', $receipt->status);
        Storage::disk('public')->assertExists($receipt->attachment_path);
        $this->assertSame(15, $this->qty($this->binA) + $this->qty($this->binB));
    }

    public function test_draft_can_be_edited_and_deleted(): void
    {
        $this->actingAs($this->superAdmin());
        $this->post('/inventory/receipts', $this->payload(['action' => 'draft']));
        $receipt = GoodsReceipt::first();

        $this->put("/inventory/receipts/{$receipt->id}", $this->payload([
            'supplier_reference' => 'SJ-0913',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binB->id, 'qty_received' => 7]],
        ]))->assertSessionHasNoErrors();

        $receipt->refresh();
        $this->assertSame('SJ-0913', $receipt->supplier_reference);
        $this->assertCount(1, $receipt->items);
        $this->assertSame(7, $receipt->items->first()->qty_received);

        $this->delete("/inventory/receipts/{$receipt->id}")->assertRedirect(route('inventory.receipts.index'));
        $this->assertModelMissing($receipt);
    }

    /** Draft yang diterima orang lain saat sedang disimpan tidak boleh ikut berubah. */
    public function test_editing_a_draft_received_meanwhile_is_rejected(): void
    {
        $this->actingAs($this->superAdmin());
        $this->post('/inventory/receipts', $this->payload(['action' => 'draft']));
        $receipt = GoodsReceipt::first();

        // Orang lain memposting draft ini tepat sebelum transaksi simpan dimulai.
        $once = false;
        Event::listen(TransactionBeginning::class, function () use (&$once, $receipt) {
            if (! $once) {
                $once = true;
                DB::table('goods_receipts')->where('id', $receipt->id)->update(['status' => 'received']);
            }
        });

        $this->put("/inventory/receipts/{$receipt->id}", $this->payload([
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binB->id, 'qty_received' => 99]],
        ]))->assertSessionHasErrors('receipt');

        $this->assertCount(2, $receipt->items()->get());
        $this->assertNotContains(99, $receipt->items()->pluck('qty_received')->all());
    }

    public function test_validation_rules(): void
    {
        $this->actingAs($this->superAdmin());

        $otherWarehouse = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);
        $this->post('/inventory/receipts', $this->payload(['warehouse_id' => $otherWarehouse->id]))
            ->assertSessionHasErrors('items.0.warehouse_location_id');

        $this->post('/inventory/receipts', $this->payload(['items' => [
            ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_received' => 0],
        ]]))->assertSessionHasErrors('items.0.qty_received');

        $this->post('/inventory/receipts', $this->payload(['receipt_date' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('receipt_date');

        $this->supplier->update(['is_active' => false]);
        $this->post('/inventory/receipts', $this->payload())->assertSessionHasErrors('supplier_id');

        $this->assertSame(0, GoodsReceipt::count());
    }

    public function test_all_damaged_is_received_into_damaged_stock_only(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post('/inventory/receipts', $this->payload([
            'action' => 'receive',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_received' => 0, 'qty_damaged' => 3]],
        ]))->assertSessionHasNoErrors();

        // Tidak ada stok jual yang bertambah; 3 rusak masuk Stok Rusak (siap diretur ke supplier).
        $receipt = GoodsReceipt::first();
        $this->assertSame('received', $receipt->status);
        $this->assertNull($receipt->stock_movement_id);
        $this->assertSame(0, StockLedger::count());
        $this->assertSame(3, (int) DamagedStock::where('product_variant_id', $this->variant->id)->value('qty'));
    }

    public function test_permissions(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('receipts.view', 'receipts.create');

        $this->actingAs($viewer);
        $this->get('/inventory/receipts')->assertOk();
        $this->post('/inventory/receipts', $this->payload(['action' => 'draft']))->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::first();
        $this->post("/inventory/receipts/{$receipt->id}/receive")->assertForbidden();
        $this->post('/inventory/receipts', $this->payload(['action' => 'receive']))->assertForbidden();
        $this->delete("/inventory/receipts/{$receipt->id}")->assertForbidden();
        $this->assertTrue($receipt->fresh()->isDraft());
    }

    public function test_bin_location_is_optional(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post('/inventory/receipts', $this->payload([
            'action' => 'receive',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => '', 'qty_received' => 8]],
        ]))->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::first();
        $this->assertSame('received', $receipt->status);
        $this->assertNull($receipt->items->first()->warehouse_location_id);
        $this->assertSame(8, (int) Stock::where('product_variant_id', $this->variant->id)->whereNull('warehouse_location_id')->value('qty'));
        $this->get("/inventory/receipts/{$receipt->id}")->assertOk()->assertSee('Tanpa bin');
    }

    public function test_carton_warehouse_counts_cartons_with_differing_contents_plus_loose_pcs(): void
    {
        $this->actingAs($this->superAdmin());

        // Baris koli boleh di gudang mana pun (tanpa setelan). 3 koli (24, 24, 18) + 2 pcs lepas = 68; qty_received dari klien diabaikan dan dihitung ulang server.
        $this->post('/inventory/receipts', $this->payload([
            'action' => 'receive',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_ordered' => 70, 'qty_received' => 1, 'qty_damaged' => 1, 'carton_qtys' => [24, 24, 18], 'loose_qty' => 2]],
        ]))->assertSessionHasNoErrors();

        $receipt = GoodsReceipt::first();
        $item = $receipt->items->first();
        $this->assertSame('carton', $receipt->receiving_unit);
        $this->assertTrue($receipt->receivesCartons());
        $this->assertSame('carton', $item->unit);
        $this->assertSame([24, 24, 18], $item->carton_qtys);
        $this->assertSame(2, $item->loose_qty);
        $this->assertSame(68, $item->qty_received);
        $this->assertSame(68, $this->qty($this->binA));
        $this->assertSame('3 koli (24, 24, 18) + 2 pcs lepas', $item->cartonLabel());
        $this->get("/inventory/receipts/{$receipt->id}")->assertOk()->assertSee('3 koli');

        // Isi koli seragam → label ringkas.
        $this->assertSame('2 koli × 24', (new GoodsReceiptItem(['unit' => 'carton', 'carton_qtys' => [24, 24], 'loose_qty' => 0]))->cartonLabel());

        // Koli tanpa isi sama sekali ditolak.
        $this->post('/inventory/receipts', $this->payload([
            'action' => 'draft',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => '', 'qty_received' => 0, 'carton_qtys' => [0], 'loose_qty' => 0]],
        ]))->assertSessionHasErrors('items.0.qty_received');
    }

    public function test_rows_mix_pcs_and_cartons_in_one_receipt_and_bin_required_setting_is_enforced(): void
    {
        $this->actingAs($this->superAdmin());
        $kaosL = $this->variant->product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'is_active' => true]);

        // Satu dokumen boleh campur: baris pcs biasa (tanpa carton_qtys) dan baris koli (koli × isi + lepas); total dihitung server.
        $this->post('/inventory/receipts', $this->payload([
            'action' => 'draft',
            'items' => [
                ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binA->id, 'qty_received' => 7],
                ['product_variant_id' => $kaosL->id, 'warehouse_location_id' => $this->binA->id, 'qty_received' => 1, 'carton_qtys' => [24, 24], 'loose_qty' => 2],
            ],
        ]))->assertSessionHasNoErrors();
        $receipt = GoodsReceipt::first();
        [$pcs, $koli] = $receipt->items->sortBy('id')->values()->all();
        $this->assertSame('carton', $receipt->receiving_unit);
        $this->assertSame(['pcs', null, 7, null], [$pcs->unit, $pcs->carton_qtys, $pcs->qty_received, $pcs->cartonLabel()]);
        $this->assertSame(['carton', [24, 24], 2, 50], [$koli->unit, $koli->carton_qtys, $koli->loose_qty, $koli->qty_received]);
        $this->assertSame('2 koli × 24 + 2 pcs lepas', $koli->cartonLabel());

        // Bin wajib: baris tanpa bin ditolak dengan pesan jelas; dengan bin lolos.
        $this->warehouse->update(['receiving_bin_required' => true]);
        $this->post('/inventory/receipts', $this->payload([
            'action' => 'draft',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => '', 'qty_received' => 3]],
        ]))->assertSessionHasErrors(['items.0.warehouse_location_id' => 'Gudang ini mewajibkan lokasi bin di setiap baris.']);
        $this->post('/inventory/receipts', $this->payload([
            'action' => 'draft',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binB->id, 'qty_received' => 3]],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(2, GoodsReceipt::count());
    }

    public function test_receiving_goods_pushes_new_stock_to_marketplace_right_away(): void
    {
        config(['marketplace.instant_stock_push' => true]);
        Http::preventStrayRequests();
        Http::fake(['*/product/update_stock*' => Http::response(['error' => '', 'response' => []])]);
        ShopeeSetting::create(['environment' => 'test', 'test_partner_id' => 1000001, 'test_partner_key' => 'rahasia-test']);
        $shop = ShopeeShop::create([
            'stock_push' => true,
            'environment' => 'test', 'shop_id' => 555, 'shop_name' => 'Toko Uji', 'warehouse_id' => $this->warehouse->id, 'is_active' => true,
            'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3),
        ]);
        $shop->mappings()->create(['item_id' => 11, 'model_id' => 101, 'shopee_sku' => 'KAOS-M', 'product_variant_id' => $this->variant->id, 'stock_pushed' => 0]);

        $this->actingAs($this->superAdmin())->post('/inventory/receipts', $this->payload(['action' => 'receive']))->assertSessionHasNoErrors();

        Http::assertSent(fn ($r) => str_contains($r->url(), 'update_stock') && $r['stock_list'] === [['model_id' => 101, 'seller_stock' => [['stock' => 15]]]]);
        $this->assertSame(15, $shop->mappings()->value('stock_pushed'));
    }
}
