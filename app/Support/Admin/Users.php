<?php

namespace App\Support\Admin;

use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Models\User;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\PermissionGroups;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

/** Manajemen User: daftar, form, validasi dan aksi; dipakai halaman Blade dan API Next.js. */
class Users
{
    public const PER_PAGE = 10;

    public function __construct(private Request $request) {}

    public function users(): LengthAwarePaginator
    {
        $request = $this->request;

        return User::query()
            ->with(['roles', 'creator', 'warehouses:id,code'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"));
            })
            ->when($request->filled('role'), fn ($query) => $query->role($request->string('role')->toString()))
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [
            'users' => $this->users(),
            'roles' => Role::orderBy('name')->pluck('name'),
        ];
    }

    /** @return array<string, mixed> */
    public function api(): array
    {
        $actor = $this->request->user();
        $users = $this->users();

        return [
            'query' => collect($this->request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all(),
            'filtered' => $this->request->hasAny(['search', 'role', 'status']),
            'roles' => Role::orderBy('name')->pluck('name')->map(fn ($name) => ['value' => $name, 'label' => $name])->all(),
            'rows' => $users->getCollection()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'initials' => $user->initials(),
                'roles' => $user->roles->pluck('name')->values()->all(),
                'all_warehouses' => $user->hasAllWarehouses(),
                'warehouses' => $user->hasAllWarehouses() ? [] : $user->warehouses->pluck('code')->values()->all(),
                'all_shops' => $user->hasAllShops(),
                'shops' => $user->hasAllShops() ? [] : $user->shopLabels(),
                'is_active' => (bool) $user->is_active,
                'last_login_human' => $user->last_login_at?->diffForHumans(),
                'is_self' => $actor->is($user),
                'manageable' => $actor->canManage($user),
                'edit_url' => Frontend::url('admin.users.edit', $user),
            ])->all(),
            'pagination' => [
                'total' => $users->total(), 'per_page' => $users->perPage(), 'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(), 'from' => $users->firstItem(), 'to' => $users->lastItem(),
            ],
            'can' => ['create' => $actor->can('users.create'), 'edit' => $actor->can('users.edit'), 'delete' => $actor->can('users.delete')],
            'urls' => ['create' => Frontend::url('admin.users.create')],
        ];
    }

    public function ensureCanManage(User $target): void
    {
        abort_unless($this->request->user()->canManage($target), 403, 'Anda tidak memiliki akses untuk mengelola akun ini.');
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function store(): array
    {
        $actor = $this->request->user();
        $data = $this->validated($actor);

        DB::transaction(function () use ($data, $actor) {
            $user = User::create([
                ...collect($data)->only(['name', 'username', 'email', 'phone', 'password'])->all(),
                'is_active' => $data['is_active'] ?? false,
                'created_by' => $actor->id,
            ]);

            $user->syncRoles(Role::whereIn('id', $data['roles'] ?? [])->get());
            $user->syncPermissions($data['permissions'] ?? []);
            $user->syncWarehouseAccess($data['all_warehouses'], $data['warehouses']);
            $user->syncShopAccess($data['all_shops'], $data['shops']);
        });

        return ['success', "Akun {$data['name']} berhasil dibuat.", Frontend::url('admin.users.index')];
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function update(User $user): array
    {
        $actor = $this->request->user();
        $this->ensureCanManage($user);

        $data = $this->validated($actor, $user);
        $isSelf = $actor->is($user);

        Activity::track($user, fn () => DB::transaction(function () use ($data, $user, $isSelf) {
            $user->fill(collect($data)->only(['name', 'username', 'email', 'phone'])->all());

            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }

            // Akun sendiri: status & hak akses tidak bisa diubah agar tidak terkunci.
            if (! $isSelf) {
                $user->is_active = $data['is_active'] ?? false;
                $user->syncRoles(Role::whereIn('id', $data['roles'] ?? [])->get());
                $user->syncPermissions($data['permissions'] ?? []);
                $user->syncWarehouseAccess($data['all_warehouses'], $data['warehouses']);
                $user->syncShopAccess($data['all_shops'], $data['shops']);
            }

            $user->save();
        }));

        return ['success', "Akun {$user->name} berhasil diperbarui.", Frontend::url('admin.users.index')];
    }

    /** @return array{0: string, 1: string} */
    public function toggleStatus(User $user): array
    {
        $this->ensureCanManage($user);
        abort_if($this->request->user()->is($user), 403, 'Anda tidak bisa menonaktifkan akun sendiri.');

        $user->update(['is_active' => ! $user->is_active]);

        return ['success', $user->is_active ? "Akun {$user->name} diaktifkan." : "Akun {$user->name} dinonaktifkan."];
    }

    /** @return array{0: string, 1: string, 2: string} */
    public function destroy(User $user): array
    {
        $this->ensureCanManage($user);
        abort_if($this->request->user()->is($user), 403, 'Anda tidak bisa menghapus akun sendiri.');

        $user->delete();

        return ['success', "Akun {$user->name} berhasil dihapus.", Frontend::url('admin.users.index')];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(User $actor, ?User $user = null): array
    {
        $request = $this->request;
        $assignableRoles = $actor->assignableRoles()->pluck('id');
        $grantable = $actor->grantablePermissions()->pluck('name');
        $isSelf = $user !== null && $actor->is($user);

        // Tanpa isian akses gudang: akses lama tetap, user baru ikut cakupan pembuatnya.
        if (! $request->has('all_warehouses')) {
            $request->merge([
                'all_warehouses' => $user ? $user->all_warehouses : $actor->hasAllWarehouses(),
                'warehouses' => $request->input('warehouses', $user?->warehouses()->pluck('warehouses.id')->all() ?? $actor->accessibleWarehouseIds()),
            ]);
        }

        // Begitu juga akses toko.
        if (! $request->has('all_shops')) {
            $request->merge([
                'all_shops' => $user ? $user->all_shops : $actor->hasAllShops(),
                'shops' => $request->input('shops', $user?->shopKeys() ?? $this->grantableShopKeys()),
            ]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'alpha_dash', 'min:3', 'max:50', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'is_active' => ['nullable', 'boolean'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', Rule::in($assignableRoles)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($grantable)],
            // Akun sendiri tidak bisa mengubah akses gudangnya. User yang aksesnya
            // terbatas tidak bisa memberi akses semua gudang.
            'all_warehouses' => ['nullable', 'boolean', Rule::prohibitedIf(! $isSelf && ! $actor->hasAllWarehouses() && $request->boolean('all_warehouses'))],
            'warehouses' => [Rule::requiredIf(! $isSelf && ! $request->boolean('all_warehouses')), 'nullable', 'array'],
            'warehouses.*' => ['integer', 'distinct', new AccessibleRecord(Warehouse::class)],
            // Toko: hanya toko yang bisa dilihat pengedit (lolos scope gudang & toko).
            'all_shops' => ['nullable', 'boolean', Rule::prohibitedIf(! $isSelf && ! $actor->hasAllShops() && $request->boolean('all_shops'))],
            'shops' => ['nullable', 'array'],
            'shops.*' => $isSelf ? [] : ['string', 'distinct', Rule::in($this->grantableShopKeys())],
        ], [
            'roles.*.in' => 'Anda tidak bisa memberikan role tersebut.',
            'permissions.*.in' => 'Anda tidak bisa memberikan permission yang tidak Anda miliki.',
            'all_warehouses.prohibited' => 'Anda tidak bisa memberikan akses ke semua gudang.',
            'warehouses.required' => 'Pilih minimal satu gudang, atau aktifkan akses semua gudang.',
            'all_shops.prohibited' => 'Anda tidak bisa memberikan akses ke semua toko.',
            'shops.*.in' => 'Toko yang dipilih di luar toko yang bisa Anda akses.',
        ], [
            'name' => 'nama',
            'phone' => 'no. telepon',
            'warehouses.*' => 'gudang',
        ]);

        $data['all_warehouses'] = $request->boolean('all_warehouses');
        $data['warehouses'] = $data['all_warehouses'] ? [] : array_map('intval', $data['warehouses'] ?? []);
        $data['all_shops'] = $request->boolean('all_shops');
        $data['shops'] = $data['all_shops'] ? [] : array_values($data['shops'] ?? []);

        return $data;
    }

    /**
     * Toko yang boleh diberikan pengedit: hanya yang terlihat lewat scope-nya.
     *
     * @return list<string>
     */
    private function grantableShopKeys(): array
    {
        return $this->shopOptions()->pluck('key')->all();
    }

    /**
     * Pilihan toko di form, ikut scope user yang sedang mengedit.
     *
     * @return Collection<int, array{key: string, platform: string, name: string, warehouse_id: int|null, warehouse: string|null, is_active: bool}>
     */
    public function shopOptions(): Collection
    {
        $row = fn (string $platform, ShopeeShop|TiktokShop $shop) => [
            'key' => "{$platform}-{$shop->id}",
            'platform' => $platform,
            'name' => $shop->displayName(),
            'warehouse_id' => $shop->warehouse_id,
            'warehouse' => $shop->warehouse?->code,
            'is_active' => (bool) $shop->is_active,
        ];

        return ShopeeShop::with('warehouse:id,code')->orderBy('shop_name')->get()->map(fn ($shop) => $row('shopee', $shop))
            ->concat(TiktokShop::with('warehouse:id,code')->orderBy('shop_name')->get()->map(fn ($shop) => $row('tiktok', $shop)))
            ->values();
    }

    /**
     * Data form Blade (nama variabel lama).
     *
     * @return array<string, mixed>
     */
    public function formData(User $user): array
    {
        $actor = $this->request->user();
        $grantable = $actor->grantablePermissions()->pluck('name');

        return [
            'user' => $user,
            'isSelf' => $actor->is($user),
            'roles' => $actor->assignableRoles(),
            'permissionGroups' => PermissionGroups::all($grantable),
            'selectedRoles' => old('roles', $user->exists ? $user->roles->pluck('id')->all() : []),
            'selectedPermissions' => old('permissions', $user->exists ? $user->getDirectPermissions()->pluck('name')->all() : []),
            // Hanya gudang yang bisa diakses user yang sedang mengedit.
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name', 'is_active']),
            'canGrantAllWarehouses' => $actor->hasAllWarehouses(),
            'allWarehouses' => (bool) old('all_warehouses', $user->exists ? $user->all_warehouses : $actor->hasAllWarehouses()),
            'selectedWarehouses' => array_map('intval', old('warehouses', $user->exists ? $user->warehouses()->pluck('warehouses.id')->all() : [])),
            'shops' => $this->shopOptions(),
            'canGrantAllShops' => $actor->hasAllShops(),
            'allShops' => (bool) old('all_shops', $user->exists ? $user->all_shops : $actor->hasAllShops()),
            'selectedShops' => array_values(old('shops', $user->exists ? $user->shopKeys() : [])),
        ];
    }

    /**
     * Data form untuk Next.js.
     *
     * @return array<string, mixed>
     */
    public function formApi(User $user): array
    {
        $actor = $this->request->user();
        $grantable = $actor->grantablePermissions()->pluck('name');
        $superAdminRole = config('permissions.super_admin_role');

        return [
            'record' => [
                'id' => $user->exists ? $user->id : null,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->exists ? $user->roles->pluck('id')->values()->all() : [],
                'permissions' => $user->exists ? $user->getDirectPermissions()->pluck('name')->values()->all() : [],
                'all_warehouses' => $user->exists ? (bool) $user->all_warehouses : $actor->hasAllWarehouses(),
                'warehouses' => $user->exists ? array_map('intval', $user->warehouses()->pluck('warehouses.id')->all()) : [],
                'all_shops' => $user->exists ? (bool) $user->all_shops : $actor->hasAllShops(),
                'shops' => $user->exists ? $user->shopKeys() : [],
            ],
            'is_self' => $actor->is($user),
            'roles' => $actor->assignableRoles()->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'is_super_admin' => $role->name === $superAdminRole,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ])->values()->all(),
            'permission_groups' => PermissionGroups::api($grantable),
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name', 'is_active'])->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'is_active' => (bool) $w->is_active])->all(),
            'can_grant_all_warehouses' => $actor->hasAllWarehouses(),
            'shops' => $this->shopOptions()->all(),
            'can_grant_all_shops' => $actor->hasAllShops(),
            'urls' => [
                'back' => Frontend::url('admin.users.index'),
                'submit' => $user->exists ? "/api/admin/users/{$user->id}" : '/api/admin/users',
            ],
        ];
    }
}
