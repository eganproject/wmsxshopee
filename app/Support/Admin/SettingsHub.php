<?php

namespace App\Support\Admin;

use App\Models\User;
use App\Support\Frontend;
use App\Support\SettingsMenu;

/** Halaman Pengaturan (hub) untuk frontend Next.js: grup menu yang boleh dibuka user. */
class SettingsHub
{
    /** @return array{groups: list<array{heading: string, items: list<array{label: string, description: string, route: string, url: string, icon: string}>}>} */
    public static function api(?User $user): array
    {
        return [
            'groups' => collect(SettingsMenu::visibleGroups($user))->map(fn (array $group) => [
                'heading' => $group['heading'],
                'items' => collect($group['items'])->map(fn (array $item) => [
                    'label' => $item['label'],
                    'description' => $item['description'],
                    'route' => $item['route'],
                    'url' => Frontend::url($item['route']),
                    'icon' => $item['icon'],
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
