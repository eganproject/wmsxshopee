<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Surat jalan otomatis untuk Transfer Antar Gudang: nomor SJ mengikuti nomor transfer,
 * setelah Kirim Transfer halaman detail bisa langsung membuka dialog cetak (?cetak=1),
 * dan nomor SJ bisa dicari di daftar transfer.
 */
class TransferDeliveryNoteTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $jkt;

    private Warehouse $bdg;

    private WarehouseLocation $binA;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::where('username', 'superadmin')->first());

        $this->jkt = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->jkt->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->binA = $rack->locations()->create(['warehouse_id' => $this->jkt->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->bdg = Warehouse::create(['code' => 'BDG01', 'name' => 'Gudang Bandung', 'is_active' => true]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'is_active' => true]);

        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->jkt->id, 'movement_date' => now()->toDateString(), 'created_by' => auth()->id()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => $this->binA->id, 'qty' => 50]]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'from_warehouse_id' => $this->jkt->id,
            'to_warehouse_id' => $this->bdg->id,
            'transfer_date' => now()->toDateString(),
            'items' => [['product_variant_id' => $this->variant->id, 'from_location_id' => $this->binA->id, 'to_location_id' => null, 'qty' => 5]],
            ...$overrides,
        ];
    }

    public function test_delivery_note_number_follows_transfer_number(): void
    {
        $transfer = new WarehouseTransfer(['number' => 'TAG-202612-0007']);

        $this->assertSame('SJ-202612-0007', $transfer->deliveryNoteNumber());
        $this->assertSame('TAG-202612-00', WarehouseTransfer::numberFromDeliveryNote('sj-202612-00'));
        $this->assertSame('B 1234 XY', WarehouseTransfer::numberFromDeliveryNote('B 1234 XY'));
    }

    public function test_send_with_auto_print_redirects_to_detail_with_cetak_flag(): void
    {
        $res = $this->postJson('/api/inventory/transfers', $this->payload(['print_delivery_note' => 1]))->assertOk()->assertJsonPath('type', 'success');
        $transfer = WarehouseTransfer::firstOrFail();

        $this->assertSame(route('inventory.transfers.show', ['transfer' => $transfer, 'cetak' => 1]), $res->json('redirect'));
        $this->assertStringContainsString("surat jalan {$transfer->deliveryNoteNumber()} siap dicetak", $res->json('message'));

        // Tanpa centang: kembali ke detail biasa.
        $res = $this->postJson('/api/inventory/transfers', $this->payload())->assertOk();
        $second = WarehouseTransfer::latest('id')->firstOrFail();
        $this->assertSame(route('inventory.transfers.show', $second), $res->json('redirect'));
    }

    public function test_detail_and_list_expose_delivery_note_number_and_urls(): void
    {
        $this->postJson('/api/inventory/transfers', $this->payload())->assertOk();
        $transfer = WarehouseTransfer::firstOrFail();

        $show = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertSame($transfer->deliveryNoteNumber(), $show->json('transfer.delivery_note_number'));
        $this->assertSame(route('inventory.transfers.delivery-note', $transfer), $show->json('urls.delivery_note'));
        $this->assertSame(route('inventory.transfers.delivery-note', ['transfer' => $transfer, 'print' => 1]), $show->json('urls.delivery_note_print'));

        $list = $this->getJson('/api/inventory/transfers')->assertOk();
        $this->assertSame($transfer->deliveryNoteNumber(), $list->json('rows.0.delivery_note'));
        $this->assertSame(route('inventory.transfers.delivery-note', $transfer), $list->json('rows.0.delivery_note_url'));

        // Cari dengan nomor surat jalan menemukan transfernya.
        $this->getJson('/api/inventory/transfers?search='.$transfer->deliveryNoteNumber())->assertOk()->assertJsonPath('rows.0.id', $transfer->id);
        $this->getJson('/api/inventory/transfers?search=SJ-199901-0001')->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_delivery_note_page_shows_sj_number_and_auto_prints_on_request(): void
    {
        $this->postJson('/api/inventory/transfers', $this->payload())->assertOk();
        $transfer = WarehouseTransfer::firstOrFail();

        // Setelah getJson guard default jadi sanctum; kembalikan ke web untuk halaman Blade.
        auth()->forgetGuards();
        auth()->shouldUse('web');
        $this->actingAs(User::where('username', 'superadmin')->first());

        $plain = $this->get(route('inventory.transfers.delivery-note', $transfer))->assertOk();
        $plain->assertSee($transfer->deliveryNoteNumber());
        $plain->assertSee('No. Transfer');
        $plain->assertSee($transfer->number);
        $plain->assertDontSee("addEventListener('load'", false);

        $this->get(route('inventory.transfers.delivery-note', ['transfer' => $transfer, 'print' => 1]))->assertOk()->assertSee("addEventListener('load', function () { window.print(); })", false);
    }
}
