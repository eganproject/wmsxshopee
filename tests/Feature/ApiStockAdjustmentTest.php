<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockAdjustment;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** API Penyesuaian Stok untuk frontend Next.js (fase 3c-2). */
class ApiStockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $warehouse;

    private WarehouseLocation $bin;

    private WarehouseLocation $inactiveBin;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::where('username', 'superadmin')->first());

        $this->warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $zone = $this->warehouse->zones()->create(['code' => 'A', 'name' => 'Penyimpanan A', 'type' => 'storage', 'is_active' => true]);
        $rack = $zone->racks()->create(['code' => 'A01', 'levels' => 3, 'is_active' => true]);
        $this->bin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-01', 'type' => 'bin', 'is_active' => true]);
        $this->inactiveBin = $rack->locations()->create(['warehouse_id' => $this->warehouse->id, 'code' => 'A01-01-02', 'type' => 'bin', 'is_active' => false]);

        $product = Product::create(['sku' => 'KAOS', 'name' => 'Kaos Polos', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'has_variants' => true, 'is_active' => true]);
        $this->variant = $product->variants()->create(['sku' => 'KAOS-M', 'name' => 'M', 'barcode' => '8991001', 'is_active' => true]);

        app(StockService::class)->record(
            ['type' => 'in', 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(), 'reference' => 'AWAL', 'created_by' => auth()->id()],
            [['product_variant_id' => $this->variant->id, 'to_location_id' => $this->bin->id, 'qty' => 20]],
        );
    }

    public function test_form_store_update_submit_recall_approve(): void
    {
        $form = $this->getJson("/api/inventory/adjustments/form?warehouse={$this->warehouse->id}&variant={$this->variant->id}")->assertOk();
        $this->assertFalse($form->json('locked'));
        $this->assertSame($this->warehouse->id, $form->json('record.warehouse_id'));
        $this->assertSame((string) $this->variant->id, $form->json('record.items.0.product_variant_id'));
        $this->assertSame(20, $form->json("options.balances.{$this->warehouse->id}|{$this->variant->id}|{$this->bin->id}"));
        $this->assertSame('Salah catat / input', $form->json('options.reasons.0.label'));

        // Validasi: qty 0, plus ke lokasi nonaktif, baris ganda.
        $this->postJson('/api/inventory/adjustments', $this->payload(['items' => [$this->line(0)]]))->assertStatus(422)->assertJsonValidationErrors(['items.0.qty']);
        $this->postJson('/api/inventory/adjustments', $this->payload(['items' => [$this->line(3, $this->inactiveBin->id)]]))->assertStatus(422)->assertJsonValidationErrors(['items.0.warehouse_location_id']);
        $this->postJson('/api/inventory/adjustments', $this->payload(['items' => [$this->line(3), $this->line(2)]]))->assertStatus(422)->assertJsonValidationErrors(['items.1.product_variant_id']);
        $this->postJson('/api/inventory/adjustments', $this->payload(['reason' => 'other', 'notes' => '']))->assertStatus(422)->assertJsonValidationErrors(['notes']);

        // Simpan draft.
        $res = $this->postJson('/api/inventory/adjustments', $this->payload())->assertOk()->assertJsonPath('type', 'success');
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertTrue($adjustment->isDraft());
        $this->assertSame(route('inventory.adjustments.show', $adjustment), $res->json('redirect'));

        $list = $this->getJson('/api/inventory/adjustments?status=draft')->assertOk();
        $this->assertSame($adjustment->number, $list->json('rows.0.number'));
        $this->assertSame(0, $list->json('rows.0.plus'));
        $this->assertSame(5, $list->json('rows.0.minus'));
        $this->assertSame(1, $list->json('counts.draft'));
        $this->assertSame(1, $list->json('counts.all'));

        // Detail draft: saldo saat ini & hasil.
        $show = $this->getJson("/api/inventory/adjustments/{$adjustment->id}")->assertOk();
        $this->assertTrue($show->json('adjustment.is_open'));
        $this->assertSame(20, $show->json('items.0.before'));
        $this->assertSame(15, $show->json('items.0.after'));
        $this->assertTrue($show->json('can.submit'));
        $this->assertFalse($show->json('can.approve'));

        // Ubah lalu "Simpan & Ajukan".
        $edit = $this->getJson("/api/inventory/adjustments/{$adjustment->id}/form")->assertOk();
        $this->assertSame('-5', $edit->json('record.items.0.qty'));
        $this->putJson("/api/inventory/adjustments/{$adjustment->id}", $this->payload(['action' => 'submit', 'items' => [$this->line(-8)]]))->assertOk()->assertJsonPath('type', 'success');
        $this->assertTrue($adjustment->refresh()->isPending());
        $this->assertSame(-8, $adjustment->items()->first()->qty);

        // Form edit terkunci saat menunggu approval.
        $this->getJson("/api/inventory/adjustments/{$adjustment->id}/form")->assertOk()->assertJsonPath('locked', true);
        $this->putJson("/api/inventory/adjustments/{$adjustment->id}", $this->payload())->assertStatus(422);

        // Tarik ke draft, ajukan lagi, lalu setujui: stok berkurang & mutasi tercatat.
        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/recall")->assertOk()->assertJsonPath('type', 'success');
        $this->assertTrue($adjustment->refresh()->isDraft());
        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/submit")->assertOk();
        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/approve")->assertOk()->assertJsonPath('type', 'success');
        $adjustment->refresh();
        $this->assertSame('approved', $adjustment->status);
        $this->assertNotNull($adjustment->stock_movement_id);
        $this->assertSame(12, (int) Stock::where('warehouse_location_id', $this->bin->id)->sum('qty'));

        $show = $this->getJson("/api/inventory/adjustments/{$adjustment->id}")->assertOk();
        $this->assertSame('Disetujui', $show->json('adjustment.status.label'));
        $this->assertSame(20, $show->json('items.0.before'));
        $this->assertSame(12, $show->json('items.0.after'));
        $this->assertNotNull($show->json('adjustment.movement.url'));
        $this->assertFalse($show->json('can.edit'));

        // Dokumen terkunci: setujui ulang / hapus ditolak.
        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/approve")->assertStatus(422);
        $this->deleteJson("/api/inventory/adjustments/{$adjustment->id}")->assertOk()->assertJsonPath('type', 'error');
        $this->assertDatabaseHas('stock_adjustments', ['id' => $adjustment->id]);
    }

    public function test_reject_requires_reason_and_delete_draft(): void
    {
        $this->postJson('/api/inventory/adjustments', $this->payload(['action' => 'submit']))->assertOk();
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertTrue($adjustment->isPending());

        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/reject", ['rejection_reason' => ''])->assertStatus(422)->assertJsonValidationErrors(['rejection_reason']);
        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/reject", ['rejection_reason' => 'Hitung ulang dulu.'])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('rejected', $adjustment->refresh()->status);
        $this->assertSame(20, (int) Stock::where('warehouse_location_id', $this->bin->id)->sum('qty'));
        $this->assertSame('Hitung ulang dulu.', $this->getJson("/api/inventory/adjustments/{$adjustment->id}")->json('adjustment.rejection_reason'));

        // Stok tidak cukup: setujui ditolak sistem dengan 422.
        $this->postJson('/api/inventory/adjustments', $this->payload(['action' => 'submit', 'items' => [$this->line(-50)]]))->assertOk();
        $short = StockAdjustment::latest('id')->firstOrFail();
        $this->postJson("/api/inventory/adjustments/{$short->id}/approve")->assertStatus(422);
        $this->assertTrue($short->refresh()->isPending());

        // Hapus draft.
        $this->postJson('/api/inventory/adjustments', $this->payload())->assertOk();
        $draft = StockAdjustment::latest('id')->firstOrFail();
        $this->deleteJson("/api/inventory/adjustments/{$draft->id}")->assertOk()->assertJsonPath('redirect', route('inventory.adjustments.index'));
        $this->assertDatabaseMissing('stock_adjustments', ['id' => $draft->id]);
    }

    public function test_permissions_follow_web_routes(): void
    {
        $this->postJson('/api/inventory/adjustments', $this->payload(['action' => 'submit']))->assertOk();
        $adjustment = StockAdjustment::firstOrFail();

        $creator = User::factory()->create(['is_active' => true]);
        $creator->givePermissionTo(['adjustments.view', 'adjustments.create']);
        $this->actingAs($creator);

        $this->getJson('/api/inventory/adjustments')->assertOk()->assertJsonPath('can.create', true);
        $show = $this->getJson("/api/inventory/adjustments/{$adjustment->id}")->assertOk();
        $this->assertTrue($show->json('can.recall'));
        $this->assertFalse($show->json('can.approve'));
        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/approve")->assertForbidden();

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo(['adjustments.view']);
        $this->actingAs($viewer);
        $this->getJson('/api/inventory/adjustments')->assertOk()->assertJsonPath('can.create', false);
        $this->getJson('/api/inventory/adjustments/form')->assertForbidden();
        $this->postJson("/api/inventory/adjustments/{$adjustment->id}/recall")->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return [
            'warehouse_id' => $this->warehouse->id,
            'adjustment_date' => now()->toDateString(),
            'reason' => 'lost',
            'reference' => 'BA-01',
            'notes' => 'Selisih opname',
            'items' => [$this->line(-5)],
            ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function line(int $qty, ?int $location = null): array
    {
        return ['product_variant_id' => $this->variant->id, 'warehouse_location_id' => $location ?? $this->bin->id, 'qty' => $qty, 'notes' => ''];
    }
}
