<?php

namespace App\Support\Inventory;

use App\Models\ProductVariant;
use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Models\WarehouseVariantSetting;
use App\Services\SalesOrderService;
use App\Services\WarehouseSupply;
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
            // Dalam perjalanan: pcs di transfer berstatus Dalam Perjalanan yang memenuhi PB ini (dikirim tapi belum sampai).
            ->withSum(['transferItems as items_sum_in_transit' => fn ($q) => $q->whereIn('warehouse_transfer_items.warehouse_transfer_id', self::sentTransferIds())], 'warehouse_transfer_items.qty')
            ->when($request->input('status') === 'open', fn ($q) => $q->open())
            ->when($request->filled('status') && $request->input('status') !== 'open', fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('warehouse'), fn ($q) => $q->where(fn ($q) => $q->where('from_warehouse_id', $request->integer('warehouse'))->orWhere('to_warehouse_id', $request->integer('warehouse'))))
            ->when($request->filled('from'), fn ($q) => $q->where('from_warehouse_id', $request->integer('from')))
            ->when($request->filled('to'), fn ($q) => $q->where('to_warehouse_id', $request->integer('to')))
            ->when($request->filled('creator'), fn ($q) => $q->where('created_by', $request->integer('creator')))
            ->when(ListDates::from($request), fn ($q, $date) => $q->whereDate('request_date', '>=', $date))
            ->when(ListDates::to($request), fn ($q, $date) => $q->whereDate('request_date', '<=', $date))
            // Kebutuhan: terlambat (masih terbuka, lewat tanggal dibutuhkan), hari ini, 7 hari ke depan, tanpa tanggal.
            ->when($request->input('due') === 'overdue', fn ($q) => $q->open()->whereDate('needed_by', '<', today()))
            ->when($request->input('due') === 'today', fn ($q) => $q->whereDate('needed_by', today()))
            ->when($request->input('due') === 'week', fn ($q) => $q->whereDate('needed_by', '>=', today())->whereDate('needed_by', '<=', today()->addDays(7)))
            ->when($request->input('due') === 'none', fn ($q) => $q->whereNull('needed_by'))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$request->string('search').'%')
                ->orWhere('reference', 'like', '%'.$request->string('search').'%')
                ->orWhere('notes', 'like', '%'.$request->string('search').'%')
                ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', '%'.$request->string('search').'%')
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$request->string('search').'%')))))
            ->latest('request_date')->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'warehouse', 'from', 'to', 'creator', 'date_from', 'date_to', 'due']);
    }

    /** Pilihan filter "Kebutuhan" (tanggal dibutuhkan) di daftar PB. */
    public const DUE_OPTIONS = [
        ['value' => 'overdue', 'label' => 'Terlambat'],
        ['value' => 'today', 'label' => 'Dibutuhkan hari ini'],
        ['value' => 'week', 'label' => 'Dibutuhkan 7 hari ke depan'],
        ['value' => 'none', 'label' => 'Tanpa tanggal kebutuhan'],
    ];

    /**
     * Pengguna yang pernah membuat PB (dalam gudang yang bisa diakses), untuk filter "Dibuat oleh".
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public static function creators(): Collection
    {
        return User::whereIn('id', StockRequest::query()->select('created_by'))->orderBy('name')->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name]);
    }

    /** Subquery id transfer berstatus Dalam Perjalanan (tanpa batas akses: gudang pemasok bisa di luar akses peminta). */
    public static function sentTransferIds(): \Illuminate\Database\Eloquent\Builder
    {
        return WarehouseTransfer::withoutGlobalScope('warehouse_access')->where('status', 'sent')->select('id');
    }

    /**
     * Pcs yang masih dalam perjalanan per baris permintaan: [id baris PB => pcs] dari transfer berstatus Dalam Perjalanan.
     *
     * @return array<int, int>
     */
    public static function inTransit(StockRequest $request): array
    {
        return WarehouseTransferItem::withoutGlobalScope('warehouse_access')
            ->whereIn('stock_request_item_id', $request->items->pluck('id'))
            ->whereIn('warehouse_transfer_id', self::sentTransferIds())
            ->groupBy('stock_request_item_id')
            ->selectRaw('stock_request_item_id, SUM(qty) as qty')
            ->pluck('qty', 'stock_request_item_id')
            ->map(fn ($q) => (int) $q)
            ->all();
    }

    /**
     * Info stok untuk form PB per SKU: stok & tersedia di gudang peminta, tersedia di gudang pemasok,
     * dalam perjalanan ke peminta, dan min/maks SKU per Gudang peminta.
     *
     * @param  list<int>  $variantIds
     * @return array<int, array{on_hand: int, available: int, supplier_available: int, transit: int, min: ?int, max: ?int}>
     */
    public static function stockInfo(int $to, int $from, array $variantIds): array
    {
        $variantIds = array_values(array_unique(array_filter(array_map('intval', $variantIds))));
        if (! $variantIds || $to <= 0) {
            return [];
        }
        $orders = app(SalesOrderService::class);
        $own = $orders->availability($to, $variantIds);
        $supplier = $from > 0 ? $orders->availability($from, $variantIds) : collect();
        $transit = app(WarehouseSupply::class)->inTransit($to, $variantIds);
        $settings = WarehouseVariantSetting::withoutGlobalScope('warehouse_access')->where('warehouse_id', $to)->whereIn('product_variant_id', $variantIds)->get()->keyBy('product_variant_id');

        return collect($variantIds)->mapWithKeys(fn ($id) => [$id => [
            'on_hand' => (int) ($own[$id]['on_hand'] ?? 0),
            'available' => (int) ($own[$id]['available'] ?? 0),
            'supplier_available' => (int) ($supplier[$id]['available'] ?? 0),
            'transit' => (int) ($transit[$id] ?? 0),
            'min' => $settings->get($id)?->min_qty,
            'max' => $settings->get($id)?->max_qty,
        ]])->all();
    }

    /**
     * Saran isi ulang gudang peminta (dari gudang cadangannya) sebagai baris PB: hanya SKU yang disarankan dikirim > 0.
     *
     * @return array{supply: ?array{id: int, code: string}, rows: list<array<string, mixed>>}
     */
    public static function suggestedRows(int $to): array
    {
        $warehouse = Warehouse::find($to);
        $rows = $warehouse ? app(WarehouseSupply::class)->suggestions($warehouse) : collect();
        $supply = $rows->first()?->supply;

        return [
            'supply' => $supply ? ['id' => $supply->id, 'code' => $supply->code] : null,
            'rows' => $rows->filter(fn ($row) => $row->qty > 0)->map(fn ($row) => [
                'variant_id' => $row->variant->id,
                'sku' => $row->variant->sku,
                'name' => trim($row->variant->product?->name.' · '.$row->variant->name, ' ·'),
                'qty' => (int) $row->qty,
                'qty_label' => $row->variant->cartonLabel((int) $row->qty),
                'available' => (int) $row->available,
                'transit' => (int) $row->transit,
                'min' => $row->min,
                'max' => $row->max,
                'source_free' => (int) $row->source_free,
                'urgent' => (bool) $row->urgent,
            ])->values()->all(),
        ];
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

    /**
     * Rute pemasok → peminta yang masih punya sisa permintaan terbuka (dalam gudang yang bisa
     * diakses), untuk pilihan rute di tampilan per SKU. Urutan = prioritas kerja pemasok: rute yang
     * bisa dikirim user dulu, lalu yang punya PB terlambat terbanyak, lalu sisa terbanyak.
     *
     * @return Collection<int, array{from: Warehouse, to: Warehouse, requests: int, overdue: int, remaining: int, can_send: bool}>
     */
    public static function openRoutes(User $user): Collection
    {
        $requests = StockRequest::query()->open()
            ->with(['fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'), 'toWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access')])
            ->withSum('items', 'qty_requested')->withSum('items', 'qty_sent')
            ->get();
        $ids = WarehouseAccess::ids();
        $canSend = $user->can('inventory.create');

        return $requests->groupBy(fn (StockRequest $r) => $r->from_warehouse_id.'-'.$r->to_warehouse_id)
            ->map(fn (Collection $group) => [
                'from' => $group->first()->fromWarehouse,
                'to' => $group->first()->toWarehouse,
                'requests' => $group->count(),
                'overdue' => $group->filter(fn (StockRequest $r) => $r->needed_by && $r->needed_by->isPast() && ! $r->needed_by->isToday())->count(),
                'remaining' => (int) $group->sum(fn ($r) => max(0, (int) $r->items_sum_qty_requested - (int) $r->items_sum_qty_sent)),
                'can_send' => $canSend && ($ids === null || in_array((int) $group->first()->from_warehouse_id, $ids, true)),
            ])
            ->filter(fn ($route) => $route['from'] && $route['to'])
            ->sortBy([
                fn ($a, $b) => (int) $b['can_send'] <=> (int) $a['can_send'],
                fn ($a, $b) => $b['overdue'] <=> $a['overdue'],
                fn ($a, $b) => $b['remaining'] <=> $a['remaining'],
                fn ($a, $b) => strcmp($a['from']->code, $b['from']->code),
                fn ($a, $b) => strcmp($a['to']->code, $b['to']->code),
            ])
            ->values();
    }

    /**
     * Baris permintaan terbuka satu rute yang masih punya sisa, urut prioritas pengiriman:
     * dibutuhkan paling dekat dulu (tanpa tanggal butuh paling akhir), lalu PB terlama.
     *
     * @return Collection<int, StockRequestItem>
     */
    public static function openItems(int $from, int $to): Collection
    {
        $requests = StockRequest::query()->open()->where('from_warehouse_id', $from)->where('to_warehouse_id', $to)
            ->with('items.variant.product.unit')->get()
            ->sortBy([
                fn (StockRequest $a, StockRequest $b) => ($a->needed_by === null) <=> ($b->needed_by === null),
                fn (StockRequest $a, StockRequest $b) => ($a->needed_by?->timestamp ?? 0) <=> ($b->needed_by?->timestamp ?? 0),
                fn (StockRequest $a, StockRequest $b) => $a->request_date->timestamp <=> $b->request_date->timestamp,
                fn (StockRequest $a, StockRequest $b) => $a->id <=> $b->id,
            ])->values();

        return $requests->flatMap(fn (StockRequest $r) => $r->items->filter(fn ($item) => $item->remaining() > 0 && $item->variant)->each->setRelation('request', $r))->values();
    }

    /**
     * Sisa permintaan satu rute digabung per SKU, dengan stok tersedia di gudang pemasok
     * dan daftar PB yang menyumbang. Dipakai tampilan "Per SKU" di menu Permintaan Barang.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function skuSummary(int $from, int $to): Collection
    {
        $items = self::openItems($from, $to);
        $availability = app(SalesOrderService::class)->availability($from, $items->pluck('product_variant_id')->unique()->values()->all());

        return $items->groupBy('product_variant_id')->map(function (Collection $group) use ($availability) {
            $variant = $group->first()->variant;
            $remaining = (int) $group->sum(fn ($item) => $item->remaining());
            $available = max(0, (int) ($availability[$variant->id]['available'] ?? 0));

            return [
                'variant_id' => $variant->id,
                'sku' => $variant->sku,
                'product' => $variant->product->name,
                'name' => $variant->name,
                'unit' => $variant->product->unit?->code,
                'per' => $variant->pcs_per_carton,
                'requested' => (int) $group->sum('qty_requested'),
                'sent' => (int) $group->sum('qty_sent'),
                'remaining' => $remaining,
                'remaining_label' => $variant->cartonLabel($remaining),
                'available' => $available,
                'short' => max(0, $remaining - $available),
                // Urutan PB = urutan alokasi otomatis saat dikirim.
                'requests' => $group->map(fn (StockRequestItem $item) => [
                    'id' => $item->request->id,
                    'number' => $item->request->number,
                    'remaining' => $item->remaining(),
                    'needed_by' => $item->request->needed_by?->format('d/m/Y'),
                    'overdue' => $item->request->needed_by && $item->request->needed_by->isPast() && ! $item->request->needed_by->isToday(),
                    'url' => Frontend::url('inventory.requests.show', $item->request),
                ])->values()->all(),
            ];
        })->sortBy('sku')->values();
    }

    /**
     * Bagi jumlah kirim per SKU ke baris-baris PB satu rute, urut prioritas openItems().
     * Jumlah melebihi total sisa tidak jadi baris (dilaporkan di `excess` agar form bisa
     * memperingatkan petugas). Mengembalikan null bila rute tidak valid / tidak boleh dikirim
     * user, atau tidak ada yang teralokasi.
     *
     * @param  array<int, int>  $qtyByVariant  [id varian => pcs]
     * @return array{rows: Collection<int, object>, requests: Collection<int, StockRequest>, from: int, to: int, excess: Collection<int, array{variant_id: int, sku: string, qty: int, allocated: int}>}|null
     */
    public static function allocate(int $from, int $to, array $qtyByVariant): ?array
    {
        $ids = WarehouseAccess::ids();
        if ($from <= 0 || $to <= 0 || $from === $to || ($ids !== null && ! in_array($from, $ids, true))) {
            return null;
        }

        $left = collect($qtyByVariant)->map(fn ($q) => max(0, (int) $q))->filter();
        $rows = self::openItems($from, $to)->filter(fn ($item) => $left->has($item->product_variant_id))->map(function (StockRequestItem $item) use (&$left) {
            $qty = min($item->remaining(), (int) $left->get($item->product_variant_id, 0));
            if ($qty <= 0) {
                return null;
            }
            $left->put($item->product_variant_id, $left->get($item->product_variant_id) - $qty);

            return (object) ['variant' => $item->variant, 'qty' => $qty, 'urgent' => false, 'note' => null, 'request_item' => $item];
        })->filter()->values();

        if ($rows->isEmpty()) {
            return null;
        }

        // Kelebihan di atas sisa PB (mis. sisa berubah sejak halaman per SKU dibuka): tidak dikirim, hanya diberitahukan.
        $asked = collect($qtyByVariant)->map(fn ($q) => max(0, (int) $q))->filter();
        $excess = $left->filter(fn ($q) => $q > 0)->map(fn ($q, $variantId) => [
            'variant_id' => (int) $variantId,
            'sku' => $rows->first(fn ($row) => $row->variant->id === (int) $variantId)?->variant->sku ?? (string) ProductVariant::withoutGlobalScopes()->whereKey($variantId)->value('sku'),
            'qty' => (int) $q,
            'allocated' => (int) $asked->get($variantId, 0) - (int) $q,
        ])->values();

        return ['rows' => $rows, 'requests' => $rows->map(fn ($row) => $row->request_item->request)->unique('id')->sortBy('number')->values(), 'from' => $from, 'to' => $to, 'excess' => $excess];
    }

    /** Parameter `sku=12:30,15:8` (id varian:pcs) dari tampilan per SKU → [id => pcs]. */
    public static function parseSkuParam(string $param): array
    {
        $out = [];
        foreach (explode(',', $param) as $pair) {
            [$id, $qty] = array_pad(explode(':', trim($pair), 2), 2, 0);
            if ((int) $id > 0 && (int) $qty > 0) {
                $out[(int) $id] = ($out[(int) $id] ?? 0) + (int) $qty;
            }
        }

        return $out;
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
