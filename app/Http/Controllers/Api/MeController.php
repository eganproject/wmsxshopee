<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Support\Frontend;
use App\Support\Navigation;
use App\Support\SettingsMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Profil user yang login untuk frontend Next.js: identitas, hak akses, menu sidebar
 * dan gudang yang boleh diakses. Penegakan hak tetap di server (middleware can:);
 * daftar permission di sini hanya untuk menyembunyikan menu & tombol.
 */
class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $permissions = $user->isSuperAdmin()
            ? collect(config('permissions.modules'))->flatMap(fn (array $module, string $key) => collect(array_keys($module['actions']))->map(fn ($action) => "{$key}.{$action}"))->values()
            : $user->getAllPermissions()->pluck('name')->sort()->values();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'initials' => $user->initials(),
                'roles' => $user->roles->pluck('name')->values(),
                'is_super_admin' => $user->isSuperAdmin(),
            ],
            'permissions' => $permissions,
            // Untuk form HTML yang dikirim langsung ke route web Laravel (cetak resi, picking list).
            'csrf_token' => csrf_token(),
            'app' => [
                'name' => config('app.name'),
                'tagline' => config('app.tagline'),
                'url' => url('/'),
            ],
            'navigation' => $this->navigation($user),
            'settings_menu' => collect(SettingsMenu::visibleGroups($user))->map(fn (array $group) => [
                'heading' => $group['heading'],
                'items' => collect($group['items'])->map(fn (array $item) => [
                    'label' => $item['label'],
                    'description' => $item['description'],
                    'route' => $item['route'],
                    'url' => Frontend::url($item['route']),
                    'icon' => $item['icon'],
                ])->values(),
            ])->values(),
            'warehouses' => Warehouse::query()->orderBy('code')->get(['id', 'code', 'name', 'is_active']),
            'links' => [
                'profile' => Frontend::url('profile.edit'),
                'settings' => Frontend::url('settings'),
                'notifications' => Frontend::url('notifications.index'),
                'logout' => route('logout'),
            ],
        ]);
    }

    /**
     * Menu sidebar dengan URL jadi. 'app' => true menandai halaman yang sudah pindah ke
     * Next.js (dilayani di bawah frontend.path); sisanya masih halaman Blade.
     */
    private function navigation($user): array
    {
        $app = config('frontend.pages', []);
        $item = fn (array $entry) => [
            'label' => $entry['label'],
            'route' => $entry['route'],
            'url' => isset($app[$entry['route']]) ? config('frontend.path').$app[$entry['route']] : route($entry['route']),
            'app' => isset($app[$entry['route']]),
            'active' => (array) $entry['active'],
            'icon' => $entry['icon'],
        ];

        return collect(Navigation::sidebar($user))->map(fn (array $entry) => $entry['type'] === 'link'
            ? ['type' => 'link'] + $item($entry)
            : [
                'type' => 'group',
                'key' => $entry['key'],
                'label' => $entry['label'],
                'icon' => $entry['icon'],
                'active' => (array) $entry['active'],
                'items' => collect($entry['items'])->map($item)->values(),
            ])->values()->all();
    }
}
