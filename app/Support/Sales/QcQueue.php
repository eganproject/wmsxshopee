<?php

namespace App\Support\Sales;

use App\Models\Courier;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Antrean QC kemas (pesanan Sedang Diambil) dengan filter gudang, kurir, pengiriman,
 * kata kunci dan "hanya yang ditahan". Dipakai halaman Blade /sales/qc dan API /api/sales/qc
 * supaya keduanya menampilkan antrean yang sama. Pilihan gudang diingat di session.
 */
class QcQueue
{
    public const PER_PAGE = 50;

    /** @var Collection<int, Warehouse> */
    public readonly Collection $warehouses;

    public readonly int $warehouseId;

    public readonly string $courier;

    public readonly string $shipment;

    public readonly string $search;

    public readonly bool $held;

    public function __construct(private Request $request)
    {
        $this->warehouses = Warehouse::orderBy('code')->get();

        // Pilihan gudang diingat di session (API tanpa session, mis. pengujian, hanya memakai query).
        $session = $request->hasSession() ? $request->session() : null;
        if ($request->has('warehouse')) {
            $session?->put('qc_warehouse', (string) $request->input('warehouse'));
        }
        $warehouseId = (int) ($request->has('warehouse') ? $request->input('warehouse') : $session?->get('qc_warehouse', ''));
        if (! $this->warehouses->contains('id', $warehouseId)) {
            // Tanpa pilihan: user satu gudang langsung ke gudangnya, selain itu semua gudang.
            $warehouseId = $this->warehouses->count() === 1 ? $this->warehouses->first()->id : 0;
        }
        $this->warehouseId = $warehouseId;

        $this->courier = (string) $request->input('courier');
        $this->shipment = (string) $request->input('shipment');
        $this->search = trim((string) $request->input('search'));
        $this->held = $request->input('hold') === '1';
    }

    /** Pesanan Sedang Diambil di gudang terpilih, sebelum filter lain. */
    public function base(): Builder
    {
        return SalesOrder::query()
            ->where('status', 'picking')
            ->when($this->warehouseId, fn ($query) => $query->where('warehouse_id', $this->warehouseId));
    }

    public function heldCount(): int
    {
        return $this->base()->whereNotNull('qc_held_at')->count();
    }

    public function filtered(): bool
    {
        return $this->courier !== '' || $this->shipment !== '' || $this->search !== '' || $this->held;
    }

    /** @return LengthAwarePaginator<int, SalesOrder> */
    public function paginate(): LengthAwarePaginator
    {
        $courier = $this->courier;
        $shipment = $this->shipment;
        $search = $this->search;

        return $this->base()
            ->with(['warehouse', 'courier', 'qcHolder'])
            ->when($this->held, fn ($query) => $query->whereNotNull('qc_held_at'))
            ->withSum('items', 'qty')
            ->when($courier === 'none', fn ($query) => $query->whereNull('courier_id'))
            ->when(ctype_digit($courier), fn ($query) => $query->where('courier_id', (int) $courier))
            ->when($shipment === 'none', fn ($query) => $query->whereNull('shipping_method'))
            ->when(isset(SalesOrder::SHIPPING_METHODS[$shipment]), fn ($query) => $query->where('shipping_method', $shipment))
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhere('external_number', 'like', "%{$search}%")
                ->orWhere('tracking_number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")))
            ->oldest('picking_at')
            ->oldest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * Pilihan kurir hanya yang ada di antrean gudang terpilih.
     *
     * @return Collection<int, Courier>
     */
    public function couriers(): Collection
    {
        return Courier::whereIn('id', $this->base()->whereNotNull('courier_id')->select('courier_id'))->orderBy('name')->get();
    }

    public static function waitingHours(): int
    {
        return max(1, (int) config('alerts.qc_waiting_hours'));
    }

    /** Warna umur antrean: kuning setelah separuh batas, merah setelah lewat batas. */
    public static function age(SalesOrder $order): ?string
    {
        if (! $order->picking_at) {
            return null;
        }
        $minutes = (int) $order->picking_at->diffInMinutes(now());
        $hours = self::waitingHours();

        return $minutes >= $hours * 60 ? 'late' : ($minutes >= $hours * 30 ? 'warn' : 'ok');
    }
}
