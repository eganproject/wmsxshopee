<?php

namespace Tests\Feature;

use App\Models\PageTimingStat;
use App\Models\SlowRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** API Pengaturan untuk frontend Next.js (fase 4c-1): hub Pengaturan, Profil, Log Aktivitas, Performa, Backup. */
class ApiAdminTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/backups-api-'.getmypid());
        File::deleteDirectory($this->dir);
        config(['backup.path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    private function enableNext(): void
    {
        config(['frontend.enabled' => true, 'frontend.pages' => [
            'settings' => '/pengaturan', 'profile.edit' => '/pengaturan/profil', 'admin.activity.index' => '/pengaturan/aktivitas',
            'admin.performance.index' => '/pengaturan/performa', 'admin.backups.index' => '/pengaturan/backup', 'marketplace.settings' => '/pengaturan/marketplace',
            'master.suppliers.edit' => '/master/supplier/{supplier}/edit',
        ]]);
    }

    public function test_settings_hub_lists_groups_the_user_may_open_with_next_urls(): void
    {
        $this->enableNext();
        $res = $this->actingAs($this->superAdmin())->getJson('/api/settings')->assertOk()->json();
        $items = collect($res['groups'])->flatMap(fn ($g) => $g['items']);
        $this->assertSame(['Akun', 'Pengguna & Akses', 'Integrasi', 'Sistem'], collect($res['groups'])->pluck('heading')->all());
        $this->assertSame('/app/pengaturan/profil', $items->firstWhere('route', 'profile.edit')['url']);
        $this->assertSame('/app/pengaturan/aktivitas', $items->firstWhere('route', 'admin.activity.index')['url']);
        $this->assertSame(route('admin.users.index'), $items->firstWhere('route', 'admin.users.index')['url'], 'halaman yang belum pindah tetap ke Blade');

        // /api/me ikut memakai URL Next untuk menu pengaturan dan tautan profil/pengaturan.
        $me = $this->getJson('/api/me')->assertOk()->json();
        $this->assertSame('/app/pengaturan', $me['links']['settings']);
        $this->assertSame('/app/pengaturan/profil', $me['links']['profile']);
        $this->assertSame('/app/pengaturan/marketplace', collect($me['settings_menu'])->flatMap(fn ($g) => $g['items'])->firstWhere('route', 'marketplace.settings')['url']);

        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole('Staff Gudang');
        $groups = $this->actingAs($staff)->getJson('/api/settings')->assertOk()->json('groups');
        $this->assertSame(['Akun', 'Sistem'], collect($groups)->pluck('heading')->all()); // Sistem: Aplikasi Android (mobile.access)
        $this->assertSame(['profile.edit', 'mobile.app'], collect($groups)->flatMap(fn ($g) => $g['items'])->pluck('route')->all());
    }

    public function test_profile_shows_account_and_updates_profile_and_password(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $res = $this->getJson('/api/profile')->assertOk()->json();
        $this->assertSame('superadmin', $res['user']['username']);
        $this->assertContains('Super Admin', $res['user']['roles']);
        $this->assertSame('/api/profile', $res['urls']['update']);

        $this->putJson('/api/profile', ['name' => '', 'email' => 'bukan-email'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email']);
        $this->putJson('/api/profile', ['name' => 'Admin Baru', 'email' => $admin->email, 'phone' => '0812'])->assertOk()->assertJsonPath('type', 'success');
        $this->assertSame('Admin Baru', $admin->fresh()->name);
        $this->assertSame('0812', $admin->fresh()->phone);

        $this->putJson('/api/profile/password', ['current_password' => 'salah', 'password' => 'RahasiaBaru123', 'password_confirmation' => 'RahasiaBaru123'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/profile/password', ['current_password' => 'password', 'password' => 'RahasiaBaru123', 'password_confirmation' => 'beda'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/password', ['current_password' => 'password', 'password' => 'RahasiaBaru123', 'password_confirmation' => 'RahasiaBaru123'])
            ->assertOk()->assertJsonPath('message', 'Password berhasil diubah.');
        $this->assertTrue(password_verify('RahasiaBaru123', $admin->fresh()->password));
    }

    public function test_activity_log_rows_filters_and_subject_links(): void
    {
        $this->enableNext();
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $supplier = Supplier::create(['code' => 'SUP01', 'name' => 'CV Sumber', 'is_active' => true]);
        $supplier->update(['name' => 'CV Sumber Jaya']);

        $res = $this->getJson('/api/admin/activity?module=suppliers&user='.$admin->id)->assertOk()->json();
        $this->assertSame(2, $res['pagination']['total']);
        $this->assertSame('Diubah', $res['rows'][0]['event_label']);
        $this->assertSame('Master Supplier', $res['rows'][0]['module']);
        $this->assertSame('/app/master/supplier/'.$supplier->id.'/edit', $res['rows'][0]['url']);
        $this->assertSame([['field' => 'Nama', 'old' => 'CV Sumber', 'new' => 'CV Sumber Jaya']], $res['rows'][0]['changes']);
        $this->assertSame('Dibuat', $res['rows'][1]['event_label']);
        $this->assertTrue($res['filtered']);
        $this->assertContains(['value' => 'auth', 'label' => 'Login & Sesi'], $res['modules']);
        $this->assertContains(['value' => 'updated', 'label' => 'Diubah'], $res['events']);
        $this->assertContains((string) $admin->id, collect($res['users'])->pluck('value')->all());

        $this->assertSame(0, $this->getJson('/api/admin/activity?module=auth&search=SUP01')->json('pagination.total'));
        $this->assertSame(0, $this->getJson('/api/admin/activity?from='.now()->addDay()->toDateString())->json('pagination.total'));
        $this->assertSame(1, $this->getJson('/api/admin/activity?search=SUP01&event=created')->json('pagination.total'));
        $this->getJson('/api/admin/activity?from=bukan-tanggal')->assertUnprocessable();

        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole('Staff Gudang');
        $this->actingAs($staff)->getJson('/api/admin/activity')->assertForbidden();
    }

    public function test_performance_summary_stats_and_slow_requests(): void
    {
        config(['performance.enabled' => false]); // request tes ini sendiri jangan ikut tercatat
        PageTimingStat::create(['day' => today(), 'route' => 'sales.orders.index', 'hits' => 4, 'slow_hits' => 1, 'total_ms' => 4000, 'max_ms' => 2500, 'total_db_ms' => 1200, 'total_queries' => 80]);
        PageTimingStat::create(['day' => today()->subDays(10), 'route' => 'inventory.stocks.index', 'hits' => 1, 'total_ms' => 100, 'max_ms' => 100]);
        SlowRequest::create(['route' => 'sales.orders.index', 'method' => 'GET', 'url' => 'http://optima.test/sales/orders?status=packed', 'duration_ms' => 2500, 'db_ms' => 900, 'query_count' => 120, 'memory_mb' => 48, 'status_code' => 200, 'user_id' => $this->superAdmin()->id, 'created_at' => now()]);

        $res = $this->actingAs($this->superAdmin())->getJson('/api/admin/performance')->assertOk()->json();
        $this->assertSame(7, $res['days']);
        $this->assertSame([7, 30, 60], $res['periods']);
        $this->assertSame('total', $res['sort']);
        $this->assertSame(4, $res['summary']['hits']);
        $this->assertSame(1000, $res['summary']['avg_ms']);
        $this->assertSame(1, $res['summary']['slow_hits']);
        $this->assertCount(1, $res['stats']);
        $this->assertSame('sales.orders.index', $res['stats'][0]['route']);
        $this->assertSame('sales/orders', $res['stats'][0]['uri']);
        $this->assertSame(20, $res['stats'][0]['avg_queries']);
        $this->assertSame(1, $res['slow_pagination']['total']);
        $this->assertSame('http://optima.test/sales/orders?status=packed', $res['slow'][0]['url']);
        $this->assertSame('Super Admin', $res['slow'][0]['user']);
        $this->assertSame(['total', 'avg', 'max', 'hits', 'slow'], collect($res['sorts'])->pluck('value')->all());

        $this->assertCount(2, $this->getJson('/api/admin/performance?days=30&sort=hits')->assertOk()->json('stats'));
        $this->assertSame('inventory.stocks.index', $this->getJson('/api/admin/performance?days=30&route=inventory')->json('stats.0.route'));
        $this->assertSame(7, $this->getJson('/api/admin/performance?days=99')->json('days'));

        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole('Staff Gudang');
        $this->actingAs($staff)->getJson('/api/admin/performance')->assertForbidden();
    }

    public function test_backups_list_create_and_delete(): void
    {
        $this->actingAs($this->superAdmin());

        $res = $this->getJson('/api/admin/backups')->assertOk()->json();
        $this->assertSame([], $res['rows']);
        $this->assertNull($res['offsite']);
        $this->assertSame(14, $res['keep_days']);
        $this->assertTrue($res['can']['create']);
        $this->assertTrue($res['can']['delete']);

        $this->postJson('/api/admin/backups')->assertOk()->assertJsonPath('type', 'success');
        $name = app(DatabaseBackup::class)->all()->sole()['name'];
        $res = $this->getJson('/api/admin/backups')->assertOk()->json();
        $this->assertSame($name, $res['rows'][0]['name']);
        $this->assertSame(route('admin.backups.download', $name), $res['rows'][0]['download_url']);
        $this->assertSame('/api/admin/backups/'.$name, $res['rows'][0]['destroy_url']);

        $this->deleteJson('/api/admin/backups/..%2F..%2F.env')->assertNotFound();
        $this->deleteJson('/api/admin/backups/tidak-ada.sql.gz')->assertNotFound();
        $this->deleteJson('/api/admin/backups/'.$name)->assertOk()->assertJsonPath('message', "Backup {$name} dihapus.");
        $this->assertCount(0, app(DatabaseBackup::class)->all());

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('backups.view');
        $this->actingAs($viewer);
        $this->assertFalse($this->getJson('/api/admin/backups')->assertOk()->json('can.create'));
        $this->postJson('/api/admin/backups')->assertForbidden();
        $this->deleteJson('/api/admin/backups/apa-saja.sql.gz')->assertForbidden();
        $this->actingAs(User::factory()->create(['is_active' => true]))->getJson('/api/admin/backups')->assertForbidden();
    }
}
