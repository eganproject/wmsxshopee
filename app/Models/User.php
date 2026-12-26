<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'phone',
        'password',
        'is_active',
        'all_warehouses',
        'all_shops',
        'created_by',
    ];

    /**
     * User baru default bisa mengakses semua gudang (sama dengan default kolom).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'all_warehouses' => true,
        'all_shops' => true,
    ];

    /** @var list<int>|null Cache ID gudang yang boleh diakses. */
    protected ?array $warehouseIdsCache = null;

    /** @var array{shopee: list<int>, tiktok: list<int>}|null Cache ID toko yang boleh diakses. */
    protected ?array $shopIdsCache = null;

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'all_warehouses' => 'boolean',
            'all_shops' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Gudang yang ditugaskan ke user (hanya berlaku kalau all_warehouses = false).
     */
    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class);
    }

    public function hasAllWarehouses(): bool
    {
        return $this->all_warehouses || $this->isSuperAdmin();
    }

    /**
     * ID gudang yang boleh diakses, atau null kalau semua gudang. Dibaca
     * langsung dari tabel pivot agar tidak terkena global scope gudang.
     *
     * @return list<int>|null
     */
    public function accessibleWarehouseIds(): ?array
    {
        if ($this->hasAllWarehouses()) {
            return null;
        }

        return $this->warehouseIdsCache ??= DB::table('user_warehouse')
            ->where('user_id', $this->getKey())
            ->pluck('warehouse_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function canAccessWarehouse(?int $warehouseId): bool
    {
        $ids = $this->accessibleWarehouseIds();

        return $ids === null || in_array($warehouseId, $ids, true);
    }

    /**
     * @param  list<int>  $warehouseIds
     */
    public function syncWarehouseAccess(bool $all, array $warehouseIds): void
    {
        $this->all_warehouses = $all;
        $this->save();
        $this->warehouses()->sync($all ? [] : $warehouseIds);
        $this->warehouseIdsCache = null;
    }

    public function hasAllShops(): bool
    {
        // Kolom all_shops belum ada (migrasi akses toko belum dijalankan):
        // perlakukan seperti sebelum fitur ini, semua toko, agar login tidak 500.
        if ($this->exists && ! array_key_exists('all_shops', $this->getAttributes())) {
            return true;
        }

        return $this->all_shops || $this->isSuperAdmin();
    }

    /**
     * ID toko per platform yang boleh diakses, atau null kalau semua toko.
     * Dibaca langsung dari tabel pivot agar tidak terkena global scope.
     * Toko tetap harus berada di gudang yang boleh diakses (dicek scope).
     *
     * @return array{shopee: list<int>, tiktok: list<int>}|null
     */
    public function accessibleShopIds(): ?array
    {
        if ($this->hasAllShops()) {
            return null;
        }

        if ($this->shopIdsCache === null) {
            $rows = DB::table('user_shops')->where('user_id', $this->getKey())->get(['platform', 'shop_id']);
            $this->shopIdsCache = ['shopee' => [], 'tiktok' => []];
            foreach ($rows as $row) {
                if (array_key_exists($row->platform, $this->shopIdsCache)) {
                    $this->shopIdsCache[$row->platform][] = (int) $row->shop_id;
                }
            }
        }

        return $this->shopIdsCache;
    }

    public function canAccessShop(string $platform, ?int $shopId): bool
    {
        $ids = $this->accessibleShopIds();

        return $ids === null || ($shopId !== null && in_array($shopId, $ids[$platform] ?? [], true));
    }

    /**
     * Daftar toko yang ditugaskan, sebagai kunci "platform-id" (cth. "shopee-3").
     *
     * @return list<string>
     */
    public function shopKeys(): array
    {
        $ids = DB::table('user_shops')->where('user_id', $this->getKey())->orderBy('platform')->orderBy('shop_id')->get(['platform', 'shop_id']);

        return $ids->map(fn ($row) => "{$row->platform}-{$row->shop_id}")->all();
    }

    /**
     * @param  list<string>  $shopKeys  kunci "platform-id"
     */
    public function syncShopAccess(bool $all, array $shopKeys): void
    {
        $this->all_shops = $all;
        $this->save();

        DB::table('user_shops')->where('user_id', $this->getKey())->delete();

        if (! $all) {
            $rows = collect($shopKeys)->map(fn (string $key) => explode('-', $key, 2))
                ->filter(fn (array $parts) => count($parts) === 2 && in_array($parts[0], ['shopee', 'tiktok'], true) && ctype_digit($parts[1]))
                ->map(fn (array $parts) => ['user_id' => $this->getKey(), 'platform' => $parts[0], 'shop_id' => (int) $parts[1]])
                ->unique(fn (array $row) => $row['platform'].'-'.$row['shop_id'])
                ->values()
                ->all();

            if ($rows !== []) {
                DB::table('user_shops')->insert($rows);
            }
        }

        $this->shopIdsCache = null;
    }

    /**
     * Tambahkan satu toko ke daftar akses user bertoko terbatas, misalnya toko
     * yang baru dihubungkannya sendiri, supaya toko itu tidak langsung hilang.
     */
    public function grantShopAccess(string $platform, int $shopId): void
    {
        if ($this->hasAllShops()) {
            return;
        }

        DB::table('user_shops')->insertOrIgnore(['user_id' => $this->getKey(), 'platform' => $platform, 'shop_id' => $shopId]);
        $this->shopIdsCache = null;
    }

    /** Tanpa batas gudang maupun toko: boleh melihat data lintas toko seperti job gagal. */
    public function hasUnrestrictedAccess(): bool
    {
        return $this->hasAllWarehouses() && $this->hasAllShops();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(config('permissions.super_admin_role'));
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn (string $word) => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');
    }

    /**
     * User hanya boleh mengelola user lain yang hak aksesnya tidak melebihi
     * miliknya sendiri, sehingga tidak bisa "mengambil alih" akun yang lebih tinggi.
     */
    public function canManage(User $target): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        // Akses gudang target juga tidak boleh melebihi milik sendiri.
        $own = $this->accessibleWarehouseIds();
        if ($own !== null) {
            $theirs = $target->accessibleWarehouseIds();
            if ($theirs === null || array_diff($theirs, $own)) {
                return false;
            }
        }

        // Begitu juga akses toko.
        $ownShops = $this->accessibleShopIds();
        if ($ownShops !== null) {
            $theirShops = $target->accessibleShopIds();
            if ($theirShops === null) {
                return false;
            }
            foreach ($ownShops as $platform => $ids) {
                if (array_diff($theirShops[$platform], $ids)) {
                    return false;
                }
            }
        }

        return $target->getAllPermissions()->pluck('name')
            ->diff($this->getAllPermissions()->pluck('name'))
            ->isEmpty();
    }

    /**
     * Permission yang boleh diberikan user ini ke user / role lain.
     * Mencegah user memberikan hak akses melebihi miliknya sendiri.
     *
     * @return Collection<int, Permission>
     */
    public function grantablePermissions(): Collection
    {
        return $this->isSuperAdmin()
            ? Permission::all()
            : $this->getAllPermissions();
    }

    /**
     * Role yang boleh di-assign user ini ke user lain: hanya role yang
     * seluruh permission-nya juga dimiliki user ini. Role Super Admin
     * hanya bisa di-assign oleh Super Admin.
     *
     * @return Collection<int, Role>
     */
    public function assignableRoles(): Collection
    {
        $roles = Role::with('permissions')->orderBy('name')->get();

        if ($this->isSuperAdmin()) {
            return $roles;
        }

        $own = $this->getAllPermissions()->pluck('name');

        return $roles
            ->reject(fn (Role $role) => $role->name === config('permissions.super_admin_role'))
            ->filter(fn (Role $role) => $role->permissions->pluck('name')->diff($own)->isEmpty())
            ->values();
    }

    /**
     * Nama toko yang ditugaskan, cth. "Shopee · Toko A", untuk daftar user & log.
     *
     * @return list<string>
     */
    public function shopLabels(): array
    {
        $ids = $this->accessibleShopIds() ?? ['shopee' => [], 'tiktok' => []];

        $shopee = ShopeeShop::withoutGlobalScope('warehouse_access')->whereIn('id', $ids['shopee'])->orderBy('shop_name')->get()
            ->map(fn (ShopeeShop $shop) => $shop->channelName());
        $tiktok = TiktokShop::withoutGlobalScope('warehouse_access')->whereIn('id', $ids['tiktok'])->orderBy('shop_name')->get()
            ->map(fn (TiktokShop $shop) => $shop->channelName());

        return $shopee->concat($tiktok)->values()->all();
    }

    public function activityModule(): string
    {
        return 'users';
    }

    public function activityName(): string
    {
        return 'User';
    }

    public function activityLabel(): string
    {
        return $this->username ? "{$this->name} ({$this->username})" : $this->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function activityRelations(): array
    {
        return [
            'Role' => $this->roles()->orderBy('name')->pluck('name')->all(),
            'Permission Langsung' => $this->permissions()->orderBy('name')->pluck('name')->all(),
            'Akses Gudang' => $this->all_warehouses
                ? ['Semua gudang']
                : Warehouse::withoutGlobalScope('warehouse_access')->whereIn('id', $this->warehouses()->allRelatedIds())->orderBy('code')->pluck('code')->all(),
            'Akses Toko' => $this->all_shops ? ['Semua toko'] : $this->shopLabels(),
        ];
    }
}
