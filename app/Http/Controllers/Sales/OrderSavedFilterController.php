<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\SavedFilter;
use App\Support\Sales\SavedFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Pencarian tersimpan di daftar Pesanan, milik masing-masing user. */
class OrderSavedFilterController extends Controller
{
    public const PAGE = 'sales.orders';

    /** Parameter daftar pesanan yang ikut disimpan. */
    public const KEYS = ['kind', 'purpose', 'dates', 'status', 'mp', 'platform', 'channel', 'courier', 'search', 'search_by', 'warehouse', 'shipment', 'speed', 'label', 'date_by', 'from', 'to', 'sort', 'per_page'];

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'query' => ['nullable', 'string', 'max:20000'],
        ]);

        parse_str((string) ($data['query'] ?? ''), $query);
        $query = SavedFilters::save($request->user(), $data['name'], $query);

        return redirect()->route('sales.orders.index', $query)->with('success', "Pencarian \"{$data['name']}\" disimpan.");
    }

    public function destroy(Request $request, SavedFilter $savedFilter): RedirectResponse
    {
        abort_unless($savedFilter->user_id === $request->user()->id && $savedFilter->page === self::PAGE, 404);

        $savedFilter->delete();

        return back()->with('success', "Pencarian \"{$savedFilter->name}\" dihapus.");
    }
}
