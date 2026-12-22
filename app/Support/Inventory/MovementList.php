<?php

namespace App\Support\Inventory;

use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Daftar dokumen Mutasi Stok dengan filter, dipakai halaman Blade dan API Next.js. */
class MovementList
{
    public const PER_PAGE = 20;

    public static function query(Request $request): Builder
    {
        return StockMovement::query()
            ->with(['warehouse', 'creator'])
            ->withCount('items')
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('movement_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('movement_date', '<=', $request->date('to')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(fn ($q) => $q->where('number', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%"));
            })
            ->latest('movement_date')
            ->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'type', 'warehouse', 'from', 'to']);
    }
}
