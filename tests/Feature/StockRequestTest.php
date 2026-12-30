<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockRequest;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseVariantSetting;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Permintaan Barang antar gudang (PB) di atas Transfer Antar Gudang: buat permintaan,
 * kirim sebagian (beberapa PB dalam satu transfer), terima, status & sisa otomatis, tutup.
 */
class StockRequestTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $bogor;

    private Warehouse $jakarta;

    private WarehouseLocation $binBgr;

    private WarehouseLocation $binJkt;

    private ProductVariant $kaosM;

    private ProductVariant $kaosL;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::where('username', 'superadmin')->first());

        $this->bogor = Warehouse::create(['code' => 'BGR01', 'name' => 'Gudang Bogor', 'is_active' => true]);
        $this->jakarta = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true, 'supply_warehouse_id' => $this->bogor->id]);
        $this->binBgr = $this->bin($this->bogor, 'B01-01-01');
        $this->binJkt = $this->bin($this->jakarta, 'J01-01-01');

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->kaosM = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'pcs_per_carton' => 12, 'is_active' => true]);
        $this->kaosL = $product->variants()->create(['sku' => 'KAOS-L', 'name' => 'L', 'barcode' => '8991002', 'is_active' => true]);

        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->bogor->id, 'movement_date' => now()->toDateString(), 'created_by' => auth()->id()], [
            ['product_variant_id' => $this->kaosM->id, 'to_location_id' => $this->binBgr->id, 'qty' => 500],
            ['product_variant_id' => $this->kaosL->id, 'to_location_id' => $this->binBgr->id, 'qty' => 500],
        ]);
    }

    private function bin(Warehouse $warehouse, string $code): WarehouseLocation
    {
        $zone = $warehouse->zones()->create(['code' => substr($code, 0, 1), 'name' => 'Zona', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => substr($code, 0, 3), 'levels' => 3, 'is_active' => true]);

        return $rack->locations()->create(['warehouse_id' => $warehouse->id, 'code' => $code, 'type' => 'bin', 'is_active' => true]);
    }

    /** @param list<array<string, mixed>> $items */
    private function createRequest(array $items, array $overrides = []): StockRequest
    {
        $this->postJson('/api/inventory/requests', [
            'to_warehouse_id' => $this->jakarta->id,
            'from_warehouse_id' => $this->bogor->id,
            'request_date' => now()->toDateString(),
            'items' => $items,
            ...$overrides,
        ])->assertOk()->assertJsonPath('type', 'success');

        return StockRequest::latest('id')->firstOrFail();
    }

    private function stockAt(WarehouseLocation $bin, ProductVariant $variant): int
    {
        return (int) Stock::withoutGlobalScope('warehouse_access')->where('warehouse_location_id', $bin->id)->where('product_variant_id', $variant->id)->sum('qty');
    }

    public function test_request_form_defaults_supplier_and_validates(): void
    {
        $form = $this->getJson("/api/inventory/requests/form?to={$this->jakarta->id}")->assertOk();
        $this->assertSame($this->bogor->id, $form->json('record.from_warehouse_id'));
        $this->assertSame(12, collect($form->json('options.variants'))->firstWhere('sku', 'KAOS-M')['per']);
        $this->assertSame($this->bogor->id, $form->json('options.supply_of.'.$this->jakarta->id));

        $this->postJson('/api/inventory/requests', ['to_warehouse_id' => $this->jakarta->id, 'from_warehouse_id' => $this->jakarta->id, 'request_date' => now()->toDateString(), 'items' => [['product_variant_id' => $this->kaosM->id, 'qty_requested' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors(['from_warehouse_id']);
        $this->postJson('/api/inventory/requests', ['to_warehouse_id' => $this->jakarta->id, 'from_warehouse_id' => $this->bogor->id, 'request_date' => now()->toDateString(), 'items' => [
            ['product_variant_id' => $this->kaosM->id, 'qty_requested' => 1], ['product_variant_id' => $this->kaosM->id, 'qty_requested' => 2],
        ]])->assertStatus(422)->assertJsonValidationErrors(['items']);
    }

    public function test_partial_shipments_of_two_requests_in_one_transfer_update_status_and_remaining(): void
    {
        $pb1 = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 24], ['product_variant_id' => $this->kaosL->id, 'qty_requested' => 10]], ['reference' => 'PO-JKT-1']);
        $pb2 = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 36]]);
        $this->assertStringStartsWith('PB-'.now()->format('Ym').'-0001', $pb1->number);
        $this->assertSame('requested', $pb1->status);

        // Form transfer terisi sisa kedua permintaan (pemasok & peminta sama), bin asal = bin berstok di Bogor.
        $form = $this->getJson("/api/inventory/transfers/form?request={$pb1->id},{$pb2->id}")->assertOk();
        $this->assertSame($this->bogor->id, $form->json('record.from_warehouse_id'));
        $this->assertSame($this->jakarta->id, $form->json('record.to_warehouse_id'));
        $this->assertCount(2, $form->json('requests'));
        $this->assertFalse($form->json('request_invalid'));
        $rows = collect($form->json('record.items'));
        $this->assertSame([24, 10, 36], $rows->pluck('qty')->all());
        $this->assertSame([$pb1->number, $pb1->number, $pb2->number], $rows->pluck('request_number')->all());
        $this->assertSame((string) $this->binBgr->id, $rows[0]['from_location_id']);
        $items = $rows->pluck('stock_request_item_id')->map(fn ($v) => (int) $v)->all();

        // Kirim sebagian: 12 dari 24 (PB1 M), semua 10 (PB1 L), 36 (PB2) dalam satu transfer, plus 5 pcs di luar permintaan.
        $payload = fn (array $items) => ['from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(), 'items' => $items];
        $line = fn (ProductVariant $v, int $qty, ?int $requestItem) => ['product_variant_id' => $v->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => $qty, 'stock_request_item_id' => $requestItem];

        // Melebihi sisa ditolak.
        $this->postJson('/api/inventory/transfers', $payload([$line($this->kaosM, 25, $items[0])]))->assertStatus(422)->assertJsonValidationErrors(['items.0.qty']);
        // SKU tidak cocok dengan baris permintaan ditolak.
        $this->postJson('/api/inventory/transfers', $payload([$line($this->kaosL, 1, $items[0])]))->assertStatus(422)->assertJsonValidationErrors(['items.0.qty']);

        $this->postJson('/api/inventory/transfers', $payload([
            $line($this->kaosM, 12, $items[0]), $line($this->kaosL, 10, $items[1]), $line($this->kaosM, 36, $items[2]), $line($this->kaosL, 5, null),
        ]))->assertOk()->assertJsonPath('type', 'success');
        $transfer = WarehouseTransfer::firstOrFail();

        $pb1->refresh();
        $pb2->refresh();
        $this->assertSame('partial', $pb1->status);
        $this->assertSame('partial', $pb2->status); // semua terkirim tapi belum diterima
        $this->assertSame([12, 10], $pb1->items->pluck('qty_sent')->all());
        $this->assertSame([12, 0], $pb1->items->map->remaining()->all());
        $this->assertSame(36, $pb2->items->first()->qty_sent);

        // Detail transfer & daftar transfer menampilkan permintaan yang dipenuhi; filter per nomor PB.
        $show = $this->getJson("/api/inventory/transfers/{$transfer->id}")->assertOk();
        $this->assertSame([$pb1->number, $pb2->number], collect($show->json('requests'))->pluck('number')->all());
        $this->assertSame($pb1->number, $show->json('items.0.request.number'));
        $this->assertNull($show->json('items.3.request'));
        $this->assertSame([$pb1->number, $pb2->number], $this->getJson('/api/inventory/transfers')->json('rows.0.requests'));
        $this->assertCount(1, $this->getJson("/api/inventory/transfers?request={$pb2->number}")->json('rows'));
        $this->assertCount(0, $this->getJson('/api/inventory/transfers?request=PB-TIDAK-ADA')->json('rows'));

        // Surat jalan: ringkasan "Memenuhi" + kolom Permintaan, baris dikelompokkan per PB (baris bebas paling bawah).
        auth()->forgetGuards();
        auth()->shouldUse('web');
        $note = $this->actingAs(User::where('username', 'superadmin')->first())->get("/inventory/transfers/{$transfer->id}/delivery-note")->assertOk();
        $note->assertSee('Memenuhi permintaan')->assertSee("{$pb1->number}, {$pb2->number}")->assertSee('<th>Permintaan</th>', false);
        $html = $note->getContent();
        $this->assertLessThan(strpos($html, $pb2->number, strpos($html, '<tbody>')), strpos($html, $pb1->number, strpos($html, '<tbody>')));

        // Detail PB menampilkan pengirimannya dengan jumlah khusus PB itu.
        $detail = $this->getJson("/api/inventory/requests/{$pb1->id}")->assertOk();
        $this->assertSame($transfer->number, $detail->json('shipments.0.number'));
        $this->assertSame(22, $detail->json('shipments.0.qty'));
        $this->assertSame(['requested' => 34, 'sent' => 22, 'received' => 0, 'in_transit' => 22, 'remaining' => 12], $detail->json('request.totals'));
        $this->assertSame([12, 10], collect($detail->json('items'))->pluck('in_transit')->all());
        // Daftar PB: kolom Dalam Perjalanan = pcs di transfer yang masih sent.
        $rows = collect($this->getJson('/api/inventory/requests')->assertOk()->json('rows'))->keyBy('number');
        $this->assertSame(22, $rows[$pb1->number]['in_transit']);
        $this->assertSame(36, $rows[$pb2->number]['in_transit']);
        // Kolom Barang: SKU + qty diminta per varian, urut jumlah terbesar.
        $this->assertSame([['KAOS-M', 24], ['KAOS-L', 10]], collect($rows[$pb1->number]['items']['items'])->map(fn ($i) => [$i['sku'], $i['qty']])->all());
        $this->assertSame(2, $rows[$pb1->number]['items']['count']);
        $tRow = collect($this->getJson('/api/inventory/transfers')->json('rows'))->firstWhere('number', $transfer->number);
        $this->assertSame([['KAOS-M', 48], ['KAOS-L', 15]], collect($tRow['items']['items'])->map(fn ($i) => [$i['sku'], $i['qty']])->all());
        $this->assertSame(0, $tRow['items']['more']);
        $this->assertTrue($detail->json('can.send'));
        $this->assertFalse($detail->json('can.edit'));
        $this->assertStringContainsString("request={$pb1->id}", $detail->json('urls.send'));

        // Terima di Jakarta (PB2 kurang 1 → tercatat hilang, PB2 tetap Selesai karena sudah terkirim semua).
        $tItems = $transfer->items()->orderBy('id')->get();
        $this->postJson("/api/inventory/transfers/{$transfer->id}/receive", ['items' => [
            $tItems[0]->id => ['received_qty' => 12, 'to_location_id' => $this->binJkt->id],
            $tItems[1]->id => ['received_qty' => 10, 'to_location_id' => $this->binJkt->id],
            $tItems[2]->id => ['received_qty' => 35, 'to_location_id' => $this->binJkt->id],
            $tItems[3]->id => ['received_qty' => 5, 'to_location_id' => $this->binJkt->id],
        ]])->assertOk()->assertJsonPath('type', 'success');

        $pb1->refresh();
        $pb2->refresh();
        $this->assertSame('partial', $pb1->status);
        $this->assertSame('completed', $pb2->status);
        $this->assertNotNull($pb2->completed_at);
        $this->assertSame(35, $pb2->items->first()->qty_received);
        $this->assertSame([12, 10], $pb1->items->pluck('qty_received')->all());
        $this->assertSame(62, $this->stockAt($this->binJkt, $this->kaosM) + $this->stockAt($this->binJkt, $this->kaosL));
        // Setelah diterima tidak ada lagi yang dalam perjalanan.
        $this->assertSame(0, $this->getJson("/api/inventory/requests/{$pb1->id}")->json('request.totals.in_transit'));
        $this->assertSame(0, collect($this->getJson('/api/inventory/requests')->json('rows'))->firstWhere('number', $pb1->number)['in_transit']);

        // Kirim sisa PB1: form hanya berisi baris M sisa 12; setelah dikirim & diterima PB1 Selesai.
        $form = $this->getJson("/api/inventory/transfers/form?request={$pb1->id}")->assertOk();
        $this->assertSame([12], collect($form->json('record.items'))->pluck('qty')->all());
        $this->postJson('/api/inventory/transfers', $payload([$line($this->kaosM, 12, $items[0])]))->assertOk();
        $second = WarehouseTransfer::latest('id')->firstOrFail();
        $this->assertSame('partial', $pb1->fresh()->status);
        $this->postJson("/api/inventory/transfers/{$second->id}/receive", ['items' => [$second->items()->value('id') => ['received_qty' => 12, 'to_location_id' => $this->binJkt->id]]])->assertOk();
        $this->assertSame('completed', $pb1->fresh()->status);

        // PB selesai tidak bisa dikirimi lagi; form transfer ?request= PB selesai dianggap tidak valid.
        $this->postJson('/api/inventory/transfers', $payload([$line($this->kaosM, 1, $items[0])]))->assertStatus(422)->assertJsonValidationErrors(['items.0.qty']);
        $this->assertTrue($this->getJson("/api/inventory/transfers/form?request={$pb1->id}")->json('request_invalid'));

        $list = $this->getJson('/api/inventory/requests')->assertOk();
        $this->assertSame(2, $list->json('counts.completed'));
        $this->assertSame(['completed', 'completed'], collect($list->json('rows'))->pluck('status.key')->all());
    }

    public function test_sku_view_aggregates_remaining_per_route_and_allocates_shipment_to_requests_by_priority(): void
    {
        // PB1 tanpa tanggal butuh (lebih dulu dibuat), PB2 butuh besok → PB2 dialokasikan dulu.
        $pb1 = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 24], ['product_variant_id' => $this->kaosL->id, 'qty_requested' => 600]]);
        $pb2 = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 36]], ['needed_by' => now()->addDay()->toDateString()]);
        // Rute lain (Surabaya → Jakarta) tidak ikut rute Bogor → Jakarta.
        $sby = Warehouse::create(['code' => 'SBY01', 'name' => 'Gudang Surabaya', 'is_active' => true]);
        $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 5]], ['from_warehouse_id' => $sby->id]);

        // Tanpa parameter: rute pertama yang bisa dikirim dipakai.
        $view = $this->getJson('/api/inventory/requests/sku')->assertOk();
        $this->assertCount(2, $view->json('routes'));
        $this->assertSame('BGR01', $view->json('route.from.code'));
        $this->assertSame(['KAOS-L', 'KAOS-M'], collect($view->json('rows'))->pluck('sku')->all());
        $m = collect($view->json('rows'))->firstWhere('sku', 'KAOS-M');
        $this->assertSame(60, $m['remaining']);
        $this->assertSame(500, $m['available']);
        $this->assertSame([$pb2->number, $pb1->number], collect($m['requests'])->pluck('number')->all());
        $l = collect($view->json('rows'))->firstWhere('sku', 'KAOS-L');
        $this->assertSame(100, $l['short']);

        $view = $this->getJson("/api/inventory/requests/sku?from={$sby->id}&to={$this->jakarta->id}")->assertOk();
        $this->assertSame([5], collect($view->json('rows'))->pluck('remaining')->all());
        $this->assertSame(0, $view->json('rows.0.available'));
        $this->assertTrue($this->getJson("/api/inventory/requests/sku?from={$this->jakarta->id}&to={$this->bogor->id}")->json('route_invalid'));

        // Kirim 40 M + 10 L: 36 M ke PB2 (butuh besok) lalu 4 M ke PB1; 10 L ke PB1. Kelebihan di atas sisa diabaikan.
        $form = $this->getJson("/api/inventory/transfers/form?from={$this->bogor->id}&to={$this->jakarta->id}&sku={$this->kaosM->id}:40,{$this->kaosL->id}:10,{$this->kaosM->id}:1000")->assertOk();
        $this->assertFalse($form->json('request_invalid'));
        $this->assertSame([$pb1->number, $pb2->number], collect($form->json('requests'))->pluck('number')->all());
        $rows = collect($form->json('record.items'));
        $this->assertSame([[$pb2->number, 36], [$pb1->number, 24], [$pb1->number, 10]], $rows->map(fn ($r) => [$r['request_number'], $r['qty']])->all());
        $this->assertSame((string) $this->binBgr->id, $rows[0]['from_location_id']);

        // Kirim sesuai isian form: sisa tiap PB berkurang otomatis.
        $this->postJson('/api/inventory/transfers', ['from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(), 'items' => $rows->map(fn ($r) => [
            'product_variant_id' => $r['product_variant_id'], 'from_location_id' => $r['from_location_id'], 'to_location_id' => $this->binJkt->id, 'qty' => $r['qty'], 'stock_request_item_id' => $r['stock_request_item_id'],
        ])->all()])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame([0, 590], $pb1->fresh()->items->map->remaining()->all());
        $this->assertSame(0, $pb2->fresh()->items->first()->remaining());
        $this->assertSame([590], collect($this->getJson('/api/inventory/requests/sku')->json('rows'))->pluck('remaining')->all());

        // Jumlah melebihi sisa PB tidak jadi baris, tapi diberitahukan (sku_excess) agar tidak diabaikan diam-diam.
        $form = $this->getJson("/api/inventory/transfers/form?from={$this->bogor->id}&to={$this->jakarta->id}&sku={$this->kaosL->id}:600")->assertOk();
        $this->assertSame([590], collect($form->json('record.items'))->pluck('qty')->all());
        $this->assertSame([['variant_id' => $this->kaosL->id, 'sku' => 'KAOS-L', 'qty' => 10, 'allocated' => 590]], $form->json('sku_excess'));

        // Parameter sku tanpa alokasi (SKU tidak diminta) → form dianggap tidak valid.
        $this->assertTrue($this->getJson("/api/inventory/transfers/form?from={$this->bogor->id}&to={$this->jakarta->id}&sku={$this->kaosM->id}:5")->json('request_invalid'));

        // Staf gudang peminta saja: bisa melihat rute, tidak bisa mengirim; form transfer per SKU ditolak.
        $jkt = User::factory()->create(['is_active' => true]);
        $jkt->givePermissionTo(['requests.view', 'inventory.view', 'inventory.create']);
        $jkt->syncWarehouseAccess(false, [$this->jakarta->id]);
        $this->actingAs($jkt);
        $view = $this->getJson('/api/inventory/requests/sku')->assertOk();
        $this->assertFalse($view->json('route.can_send'));
        $this->assertTrue($this->getJson("/api/inventory/transfers/form?from={$this->bogor->id}&to={$this->jakarta->id}&sku={$this->kaosL->id}:5")->json('request_invalid'));
    }

    public function test_cancelled_transfer_restores_remaining_and_request_can_be_edited_closed_and_reopened(): void
    {
        $pb = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 24]]);
        $itemId = $pb->items->first()->id;

        // Ubah selama belum ada kiriman.
        $this->putJson("/api/inventory/requests/{$pb->id}", ['to_warehouse_id' => $this->jakarta->id, 'from_warehouse_id' => $this->bogor->id, 'request_date' => now()->toDateString(), 'needed_by' => now()->addDays(3)->toDateString(),
            'items' => [['product_variant_id' => $this->kaosM->id, 'qty_requested' => 30, 'notes' => 'Untuk promo']]])->assertOk();
        $pb->refresh();
        $this->assertSame(30, $pb->items->first()->qty_requested);
        $itemId = $pb->items->first()->id;

        $send = fn (int $qty) => $this->postJson('/api/inventory/transfers', ['from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(),
            'items' => [['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->binBgr->id, 'qty' => $qty, 'stock_request_item_id' => $itemId]]]);

        $send(20)->assertOk();
        $transfer = WarehouseTransfer::latest('id')->firstOrFail();
        $this->assertSame('partial', $pb->fresh()->status);
        $this->assertSame(10, $pb->fresh()->items->first()->remaining());

        // Sudah dikirimi: form ubah terkunci, update ditolak.
        $this->assertTrue($this->getJson("/api/inventory/requests/{$pb->id}/form")->json('locked'));
        $this->putJson("/api/inventory/requests/{$pb->id}", ['to_warehouse_id' => $this->jakarta->id, 'from_warehouse_id' => $this->bogor->id, 'request_date' => now()->toDateString(),
            'items' => [['product_variant_id' => $this->kaosM->id, 'qty_requested' => 5]]])->assertStatus(422);

        // Transfer dibatalkan: sisa kembali 30, status kembali Diminta.
        $this->postJson("/api/inventory/transfers/{$transfer->id}/cancel", ['cancel_reason' => 'Truk batal'])->assertOk();
        $this->assertSame('requested', $pb->fresh()->status);
        $this->assertSame(0, $pb->fresh()->items->first()->qty_sent);

        // Tutup: tidak bisa dikirimi lagi; buka kembali: bisa lagi.
        $this->postJson("/api/inventory/requests/{$pb->id}/close", ['close_reason' => 'Stok habis'])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('closed', $pb->fresh()->status);
        $send(5)->assertStatus(422)->assertJsonValidationErrors(['items.0.qty']);
        $this->postJson("/api/inventory/requests/{$pb->id}/close")->assertStatus(422);
        $this->postJson("/api/inventory/requests/{$pb->id}/reopen")->assertOk();
        $this->assertSame('requested', $pb->fresh()->status);
        $send(30)->assertOk();
        $this->assertSame('partial', $pb->fresh()->status);
    }

    public function test_list_filters_for_requests_and_transfers(): void
    {
        $sby = Warehouse::create(['code' => 'SBY01', 'name' => 'Gudang Surabaya', 'is_active' => true]);
        $late = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 12]], ['request_date' => now()->subDays(10)->toDateString(), 'needed_by' => now()->subDays(2)->toDateString(), 'reference' => 'PO-LATE']);
        $soon = $this->createRequest([['product_variant_id' => $this->kaosL->id, 'qty_requested' => 5]], ['needed_by' => now()->addDays(3)->toDateString()]);
        $other = $this->createRequest([['product_variant_id' => $this->kaosL->id, 'qty_requested' => 7]], ['to_warehouse_id' => $sby->id, 'from_warehouse_id' => $this->bogor->id]);

        $ids = fn (string $query) => collect($this->getJson("/api/inventory/requests?{$query}")->assertOk()->json('rows'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$late->id, $soon->id, $other->id], $ids(''));
        $this->assertSame([$late->id, $soon->id], $ids("to={$this->jakarta->id}"));
        $this->assertSame([$other->id], $ids("to={$sby->id}&from={$this->bogor->id}"));
        $this->assertSame([$late->id], $ids('due=overdue'));
        $this->assertSame([$soon->id], $ids('due=week'));
        $this->assertSame([$other->id], $ids('due=none'));
        $this->assertSame([$late->id], $ids('date_to='.now()->subDays(5)->toDateString()));
        $this->assertSame([$soon->id, $other->id], $ids('date_from='.now()->subDay()->toDateString()));
        $this->assertSame([$late->id, $soon->id, $other->id], $ids('date_from=bukan-tanggal'));
        $this->assertSame([$late->id], $ids('search=PO-LATE'));
        $this->assertSame([$late->id, $soon->id, $other->id], $ids('search=Kaos+Polos'));
        $this->assertSame([$late->id, $soon->id, $other->id], $ids('creator='.auth()->id()));
        $this->assertSame([], $ids('creator=999999'));
        $list = $this->getJson('/api/inventory/requests')->json();
        $this->assertTrue($list['filtered'] === false);
        $this->assertSame([auth()->id()], collect($list['options']['creators'])->pluck('id')->all());
        $this->assertSame(['overdue', 'today', 'week', 'none'], collect($list['options']['due'])->pluck('value')->all());
        $this->assertTrue($this->getJson('/api/inventory/requests?due=overdue')->json('filtered'));

        // Transfer: satu dari PB, satu manual ke Surabaya kemarin (KAOS-M tidak diminta di rute itu, jadi tidak ditautkan otomatis ke PB).
        $this->postJson('/api/inventory/transfers', ['from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(), 'reference' => 'SJ-PB', 'items' => [
            ['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => 12, 'stock_request_item_id' => $late->items->first()->id],
        ]])->assertOk()->assertJsonPath('type', 'success');
        $binSby = $this->bin($sby, 'S01-01-01');
        $this->postJson('/api/inventory/transfers', ['from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $sby->id, 'transfer_date' => now()->subDay()->toDateString(), 'items' => [
            ['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $binSby->id, 'qty' => 3],
        ]])->assertOk()->assertJsonPath('type', 'success');
        [$manual, $fromPb] = WarehouseTransfer::orderBy('id')->get()->sortByDesc('id')->values()->pipe(fn ($c) => [$c[0], $c[1]]);

        $tids = fn (string $query) => collect($this->getJson("/api/inventory/transfers?{$query}")->assertOk()->json('rows'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$fromPb->id, $manual->id], $tids(''));
        $this->assertSame([$fromPb->id], $tids('source=request'));
        $this->assertSame([$manual->id], $tids('source=manual'));
        $this->assertSame([$manual->id], $tids("to={$sby->id}"));
        $this->assertSame([$fromPb->id, $manual->id], $tids("from={$this->bogor->id}"));
        $this->assertSame([], $tids("from={$this->jakarta->id}"));
        $this->assertSame([$fromPb->id], $tids('date_from='.now()->toDateString()));
        $this->assertSame([$manual->id], $tids('date_to='.now()->subDay()->toDateString()));
        $this->assertSame([$fromPb->id, $manual->id], $tids('search=KAOS-M'));
        $this->assertSame([], $tids('search=KAOS-L'));
        $this->assertSame([$fromPb->id], $tids('search=SJ-PB'));
        $this->assertSame([$fromPb->id, $manual->id], $tids('creator='.auth()->id()));
        $options = $this->getJson('/api/inventory/transfers')->json('options');
        $this->assertSame(['request', 'manual'], collect($options['sources'])->pluck('value')->all());
        $this->assertSame([auth()->id()], collect($options['creators'])->pluck('id')->all());
        $this->assertTrue($this->getJson('/api/inventory/transfers?source=manual')->json('filtered'));
    }

    public function test_manual_transfer_on_a_route_with_open_requests_fulfils_them_automatically(): void
    {
        // Dua PB terbuka Bogor → Jakarta: KAOS-M 30 (dibutuhkan besok) dan KAOS-M 20 (tanpa tanggal).
        $urgent = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 30]], ['needed_by' => now()->addDay()->toDateString()]);
        $later = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 20]]);

        // Transfer manual (mis. dari saran isi ulang) 60 KAOS-M + 5 KAOS-L, tanpa menunjuk PB.
        $this->postJson('/api/inventory/transfers', [
            'from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(),
            'items' => [
                ['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => 60],
                ['product_variant_id' => $this->kaosL->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => 5],
            ],
        ])->assertOk()->assertJsonPath('type', 'success');

        $transfer = WarehouseTransfer::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail();
        $rows = $transfer->items->map(fn ($i) => [$i->product_variant_id, $i->qty, $i->stock_request_item_id])->all();
        // 60 dipecah: 30 untuk PB mendesak, 20 untuk PB berikutnya, 10 baris bebas; KAOS-L tidak diminta → bebas.
        $this->assertSame([
            [$this->kaosM->id, 30, $urgent->items->first()->id],
            [$this->kaosM->id, 20, $later->items->first()->id],
            [$this->kaosM->id, 10, null],
            [$this->kaosL->id, 5, null],
        ], $rows);
        $this->assertSame(['partial', 30, 'partial', 20], [$urgent->fresh()->status, (int) $urgent->items()->sum('qty_sent'), $later->fresh()->status, (int) $later->items()->sum('qty_sent')]);
        $this->assertSame([440, 495], [$this->stockAt($this->binBgr, $this->kaosM), $this->stockAt($this->binBgr, $this->kaosL)]);
        $this->assertSame([$urgent->number, $later->number], collect($this->getJson("/api/inventory/transfers/{$transfer->id}")->json('requests'))->pluck('number')->all());

        // Transfer berikutnya di rute yang sama tidak menautkan apa pun: sisa PB sudah 0.
        $this->postJson('/api/inventory/transfers', [
            'from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(),
            'items' => [['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => 7]],
        ])->assertOk();
        $this->assertNull(WarehouseTransfer::withoutGlobalScope('warehouse_access')->latest('id')->firstOrFail()->items->first()->stock_request_item_id);
        $this->assertSame(1, $this->getJson("/api/inventory/transfers?request={$urgent->number}")->json('pagination.total'));
    }

    public function test_form_stock_info_and_refill_suggestion_follow_warehouse_settings_and_transit(): void
    {
        // Jakarta: 8 M di bin, min 20 / maks 60; L tanpa setelan. Bogor (pemasok) punya 500 masing-masing.
        app(StockService::class)->record(['type' => 'in', 'warehouse_id' => $this->jakarta->id, 'movement_date' => now()->toDateString(), 'created_by' => auth()->id()],
            [['product_variant_id' => $this->kaosM->id, 'to_location_id' => $this->binJkt->id, 'qty' => 8]]);
        WarehouseVariantSetting::create(['warehouse_id' => $this->jakarta->id, 'product_variant_id' => $this->kaosM->id, 'min_qty' => 20, 'max_qty' => 60]);

        $info = $this->getJson("/api/inventory/requests/stock?to={$this->jakarta->id}&from={$this->bogor->id}&variants={$this->kaosM->id},{$this->kaosL->id}")->assertOk()->json('rows');
        $this->assertSame(['on_hand' => 8, 'available' => 8, 'supplier_available' => 500, 'transit' => 0, 'min' => 20, 'max' => 60], $info[$this->kaosM->id]);
        $this->assertSame(0, $info[$this->kaosL->id]['on_hand']);
        $this->assertNull($info[$this->kaosL->id]['min']);

        // Saran isi ulang: M di bawah min → saran sampai maks (52), dibulatkan ke koli 12 → 60; L tidak disarankan.
        $suggest = $this->getJson("/api/inventory/requests/suggest?to={$this->jakarta->id}")->assertOk();
        $this->assertSame('BGR01', $suggest->json('supply.code'));
        $this->assertSame([['KAOS-M', 60]], collect($suggest->json('rows'))->map(fn ($r) => [$r['sku'], $r['qty']])->all());

        // Kiriman yang sedang dalam perjalanan ikut dihitung: 10 M dikirim → transit 10, proyeksi 18 ≤ min → saran 60 − 18 = 42 → koli 12 → 48.
        $this->postJson('/api/inventory/transfers', ['from_warehouse_id' => $this->bogor->id, 'to_warehouse_id' => $this->jakarta->id, 'transfer_date' => now()->toDateString(), 'items' => [
            ['product_variant_id' => $this->kaosM->id, 'from_location_id' => $this->binBgr->id, 'to_location_id' => $this->binJkt->id, 'qty' => 10],
        ]])->assertOk();
        $info = $this->getJson("/api/inventory/requests/stock?to={$this->jakarta->id}&from={$this->bogor->id}&variants={$this->kaosM->id}")->json('rows');
        $this->assertSame(10, $info[$this->kaosM->id]['transit']);
        $this->assertSame(490, $info[$this->kaosM->id]['supplier_available']);
        $this->assertSame([48], collect($this->getJson("/api/inventory/requests/suggest?to={$this->jakarta->id}")->json('rows'))->pluck('qty')->all());
        $this->assertSame(10, $this->getJson("/api/inventory/requests/suggest?to={$this->jakarta->id}")->json('rows.0.transit'));

        // Gudang tanpa gudang cadangan: tidak ada saran. Tanpa izin buat PB: ditolak.
        $this->assertSame(['supply' => null, 'rows' => []], $this->getJson("/api/inventory/requests/suggest?to={$this->bogor->id}")->json());
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo(['requests.view']);
        $this->actingAs($viewer)->getJson("/api/inventory/requests/stock?to={$this->jakarta->id}&variants={$this->kaosM->id}")->assertForbidden();
    }

    public function test_sku_view_routes_put_overdue_requests_first(): void
    {
        // Rute Bogor → Jakarta: 1 PB lewat tanggal. Rute Surabaya → Jakarta: 2 PB, sisa lebih besar, tidak terlambat.
        $sby = Warehouse::create(['code' => 'SBY01', 'name' => 'Gudang Surabaya', 'is_active' => true]);
        $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 5]], ['request_date' => now()->subDays(3)->toDateString(), 'needed_by' => now()->subDay()->toDateString()]);
        $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 100]], ['from_warehouse_id' => $sby->id]);
        $this->createRequest([['product_variant_id' => $this->kaosL->id, 'qty_requested' => 100]], ['from_warehouse_id' => $sby->id]);

        $routes = collect($this->getJson('/api/inventory/requests/sku')->assertOk()->json('routes'));
        $this->assertSame(['BGR01', 'SBY01'], $routes->pluck('from.code')->all());
        $this->assertSame([1, 0], $routes->pluck('overdue')->all());
        $this->assertSame([5, 200], $routes->pluck('remaining')->all());
    }

    public function test_permissions_and_warehouse_scope(): void
    {
        $pb = $this->createRequest([['product_variant_id' => $this->kaosM->id, 'qty_requested' => 24]]);

        // Staf gudang Jakarta saja: lihat PB (gudang peminta), tidak boleh "kirim" karena bukan gudang pemasok.
        $jkt = User::factory()->create(['is_active' => true]);
        $jkt->givePermissionTo(['requests.view', 'requests.create', 'inventory.view', 'inventory.create']);
        $jkt->syncWarehouseAccess(false, [$this->jakarta->id]);
        $this->actingAs($jkt);
        $this->assertFalse($this->getJson("/api/inventory/requests/{$pb->id}")->assertOk()->json('can.send'));
        $this->assertTrue($this->getJson("/api/inventory/requests/{$pb->id}")->json('can.close'));
        $this->assertTrue($this->getJson("/api/inventory/transfers/form?request={$pb->id}")->json('request_invalid'));
        // Peminta harus gudang yang bisa diakses.
        $this->postJson('/api/inventory/requests', ['to_warehouse_id' => $this->bogor->id, 'from_warehouse_id' => $this->jakarta->id, 'request_date' => now()->toDateString(), 'items' => [['product_variant_id' => $this->kaosM->id, 'qty_requested' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors(['to_warehouse_id']);

        // Gudang lain sama sekali: PB tidak terlihat.
        $other = Warehouse::create(['code' => 'SBY01', 'name' => 'Gudang Surabaya', 'is_active' => true]);
        $sby = User::factory()->create(['is_active' => true]);
        $sby->givePermissionTo(['requests.view']);
        $sby->syncWarehouseAccess(false, [$other->id]);
        $this->actingAs($sby);
        $this->getJson("/api/inventory/requests/{$pb->id}")->assertNotFound();
        $this->assertCount(0, $this->getJson('/api/inventory/requests')->json('rows'));

        // Tanpa izin: ditolak; halaman web ada di menu & dialihkan sesuai izin.
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo(['inventory.view']);
        $this->actingAs($viewer);
        $this->getJson('/api/inventory/requests')->assertForbidden();
        $this->getJson('/api/inventory/requests/form')->assertForbidden();

        auth()->forgetGuards();
        auth()->shouldUse('web');
        $admin = User::where('username', 'superadmin')->first();
        $this->actingAs($admin)->get('/inventory/requests')->assertOk()->assertSee($pb->number);
        $this->get("/inventory/requests/{$pb->id}")->assertOk()->assertSee('Barang Diminta');
        $this->get('/inventory/requests/create')->assertOk()->assertSee('Gudang Peminta');
        $this->get('/search?q='.$pb->number)->assertOk()->assertSee($pb->number);
    }
}
