<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShopeeShop;
use App\Models\TiktokShop;
use App\Models\User;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Support\Activity;
use App\Support\PermissionGroups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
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
            ->paginate(10)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->pluck('name'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.users.create', $this->formData($request->user(), new User(['is_active' => true])));
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $this->validated($request, $actor);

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

        return redirect()->route('admin.users.index')
            ->with('success', "Akun {$data['name']} berhasil dibuat.");
    }

    public function edit(Request $request, User $user): View
    {
        $this->ensureCanManage($request->user(), $user);

        return view('admin.users.edit', $this->formData($request->user(), $user));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $this->ensureCanManage($actor, $user);

        $data = $this->validated($request, $actor, $user);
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

        return redirect()->route('admin.users.index')
            ->with('success', "Akun {$user->name} berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request->user(), $user);
        abort_if($request->user()->is($user), 403, 'Anda tidak bisa menonaktifkan akun sendiri.');

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', $user->is_active
            ? "Akun {$user->name} diaktifkan."
            : "Akun {$user->name} dinonaktifkan.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureCanManage($request->user(), $user);
        abort_if($request->user()->is($user), 403, 'Anda tidak bisa menghapus akun sendiri.');

        $user->delete();

        return redirect()->route('admin.users.index')
            ->with('success', "Akun {$user->name} berhasil dihapus.");
    }

    private function ensureCanManage(User $actor, User $target): void
    {
        abort_unless($actor->canManage($target), 403, 'Anda tidak memiliki akses untuk mengelola akun ini.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, User $actor, ?User $user = null): array
    {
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
    private function shopOptions(): Collection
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
     * @return array<string, mixed>
     */
    private function formData(User $actor, User $user): array
    {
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
}
