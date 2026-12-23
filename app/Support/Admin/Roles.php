<?php

namespace App\Support\Admin;

use App\Models\User;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\PermissionGroups;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/** Role & Permission: daftar, form, validasi dan aksi; dipakai halaman Blade dan API Next.js. */
class Roles
{
    public function __construct(private Request $request) {}

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [
            'roles' => self::rolesWithCounts(),
            'totalPermissions' => self::totalPermissions(),
        ];
    }

    /**
     * Role dengan users_count & permissions_count. Jumlah user dihitung dari tabel pivot
     * karena relasi Role::users() memakai guard default, yang di request API adalah sanctum.
     *
     * @return Collection<int, Role>
     */
    public static function rolesWithCounts()
    {
        $userCounts = DB::table('model_has_roles')->where('model_type', User::class)
            ->selectRaw('role_id, count(*) as total')->groupBy('role_id')->pluck('total', 'role_id');

        return Role::withCount('permissions')->orderBy('name')->get()
            ->each(fn (Role $role) => $role->setAttribute('users_count', (int) ($userCounts[$role->id] ?? 0)));
    }

    public static function usersCount(Role $role): int
    {
        return DB::table('model_has_roles')->where('model_type', User::class)->where('role_id', $role->id)->count();
    }

    public static function totalPermissions(): int
    {
        return PermissionGroups::all()->sum(fn ($group) => $group['permissions']->count());
    }

    /** @return array<string, mixed> */
    public function api(): array
    {
        $actor = $this->request->user();
        $total = self::totalPermissions();

        return [
            'total_permissions' => $total,
            'rows' => self::rolesWithCounts()->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'is_super_admin' => self::isSuperAdminRole($role),
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
                'edit_url' => Frontend::url('admin.roles.edit', $role),
                'users_url' => Frontend::url('admin.users.index', ['role' => $role->name]),
            ])->all(),
            'can' => [
                'create' => $actor->can('roles.create'),
                'edit' => $actor->can('roles.edit'),
                'delete' => $actor->can('roles.delete'),
                'users' => $actor->can('users.view'),
            ],
            'urls' => ['create' => Frontend::url('admin.roles.create')],
        ];
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function store(): array
    {
        $data = $this->validated();

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions($data['permissions'] ?? []);

        Activity::record('created', 'roles', "Role {$role->name} dibuat", $role, [], $this->snapshot($role));

        return ['success', "Role {$role->name} berhasil dibuat.", Frontend::url('admin.roles.index')];
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function update(Role $role): array
    {
        abort_if(self::isSuperAdminRole($role), 403, 'Role Super Admin tidak bisa diubah.');
        $this->ensureCanManage($role);

        $data = $this->validated($role);

        $before = $this->snapshot($role);

        $role->update(['name' => $data['name']]);
        $role->syncPermissions($data['permissions'] ?? []);

        [$old, $new] = Activity::diff($before, $this->snapshot($role));

        if ($old || $new) {
            Activity::record('updated', 'roles', "Role {$role->name} diubah", $role, $old, $new);
        }

        return ['success', "Role {$role->name} berhasil diperbarui.", Frontend::url('admin.roles.index')];
    }

    /** @return array{0: string, 1: string, 2: string|null} */
    public function destroy(Role $role): array
    {
        abort_if(self::isSuperAdminRole($role), 403, 'Role Super Admin tidak bisa dihapus.');
        $this->ensureCanManage($role);

        if (self::usersCount($role) > 0) {
            return ['error', "Role {$role->name} masih digunakan oleh user. Pindahkan user terlebih dahulu.", null];
        }

        $snapshot = $this->snapshot($role);
        $role->delete();

        Activity::record('deleted', 'roles', "Role {$role->name} dihapus", $role, $snapshot, []);

        return ['success', "Role {$role->name} berhasil dihapus.", Frontend::url('admin.roles.index')];
    }

    /**
     * Isi role untuk log aktivitas; role milik Spatie sehingga dicatat manual.
     *
     * @return array{Nama: string, Permission: array<int, string>}
     */
    private function snapshot(Role $role): array
    {
        return [
            'Nama' => $role->name,
            'Permission' => $role->permissions()->orderBy('name')->pluck('name')->all(),
        ];
    }

    public static function isSuperAdminRole(Role $role): bool
    {
        return $role->name === config('permissions.super_admin_role');
    }

    public function ensureCanManage(Role $role): void
    {
        /** @var User $actor */
        $actor = $this->request->user();
        $outsideActor = $role->permissions->pluck('name')
            ->diff($actor->grantablePermissions()->pluck('name'));

        abort_unless($outsideActor->isEmpty(), 403, 'Role ini memiliki akses yang melebihi akses Anda.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(?Role $role = null): array
    {
        return $this->request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->ignore($role)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($this->request->user()->grantablePermissions()->pluck('name'))],
        ], [
            'permissions.*.in' => 'Anda tidak bisa memberikan permission yang tidak Anda miliki.',
        ], [
            'name' => 'nama role',
        ]);
    }

    /**
     * Data form Blade (nama variabel lama).
     *
     * @return array<string, mixed>
     */
    public function formData(Role $role): array
    {
        return [
            'role' => $role,
            'permissionGroups' => PermissionGroups::all($this->request->user()->grantablePermissions()->pluck('name')),
            'selectedPermissions' => old('permissions', $role->exists ? $role->permissions->pluck('name')->all() : []),
        ];
    }

    /**
     * Data form untuk Next.js.
     *
     * @return array<string, mixed>
     */
    public function formApi(Role $role): array
    {
        return [
            'record' => [
                'id' => $role->exists ? $role->id : null,
                'name' => $role->name,
                'permissions' => $role->exists ? $role->permissions->pluck('name')->values()->all() : [],
            ],
            'permission_groups' => PermissionGroups::api($this->request->user()->grantablePermissions()->pluck('name')),
            'urls' => [
                'back' => Frontend::url('admin.roles.index'),
                'submit' => $role->exists ? "/api/admin/roles/{$role->id}" : '/api/admin/roles',
            ],
        ];
    }
}
