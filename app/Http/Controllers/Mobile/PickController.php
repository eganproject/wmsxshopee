<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use App\Support\Activity;
use App\Support\PickWave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ambil Barang di aplikasi Android: pilih pesanan Dikonfirmasi (satu atau beberapa
 * sebagai gelombang), jalan sesuai urutan jalur gudang, scan bin lalu scan barang
 * (keduanya opsional), lalu pesanan menjadi Sedang Diambil dengan bin yang benar-benar
 * dipakai. Tanpa scan hasilnya sama dengan "Tandai Sedang Diambil" di web.
 */
class PickController extends Controller
{
    use MobileContext;

    private const MAX_WAVE = 30;

    public function index(Request $request): View
    {
        return view('mobile.pick', ['warehouse' => $this->mobileWarehouse($request), 'maxWave' => self::MAX_WAVE]);
    }

    /** Antrean ambil: pesanan Dikonfirmasi gudang aktif, yang paling lama dulu. */
    public function queue(Request $request, SalesOrderService $service): JsonResponse
    {
        $orders = SalesOrder::query()
            ->with(['courier', 'items.variant'])
            ->where('warehouse_id', $this->mobileWarehouseId($request))
            ->where('status', 'confirmed')
            ->oldest('confirmed_at')
            ->oldest('id')
            ->limit(200)
            ->get();

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'orders' => $orders->map(fn (SalesOrder $order) => [
                'id' => $order->id,
                'number' => $order->number,
                'tracking' => $order->tracking_number,
                'external' => $order->external_number,
                'customer' => $order->customer_name,
                'channel' => $order->isOutbound() ? 'Barang Keluar · '.$order->outboundPurposeLabel() : $order->channel_name,
                'courier' => $order->courier?->name,
                'lines' => $order->items->count(),
                'qty' => (int) $order->items->sum('qty'),
                'confirmed_at' => $order->confirmed_at?->format('d/m H:i'),
                // Pembeli minta batal / stok gudang ini belum cukup: tampil tapi tidak bisa dipilih.
                'blocked' => $order->marketplaceCancelPending()
                    ? 'Pembeli mengajukan pembatalan di marketplace'
                    : ($service->shortage($order)->isNotEmpty() ? 'Menunggu stok dari gudang cadangan' : null),
            ])->values(),
        ]);
    }

    /**
     * Baris ambil untuk pesanan yang dipilih, urut jalur gudang, dengan bin usulan
     * bersama dan bin lain yang berstok (untuk ganti bin lewat scan).
     */
    public function lines(Request $request, SalesOrderService $service, PickWave $wave): JsonResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:'.self::MAX_WAVE],
            'orders.*' => ['integer', 'distinct'],
        ], ['orders.required' => 'Pilih pesanan dulu.', 'orders.max' => 'Maksimal :max pesanan dalam satu gelombang.']);

        $warehouseId = $this->mobileWarehouseId($request);
        $orders = SalesOrder::with(['courier'])->whereKey($data['orders'])->where('warehouse_id', $warehouseId)->get()->sortBy('number')->values();
        $problems = [];

        foreach ($orders as $order) {
            if (! $order->hasStatus('confirmed')) {
                $problems[] = "{$order->number} berstatus {$order->statusLabel()}, hanya pesanan Dikonfirmasi yang bisa diambil.";
            } elseif ($order->marketplaceCancelPending()) {
                $problems[] = "{$order->number}: pembeli mengajukan pembatalan di marketplace. Jangan diambil dulu.";
            } elseif (($short = $service->shortage($order))->isNotEmpty()) {
                $problems[] = "{$order->number}: stok gudang ini belum cukup (".$short->map(fn ($row) => $row['sku'].' kurang '.$row['short'])->join(', ').').';
            }
        }

        if ($problems !== []) {
            return response()->json(['message' => implode(' ', $problems)], 422);
        }
        if ($orders->isEmpty()) {
            return response()->json(['message' => 'Pesanan tidak ditemukan di gudang ini.'], 404);
        }

        $lines = $wave->lines($orders);
        $variantIds = $lines->pluck('variant_id')->unique()->values()->all();
        // Bin lain yang punya stok bebas, per varian: picker boleh ambil dari sana dengan scan bin.
        $alternatives = $service->freeByLocation($warehouseId, $variantIds)
            ->map(fn (Collection $slots) => $slots->filter(fn ($slot) => $slot['location_id'])->map(fn ($slot) => [
                'id' => $slot['location_id'], 'code' => $slot['code'], 'free' => $slot['qty'], 'active' => $slot['active'],
            ])->values());

        return response()->json([
            'orders' => $orders->map(fn (SalesOrder $order) => [
                'id' => $order->id,
                'number' => $order->number,
                'tracking' => $order->tracking_number,
                'customer' => $order->customer_name,
                'courier' => $order->courier?->name,
                'store_url' => route('mobile.pick.store', $order),
            ])->values(),
            'lines' => $lines->map(fn ($line) => collect($line)->except(['path', 'rack_key'])->all())->values(),
            'bins' => $alternatives,
        ]);
    }

    /**
     * Selesai ambil satu pesanan: bin per baris pesanan (hasil scan atau usulan) disimpan
     * dan pesanan jadi Sedang Diambil, validasinya sama dengan halaman Picking web.
     */
    public function store(Request $request, SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        $data = $request->validate([
            'picks' => ['required', 'array'],
            'picks.*.item_id' => ['required', 'integer'],
            'picks.*.warehouse_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $order->warehouse_id)],
            'picks.*.qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'scanned_bins' => ['nullable', 'integer', 'min:0'],
        ], [], ['picks.*.warehouse_location_id' => 'lokasi bin', 'picks.*.qty' => 'jumlah diambil']);

        if ($order->hasStatus('picking', 'packed', 'shipped', 'completed')) {
            // Dikirim ulang (sinyal putus setelah tersimpan): jangan gagal, barang sudah tercatat diambil.
            return response()->json(['message' => "{$order->number} sudah ditandai diambil.", 'order' => $order->number, 'duplicate' => true]);
        }
        if (! $order->hasStatus('confirmed')) {
            return response()->json(['message' => "{$order->number} berstatus {$order->statusLabel()}, tidak bisa diambil."], 422);
        }

        $itemIds = $order->items()->pluck('id')->all();
        $picks = collect($data['picks'])
            ->filter(fn ($row) => in_array((int) $row['item_id'], $itemIds, true))
            ->groupBy(fn ($row) => (int) $row['item_id'])
            ->map(fn (Collection $rows) => $rows->map(fn ($row) => [
                'warehouse_location_id' => $row['warehouse_location_id'] ?? null,
                'qty' => (int) $row['qty'],
            ])->values()->all())
            ->all();

        try {
            Activity::track($order, fn () => $service->pick($order, $picks));
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'message' => "{$order->number} selesai diambil. Lanjut QC kemas.",
            'order' => $order->number,
        ]);
    }
}
