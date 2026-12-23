<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** API Manajemen User & Role untuk frontend Next.js (fase 4c-2). */
class ApiAdminUsersTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('username', 'superadmin')->first();
    }

    private function adminUser(): User
    {
        return User::factory()->create()->assignRole('Admin');
    }

    private function enableNext(): void
    {
        config(['frontend.enabled' => true, 'frontend.pages' => [
            'admin.users.index' => '/pengaturan/pengguna', 'admin.users.create' => '/pengaturan/pengguna/baru', 'admin.users.edit' => '/pengaturan/pengguna/{user}/edit',
            'admin.roles.index' => '/pengaturan/role', 'admin.roles.create' => '/pengaturan/role/baru', 'admin.roles.edit' => '/pengaturan/role/{role}/edit',
        ]]);
    }

    public function test_user_list_marks_self_and_manageability_and_filters(): void
    {
        $this->enableNext();
        $admin = $this->adminUser();
        $staff = User::factory()->create(['name' => 'Zed Staff'])->assignRole('Staff Gudang');

        $res = $this->actingAs($admin)->getJson('/api/admin/users')->assertOk()->json();
        $rows = collect($res['rows']);
        $this->assertTrue($rows->firstWhere('id', $admin->id)['is_self']);
        $this->assertFalse($rows->firstWhere('id', $this->superAdmin()->id)['manageable'], 'Admin tidak bisa mengelola Super Admin');
        $this->assertTrue($rows->firstWhere('id', $staff->id)['manageable']);
        $this->assertSame('/app/pengaturan/pengguna/'.$staff->id.'/edit', $rows->firstWhere('id', $staff->id)['edit_url']);
        $this->assertSame(['Staff Gudang'], $rows->firstWhere('id', $staff->id)['roles']);
        $this->assertContains('Admin', collect($res['roles'])->pluck('value')->all());

        $filtered = $this->getJson('/api/admin/users?role=Staff+Gudang&search=Zed')->assertOk()->json();
        $this->assertSame([$staff->id], collect($filtered['rows'])->pluck('id')->all());
        $this->assertTrue($filtered['filtered']);
    }

    public function test_user_form_lists_assignable_roles_grantable_permissions_and_access_options(): void
    {
        $this->enableNext();
        $admin = $this->adminUser();

        $res = $this->actingAs($admin)->getJson('/api/admin/users/form')->assertOk()->json();
        $this->assertNull($res['record']['id']);
        $this->assertTrue($res['record']['is_active']);
        $this->assertNotContains('Super Admin', collect($res['roles'])->pluck('name')->all());
        $this->assertNotEmpty($res['permission_groups']);
        $this->assertSame('/api/admin/users', $res['urls']['submit']);
        $this->assertSame('/app/pengaturan/pengguna', $res['urls']['back']);
        $this->assertIsArray($res['warehouses']);

        $this->getJson('/api/admin/users/'.$this->superAdmin()->id.'/form')->assertForbidden();

        $self = $this->getJson("/api/admin/users/{$admin->id}/form")->assertOk()->json();
        $this->assertTrue($self['is_self']);
        $this->assertSame("/api/admin/users/{$admin->id}", $self['urls']['submit']);
    }

    public function test_create_user_via_api_with_role_and_direct_permission(): void
    {
        $this->enableNext();
        $staffRole = Role::findByName('Staff Gudang');
        $warehouse = Warehouse::create(['code' => 'JKT01', 'name' => 'Gudang Jakarta', 'is_active' => true]);

        $res = $this->actingAs($this->superAdmin())->postJson('/api/admin/users', [
            'name' => 'Siti Aminah', 'username' => 'siti', 'email' => 'siti@example.com',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'is_active' => '1',
            'roles' => [$staffRole->id], 'permissions' => ['users.view'],
            'all_warehouses' => '0', 'warehouses' => [$warehouse->id], 'all_shops' => '1',
        ])->assertOk()->json();

        $this->assertSame('success', $res['type']);
        $this->assertSame('/app/pengaturan/pengguna', $res['redirect']);
        $siti = User::where('username', 'siti')->first();
        $this->assertTrue($siti->hasRole('Staff Gudang'));
        $this->assertTrue($siti->can('users.view'));
        $this->assertSame([$warehouse->id], $siti->accessibleWarehouseIds());

        // Validasi 422 per kolom, sama seperti Blade.
        $this->postJson('/api/admin/users', ['name' => '', 'username' => 'siti', 'email' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'username', 'email', 'password']);
    }

    public function test_admin_cannot_grant_permission_or_role_they_lack_via_api(): void
    {
        $admin = $this->adminUser();
        $superRole = Role::findByName('Super Admin');

        $this->actingAs($admin)->postJson('/api/admin/users', [
            'name' => 'Coba', 'username' => 'coba', 'email' => 'coba@example.com',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
            'roles' => [$superRole->id], 'permissions' => ['roles.delete'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['roles.0']);
    }

    public function test_update_self_keeps_status_and_roles_and_toggle_delete_rules(): void
    {
        $admin = $this->superAdmin();
        $other = User::factory()->create();

        $this->actingAs($admin)->putJson("/api/admin/users/{$admin->id}", [
            'name' => 'Super Admin Baru', 'username' => 'superadmin', 'email' => $admin->email, 'is_active' => '0', 'roles' => [],
        ])->assertOk()->assertJsonPath('type', 'success');
        $admin->refresh();
        $this->assertSame('Super Admin Baru', $admin->name);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->isSuperAdmin());

        $this->patchJson("/api/admin/users/{$admin->id}/status")->assertForbidden();
        $this->deleteJson("/api/admin/users/{$admin->id}")->assertForbidden();

        $this->patchJson("/api/admin/users/{$other->id}/status")->assertOk()->assertJsonPath('type', 'success');
        $this->assertFalse($other->fresh()->is_active);
        $this->deleteJson("/api/admin/users/{$other->id}")->assertOk()->assertJsonPath('type', 'success');
        $this->assertModelMissing($other);
    }

    public function test_role_list_form_and_crud_via_api(): void
    {
        $this->enableNext();
        $this->actingAs($this->superAdmin());

        $list = $this->getJson('/api/admin/roles')->assertOk()->json();
        $super = collect($list['rows'])->firstWhere('name', 'Super Admin');
        $this->assertTrue($super['is_super_admin']);
        $this->assertSame('/app/pengaturan/pengguna?role=Super+Admin', $super['users_url']);
        $this->assertGreaterThan(0, $list['total_permissions']);

        $form = $this->getJson('/api/admin/roles/form')->assertOk()->json();
        $this->assertNull($form['record']['id']);
        $this->assertNotEmpty($form['permission_groups']);

        $this->getJson("/api/admin/roles/{$super['id']}/form")->assertOk()->assertJsonPath('locked', true)->assertJsonPath('redirect', '/app/pengaturan/role');

        $created = $this->postJson('/api/admin/roles', ['name' => 'Staff Packing', 'permissions' => ['sales.view', 'sales.fulfill']])->assertOk()->json();
        $this->assertSame('/app/pengaturan/role', $created['redirect']);
        auth()->shouldUse('web'); // request API memindahkan guard default ke sanctum
        $role = Role::findByName('Staff Packing');
        $this->assertTrue($role->hasPermissionTo('sales.fulfill'));

        $this->putJson("/api/admin/roles/{$role->id}", ['name' => 'Staff Packing 2', 'permissions' => ['sales.view']])->assertOk()->assertJsonPath('type', 'success');
        $this->assertFalse($role->fresh()->hasPermissionTo('sales.fulfill'));

        $this->putJson("/api/admin/roles/{$super['id']}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/admin/roles/{$super['id']}")->assertForbidden();

        auth()->shouldUse('web');
        $used = Role::findByName('Admin');
        $this->adminUser();
        $this->deleteJson("/api/admin/roles/{$used->id}")->assertOk()->assertJsonPath('type', 'error');
        $this->assertModelExists($used);

        $this->deleteJson("/api/admin/roles/{$role->id}")->assertOk()->assertJsonPath('type', 'success');
        $this->assertModelMissing($role);
    }

    public function test_role_editor_cannot_add_permissions_they_lack_via_api(): void
    {
        $editor = User::factory()->create();
        $editor->givePermissionTo(['roles.view', 'roles.create']);

        $this->actingAs($editor)->postJson('/api/admin/roles', ['name' => 'Curang', 'permissions' => ['roles.delete']])
            ->assertUnprocessable()->assertJsonValidationErrors(['permissions.0']);
    }
}
