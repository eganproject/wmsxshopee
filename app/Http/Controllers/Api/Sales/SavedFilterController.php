<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\OrderSavedFilterController;
use App\Models\SavedFilter;
use App\Support\Sales\SavedFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pencarian tersimpan daftar Pesanan untuk frontend Next.js. */
class SavedFilterController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'query' => ['nullable', 'array'],
        ]);

        $query = SavedFilters::save($request->user(), $data['name'], $data['query'] ?? []);

        return response()->json(['type' => 'success', 'message' => "Pencarian \"{$data['name']}\" disimpan.", 'query' => $query]);
    }

    public function destroy(Request $request, SavedFilter $savedFilter): JsonResponse
    {
        abort_unless($savedFilter->user_id === $request->user()->id && $savedFilter->page === OrderSavedFilterController::PAGE, 404);

        $savedFilter->delete();

        return response()->json(['type' => 'success', 'message' => "Pencarian \"{$savedFilter->name}\" dihapus."]);
    }
}
