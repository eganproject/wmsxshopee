<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\IntegrationClient;
use App\Models\ProductVariant;
use App\Services\WarehouseSupply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stok jual per SKU (varian lalu paket) di satu gudang toko: angka yang sama
 * dengan yang dikirim Optima ke Shopee & TikTok. Halaman berikutnya lewat
 * "cursor" berdasarkan ID, jadi SKU baru tidak menggeser atau melewatkan baris.
 */
class StockController extends Controller
{
    public function __invoke(Request $request, WarehouseSupply $supply): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'cursor' => ['sometimes', 'nullable', 'string', 'regex:/^(variant|bundle):\d{1,18}$/'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ]);

        /** @var IntegrationClient $client */
        $client = $request->attributes->get('integration');
        $warehouseId = (int) $data['warehouse_id'];
        $allowed = collect(array_keys(IntegrationClient::PLATFORMS))->flatMap(fn (string $p) => $client->allowedShops($p)->pluck('warehouse_id'));

        if (! $allowed->contains($warehouseId)) {
            return response()->json(['code' => 'warehouse_not_found', 'message' => 'Gudang tidak ada atau bukan gudang toko yang diizinkan untuk kunci ini.'], 404);
        }

        [$type, $after] = explode(':', $data['cursor'] ?? 'variant:0');
        $limit = (int) ($data['limit'] ?? 500);

        if ($type === 'variant') {
            $rows = ProductVariant::with('product:id,name,is_active')->where('id', '>', (int) $after)->orderBy('id')->limit($limit)->get();
            $stock = $supply->sellable($warehouseId, $rows->pluck('id')->all())->map(fn (array $level) => $level['pushable']);
            $active = fn (ProductVariant $row) => $row->is_active && $row->product?->is_active;
            $name = fn (ProductVariant $row) => $row->fullName();
        } else {
            $rows = Bundle::with('items')->where('id', '>', (int) $after)->orderBy('id')->limit($limit)->get();
            $stock = $supply->bundleSellable($warehouseId, $rows, pushable: true);
            $active = fn (Bundle $row) => $row->is_active;
            $name = fn (Bundle $row) => $row->name;
        }

        return response()->json([
            'warehouse_id' => $warehouseId,
            'generated_at' => now()->toIso8601String(),
            'items' => $rows->map(fn (ProductVariant|Bundle $row) => [
                'sku' => $row->sku,
                'type' => $type,
                'name' => $name($row),
                'is_active' => (bool) $active($row),
                'sellable' => (int) ($stock[$row->id] ?? 0),
            ])->all(),
            'next_cursor' => match (true) {
                $rows->count() === $limit => "{$type}:{$rows->last()->id}",
                $type === 'variant' => 'bundle:0',
                default => null,
            },
        ]);
    }
}
