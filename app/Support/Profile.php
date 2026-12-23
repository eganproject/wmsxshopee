<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Profil Saya: data akun dan aksi ubah profil / password, dipakai Blade dan API Next.js. */
class Profile
{
    public function __construct(private Request $request) {}

    /** @return array<string, mixed> */
    public function api(): array
    {
        $user = $this->request->user();

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'phone' => $user->phone,
                'initials' => $user->initials(),
                'roles' => $user->roles->pluck('name')->values()->all(),
                'last_login_human' => $user->last_login_at?->diffForHumans(),
            ],
            'urls' => ['update' => '/api/profile', 'password' => '/api/profile/password'],
        ];
    }

    /** @return array{0: string, 1: string} */
    public function update(): array
    {
        $user = $this->request->user();

        $data = $this->request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [], [
            'name' => 'nama',
            'phone' => 'no. telepon',
        ]);

        $user->update($data);

        return ['success', 'Profil berhasil diperbarui.'];
    }

    /** @return array{0: string, 1: string} */
    public function updatePassword(): array
    {
        $data = $this->request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [], [
            'current_password' => 'password saat ini',
            'password' => 'password baru',
        ]);

        $this->request->user()->update(['password' => $data['password']]);

        return ['success', 'Password berhasil diubah.'];
    }
}
