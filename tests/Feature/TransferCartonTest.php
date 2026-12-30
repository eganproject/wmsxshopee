<?php

namespace Tests\Feature;

use App\Models\Carton;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Support\Inventory\Putaway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Tahap 4 penerimaan per gudang: koli utuh ikut Transfer Antar Gudang (scan QR koli → Dikirim → tiba sesuai alur gudang tujuan). */
class TransferCartonTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $bogor;

    private Warehouse $jakarta;

    private WarehouseLocation $binBgr;

    private WarehouseLocation $binJkt;

    private ProductVariant $variant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bogor = Warehouse::create(['code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true, 'carton_label' => 'print', 'carton_storage' => 'whole']);
        $this->jakarta = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true, 'carton_label' => 'scan', 'carton_storage' => 'pcs']);
        $this->binBgr = $this->bin($this->bogor, 'B01-01-01');
        $this->binJkt = $this->bin($this->jakarta, 'J01-01-01');

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);

        // Dua koli utuh (24 + 18) + 5 pcs lepas diterima di Bogor.
        $this->post('/inventory/receipts', [
            'supplier_id' => $supplier->id, 'warehouse_id' => $this->bogor->id, 'receipt_date' => now()->toDateString(), 'action' => 'receive',
            'items' => [['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $this->binBgr->id, 'qty_received' => 0, 'qty_damaged' => 0, 'carton_qtys' => [24, 18], 'loose_qty' => 5]],
        ])->assertSessionHasNoErrors();
    }

    private function bin(Warehouse $warehouse, string $code): WarehouseLocation
    {
        $zone = $warehouse->zones()->create(['code' => substr($code, 0, 1), 'name' => 'Zona', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => substr($code, 0, 3), 'levels' => 3, 'is_active' => true]);

        return $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => $code, 'type' => 'bin', 'is_active' => true]);
    }

    private function qty(?WarehouseLocation $location, ?Warehouse $warehouse = null): int
    {
        return (int) Stock::withoutGlobalScope('warehouse_access')->where('product_variant_id', $this->variant->id)
            ->where('warehouse_location_id', $location?->id)
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->sum('qty');
    }

    /** @param list<array<string, mixed>> $items */
    private function send(array $items, array $overrides = [])
    {
        return $this->postJson('/api/inventory/transfers', [
            'from_warehouse_id' => $this->bogor->id,
            'to_warehouse_id' => $this->jakarta->id,
            'transfer_date' => now()->toDateString(),
            'items' => $items,
            ...$overrides,
        ]);
    }

    public function test_scanned_cartons_ship_whole_and_arrive_as_pcs_in_a_pcs_warehouse(): void
    {
        [$k1, $k2] = Carton::orderBy('id')->get()->all();

        // Baris koli hanya butuh kode (boleh huruf kecil / tautan QR); barang, bin asal, dan jumlah diambil dari koli.
        $this->send([
            ['carton_code' => strtolower($k1->code), 'to_location_id' => $this->binJkt->id],
            ['carton_code' => $k2->qrUrl()],
            ['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binBgr->id, 'qty' => 5],
        ])->assertOk()->assertJsonPath('type', 'success');

        $transfer = WarehouseTransfer::withoutGlobalScope('warehouse_access')->firstOrFail();
        $items = $transfer->items()->orderBy('id')->get();
        $this->assertSame([24, 18, 5], $items->pluck('qty')->all());
        $this->assertSame([$k1->id, $k2->id, null], $items->pluck('carton_id')->all());
        $this->assertSame(0, $this->qty($this->binBgr));
        $this->assertSame('shipped', $k1->fresh()->status);
        $this->assertSame($transfer->id, $k1->fresh()->warehouse_transfer_id);
        $this->assertFalse($k1->fresh()->isActive());
        $this->assertSame('shipped', $k1->events()->first()->type);

        // Koli yang sedang dikirim tidak bisa diambil / dipindah / dikirim lagi, dan halaman koli menautkan transfernya.
        $this->postJson("/api/inventory/cartons/{$k1->id}/take", ['qty' => 1])->assertStatus(422);
        $this->send([['carton_code' => $k1->code]])->assertStatus(422)->assertJsonValidationErrors(['items.0.carton_code']);
        $this->send([['carton_code' => 'TIDAK-ADA']])->assertStatus(422)->assertJsonValidationErrors(['items.0.carton_code']);
        $this->getJson("/api/inventory/cartons/{$k1->code}")->assertOk()->assertJsonPath('carton.transfer.number', $transfer->number);
        $show = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertSame($k1->code, $show->json('items.0.carton.code'));
        $this->assertNull($show->json('items.2.carton'));

        // Terima di Jakarta (gudang simpan pcs): koli 1 utuh ke bin, koli 2 kurang 3, pcs lepas semua.
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [
            $items[0]->id => ['received_qty' => 24, 'to_location_id' => $this->binJkt->id],
            $items[1]->id => ['received_qty' => 15, 'to_location_id' => $this->binJkt->id],
            $items[2]->id => ['received_qty' => 5, 'to_location_id' => null],
        ]])->assertOk();

        $this->assertSame(39, $this->qty($this->binJkt));
        $this->assertSame(5, $this->qty(null, $this->jakarta));
        $k1->refresh();
        $k2->refresh();
        $this->assertSame($this->jakarta->id, $k1->warehouse_id);
        $this->assertSame('broken_down', $k1->status);
        $this->assertSame($this->binJkt->id, $k1->warehouse_location_id);
        $this->assertNull($k1->warehouse_transfer_id);
        // Dipecah: isinya jadi stok pcs di bin, isi koli 0 (sama seperti koli Dipecah saat penerimaan).
        $this->assertSame(0, $k2->qty_current);
        $this->assertSame('arrived', $k2->events()->first()->type);
        $this->assertSame(-3, $k2->events()->first()->qty_delta);
        $this->assertDatabaseHas('lost_items', ['product_variant_id' => $this->variant->id, 'qty' => 3, 'source' => 'transfer']);

        // Koli kini milik Jakarta: daftar koli Jakarta memuatnya, Bogor tidak.
        $this->getJson('/api/inventory/cartons?warehouse='.$this->jakarta->id)->assertOk()->assertJsonCount(2, 'rows');
        $this->getJson('/api/inventory/cartons?warehouse='.$this->bogor->id)->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_cartons_arrive_whole_on_the_bin_chosen_at_receive_even_when_destination_stages_putaway(): void
    {
        $k1 = Carton::orderBy('id')->firstOrFail();

        // Tujuan simpan koli utuh, naik rak langsung → koli Di rak tujuan.
        $this->jakarta->update(['carton_storage' => 'whole']);
        $this->send([['carton_code' => $k1->code, 'to_location_id' => $this->binJkt->id]])->assertOk();
        $t1 = WarehouseTransfer::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail();
        $this->postJson("/api/inventory/transfers/{$t1->id}/receive", ['items' => [$t1->items()->first()->id => ['received_qty' => 24, 'to_location_id' => $this->binJkt->id]]])->assertOk();
        $k1->refresh();
        $this->assertSame(['stored', $this->jakarta->id, $this->binJkt->id], [$k1->status, $k1->warehouse_id, $k1->warehouse_location_id]);
        $this->assertSame(24, $this->qty($this->binJkt));

        // Tujuan putaway terpisah: transfer TIDAK lewat Area Terima. Bin yang dipilih penerima = tempat koli;
        // tanpa bin → koli Di rak tanpa lokasi (stok Tanpa bin), bukan Menunggu putaway yang tak punya antrean.
        $k2 = Carton::orderBy('id')->skip(1)->firstOrFail();
        $this->jakarta->update(['receiving_putaway' => 'staged']);
        $this->send([['carton_code' => $k2->code]])->assertOk();
        $t2 = WarehouseTransfer::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail();
        $this->postJson("/api/inventory/transfers/{$t2->id}/receive", ['items' => [$t2->items()->first()->id => ['received_qty' => 18, 'to_location_id' => null]]])->assertOk();
        $k2->refresh();
        $area = $this->jakarta->receivingArea();
        $this->assertSame(['stored', null, 18], [$k2->status, $k2->warehouse_location_id, $k2->qty_current]);
        $this->assertSame(0, $this->qty($area));
        $this->assertSame(18, $this->qty(null, $this->jakarta));
        $this->assertSame('arrived', $k2->events()->first()->type);
        // Area Terima tidak pernah jadi pilihan bin saat menerima maupun saat membuat transfer.
        $this->assertNotContains($area->id, collect($this->getJson("/api/inventory/transfers/{$t1->id}")->json('locations'))->pluck('id')->all());
        $this->assertNotContains($area->id, collect($this->getJson('/api/inventory/transfers/form')->json('options.locations'))->pluck('id')->all());
        $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binBgr->id, 'qty' => 1, 'to_location_id' => $area->id]])
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.to_location_id']);
        $this->jakarta->update(['receiving_putaway' => 'direct']);
        $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binBgr->id, 'qty' => 1]])->assertOk();
        $t3 = WarehouseTransfer::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail();
        $this->postJson("/api/inventory/transfers/{$t3->id}/receive", ['items' => [$t3->items()->first()->id => ['received_qty' => 1, 'to_location_id' => $area->id]]])
            ->assertStatus(422)->assertJsonValidationErrors(["items.{$t3->items()->first()->id}.to_location_id"]);
    }

    public function test_destination_bin_required_setting_applies_when_receiving_a_transfer(): void
    {
        $this->jakarta->update(['receiving_bin_required' => true]);
        $this->send([['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binBgr->id, 'qty' => 2]])->assertOk();
        $transfer = WarehouseTransfer::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail();
        $itemId = $transfer->items()->first()->id;

        $this->assertTrue($this->getJson("/api/inventory/transfers/{$transfer->id}")->json('bin_required'));
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 2, 'to_location_id' => null]]])
            ->assertStatus(422)->assertJsonValidationErrors(["items.{$itemId}.to_location_id"]);
        // Barang yang tidak sampai (0) tidak butuh bin.
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [$itemId => ['received_qty' => 0, 'to_location_id' => null]]])->assertOk();
        $this->assertSame('received', $transfer->fresh()->status);
    }

    public function test_putaway_rejects_cartons_that_are_not_from_a_receipt_of_this_warehouse(): void
    {
        // Koli impor (tanpa dokumen penerimaan) yang entah bagaimana berstatus Menunggu putaway di Jakarta.
        $this->jakarta->update(['carton_storage' => 'whole', 'receiving_putaway' => 'staged']);
        $area = $this->jakarta->receivingArea();
        $carton = Carton::create(['code' => 'LAMA-01', 'warehouse_id' => $this->jakarta->id, 'product_variant_id' => $this->variant->id, 'warehouse_location_id' => $area->id,
            'qty_initial' => 6, 'qty_current' => 6, 'status' => 'pending', 'source' => 'import', 'received_at' => now(), 'created_by' => $this->admin->id]);

        try {
            Putaway::carton($carton, $this->binJkt, $this->admin->id);
            $this->fail('Putaway koli tanpa penerimaan gudang ini seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('menu Koli', $e->errors()['code'][0]);
        }
    }

    public function test_cancelling_a_transfer_puts_cartons_back_on_their_rack(): void
    {
        $k1 = Carton::orderBy('id')->firstOrFail();
        $this->send([['carton_code' => $k1->code]])->assertOk();
        $transfer = WarehouseTransfer::withoutGlobalScope('warehouse_access')->firstOrFail();
        $this->assertSame('shipped', $k1->fresh()->status);

        $this->postJson("/api/inventory/transfers/{$transfer->id}/cancel", ['cancel_reason' => 'Truk batal berangkat'])->assertOk();
        $k1->refresh();
        $this->assertSame(['stored', $this->bogor->id, $this->binBgr->id, null], [$k1->status, $k1->warehouse_id, $k1->warehouse_location_id, $k1->warehouse_transfer_id]);
        $this->assertSame(47, $this->qty($this->binBgr));
        $this->assertTrue($k1->isActive());
        // Blade detail & surat jalan menampilkan kode koli di baris.
        auth()->forgetGuards();
        auth()->shouldUse('web');
        $this->actingAs($this->admin)->get("/inventory/transfers/{$transfer->id}")->assertOk()->assertSee('Koli '.$k1->code);
        $this->get("/inventory/transfers/{$transfer->id}/delivery-note")->assertOk()->assertSee('Koli '.$k1->code);
    }

    public function test_pcs_rows_without_a_carton_scan_are_limited_to_loose_stock_in_the_bin(): void
    {
        [$k1] = Carton::orderBy('id')->get()->all();
        $row = fn (int $qty) => [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binBgr->id, 'qty' => $qty]];

        // Bin berisi 47 pcs: 42 di dua koli ber-QR + 5 lepas. Form membaca stok lepas dari endpoint ini.
        $this->getJson('/api/inventory/transfers/loose?from='.$this->bogor->id)->assertOk()
            ->assertJsonPath('rows.0.location_id', $this->binBgr->id)
            ->assertJsonPath('rows.0.stock', 47)->assertJsonPath('rows.0.carton_pcs', 42)->assertJsonPath('rows.0.cartons', 2)->assertJsonPath('rows.0.loose', 5);

        // 6 pcs tanpa scan melebihi stok lepas → ditolak dengan petunjuk scan koli; stok tidak berubah.
        $message = $this->send($row(6))->assertStatus(422)->assertJsonValidationErrors(['items.0.qty'])->json('errors')['items.0.qty'][0];
        $this->assertStringContainsString('hanya 5 pcs lepas', $message);
        $this->assertStringContainsString('42 pcs lainnya ada di 2 koli ber-QR', $message);
        // Dua baris pcs dari bin yang sama dijumlahkan (3 + 3 > 5).
        $this->send([
            ['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => 3],
            ['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => null, 'qty' => 3],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.qty', 'items.1.qty']);
        $this->assertSame(47, $this->qty($this->binBgr));
        $this->assertSame('stored', $k1->fresh()->status);

        // 5 pcs lepas boleh dikirim tanpa scan; koli tetap utuh di rak.
        $this->send($row(5))->assertOk();
        $this->assertSame(42, $this->qty($this->binBgr));
        $this->assertSame(['stored', 24], [$k1->fresh()->status, $k1->fresh()->qty_current]);

        // Sisa bin seluruhnya di koli: pcs tanpa scan tidak tersedia sama sekali.
        $this->assertStringStartsWith('Semua stok di bin B01-01-01 (42 pcs) ada di 2 koli ber-QR', $this->send($row(1))->assertStatus(422)->json('errors')['items.0.qty'][0]);

        // Ambil 3 pcs dari koli 1 lewat menu Koli → jadi pcs lepas, boleh dikirim tanpa scan.
        $this->postJson("/api/inventory/cartons/{$k1->id}/take", ['qty' => 3])->assertOk();
        $this->getJson('/api/inventory/transfers/loose?from='.$this->bogor->id)->assertOk()->assertJsonPath('rows.0.loose', 3);
        $this->send($row(4))->assertStatus(422);
        $this->send($row(3))->assertOk();
        $this->assertSame(39, $this->qty($this->binBgr));

        // Koli yang discan tetap bisa dikirim bersamaan dengan pcs lepas dari bin yang sama.
        $this->postJson("/api/inventory/cartons/{$k1->id}/take", ['qty' => 1])->assertOk();
        $this->send([['carton_code' => $k1->code], ...$row(1)])->assertOk();
        $this->assertSame(18, $this->qty($this->binBgr));
    }
}
