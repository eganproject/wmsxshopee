<?php

namespace App\Support\Master;

use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Query daftar & aturan hapus Satuan, dipakai halaman Blade dan API Next.js. */
class Units
{
    public const PER_PAGE = 15;

    public static function query(Request $request): Builder
    {
        return Unit::query()
            ->withCount('products')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->orderBy('code');
    }

    /** Alasan satuan tidak bisa dihapus, atau null bila boleh. */
    public static function blocker(Unit $unit): ?string
    {
        return $unit->products()->exists()
            ? "Satuan {$unit->name} masih dipakai produk. Ganti satuan produk tersebut atau nonaktifkan satuan."
            : null;
    }
}
