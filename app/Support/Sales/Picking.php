<?php

namespace App\Support\Sales;

use App\Models\SalesOrder;
use App\Models\User;
use App\Services\SalesOrderService;
use App\Support\Frontend;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Halaman Picking satu pesanan: usulan bin otomatis, stok bebas per bin, lalu catat
 * dari bin mana barang diambil. Dipakai Blade (SalesOrderController) dan API Next.js.
 */
class Picking
{
    /** Alasan halaman picking tidak bisa dibuka, atau null bila boleh. */
    public static function blocked(SalesOrder $order, SalesOrderService $service): ?string
    {
        if (! $order->hasStatus('confirmed')) {
            return "{$order->number} tidak dalam status Dikonfirmasi.";
        }

        // Pembeli minta batal / sudah batal di marketplace: jangan sampai barang diambil dari bin.
        try {
            $service->ensureNotCancelRequested($order);
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }

        return null;
    }

    /**
     * Data halaman (nama variabel Blade lama): pesanan, kekurangan stok, usulan bin, stok bebas per bin.
     *
     * @return array{order: SalesOrder, shortage: Collection, suggestion: array, slots: Collection}
     */
    public static function viewData(SalesOrder $order, SalesOrderService $service): array
    {
        $order->load(['warehouse', 'items.variant.product.unit', 'items.bundleLine.bundle']);
        $variantIds = $order->items->pluck('product_variant_id')->all();

        return [
            'order' => $order,
            'shortage' => $service->shortage($order),
            'suggestion' => $service->suggestPicks($order),
            'slots' => $service->freeByLocation($order->warehouse_id, $variantIds, $order->id),
        ];
    }

    /**
     * Data halaman Next.js: baris per item dengan usulan bin & pilihan bin yang punya stok bebas.
     *
     * @return array<string, mixed>
     */
    public static function api(SalesOrder $order, SalesOrderService $service, User $user): array
    {
        $data = self::viewData($order, $service);
        /** @var Collection $slots */
        $slots = $data['slots'];

        return [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'warehouse' => $order->warehouse->code,
                'url' => Frontend::url('sales.orders.show', $order),
            ],
            'shortage' => $data['shortage']->values()->map(fn ($row) => ['sku' => $row['sku'], 'needed' => $row['needed'], 'free' => $row['free'], 'short' => $row['short']])->all(),
            'items' => $order->items->map(function ($item) use ($data, $slots) {
                $free = $slots->get($item->product_variant_id, collect());

                return [
                    'id' => $item->id,
                    'sku' => $item->variant->sku,
                    'name' => $item->variant->product->name.($item->variant->name ? ' / '.$item->variant->name : ''),
                    'bundle_sku' => $item->bundleLine?->bundle?->sku,
                    'qty' => $item->qty,
                    'unit' => $item->variant->product->unit->code,
                    'unbinned' => (int) ($free->firstWhere('location_id', null)['qty'] ?? 0),
                    'rows' => collect($data['suggestion'][$item->id] ?? [])
                        ->map(fn ($row) => ['warehouse_location_id' => (string) ($row['warehouse_location_id'] ?? ''), 'qty' => $row['qty'] ?? ''])
                        ->values()->all(),
                    'options' => $free->filter(fn ($slot) => $slot['location_id'])
                        ->map(fn ($slot) => ['value' => (string) $slot['location_id'], 'text' => "{$slot['code']} (bebas {$slot['qty']})"])
                        ->values()->all(),
                ];
            })->values()->all(),
            'urls' => [
                'pick' => route('api.sales.orders.pick', $order),
                'pick_list' => route('sales.orders.pick-list', $order),
                'transfers' => $user->can('inventory.view') ? Frontend::url('inventory.transfers.index') : null,
            ],
        ];
    }

    /**
     * Validasi isian picks lalu catat pengambilan. Mengembalikan pesan sukses.
     *
     * @throws ValidationException
     */
    public static function pick(Request $request, SalesOrder $order, SalesOrderService $service): string
    {
        $data = $request->validate([
            'picks' => ['required', 'array'],
            'picks.*' => ['array'],
            'picks.*.*.warehouse_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $order->warehouse_id)],
            'picks.*.*.qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ], [], [
            'picks.*.*.warehouse_location_id' => 'lokasi bin',
            'picks.*.*.qty' => 'jumlah diambil',
        ]);

        $service->pick($order, collect($data['picks'])->map(fn ($rows) => collect($rows)->map(fn ($row) => [
            'warehouse_location_id' => $row['warehouse_location_id'] ?? null,
            'qty' => (int) ($row['qty'] ?? 0),
        ])->values()->all())->all());

        return "Picking {$order->number} selesai. Lanjut kemas barangnya.";
    }
}
