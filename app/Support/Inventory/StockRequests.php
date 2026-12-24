<?php

namespace App\Support\Inventory;

use App\Models\StockRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Support\Frontend;
use App\Support\WarehouseAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Logika Permintaan Barang yang dipakai bersama halaman Blade, API Next.js, dan form Transfer. */
class StockRequests
{
    public const PER_PAGE = 20;

    public static function query(Request $request): Builder
    {
        return StockRequest::query()
            ->with(['fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'), 'toWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'), 'creator'])
            ->withSum('items', 'qty_requested')->withSum('items', 'qty_sent')->withSum('items', 'qty_received')
            ->when($request->input('status') === 'open', fn ($q) => $q->open())
            ->when($request->filled('status') && $request->input('status') !== 'open', fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('warehouse'), fn ($q) => $q->where(fn ($q) => $q->where('from_warehouse_id', $request->integer('warehouse'))->orWhere('to_warehouse_id', $request->integer('warehouse'))))
            ->when($request->filled('from'), fn ($q) => $q->where('from_warehouse_id', $request->integer('from')))
            ->when($request->filled('to'), fn ($q) => $q->where('to_warehouse_id', $request->integer('to')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$request->string('search').'%')
                ->orWhere('reference', 'like', '%'.$request->string('search').'%')
                ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', '%'.$request->string('search').'%'))))
            ->latest('request_date')->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'warehouse', 'from', 'to']);
    }

    /** Jumlah permintaan per status (untuk pil filter), dalam gudang yang bisa diakses. */
    public static function counts(): array
    {
        $rows = StockRequest::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(StockRequest::STATUSES)->keys()->mapWithKeys(fn ($key) => [$key => (int) ($rows[$key] ?? 0)])->all();
    }

    /**
     * Data form permintaan baru / ubah: gudang peminta (yang bisa diakses), gudang pemasok
     * (semua aktif; bawaan gudang cadangan peminta), varian untuk pilihan & scan.
     *
     * @return array<string, mixed>
     */
    public static function formData(Request $request, ?StockRequest $existing = null): array
    {
        $requesters = Warehouse::where('is_active', true)->orderBy('code')->get();
        $suppliers = Warehouse::withoutGlobalScope('warehouse_access')->where('is_active', true)->orderBy('code')->get();

        $to = $existing?->to_warehouse_id ?? ($request->integer('to') ?: null);
        $from = $existing?->from_warehouse_id ?? ($request->integer('from') ?: null);
        if (! $to && $requesters->count() === 1) {
            $to = $requesters->first()->id;
        }
        if (! $from && $to) {
            $from = $requesters->firstWhere('id', $to)?->supply_warehouse_id;
        }

        return [
            'record' => [
                'id' => $existing?->id,
                'number' => $existing?->number,
                'to_warehouse_id' => $to,
                'from_warehouse_id' => $from,
                'request_date' => $existing?->request_date?->toDateString() ?? now()->toDateString(),
                'needed_by' => $existing?->needed_by?->toDateString(),
                'reference' => $existing?->reference,
                'notes' => $existing?->notes,
                'items' => $existing ? $existing->items->map(fn ($item) => [
                    'product_variant_id' => (string) $item->product_variant_id,
                    'qty_requested' => (string) $item->qty_requested,
                    'notes' => $item->notes ?? '',
                ])->values()->all() : [],
            ],
            'requesters' => $requesters,
            'suppliers' => $suppliers,
            // Gudang cadangan tiap gudang peminta: bawaan gudang pemasok saat peminta dipilih.
            'supply_of' => $requesters->filter(fn ($w) => $w->supply_warehouse_id)->mapWithKeys(fn ($w) => [$w->id => $w->supply_warehouse_id])->all(),
            'variants' => GoodsReceipts::variantOptions(withCarton: true),
        ];
    }

    /** Pengguna boleh mengirim barang untuk permintaan ini (punya akses gudang pemasok + hak transfer). */
    public static function canSend(StockRequest $request, User $user): bool
    {
        $ids = WarehouseAccess::ids();

        return $request->isOpen() && $user->can('inventory.create') && ($ids === null || in_array($request->from_warehouse_id, $ids, true));
    }

    /** Pengguna boleh mengubah / menutup permintaan ini (punya akses gudang peminta atau pemasok + hak requests.create). */
    public static function canManage(StockRequest $request, User $user): bool
    {
        $ids = WarehouseAccess::ids();

        return $user->can('requests.create') && ($ids === null || in_array($request->to_warehouse_id, $ids, true) || in_array($request->from_warehouse_id, $ids, true));
    }

    public static function loadDetail(StockRequest $request): StockRequest
    {
        return $request->load([
            'fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'toWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'creator', 'closer',
            'items.variant.product.unit',
        ]);
    }

    /**
     * Transfer yang memenuhi permintaan ini (termasuk yang dibatalkan), terbaru dulu,
     * dengan jumlah dikirim / diterima khusus untuk permintaan ini.
     *
     * @return Collection<int, WarehouseTransfer>
     */
    public static function shipments(StockRequest $request): Collection
    {
        $itemIds = $request->items->pluck('id');

        return WarehouseTransfer::withoutGlobalScope('warehouse_access')
            ->whereHas('items', fn ($q) => $q->whereIn('stock_request_item_id', $itemIds))
            ->with(['creator', 'receiver', 'items' => fn ($q) => $q->whereIn('stock_request_item_id', $itemIds)])
            ->latest('transfer_date')->latest('id')
            ->get();
    }

    /** URL form Transfer yang terisi sisa permintaan-permintaan ini (`?request=1,2`). */
    public static function sendUrl(array $ids): string
    {
        return Frontend::url('inventory.transfers.create', ['request' => implode(',', $ids)]);
    }

    /**
     * Permintaan terbuka yang dipilih untuk dikirim lewat satu transfer: harus satu gudang
     * pemasok (yang bisa diakses) dan satu gudang peminta. Mengembalikan null bila tidak cocok.
     *
     * @return array{requests: Collection<int, StockRequest>, from: int, to: int}|null
     */
    public static function forTransfer(string $param): ?array
    {
        $ids = collect(explode(',', $param))->map(fn ($v) => (int) trim($v))->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return null;
        }

        $requests = StockRequest::query()->open()->whereIn('id', $ids)->with('items.variant.product')->orderBy('id')->get();
        if ($requests->count() !== $ids->count()) {
            return null;
        }
        if ($requests->pluck('from_warehouse_id')->unique()->count() !== 1 || $requests->pluck('to_warehouse_id')->unique()->count() !== 1) {
            return null;
        }

        $ids = WarehouseAccess::ids();
        $from = (int) $requests->first()->from_warehouse_id;
        if ($ids !== null && ! in_array($from, $ids, true)) {
            return null;
        }

        return ['requests' => $requests, 'from' => $from, 'to' => (int) $requests->first()->to_warehouse_id];
    }

    /**
     * Ringkasan permintaan untuk baris / header transfer: [{id, number, url}] unik.
     *
     * @return list<array{id: int, number: string, url: string}>
     */
    public static function summary(WarehouseTransfer $transfer): array
    {
        return $transfer->items->map(fn ($item) => $item->requestItem?->request)->filter()->unique('id')->sortBy('number')
            ->map(fn (StockRequest $r) => ['id' => $r->id, 'number' => $r->number, 'url' => Frontend::url('inventory.requests.show', $r)])->values()->all();
    }
}
