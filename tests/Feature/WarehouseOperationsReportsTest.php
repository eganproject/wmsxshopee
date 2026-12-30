<?php

namespace Tests\Feature;

use App\Models\DamagedDocument;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockRequest;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laporan Operasional Gudang: Pemenuhan Permintaan Barang, Antrean Penerimaan,
 * Koli per SKU, dan Hasil Rework (API Next.js, Blade deklaratif, ekspor Excel).
 */
class WarehouseOperationsReportsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $bogor;

    private Warehouse $jakarta;

    private WarehouseLocation $binBgr;

    private WarehouseLocation $binJkt;

    private ProductVariant $kaosM;

    private ProductVariant $kaosL;

    private Supplier $supplier;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('username', 'superadmin')->first();
        $this->actingAs($this->admin);

        // Bogor: gudang koli berlabel, koli utuh di rak, stok masuk lewat Area Terima (putaway).
        $this->bogor = Warehouse::create(['code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true, 'carton_label' => 'print', 'carton_storage' => 'whole', 'receiving_putaway' => 'staged', 'putaway_rack_scan' => 'list']);
        $this->jakarta = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true, 'supply_warehouse_id' => $this->bogor->id]);
        $this->binBgr = $this->bin($this->bogor, 'B01-01-01');
        $this->binJkt = $this->bin($this->jakarta, 'J01-01-01');

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'pcs_per_carton' => 12, 'is_active' => true]);
        $this->kaosL = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'barcode' => '8991002', 'is_active' => true]);
        $this->supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);

        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->bogor->id, 'movement_date' => now()->toDateString(), 'created_by' => $this->admin->id], [
            ['product_variant_id' => $this->kaosM->id, 'to_location_id' => $this->binBgr->id, 'qty' => 100],
            ['product_variant_id' => $this->kaosL->id, 'to_location_id' => $this->binBgr->id, 'qty' => 100],
        ]);
    }

    private function bin(Warehouse $warehouse, string $code): WarehouseLocation
    {
        $zone = $warehouse->zones()->create(['code' => substr($code, 0, 1), 'name' => 'Zona', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => substr($code, 0, 3), 'levels' => 3, 'is_active' => true]);

        return $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => $code, 'type' => 'bin', 'is_active' => true]);
    }

    /** Request API memindahkan guard default ke sanctum; kembalikan ke web sebelum request Blade. */
    private function web(?User $user = null): static
    {
        auth()->forgetGuards();
        auth()->shouldUse('web');

        return $this->actingAs($user ?? $this->admin);
    }

    private function enableNext(): void
    {
        config(['frontend.enabled' => true, 'frontend.pages' => [
            'reports.index' => '/laporan', 'reports.request-fulfillment' => '/laporan/pemenuhan-permintaan', 'reports.receiving-queue' => '/laporan/antrean-penerimaan',
            'reports.cartons' => '/laporan/koli-per-sku', 'reports.rework' => '/laporan/hasil-rework',
            'inventory.requests.show' => '/inventori/permintaan/{stockRequest}', 'inventory.receipts.show' => '/inventori/penerimaan/{receipt}',
            'inventory.cartons.index' => '/inventori/koli', 'inventory.damaged.documents.show' => '/inventori/stok-rusak/dokumen/{document}',
        ]]);
    }

    /** @param list<array<string, mixed>> $items */
    private function createRequest(array $items, array $overrides = []): StockRequest
    {
        $this->postJson('/api/inventory/requests', [
            'to_warehouse_id' => $this->jakarta->id, 'from_warehouse_id' => $this->bogor->id, 'request_date' => now()->toDateString(), 'items' => $items, ...$overrides,
        ])->assertOk()->assertJsonPath('type', 'success');

        return StockRequest::latest('id')->firstOrFail();
    }

    private function receive(array $item, string $action = 'receive'): GoodsReceipt
    {
        $this->web()->post('/inventory/receipts', [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->bogor->id, 'receipt_date' => now()->toDateString(), 'action' => $action,
            'items' => [['product_variant_id' => $this->kaosM->id, 'warehouse_location_id' => null, 'qty_received' => 0, 'qty_damaged' => 0, ...$item]],
        ])->assertSessionHasNoErrors();

        return GoodsReceipt::latest('id')->firstOrFail();
    }

    public function test_request_fulfillment_report_shows_remaining_late_and_lead_time(): void
    {
        $this->enableNext();
        $this->travelTo(now()->setTime(10, 0));

        // PB1 terlambat (batas kemarin) dikirim sebagian; PB2 tanpa batas belum dikirim; PB3 selesai 2 hari setelah diminta.
        $pb1 = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 24], ['product_variant_id' => $this->kaosL->id, 'qty_requested' => 10]], ['request_date' => now()->subDays(3)->toDateString(), 'needed_by' => now()->subDay()->toDateString(), 'reference' => 'PO-JKT-1']);
        $pb2 = $this->createRequest([['product_variant_id' => $this->kaosL->id, 'qty_requested' => 5]]);
        $pb3 = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 6]], ['request_date' => now()->subDays(2)->toDateString()]);

        $line = fn (ProductVariant $v, int $qty, int $requestItem) => ['product_variant_id' => $v->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => $qty, 'stock_request_item_id' => $requestItem];
        $payload = fn (array $items) => ['from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(), 'items' => $items];
        $this->postJson('/api/inventory/transfers', $payload([$line($this->kaosM, 12, $pb1->items[0]->id), $line($this->kaosM, 6, $pb3->items[0]->id)]))->assertOk();
        $transfer = WarehouseTransfer::latest('id')->firstOrFail();
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => $transfer->items->mapWithKeys(fn ($i) => [$i->id => ['received_qty' => $i->qty, 'to_location_id' => $this->binJkt->id]])->all()])->assertOk();
        $this->assertSame('completed', $pb3->fresh()->status);

        $res = $this->getJson('/api/reports/pemenuhan-permintaan')->assertOk()->json();
        $this->assertSame('Pemenuhan Permintaan Barang', $res['report']['title']);
        $cards = collect($res['cards'])->keyBy('label');
        $this->assertSame('2', $cards['PB terbuka']['value']);
        $this->assertSame('3 baris SKU', $cards['PB terbuka']['sub']);
        $this->assertSame('27', $cards['Sisa belum dikirim']['value']); // 12 + 10 + 5
        $this->assertSame('1', $cards['Terlambat']['value']);
        $this->assertSame('rose', $cards['Terlambat']['tone']);
        $this->assertSame('22 pcs belum dikirim', $cards['Terlambat']['sub']);
        $this->assertSame('2,0', $cards['Rata-rata pemenuhan']['value']);
        $this->assertSame('100%', $cards['Tingkat pemenuhan']['value']);

        // Urutan: terbuka dulu (batas terdekat → tanpa batas), lalu selesai; baris PB1 M terlambat berwarna merah dengan sisa 12.
        $rows = collect($res['rows']);
        $this->assertSame([$pb1->number, $pb1->number, $pb2->number, $pb3->number], $rows->pluck('request.text')->all());
        $this->assertSame('/app/inventori/permintaan/'.$pb1->id, $rows[0]['request']['href']);
        $this->assertSame('BGR01 →', $rows[0]['route']['prefix']);
        $this->assertSame('JKT01', $rows[0]['route']['text']);
        $this->assertSame('Terlambat', $rows[0]['status']['badge']['label']);
        $this->assertSame('lewat 1 hari', $rows[0]['needed_by']['sub']);
        $this->assertSame('12', $rows[0]['remaining']['text']);
        $this->assertSame('rose', $rows[0]['remaining']['tone']);
        $this->assertSame('12', $rows[0]['sent']['text']);
        $this->assertSame('12', $rows[0]['received']['text']);
        $this->assertSame('Selesai', $rows[3]['status']['badge']['label']);
        $this->assertSame('0', $rows[3]['remaining']['text']);
        $this->assertSame('2 hari', $rows[3]['lead']['text']);

        // Filter status terlambat & pencarian referensi.
        $this->getJson('/api/reports/pemenuhan-permintaan?status=late')->assertOk()->assertJsonCount(2, 'rows');
        $this->getJson('/api/reports/pemenuhan-permintaan?status=completed')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/api/reports/pemenuhan-permintaan?search=PO-JKT-1')->assertOk()->assertJsonCount(2, 'rows');
        $this->getJson('/api/reports/pemenuhan-permintaan?to_warehouse='.$this->bogor->id)->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson('/api/reports/pemenuhan-permintaan?from='.now()->subDays(2)->toDateString())->assertOk()->assertJsonCount(2, 'rows');
        $this->getJson('/api/reports/pemenuhan-permintaan?to='.now()->subDays(3)->toDateString())->assertOk()->assertJsonCount(2, 'rows');

        // Blade deklaratif & ekspor Excel.
        $this->web()->get(route('reports.request-fulfillment'))->assertOk()->assertSee('Pemenuhan Permintaan Barang')->assertSee($pb1->number)->assertSee('Terlambat');
        $this->web()->get(route('reports.request-fulfillment', ['export' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
    }

    public function test_receiving_queue_and_cartons_reports_follow_putaway(): void
    {
        $this->enableNext();

        // Dua koli (24 + 18) dan 5 pcs lepas masuk Area Terima; satu koli dan 3 pcs naik rak.
        $receipt = $this->receive(['carton_qtys' => [24, 18], 'loose_qty' => 5]);
        $this->assertSame('putaway', $receipt->status);
        [$k1] = $receipt->cartons()->orderBy('id')->get()->all();
        $this->postJson("/api/inventory/receipts/{$receipt->id}/putaway", ['carton_id' => $k1->id, 'to_location_id' => $this->binBgr->id])->assertOk();
        $this->postJson("/api/inventory/receipts/{$receipt->id}/putaway", ['item_id' => $receipt->items()->first()->id, 'qty' => 3, 'to_location_id' => $this->binBgr->id])->assertOk();
        // Koli di rak diambil 4 pcs → status dibuka.
        $this->postJson("/api/inventory/cartons/{$k1->id}/take", ['qty' => 4])->assertOk();
        // Penerimaan langsung (gudang Jakarta tanpa Area Terima) dalam rentang: tampil sebagai Selesai (status akhir sama untuk semua gudang).
        $this->web()->post('/inventory/receipts', ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->jakarta->id, 'receipt_date' => now()->toDateString(), 'action' => 'receive',
            'items' => [['product_variant_id' => $this->kaosL->id, 'warehouse_location_id' => $this->binJkt->id, 'qty_received' => 7, 'qty_damaged' => 0]]])->assertSessionHasNoErrors();

        $res = $this->getJson('/api/reports/antrean-penerimaan')->assertOk()->json();
        $cards = collect($res['cards'])->keyBy('label');
        $this->assertSame('0', $cards['Menunggu persetujuan']['value']);
        $this->assertSame('1', $cards['Menunggu putaway']['value']);
        $this->assertSame('20 pcs di Area Terima', $cards['Menunggu putaway']['sub']); // 47 − 24 − 3
        $this->assertSame('1', $cards['Koli di Area Terima']['value']);
        $this->assertSame('—', $cards['Rata-rata lama putaway']['value']);

        $rows = collect($res['rows']);
        $this->assertCount(2, $rows);
        $this->assertSame($receipt->number, $rows[0]['number']['text']);
        $this->assertSame('/app/inventori/penerimaan/'.$receipt->id, $rows[0]['number']['href']);
        $this->assertSame('Menunggu Putaway', $rows[0]['status']['badge']['label']);
        $this->assertSame('47', $rows[0]['qty']['text']);
        $this->assertSame('20', $rows[0]['remaining']['text']);
        $this->assertSame('57% sudah naik rak', $rows[0]['remaining']['sub']);
        $this->assertSame('1', $rows[0]['cartons']['text']);
        $this->assertSame('di Area Terima', $rows[0]['waiting']['sub']);
        $this->assertSame('Selesai', $rows[1]['status']['badge']['label']);
        $this->assertSame('langsung ke rak', $rows[1]['waiting']['text']);
        $this->getJson('/api/reports/antrean-penerimaan?status=putaway')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/api/reports/antrean-penerimaan?warehouse='.$this->jakarta->id)->assertOk()->assertJsonCount(1, 'rows');

        // Koli per SKU: 2 koli aktif (1 dibuka di rak sisa 20, 1 menunggu 18); stok fisik Bogor KAOS-M = 100 + 47.
        $res = $this->getJson('/api/reports/koli-per-sku')->assertOk()->json();
        $cards = collect($res['cards'])->keyBy('label');
        $this->assertSame('2', $cards['Koli aktif']['value']);
        $this->assertSame('38', $cards['Pcs dalam koli']['value']);
        $this->assertSame('1', $cards['Koli dibuka']['value']);
        $this->assertSame('1', $cards['Menunggu putaway']['value']);
        $this->assertSame('0', $cards['Isi koli > stok']['value']);
        $this->assertCount(1, $res['rows']);
        $row = $res['rows'][0];
        $this->assertSame('KAOS-M', $row['sku']['text']);
        $this->assertSame('BGR01', $row['warehouse']['text']);
        $this->assertSame('2', $row['cartons']['text']);
        $this->assertStringStartsWith('/app/inventori/koli?', $row['cartons']['href']);
        $this->assertSame('0', $row['stored']['text']);
        $this->assertSame('1', $row['opened']['text']);
        $this->assertSame('20 pcs tersisa', $row['opened']['sub']);
        $this->assertSame('1', $row['pending']['text']);
        $this->assertSame('147', $row['on_hand']['text']);
        $this->assertSame('109', $row['loose']['text']);
        $this->getJson('/api/reports/koli-per-sku?only=opened')->assertOk()->assertJsonCount(1, 'rows');
        $this->getJson('/api/reports/koli-per-sku?search=KAOS-L')->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson('/api/reports/koli-per-sku?warehouse='.$this->jakarta->id)->assertOk()->assertJsonCount(0, 'rows');

        // Sisa koli naik rak → dokumen selesai, lama putaway terisi.
        $this->travel(90)->minutes();
        [, $k2] = $receipt->cartons()->orderBy('id')->get()->all();
        $this->postJson("/api/inventory/receipts/{$receipt->id}/putaway", ['carton_id' => $k2->id, 'to_location_id' => $this->binBgr->id])->assertOk();
        $this->postJson("/api/inventory/receipts/{$receipt->id}/putaway", ['item_id' => $receipt->items()->first()->id, 'qty' => 2, 'to_location_id' => $this->binBgr->id])->assertOk();
        $this->assertSame('completed', $receipt->fresh()->status);
        $res = $this->getJson('/api/reports/antrean-penerimaan')->assertOk()->json();
        $cards = collect($res['cards'])->keyBy('label');
        $this->assertSame('0', $cards['Menunggu putaway']['value']);
        $this->assertSame('1,5', $cards['Rata-rata lama putaway']['value']);
        $this->assertSame('1 dokumen selesai', $cards['Rata-rata lama putaway']['sub']);
        $this->assertSame('lama putaway', collect($res['rows'])->firstWhere('number.text', $receipt->number)['waiting']['sub']);

        // Blade & ekspor kedua laporan.
        $this->web()->get(route('reports.receiving-queue'))->assertOk()->assertSee('Antrean Penerimaan')->assertSee($receipt->number);
        $this->web()->get(route('reports.receiving-queue', ['export' => 'xlsx']))->assertOk();
        $this->web()->get(route('reports.cartons'))->assertOk()->assertSee('Koli per SKU')->assertSee('KAOS-M');
        $this->web()->get(route('reports.cartons', ['export' => 'xlsx']))->assertOk();
    }

    public function test_rework_report_balances_inputs_outputs_and_leftovers(): void
    {
        $this->enableNext();

        // 6 KAOS-M rusak; rework 4 rusak → 2 bagus, 1 sisa part disimpan, 1 dibuang. Dokumen draft tidak ikut.
        $document = fn (string $type, array $items, string $action = 'approve') => $this->web()->post(route('inventory.damaged.documents.store'), [
            'type' => $type, 'warehouse_id' => $this->bogor->id, 'document_date' => now()->toDateString(), 'action' => $action, 'items' => $items,
        ])->assertSessionHasNoErrors();
        $document('intake', [['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->binBgr->id, 'qty' => 6]]);
        $document('assembly', [
            ['role' => 'input', 'source' => 'damaged', 'product_variant_id' => $this->kaosM->id, 'qty' => 4],
            ['role' => 'output', 'product_variant_id' => $this->kaosM->id, 'to_location_id' => $this->binBgr->id, 'qty' => 2],
            ['role' => 'leftover', 'source' => 'damaged', 'product_variant_id' => $this->kaosM->id, 'qty' => 1],
            ['role' => 'leftover', 'source' => 'scrap', 'product_variant_id' => $this->kaosM->id, 'qty' => 1],
        ]);
        $document('assembly', [
            ['role' => 'input', 'source' => 'damaged', 'product_variant_id' => $this->kaosM->id, 'qty' => 2],
            ['role' => 'output', 'product_variant_id' => $this->kaosM->id, 'to_location_id' => $this->binBgr->id, 'qty' => 1],
        ], 'draft');
        $approved = DamagedDocument::where('type', 'assembly')->where('status', 'approved')->sole();

        $res = $this->getJson('/api/reports/hasil-rework')->assertOk()->json();
        $cards = collect($res['cards'])->keyBy('label');
        $this->assertSame('1', $cards['Dokumen rework']['value']);
        $this->assertSame('4', $cards['Bahan rusak diolah']['value']);
        $this->assertSame('2', $cards['Hasil bagus']['value']);
        $this->assertSame('50%', $cards['Rasio hasil']['value']);
        $this->assertSame('1 / 1', $cards['Sisa & dibuang']['value']);
        $this->assertSame('2 pcs terpakai habis', $cards['Sisa & dibuang']['sub']);

        $this->assertCount(1, $res['rows']);
        $row = $res['rows'][0];
        $this->assertSame($approved->number, $row['number']['text']);
        $this->assertSame('/app/inventori/stok-rusak/dokumen/'.$approved->id, $row['number']['href']);
        $this->assertSame('4', $row['damaged_in']['text']);
        $this->assertSame('KAOS-M ×4', $row['damaged_in']['sub']);
        $this->assertSame('—', $row['good_in']['text']);
        $this->assertSame('2', $row['output']['text']);
        $this->assertSame('1', $row['kept']['text']);
        $this->assertSame('1', $row['scrap']['text']);
        $this->assertSame('2', $row['unaccounted']['text']);
        $this->assertSame('50%', $row['yield']['text']);
        $this->assertSame('Super Admin', $row['approver']['text']);

        $this->getJson('/api/reports/hasil-rework?search=KAOS-L')->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson('/api/reports/hasil-rework?to='.now()->subDay()->toDateString())->assertOk()->assertJsonCount(0, 'rows');
        $this->web()->get(route('reports.rework'))->assertOk()->assertSee('Hasil Rework')->assertSee($approved->number);
        $this->web()->get(route('reports.rework', ['export' => 'xlsx']))->assertOk();
    }

    public function test_reports_follow_warehouse_access_and_hide_links_without_permission(): void
    {
        $this->enableNext();
        $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 3]]);
        $this->receive(['carton_qtys' => [12]]);

        // Pengguna hanya gudang Jakarta & hanya hak laporan: PB tetap tampil (Jakarta peminta) tanpa tautan, koli & antrean Bogor tidak.
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('reports.view');
        $viewer->syncWarehouseAccess(false, [$this->jakarta->id]);
        $this->web($viewer);
        $this->getJson('/api/reports/pemenuhan-permintaan')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.request.href', null);
        $this->getJson('/api/reports/koli-per-sku')->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson('/api/reports/antrean-penerimaan')->assertOk()->assertJsonCount(0, 'rows');

        // Admin dapat tautan PB dan melihat koli Bogor.
        $this->web();
        $this->assertNotNull($this->getJson('/api/reports/pemenuhan-permintaan')->json('rows.0.request.href'));
        $this->assertSame('1', collect($this->getJson('/api/reports/koli-per-sku')->json('cards'))->firstWhere('label', 'Koli aktif')['value']);
    }
}
