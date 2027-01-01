<?php

namespace Tests\Feature;

use App\Models\MarketplaceSyncLog;
use App\Models\SalesOrder;
use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Akses toko per user (form User > Akses Toko): user yang dibatasi ke toko
 * tertentu hanya melihat toko & pesanan toko itu, di samping batas gudang.
 */
class ShopUserAccessTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Warehouse $surabaya;

    private Warehouse $jakarta;

    private ShopeeShop $shopeeA;

    private ShopeeShop $shopeeB;

    private TiktokShop $tiktokA;

    private ShopeeShop $shopeeJkt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->surabaya = Warehouse::create(['code' => 'SBY01', 'name' => 'Gudang Surabaya', 'is_active' => true]);
        $this->jakarta = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);

        $this->shopeeA = $this->shopee(1001, 'Shopee Toko A', $this->surabaya);
        $this->shopeeB = $this->shopee(1002, 'Shopee Toko B', $this->surabaya);
        $this->tiktokA = $this->tiktok('7001', 'TikTok Toko A', $this->surabaya);
        $this->shopeeJkt = $this->shopee(1003, 'Shopee Toko Jakarta', $this->jakarta);
    }

    private function shopee(int $id, string $name, Warehouse $warehouse): ShopeeShop
    {
        return ShopeeShop::create([
            'environment' => 'live', 'shop_id' => $id, 'shop_name' => $name, 'warehouse_id' => $warehouse->id, 'is_active' => true,
            'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh', 'access_token_expires_at' => now()->addHours(3),
            'connected_at' => now(), 'last_synced_at' => now(),
        ]);
    }

    private function tiktok(string $id, string $name, Warehouse $warehouse): TiktokShop
    {
        return TiktokShop::create([
            'shop_id' => $id, 'shop_cipher' => 'cipher-'.$id, 'shop_name' => $name, 'region' => 'ID', 'is_active' => true,
            'warehouse_id' => $warehouse->id, 'status' => 'connected', 'access_token' => 'akses', 'refresh_token' => 'refresh',
            'access_token_expires_at' => now()->addDays(5), 'connected_at' => now(), 'last_synced_at' => now(),
        ]);
    }

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    /** Admin semua gudang, tapi hanya toko Shopee A dan TikTok A. */
    private function shopAUser(): User
    {
        // Username eksplisit: username acak Faker bisa memakai titik yang ditolak validasi.
        $user = User::factory()->create(['username' => 'admin_toko_a'])->assignRole('Admin');
        $user->syncShopAccess(false, ["shopee-{$this->shopeeA->id}", "tiktok-{$this->tiktokA->id}"]);

        return $user->fresh();
    }

    private function order(ShopeeShop $shop, string $ref): SalesOrder
    {
        return SalesOrder::create([
            'number' => SalesOrder::nextNumber(), 'status' => 'draft', 'warehouse_id' => $shop->warehouse_id,
            'order_date' => now()->toDateString(), 'customer_name' => 'Pembeli '.$ref, 'shopee_shop_id' => $shop->id,
            'external_number' => $ref, 'channel_name' => $shop->channelName(),
        ]);
    }

    public function test_existing_and_new_users_default_to_all_shops(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->fresh()->all_shops);
        $this->assertNull($user->accessibleShopIds());
        $this->assertTrue($this->superAdmin()->hasAllShops());
    }

    /** Kode baru sudah terpasang tapi migrasi akses toko belum dijalankan: dashboard tetap bisa dibuka. */
    public function test_login_still_works_before_shop_access_migration_runs(): void
    {
        $admin = User::factory()->create(['username' => 'admin_lama'])->assignRole('Admin');

        Schema::dropIfExists('user_shops');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('all_shops'));

        $this->actingAs($admin->fresh());

        $this->get('/dashboard')->assertOk();
        $this->get('/marketplace/shops')->assertOk()->assertSee('Shopee Toko A')->assertSee('Shopee Toko Jakarta');
    }

    public function test_limited_user_only_sees_assigned_shops(): void
    {
        $this->actingAs($this->shopAUser());

        $this->get('/marketplace/shops')->assertOk()
            ->assertSee('Shopee Toko A')->assertSee('TikTok Toko A')
            ->assertDontSee('Shopee Toko B')->assertDontSee('Shopee Toko Jakarta');

        $this->assertSame([$this->shopeeA->id], ShopeeShop::pluck('id')->all());
        $this->assertSame([$this->tiktokA->id], TiktokShop::pluck('id')->all());

        $this->get("/shopee/shops/{$this->shopeeB->id}/mappings")->assertNotFound();
        $this->get("/shopee/shops/{$this->shopeeA->id}/mappings")->assertOk();
    }

    public function test_limited_user_only_sees_orders_of_assigned_shops(): void
    {
        $own = $this->order($this->shopeeA, 'A-ORDER-1');
        $other = $this->order($this->shopeeB, 'B-ORDER-1');
        $manual = SalesOrder::create(['number' => SalesOrder::nextNumber(), 'status' => 'draft', 'warehouse_id' => $this->surabaya->id, 'order_date' => now()->toDateString(), 'customer_name' => 'Pembeli Manual']);

        $this->actingAs($this->shopAUser());

        $this->get('/sales/orders')->assertOk()->assertSee($own->number)->assertSee($manual->number)->assertDontSee($other->number);
        $this->get("/sales/orders/{$own->id}")->assertOk();
        $this->get("/sales/orders/{$other->id}")->assertNotFound();
    }

    public function test_shop_access_is_combined_with_warehouse_access(): void
    {
        // Ditugaskan toko Jakarta, tapi hanya punya akses gudang Surabaya: toko Jakarta tetap tidak terlihat.
        $user = User::factory()->create()->assignRole('Admin');
        $user->syncWarehouseAccess(false, [$this->surabaya->id]);
        $user->syncShopAccess(false, ["shopee-{$this->shopeeA->id}", "shopee-{$this->shopeeJkt->id}"]);

        $this->actingAs($user->fresh());

        $this->assertSame([$this->shopeeA->id], ShopeeShop::pluck('id')->all());
        $this->get('/marketplace/shops')->assertOk()->assertSee('Shopee Toko A')->assertDontSee('Shopee Toko Jakarta')->assertDontSee('Shopee Toko B');
    }

    public function test_sync_logs_follow_shop_access_and_failed_jobs_need_full_access(): void
    {
        foreach ([[$this->shopeeA, 'A'], [$this->shopeeB, 'B']] as [$shop, $code]) {
            MarketplaceSyncLog::create([
                'platform' => 'shopee', 'shop_ref' => $shop->id, 'shop_name' => $shop->shop_name, 'part' => 'orders', 'trigger' => 'manual',
                'status' => 'failed', 'error' => "Gagal-{$code}", 'started_at' => now(), 'duration_ms' => 10,
            ]);
        }

        $this->actingAs($this->shopAUser());

        $this->get('/marketplace/sync-logs')->assertOk()->assertSee('Gagal-A')->assertDontSee('Gagal-B')->assertDontSee('Job Gagal');
        $this->get('/marketplace/sync-logs?tab=jobs')->assertOk()->assertDontSee('Job Gagal');

        $this->actingAs($this->superAdmin())->get('/marketplace/sync-logs')->assertOk()->assertSee('Gagal-A')->assertSee('Gagal-B');
    }

    public function test_super_admin_can_assign_shops_in_user_form(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get('/admin/users/create')->assertOk()->assertSee('Akses Toko')->assertSee('Shopee Toko A')->assertSee('TikTok Toko A');

        $this->post('/admin/users', [
            'name' => 'Budi', 'username' => 'budi', 'email' => 'budi@contoh.id',
            'password' => 'Rahasia123', 'password_confirmation' => 'Rahasia123', 'is_active' => '1',
            'all_warehouses' => '1',
            'all_shops' => '0', 'shops' => ["shopee-{$this->shopeeA->id}", "tiktok-{$this->tiktokA->id}"],
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/users');

        $budi = User::where('username', 'budi')->first();
        $this->assertFalse($budi->all_shops);
        $this->assertSame(['shopee' => [$this->shopeeA->id], 'tiktok' => [$this->tiktokA->id]], $budi->accessibleShopIds());
        $this->assertSame(['Shopee · Shopee Toko A', 'TikTok · TikTok Toko A'], $budi->shopLabels());

        $this->get('/admin/users')->assertOk()->assertSee('Shopee Toko A')->assertSee('Semua toko');

        // Kembali ke semua toko menghapus daftar toko.
        $this->put("/admin/users/{$budi->id}", [
            'name' => 'Budi', 'username' => 'budi', 'email' => 'budi@contoh.id', 'is_active' => '1',
            'all_warehouses' => '1', 'all_shops' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($budi->fresh()->all_shops);
        $this->assertSame([], $budi->fresh()->shopKeys());
    }

    public function test_limited_admin_cannot_grant_shops_beyond_their_own(): void
    {
        $admin = $this->shopAUser()->givePermissionTo('users.create');
        $this->actingAs($admin->fresh());

        $payload = [
            'name' => 'Budi', 'username' => 'budi', 'email' => 'budi@contoh.id',
            'password' => 'Rahasia123', 'password_confirmation' => 'Rahasia123', 'is_active' => '1', 'all_warehouses' => '1',
        ];

        $this->post('/admin/users', [...$payload, 'all_shops' => '1'])->assertSessionHasErrors('all_shops');
        $this->post('/admin/users', [...$payload, 'all_shops' => '0', 'shops' => ["shopee-{$this->shopeeB->id}"]])->assertSessionHasErrors('shops.0');
        $this->post('/admin/users', [...$payload, 'all_shops' => '0', 'shops' => ["shopee-{$this->shopeeA->id}"]])->assertSessionHasNoErrors();

        // Tanpa isian akses toko, user baru mewarisi toko pembuatnya.
        $this->post('/admin/users', [...$payload, 'username' => 'cici', 'email' => 'cici@contoh.id'])->assertSessionHasNoErrors();
        $this->assertSame(["shopee-{$this->shopeeA->id}", "tiktok-{$this->tiktokA->id}"], User::where('username', 'cici')->first()->shopKeys());

        // Tidak bisa mengelola user yang aksesnya lebih luas.
        $wider = User::factory()->create()->assignRole('Staff Gudang');
        $this->get("/admin/users/{$wider->id}/edit")->assertForbidden();
    }

    public function test_editing_own_account_keeps_shop_access(): void
    {
        $user = $this->shopAUser()->givePermissionTo('users.edit');
        $this->actingAs($user->fresh());

        $this->put("/admin/users/{$user->id}", [
            'name' => 'Nama Baru', 'username' => $user->username, 'email' => $user->email,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->all_shops);
        $this->assertSame(["shopee-{$this->shopeeA->id}", "tiktok-{$this->tiktokA->id}"], $user->fresh()->shopKeys());
    }
}
