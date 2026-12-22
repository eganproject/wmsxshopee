<?php

namespace App\Support\Sales;

use App\Http\Controllers\Sales\OrderSavedFilterController;
use App\Models\SavedFilter;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Pencarian tersimpan daftar Pesanan: dipakai controller Blade dan API. */
class SavedFilters
{
    /**
     * @param  array<string, mixed>  $query
     * @return array<string, string> Filter yang benar-benar disimpan.
     */
    public static function save(User $user, string $name, array $query): array
    {
        $query = collect($query)->only(OrderSavedFilterController::KEYS)->filter(fn ($value) => is_string($value) && $value !== '')->all();

        if ($query === []) {
            throw ValidationException::withMessages(['name' => 'Pilih dulu filter yang mau disimpan.']);
        }

        $filters = SavedFilter::where('user_id', $user->id)->where('page', OrderSavedFilterController::PAGE);
        $existing = (clone $filters)->where('name', $name)->first();

        if (! $existing && $filters->count() >= SavedFilter::MAX_PER_PAGE) {
            throw ValidationException::withMessages(['name' => 'Maksimal '.SavedFilter::MAX_PER_PAGE.' pencarian tersimpan. Hapus salah satu dulu.']);
        }

        // Nama yang sama menimpa pencarian lama.
        SavedFilter::updateOrCreate(
            ['user_id' => $user->id, 'page' => OrderSavedFilterController::PAGE, 'name' => $name],
            ['query' => $query],
        );

        return $query;
    }

    /** Pencarian tersimpan milik user ini, urut nama. */
    public static function for(User $user)
    {
        return SavedFilter::where('user_id', $user->id)->where('page', OrderSavedFilterController::PAGE)->orderBy('name')->get();
    }
}
