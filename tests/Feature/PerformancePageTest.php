<?php

namespace Tests\Feature;

use App\Http\Middleware\RecordRequestTiming;
use App\Models\PageTimingStat;
use App\Models\SlowRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PerformancePageTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    public function test_logged_in_page_views_are_aggregated_per_route_per_day(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get('/dashboard')->assertOk();
        $this->get('/dashboard')->assertOk();
        $this->get('/settings')->assertOk();

        $dashboard = PageTimingStat::where('route', 'dashboard')->where('day', today()->toDateString())->first();
        $this->assertNotNull($dashboard);
        $this->assertSame(2, $dashboard->hits);
        $this->assertGreaterThan(0, $dashboard->total_queries, 'jumlah query ikut dihitung');
        $this->assertGreaterThanOrEqual($dashboard->max_ms, $dashboard->total_ms);
        $this->assertSame(1, PageTimingStat::where('route', 'settings')->value('hits'));
        $this->assertSame(0, SlowRequest::count(), 'halaman uji tidak melewati batas lambat');
    }

    public function test_requests_over_the_threshold_are_stored_with_their_url(): void
    {
        config(['performance.slow_ms' => 0]);
        $this->actingAs($this->superAdmin());

        $this->get('/settings?days=7')->assertOk();

        $slow = SlowRequest::first();
        $this->assertNotNull($slow);
        $this->assertSame('settings', $slow->route);
        $this->assertSame('GET', $slow->method);
        $this->assertStringEndsWith('/settings?days=7', $slow->url);
        $this->assertSame($this->superAdmin()->id, $slow->user_id);
        $this->assertSame(1, PageTimingStat::where('route', 'settings')->value('slow_hits'));
    }

    public function test_free_text_search_values_are_redacted_in_slow_request_urls(): void
    {
        config(['performance.slow_ms' => 0]);
        $this->actingAs($this->superAdmin());

        $this->get('/sales/orders?status=packed&search=0812345678&per_page=50')->assertOk();

        $url = SlowRequest::where('route', 'sales.orders.index')->value('url');
        $this->assertStringContainsString('status=packed', $url);
        $this->assertStringContainsString('per_page=50', $url);
        $this->assertStringContainsString('search=%2A%2A%2A', $url);
        $this->assertStringNotContainsString('0812345678', $url);
    }

    public function test_terminate_without_handle_records_nothing(): void
    {
        // Pipeline diputus sebelum middleware ini (mis. token CSRF kedaluwarsa → 419):
        // Laravel tetap memanggil terminate(), yang tidak boleh mencatat durasi palsu.
        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $this->superAdmin());
        $request->setRouteResolver(fn () => app('router')->getRoutes()->getByName('dashboard'));

        app(RecordRequestTiming::class)->terminate($request, response('', 419));

        $this->assertSame(0, PageTimingStat::count());
        $this->assertSame(0, SlowRequest::count());
    }

    public function test_guests_excluded_routes_and_disabled_setting_are_not_recorded(): void
    {
        $this->get('/login')->assertOk();
        $this->assertSame(0, PageTimingStat::count());

        $this->actingAs($this->superAdmin());
        $this->post('/notifications/read')->assertStatus(302);
        $this->assertSame(0, PageTimingStat::where('route', 'notifications.read')->count());

        config(['performance.enabled' => false]);
        $this->get('/dashboard')->assertOk();
        $this->assertSame(0, PageTimingStat::where('route', 'dashboard')->count());
    }

    public function test_performance_page_lists_routes_and_slow_requests_for_authorised_users_only(): void
    {
        PageTimingStat::create(['day' => today(), 'route' => 'sales.orders.index', 'hits' => 4, 'slow_hits' => 1, 'total_ms' => 4000, 'max_ms' => 2500, 'total_db_ms' => 1200, 'total_queries' => 80]);
        PageTimingStat::create(['day' => today()->subDays(10), 'route' => 'inventory.stocks.index', 'hits' => 1, 'total_ms' => 100, 'max_ms' => 100]);
        SlowRequest::create(['route' => 'sales.orders.index', 'method' => 'GET', 'url' => 'http://optima.test/sales/orders?status=packed', 'duration_ms' => 2500, 'db_ms' => 900, 'query_count' => 120, 'memory_mb' => 48, 'status_code' => 200, 'user_id' => $this->superAdmin()->id, 'created_at' => now()]);

        $this->actingAs($this->superAdmin())->get('/settings')->assertOk()->assertSee('Performa Halaman');

        $page = $this->get('/admin/performance');
        $page->assertOk()
            ->assertSee('sales.orders.index')
            ->assertSee('1.000 ms')
            ->assertSee('2.500 ms')
            ->assertSee('/sales/orders?status=packed')
            ->assertDontSee('inventory.stocks.index');

        $this->get('/admin/performance?days=30')->assertOk()->assertSee('inventory.stocks.index');
        $this->get('/admin/performance?route=inventory')->assertOk()->assertDontSee('sales.orders.index');

        $staff = User::factory()->create();
        $staff->assignRole(Role::findByName('Staff Gudang'));
        $this->actingAs($staff)->get('/admin/performance')->assertForbidden();
        $this->get('/settings')->assertOk()->assertDontSee('Performa Halaman');
    }

    public function test_old_records_are_pruned(): void
    {
        SlowRequest::create(['route' => 'dashboard', 'method' => 'GET', 'url' => 'http://optima.test/dashboard', 'duration_ms' => 900, 'created_at' => now()->subDays(31)]);
        SlowRequest::create(['route' => 'dashboard', 'method' => 'GET', 'url' => 'http://optima.test/dashboard', 'duration_ms' => 900, 'created_at' => now()->subDays(2)]);
        PageTimingStat::create(['day' => today()->subDays(61), 'route' => 'dashboard', 'hits' => 1]);
        PageTimingStat::create(['day' => today()->subDays(5), 'route' => 'dashboard', 'hits' => 1]);

        $this->artisan('model:prune', ['--model' => [SlowRequest::class, PageTimingStat::class]])->assertSuccessful();

        $this->assertSame(1, SlowRequest::count());
        $this->assertSame(1, PageTimingStat::count());
    }
}
