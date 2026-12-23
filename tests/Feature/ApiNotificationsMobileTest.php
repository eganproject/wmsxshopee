<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\MobileAppRelease;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** API Notifikasi (lonceng + halaman) dan Aplikasi Android (versi APK) untuk frontend Next.js (fase 4c-3). */
class ApiNotificationsMobileTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $jakarta;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(MobileAppRelease::DISK);
        $this->jakarta = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        config(['frontend.enabled' => true, 'frontend.pages' => [
            'notifications.index' => '/notifikasi', 'sales.orders.show' => '/pesanan/{order}', 'sales.orders.index' => '/pesanan',
            'inventory.receipts.show' => '/inventori/penerimaan/{receipt}', 'inventory.receipts.index' => '/inventori/penerimaan',
            'mobile.app' => '/pengaturan/aplikasi-android', 'mobile.releases.create' => '/pengaturan/aplikasi-android/versi/baru',
            'mobile.releases.edit' => '/pengaturan/aplikasi-android/versi/{release}/edit',
        ]]);
    }

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    private function apk(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'apk');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('AndroidManifest.xml', str_repeat('x', 200));
        $zip->close();

        return new UploadedFile($path, 'optima-gudang.apk', 'application/vnd.android.package-archive', null, true);
    }

    public function test_notification_page_serializes_groups_and_items_with_next_urls(): void
    {
        $supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber', 'is_active' => true]);
        $order = SalesOrder::create(['number' => 'SO-LAMA', 'status' => 'packed', 'warehouse_id' => $this->jakarta->id, 'order_date' => today()->subDays(2), 'customer_name' => 'Sari', 'confirmed_at' => now()->subHours(30)]);
        GoodsReceipt::create(['number' => 'GR-LAMA', 'status' => 'draft', 'supplier_id' => $supplier->id, 'warehouse_id' => $this->jakarta->id, 'receipt_date' => today()])
            ->forceFill(['created_at' => now()->subDays(3)])->save();

        $res = $this->actingAs($this->superAdmin())->getJson('/api/notifications')->assertOk()->json();
        $groups = collect($res['groups'])->keyBy('key');

        $pending = $groups['pending_orders'];
        $this->assertSame(1, $pending['count']);
        $this->assertSame(1, $pending['unread']);
        $this->assertSame('Lihat pesanan', $pending['actions'][0]['label']);
        $this->assertSame('/app/pesanan?dates=all', $pending['actions'][0]['url']);
        $item = $pending['items'][0];
        $this->assertSame('SO-LAMA', $item['title']);
        $this->assertSame("/app/pesanan/{$order->id}", $item['title_url']);
        $this->assertTrue($item['unread']);
        $this->assertSame((string) $order->id, $item['key']);
        $this->assertSame('Sudah Dikemas', $item['right']['primary']);

        $receipts = $groups['draft_receipts'];
        $this->assertSame('GR-LAMA', $receipts['items'][0]['title']);
        $this->assertStringContainsString('CV Sumber', $receipts['items'][0]['subtitle']);
        $this->assertGreaterThanOrEqual(2, $res['unread']);
    }

    public function test_bell_summary_and_mark_read_via_api(): void
    {
        $old = fn (string $number) => SalesOrder::create(['number' => $number, 'status' => 'confirmed', 'warehouse_id' => $this->jakarta->id,
            'order_date' => today()->subDays(3), 'customer_name' => 'Budi', 'confirmed_at' => now()->subDays(3)]);
        $first = $old('SO-SATU');
        $old('SO-DUA');
        $admin = $this->superAdmin();

        $summary = $this->actingAs($admin)->getJson('/api/notifications/summary')->assertOk()->json();
        // Grup lain (mis. backup, tergantung jam CI) bisa ikut terhitung; yang pasti adalah grup pesanan tertunda.
        $pending = collect($summary['groups'])->firstWhere('key', 'pending_orders');
        $this->assertSame(2, $pending['unread']);
        $this->assertGreaterThanOrEqual(2, $summary['unread']);
        $this->assertSame('/app/notifikasi', $summary['urls']['index']);
        $this->assertTrue($summary['groups'][0]['unread'] > 0, 'grup yang belum dibaca tampil lebih dulu');

        $this->postJson('/api/notifications/read', ['group' => 'pending_orders', 'item' => (string) $first->id])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame(1, app(AlertService::class)->groups($admin)['pending_orders']['unread']);
        $page = $this->getJson('/api/notifications')->json();
        $items = collect($page['groups'])->firstWhere('key', 'pending_orders')['items'];
        $this->assertSame('SO-DUA', $items[0]['title'], 'yang belum dibaca tampil di atas');
        $this->assertFalse($items[1]['unread']);

        $this->postJson('/api/notifications/read')->assertOk()->assertJsonPath('message', 'Semua notifikasi ditandai sudah dibaca.');
        $this->assertSame(0, $this->getJson('/api/notifications/summary')->json('unread'));
        $this->postJson('/api/notifications/read', ['group' => 'Bad Group!'])->assertUnprocessable();
    }

    public function test_notifications_require_login_and_me_links_to_next_page(): void
    {
        $this->getJson('/api/notifications/summary')->assertUnauthorized();
        $this->actingAs($this->superAdmin())->getJson('/api/me')->assertOk()->assertJsonPath('links.notifications', '/app/notifikasi');
    }

    public function test_mobile_app_page_form_and_release_crud_via_api(): void
    {
        $admin = $this->superAdmin();

        $page = $this->actingAs($admin)->getJson('/api/admin/mobile-app')->assertOk()->json();
        $this->assertTrue($page['can']['releases']);
        $this->assertSame('/app/pengaturan/aplikasi-android/versi/baru', $page['urls']['create']);
        $this->assertStringContainsString('<svg', $page['qr']);
        $this->assertSame([], $page['releases']);

        $form = $this->getJson('/api/admin/mobile-app/releases/form')->assertOk()->json();
        $this->assertNull($form['record']['id']);
        $this->assertNull($form['latest']);
        $this->assertSame('/api/admin/mobile-app/releases', $form['urls']['submit']);
        $this->assertStringContainsString('{version}', $form['github_template']);

        $this->postJson('/api/admin/mobile-app/releases', ['source' => 'upload', 'version_code' => 0, 'version_name' => 'x y'])
            ->assertUnprocessable()->assertJsonValidationErrors(['version_code', 'version_name', 'apk']);

        $created = $this->post('/api/admin/mobile-app/releases', ['source' => 'upload', 'version_code' => 2, 'version_name' => '1.1.0', 'changelog' => 'Perbaikan scan', 'is_mandatory' => '1', 'apk' => $this->apk()], ['Accept' => 'application/json'])
            ->assertOk()->json();
        $this->assertSame('success', $created['type']);
        $this->assertSame('/app/pengaturan/aplikasi-android', $created['redirect']);
        $release = MobileAppRelease::firstOrFail();
        Storage::disk(MobileAppRelease::DISK)->assertExists($release->file_path);

        $page = $this->getJson('/api/admin/mobile-app')->json();
        $this->assertSame('1.1.0', $page['app']['version_name']);
        $this->assertTrue($page['releases'][0]['is_latest']);
        $this->assertTrue($page['releases'][0]['is_mandatory']);
        $this->assertSame("/app/pengaturan/aplikasi-android/versi/{$release->id}/edit", $page['releases'][0]['edit_url']);
        $this->assertStringContainsString("/aplikasi-android/download/{$release->id}", $page['releases'][0]['download_url']);

        $edit = $this->getJson("/api/admin/mobile-app/releases/{$release->id}/form")->assertOk()->json();
        $this->assertSame($release->id, $edit['record']['id']);
        $this->assertSame("/api/admin/mobile-app/releases/{$release->id}", $edit['urls']['submit']);

        $this->putJson("/api/admin/mobile-app/releases/{$release->id}", ['changelog' => 'Catatan baru', 'is_mandatory' => '0'])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('Catatan baru', $release->fresh()->changelog);
        $this->assertFalse($release->fresh()->is_mandatory);

        $this->deleteJson("/api/admin/mobile-app/releases/{$release->id}")->assertOk()->assertJsonPath('type', 'success');
        $this->assertModelMissing($release);
        Storage::disk(MobileAppRelease::DISK)->assertMissing($release->file_path);
    }

    public function test_mobile_app_page_hides_release_management_without_permission(): void
    {
        $staff = User::factory()->create();
        $staff->givePermissionTo('mobile.access');

        $page = $this->actingAs($staff)->getJson('/api/admin/mobile-app')->assertOk()->json();
        $this->assertFalse($page['can']['releases']);
        $this->assertNull($page['urls']['create']);
        $this->getJson('/api/admin/mobile-app/releases/form')->assertForbidden();

        $other = User::factory()->create();
        $this->actingAs($other)->getJson('/api/admin/mobile-app')->assertForbidden();
    }
}
