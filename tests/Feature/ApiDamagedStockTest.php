<?php

namespace Tests\Feature;

use App\Models\DamagedDocument;
use App\Models\DamagedStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API Stok Rusak (saldo, kartu, dokumen) untuk frontend Next.js (fase 3c-2b). */
class ApiDamagedStockTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $bin;

    private ProductVariant $variant;

    private ProductVariant $bundle;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::where('username', 'superadmin')->first());

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->bin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);

        $unit = Unit::where('code', 'PCS')->value('id');
        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => $unit, 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);
        $this->bundle = Product::create(['sku' => 'KAOS-SBL', 'name' => 'Kaos Sablon', 'unit_id' => $unit, 'is_active' => true])->variants()->create(['sku' => 'KAOS-SBL', 'is_active' => true]);
        $this->supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber Textile', 'is_active' => true]);

        app(StockService::class)->record(
            ['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'reference' => 'AWAL', 'created_by' => auth()->id()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => $this->bin->id, 'qty' => 20]],
        );
    }

    public function test_intake_then_return_and_balances_ledger(): void
    {
        // Form Pindah ke Rusak dengan prefill.
        $form = $this->getJson("/api/inventory/damaged/documents/form?type=intake&warehouse={$this->warehouse->id}&variant={$this->variant->id}")->assertOk();
        $this->assertSame('intake', $form->json('type'));
        $this->assertSame('Pindah ke Rusak', $form->json('meta.label'));
        $this->assertSame((string) $this->variant->id, $form->json('record.prefill_variant'));
        $this->assertTrue($form->json('can.approve'));

        // Validasi dasar.
        $this->postJson('/api/inventory/damaged/documents', $this->payload('intake', ['items' => []]))->assertStatus(422)->assertJsonValidationErrors(['items']);
        $this->postJson('/api/inventory/damaged/documents', $this->payload('intake', ['items' => [$this->line($this->variant, 0)]]))->assertStatus(422)->assertJsonValidationErrors(['items.0.qty']);

        // Simpan draft lalu Simpan & Setujui lewat update → stok baik 20 → 15, rusak 5.
        $this->postJson('/api/inventory/damaged/documents', $this->payload('intake', ['items' => [[...$this->line($this->variant, 5), 'from_location_id' => $this->bin->id]]]))->assertOk()->assertJsonPath('type', 'success');
        $intake = DamagedDocument::firstOrFail();
        $this->assertTrue($intake->isDraft());

        $this->getJson("/api/inventory/damaged/documents/{$intake->id}/form")->assertOk()->assertJsonPath('locked', false)->assertJsonPath('record.items.0.qty', '5');
        $this->putJson("/api/inventory/damaged/documents/{$intake->id}", $this->payload('intake', ['action' => 'approve', 'items' => [[...$this->line($this->variant, 6), 'from_location_id' => $this->bin->id]]]))->assertOk()->assertJsonPath('type', 'success');
        $this->assertFalse($intake->refresh()->isDraft());
        $this->assertSame(14, (int) Stock::where('warehouse_location_id', $this->bin->id)->sum('qty'));
        $this->assertSame(6, (int) DamagedStock::where('warehouse_id', $this->warehouse->id)->sum('qty'));
        $this->getJson("/api/inventory/damaged/documents/{$intake->id}/form")->assertOk()->assertJsonPath('locked', true);

        // Saldo: baris + aksi alokasi + ringkasan.
        $balances = $this->getJson("/api/inventory/damaged?warehouse={$this->warehouse->id}")->assertOk();
        $this->assertSame('KAOS-M', $balances->json('rows.0.sku'));
        $this->assertSame(6, $balances->json('rows.0.qty'));
        $this->assertSame(6, $balances->json('summary.qty'));
        $this->assertSame(6, $balances->json('summary.in'));
        $this->assertContains('supplier_return', collect($balances->json('rows.0.actions'))->pluck('type')->all());
        $this->assertNotContains('intake', collect($balances->json('rows.0.actions'))->pluck('type')->all());
        $this->assertCount(5, $balances->json('create_menu'));

        // Retur ke supplier: Simpan & Setujui melebihi saldo → draft tersimpan, balasan warning ke form edit.
        $over = $this->postJson('/api/inventory/damaged/documents', $this->payload('supplier_return', ['action' => 'approve', 'supplier_id' => $this->supplier->id, 'items' => [$this->line($this->variant, 50)]]))->assertOk();
        $this->assertSame('warning', $over->json('type'));
        $this->assertStringContainsString('/edit', $over->json('redirect'));
        $draft = DamagedDocument::latest('id')->firstOrFail();
        $this->assertTrue($draft->isDraft());
        $this->assertSame(6, (int) DamagedStock::where('warehouse_id', $this->warehouse->id)->sum('qty'));

        // Perbaiki jumlah, lalu setujui dari detail → rusak 6 → 2.
        $this->putJson("/api/inventory/damaged/documents/{$draft->id}", $this->payload('supplier_return', ['supplier_id' => $this->supplier->id, 'items' => [$this->line($this->variant, 4)]]))->assertOk();
        $this->postJson("/api/inventory/damaged/documents/{$draft->id}/approve")->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame(2, (int) DamagedStock::where('warehouse_id', $this->warehouse->id)->sum('qty'));

        $show = $this->getJson("/api/inventory/damaged/documents/{$draft->id}")->assertOk();
        $this->assertSame('Retur ke Supplier', $show->json('document.type.label'));
        $this->assertSame('Disetujui', $show->json('document.status.label'));
        $this->assertSame(['label' => 'Supplier', 'name' => 'CV Sumber Textile'], $show->json('document.recipient'));
        $this->assertSame(4, $show->json('inputs.0.qty'));
        $this->assertFalse($show->json('can.edit'));
        $this->postJson("/api/inventory/damaged/documents/{$draft->id}/approve")->assertStatus(422);

        // Daftar dokumen + kartu stok rusak.
        $docs = $this->getJson('/api/inventory/damaged/documents?type=supplier_return')->assertOk();
        $this->assertCount(1, $docs->json('rows'));
        $this->assertSame(4, $docs->json('rows.0.qty'));
        $this->assertFalse($docs->json('rows.0.can_edit'));

        $ledger = $this->getJson("/api/inventory/damaged/ledger?variant={$this->variant->id}")->assertOk();
        $this->assertCount(2, $ledger->json('rows'));
        $this->assertSame(4, $ledger->json('rows.0.out'));
        $this->assertSame(6, $ledger->json('rows.1.in'));
        $this->assertSame(route('inventory.damaged.documents.show', $draft), $ledger->json('rows.0.source_url'));
        $this->assertTrue($ledger->json('filtered'));
    }

    public function test_assembly_validation_and_delete_draft(): void
    {
        $this->postJson('/api/inventory/damaged/documents', $this->payload('intake', ['action' => 'approve', 'items' => [[...$this->line($this->variant, 5), 'from_location_id' => $this->bin->id]]]))->assertOk();

        // Rakit tanpa bahan rusak / tanpa hasil ditolak.
        $good = [...$this->line($this->variant, 1), 'role' => 'input', 'source' => 'good', 'from_location_id' => $this->bin->id];
        $this->postJson('/api/inventory/damaged/documents', $this->payload('assembly', ['items' => [$good, [...$this->line($this->bundle, 1), 'role' => 'output']]]))
            ->assertStatus(422)->assertJsonPath('errors.items.0', 'Bahan rework harus berisi minimal satu barang dari stok rusak.');
        $damaged = [...$this->line($this->variant, 2), 'role' => 'input', 'source' => 'damaged'];
        $this->postJson('/api/inventory/damaged/documents', $this->payload('assembly', ['items' => [$damaged]]))
            ->assertStatus(422)->assertJsonPath('errors.items.0', 'Isi minimal satu barang hasil rework / rakit.');

        // Draft rakit yang sah, lalu dihapus.
        $this->postJson('/api/inventory/damaged/documents', $this->payload('assembly', ['items' => [$damaged, $good, [...$this->line($this->bundle, 1), 'role' => 'output', 'to_location_id' => $this->bin->id]]]))->assertOk();
        $doc = DamagedDocument::latest('id')->firstOrFail();
        $show = $this->getJson("/api/inventory/damaged/documents/{$doc->id}")->assertOk();
        $this->assertCount(2, $show->json('inputs'));
        $this->assertCount(1, $show->json('outputs'));
        $this->assertTrue($show->json('outputs.0.is_output'));
        $this->deleteJson("/api/inventory/damaged/documents/{$doc->id}")->assertOk()->assertJsonPath('redirect', route('inventory.damaged.documents.index'));
        $this->assertDatabaseMissing('damaged_documents', ['id' => $doc->id]);

        // Rework dengan sisa: 2 rusak → 1 bagus (SKU sama), 1 sisa part kembali ke stok rusak. Detail punya neraca + tabel sisa.
        $this->postJson('/api/inventory/damaged/documents', $this->payload('assembly', ['action' => 'approve', 'items' => [
            $damaged,
            [...$this->line($this->variant, 1), 'role' => 'output', 'to_location_id' => $this->bin->id],
            [...$this->line($this->variant, 1), 'role' => 'leftover', 'source' => 'damaged', 'notes' => 'kancing'],
        ]]))->assertOk()->assertJsonPath('type', 'success');
        $rework = DamagedDocument::latest('id')->firstOrFail();
        $show = $this->getJson("/api/inventory/damaged/documents/{$rework->id}")->assertOk();
        $this->assertCount(1, $show->json('leftovers'));
        $this->assertSame('leftover', $show->json('leftovers.0.role'));
        $this->assertSame('damaged', $show->json('leftovers.0.source'));
        $this->assertSame(['damaged_in' => 2, 'good_in' => 0, 'output' => 1, 'kept' => 1, 'scrap' => 0, 'unaccounted' => 1], $show->json('summary'));
        $this->assertSame(4, (int) \App\Models\DamagedStock::withoutGlobalScopes()->where('product_variant_id', $this->variant->id)->value('qty'));
        $this->assertSame('Rework / Rakit', $show->json('document.type.label'));

        // Dokumen yang sudah disetujui tidak bisa dihapus.
        $intake = DamagedDocument::firstOrFail();
        $this->deleteJson("/api/inventory/damaged/documents/{$intake->id}")->assertOk()->assertJsonPath('type', 'error');
    }

    public function test_permissions_follow_type_and_approve(): void
    {
        $this->postJson('/api/inventory/damaged/documents', $this->payload('intake', ['action' => 'approve', 'items' => [[...$this->line($this->variant, 5), 'from_location_id' => $this->bin->id]]]))->assertOk();
        $this->postJson('/api/inventory/damaged/documents', $this->payload('disposal', ['items' => [$this->line($this->variant, 1)]]))->assertOk();
        $disposal = DamagedDocument::latest('id')->firstOrFail();

        // Hanya hak retur: menu buat cuma Retur, form pemusnahan 403, setujui 403.
        $returner = User::factory()->create(['is_active' => true]);
        $returner->givePermissionTo(['damaged.view', 'damaged.return']);
        $this->actingAs($returner);
        $balances = $this->getJson('/api/inventory/damaged')->assertOk();
        $this->assertSame(['supplier_return'], collect($balances->json('create_menu'))->pluck('type')->all());
        $this->assertNull($balances->json('urls.intake'));
        $this->getJson('/api/inventory/damaged/documents/form?type=disposal')->assertForbidden();
        $this->getJson('/api/inventory/damaged/documents/form')->assertOk()->assertJsonPath('type', 'supplier_return')->assertJsonPath('can.approve', false);
        $this->getJson("/api/inventory/damaged/documents/{$disposal->id}")->assertOk()->assertJsonPath('can.edit', false)->assertJsonPath('can.approve', false);
        $this->postJson("/api/inventory/damaged/documents/{$disposal->id}/approve")->assertForbidden();
        $this->deleteJson("/api/inventory/damaged/documents/{$disposal->id}")->assertForbidden();

        // Tanpa damaged.view sama sekali.
        $nobody = User::factory()->create(['is_active' => true]);
        $this->actingAs($nobody);
        $this->getJson('/api/inventory/damaged')->assertForbidden();
        $this->getJson('/api/inventory/damaged/ledger')->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function payload(string $type, array $overrides = []): array
    {
        return [
            'type' => $type,
            'warehouse_id' => $this->warehouse->id,
            'document_date' => now()->toDateString(),
            'reference' => 'REF-01',
            'notes' => null,
            'items' => [$this->line($this->variant, 1)],
            ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function line(ProductVariant $variant, int $qty): array
    {
        return ['product_variant_id' => $variant->id, 'qty' => $qty, 'notes' => ''];
    }
}
