<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fondasi API untuk frontend Next.js: cookie sesi yang sama (Sanctum SPA),
 * /api/me dan /api/dashboard.
 */
class ApiFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    public function test_api_requires_login_and_answers_json(): void
    {
        $this->getJson('/api/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
        $this->getJson('/api/dashboard')->assertUnauthorized();
        // Tanpa header Accept pun tetap JSON 401, bukan redirect ke halaman login.
        $this->get('/api/me')->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
    }

    public function test_me_returns_profile_permissions_navigation_and_links(): void
    {
        $response = $this->actingAs($this->superAdmin())->getJson('/api/me')->assertOk();

        $response->assertJsonPath('user.username', 'superadmin')
            ->assertJsonPath('user.is_super_admin', true)
            ->assertJsonPath('app.name', config('app.name'))
            ->assertJsonPath('links.logout', route('logout'));

        $this->assertContains('sales.view', $response->json('permissions'));
        $this->assertContains('performance.view', $response->json('permissions'), 'Super Admin mendapat semua permission dari config');

        $nav = collect($response->json('navigation'));
        $this->assertSame('Dashboard', $nav->first()['label']);
        $this->assertSame(route('dashboard'), $nav->first()['url'], 'tanpa NEXT_FRONTEND menu tetap ke Blade');
        $this->assertFalse($nav->first()['app']);
        $group = $nav->firstWhere('key', 'penjualan');
        $this->assertSame(route('sales.orders.index'), $group['items'][0]['url']);
    }

    public function test_me_only_lists_permissions_and_menus_the_user_has(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('Staff Gudang');

        $response = $this->actingAs($staff)->getJson('/api/me')->assertOk();

        $this->assertContains('sales.fulfill', $response->json('permissions'));
        $this->assertNotContains('users.view', $response->json('permissions'));
        $this->assertNull(collect($response->json('navigation'))->firstWhere('key', 'marketplace'));
    }

    public function test_dashboard_api_mirrors_blade_panels_and_permissions(): void
    {
        $response = $this->actingAs($this->superAdmin())->getJson('/api/dashboard')->assertOk();

        $response->assertJsonStructure([
            'date', 'user_name', 'warehouses', 'cards', 'orders' => ['url', 'statuses'],
            'resi' => ['from', 'to', 'days', 'rows', 'day_totals', 'total'], 'chart' => ['days', 'in', 'out'],
            'low_stock' => ['count', 'rows'], 'receipts' => ['today'], 'activities',
        ]);
        $this->assertCount(14, $response->json('chart.days'));
        $this->assertSame(7, count($response->json('orders.statuses')));

        $staff = User::factory()->create();
        $staff->assignRole('Staff Gudang');
        $limited = $this->actingAs($staff)->getJson('/api/dashboard')->assertOk();
        $this->assertNull($limited->json('activities'), 'tanpa activity.view panel aktivitas kosong');
        $this->assertNotNull($limited->json('orders'));

        $nobody = User::factory()->create();
        $empty = $this->actingAs($nobody)->getJson('/api/dashboard')->assertOk();
        $this->assertSame([], $empty->json('cards'));
        $this->assertNull($empty->json('orders'));
    }

    public function test_dashboard_api_warehouse_filter_is_reflected_in_links(): void
    {
        $warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);
        $response = $this->actingAs($this->superAdmin())->getJson('/api/dashboard?warehouse='.$warehouse->id)->assertOk();

        $this->assertSame($warehouse->id, $response->json('warehouse_id'));
        $this->assertStringContainsString('warehouse='.$warehouse->id, $response->json('orders.url'));
    }

    public function test_frontend_flag_switches_menu_and_api_links_to_next(): void
    {
        config(['frontend.enabled' => true, 'frontend.pages' => ['dashboard' => '']]);
        $this->actingAs($this->superAdmin());

        $this->get('/dashboard')->assertOk()->assertSee('data-testid="next-dashboard-link"', false)->assertSee('href="/app"', false);

        $nav = collect($this->getJson('/api/me')->json('navigation'));
        $this->assertSame('/app', $nav->first()['url']);
        $this->assertTrue($nav->first()['app']);
    }

    public function test_blade_dashboard_has_no_next_link_when_frontend_disabled(): void
    {
        $this->actingAs($this->superAdmin())->get('/dashboard')->assertOk()->assertDontSee('next-dashboard-link');
    }

    public function test_login_page_accepts_local_redirect_target_only(): void
    {
        $this->get('/login?redirect=/app/pesanan')->assertOk();
        $this->post('/login', ['login' => 'superadmin', 'password' => 'password'])->assertRedirect('/app/pesanan');

        $this->post('/logout');
        $this->get('/login?redirect=//evil.example/x')->assertOk();
        $this->post('/login', ['login' => 'superadmin', 'password' => 'password'])->assertRedirect('/dashboard');
    }

    public function test_inactive_user_gets_json_401_from_api_and_chart_marks_today(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        $this->assertTrue($this->getJson('/api/dashboard')->json('chart.days')[13]['today']);
        $this->getJson('/api/session')->assertOk()->assertJson(['ok' => true]);

        $user->forceFill(['is_active' => false])->save();

        $this->getJson('/api/me')->assertStatus(401)->assertJsonStructure(['message']);
        $this->withHeader('Referer', config('app.url').'/app')->getJson('/api/me')->assertStatus(401)->assertJsonStructure(['message']);
    }
}
