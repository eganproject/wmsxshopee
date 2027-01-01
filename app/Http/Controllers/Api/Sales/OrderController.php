<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Concerns\ResolvesSkuTarget;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\OrderSavedFilterController;
use App\Http\Controllers\Sales\SalesOrderController;
use App\Models\SalesOrder;
use App\Models\ShopeeSkuMapping;
use App\Models\TiktokSkuMapping;
use App\Models\Warehouse;
use App\Services\AlertService;
use App\Services\FulfillmentScan;
use App\Services\MarketplaceOrderRelink;
use App\Services\SalesOrderService;
use App\Services\Shopee\ShopeeLogistics;
use App\Services\Tiktok\TiktokLogistics;
use App\Support\Frontend;
use App\Support\Sales\OrderBulkActions;
use App\Support\Sales\OrderDetail;
use App\Support\Sales\OrderList;
use App\Support\Sales\OrderRow;
use App\Support\Sales\Orders;
use App\Support\Sales\PendingTracking;
use App\Support\Sales\Picking;
use App\Support\Sales\SavedFilters;
use App\Support\SkuTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Daftar & detail Pesanan untuk frontend Next.js (/app/pesanan). Parameter query daftar
 * sama persis dengan halaman Blade /sales/orders (OrderList), jadi tautan lama tetap berlaku.
 * Aksi satu pesanan mengembalikan {type, message, failures, redirect?} seperti aksi massal.
 */
class OrderController extends Controller
{
    use ResolvesSkuTarget;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        // Tautan lama sebelum status "Sudah Diambil" berganti nama jadi "Sedang Diambil".
        if ($request->input('status') === 'picked') {
            $request->merge(['status' => 'picking']);
        }

        $defaultDates = OrderList::applyDefaultDates($request);
        $status = (string) $request->input('status');
        $tab = fn ($query) => $query->when($status !== '', fn ($q) => $q->inListTab($status));

        $query = $tab(OrderList::filtered($request))
            ->with(['warehouse', 'courier', 'looseItems.variant.product', 'bundles.bundle'])
            ->withSum('items', 'qty');
        OrderList::sorted($query, (string) $request->input('sort'));

        $perPage = in_array($request->integer('per_page'), SalesOrderController::PER_PAGE, true) ? $request->integer('per_page') : SalesOrderController::PER_PAGE[0];
        $orders = $query->paginate($perPage)->withQueryString();

        // Jumlah per tab mengikuti filter yang sedang dipakai (selain tab status itu sendiri).
        $counts = OrderList::filtered($request)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
        $counts['completed'] = OrderList::filtered($request)->inListTab('completed')->count();
        $counts['shipped'] = ($counts['shipped'] ?? 0) - $counts['completed'];

        // Jumlah per chip status marketplace: ikut tab status gudang & filter lain, kecuali chip itu sendiri.
        $marketplaceBase = fn () => $tab(OrderList::filtered($request, false));
        $marketplaceCounts = collect();
        $marketplaceBase()->toBase()
            ->where(fn ($q) => $q->whereNotNull('shopee_order_status')->orWhereNotNull('tiktok_order_status'))
            ->groupBy('shopee_order_status', 'tiktok_order_status', 'tiktok_cancel_requested')
            ->selectRaw('shopee_order_status, tiktok_order_status, tiktok_cancel_requested, COUNT(*) as total')
            ->get()
            ->each(function ($row) use ($marketplaceCounts) {
                $key = SalesOrder::marketplaceStatusKey($row->shopee_order_status, $row->tiktok_order_status, (bool) $row->tiktok_cancel_requested);
                if ($key) {
                    $marketplaceCounts[$key] = ($marketplaceCounts[$key] ?? 0) + $row->total;
                }
            });

        $marketplaceFilter = (string) $request->input('mp');
        $qcFilter = in_array($request->input('qc'), ['skipped', 'unchecked', 'checked'], true) ? (string) $request->input('qc') : null;
        $qcSkipCount = $tab(OrderList::filtered($request->duplicate(collect($request->query())->except(['qc', 'page'])->all())))->qcSkipped('unchecked')->count();

        $cancelRequests = SalesOrder::query()->cancelRequestedOpen()
            ->with('warehouse:id,code')
            ->orderByRaw("CASE status WHEN 'packed' THEN 0 WHEN 'picking' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->get(['id', 'number', 'status', 'warehouse_id', 'shopee_shop_id', 'tiktok_shop_id', 'shopee_order_status', 'tiktok_order_status', 'tiktok_cancel_requested', 'tracking_number']);

        $currentQuery = collect($request->query())->only(OrderSavedFilterController::KEYS)->except($defaultDates ? ['from', 'to'] : [])->filter(fn ($v) => is_string($v) && $v !== '')->all();
        $outbound = $request->input('kind') === 'outbound';
        $today = now()->toDateString();
        $legacyShopee = ['courier_pending' => 'Belum discan kurir', 'courier_overdue' => 'Belum discan kurir > '.config('alerts.courier_scan_hours').' jam', 'shopee_ahead' => 'Dikirim di Shopee, belum di gudang', 'unmapped' => 'SKU belum dipetakan'];

        return response()->json([
            'query' => collect($request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all(),
            'default_dates' => $defaultDates,
            'speed_groups' => OrderList::speedGroups($request),
            'source_groups' => OrderList::sourceGroups($request),
            'tabs' => collect(['' => ['label' => 'Semua', 'hint' => 'Seluruh pesanan manual, Shopee dan TikTok sesuai filter yang sedang dipakai, dari Draft sampai Batal.', 'next' => null]] + SalesOrder::LIST_TABS)
                ->map(fn (array $meta, string $key) => [
                    'key' => $key,
                    'label' => $meta['label'],
                    'hint' => $meta['hint'],
                    'next' => $meta['next'] ?? null,
                    'total' => $key === '' ? (int) $counts->sum() : (int) ($counts[$key] ?? 0),
                ])->values(),
            'marketplace' => [
                'total' => (int) $marketplaceCounts->sum(),
                'statuses' => collect(SalesOrder::MARKETPLACE_STATUSES)
                    ->filter(fn (array $meta, string $key) => ($marketplaceCounts[$key] ?? 0) || $marketplaceFilter === $key)
                    ->map(fn (array $meta, string $key) => [
                        'key' => $key,
                        'label' => $meta['label'],
                        'hint' => $meta['hint'],
                        'total' => (int) ($marketplaceCounts[$key] ?? 0),
                        'urgent' => $key === 'cancel_requested' && ($marketplaceCounts[$key] ?? 0) > 0,
                    ])->values(),
                'out_of_sync' => $marketplaceBase()->outOfSync()->count(),
                'legacy_shopee' => $request->filled('shopee')
                    ? (in_array($request->input('shopee'), ['courier_pending', 'courier_overdue', 'unmapped'], true) ? '' : 'Shopee: ')
                        .($legacyShopee[$request->input('shopee')] ?? (SalesOrder::SHOPEE_STATUSES[$request->input('shopee')]['label'] ?? $request->input('shopee')))
                    : null,
            ],
            'qc' => [
                'filter' => $qcFilter,
                'count' => $qcSkipCount,
                'banner' => $qcSkipCount && ! $qcFilter && in_array($status, ['', 'shipped', 'completed'], true),
            ],
            'cancel_requests' => [
                'total' => $cancelRequests->count(),
                'packed' => $cancelRequests->where('status', 'packed')->count(),
                'items' => $cancelRequests->take(8)->map(fn (SalesOrder $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'status' => $o->status,
                    'status_label' => $o->statusLabel(),
                    'platform' => $o->marketplacePlatform(),
                    'warehouse' => $o->warehouse?->code,
                    'url' => Frontend::url('sales.orders.show', $o),
                ])->values(),
                'show_all' => $marketplaceFilter !== 'cancel_requested' || $request->hasAny(['status', 'platform', 'channel', 'courier', 'speed', 'warehouse', 'search']),
            ],
            'chips' => [
                'kinds' => collect(['' => 'Semua'] + SalesOrder::KINDS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'purposes' => $outbound ? collect(['' => 'Semua'] + SalesOrder::OUTBOUND_PURPOSES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values() : null,
                // Dipakai saat saklar Sumber = Marketplace: 'marketplace' = Shopee dan TikTok.
                'platforms' => collect(['marketplace' => 'Semua', 'shopee' => 'Shopee', 'tiktok' => 'TikTok'])->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'shops' => OrderList::shopChips($request)->values(),
                'couriers' => OrderList::courierChips($request)->values(),
                'expeditions' => OrderList::expeditionChips($request)->map(fn (array $meta, string $key) => ['value' => $key] + $meta)->values(),
            ],
            'saved_filters' => SavedFilters::for($user)->map(fn ($saved) => [
                'id' => $saved->id,
                'name' => $saved->name,
                'query' => $saved->query,
                'active' => $saved->query == $currentQuery,
                'delete_url' => route('api.sales.orders.saved-filters.destroy', $saved),
            ])->values(),
            'current_query' => (object) $currentQuery,
            'options' => [
                'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name']),
                'shipping_methods' => collect(SalesOrder::SHIPPING_METHODS)->map(fn (array $meta, string $key) => ['value' => $key, 'label' => $meta['label'], 'icon' => $meta['icon']])->values(),
                'search_fields' => collect(SalesOrderController::SEARCH_FIELDS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'date_fields' => collect(SalesOrderController::DATE_FIELDS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'sorts' => collect(SalesOrderController::SORTS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
                'per_page' => SalesOrderController::PER_PAGE,
                'quick_dates' => [
                    ['label' => 'Hari Ini', 'from' => $today, 'to' => $today],
                    ['label' => '7 Hari', 'from' => now()->subDays(6)->toDateString(), 'to' => $today],
                    ['label' => '30 Hari', 'from' => now()->subDays(29)->toDateString(), 'to' => $today],
                ],
            ],
            'search_terms' => count(OrderList::searchTerms($request)),
            'buyer_notes' => $status === 'confirmed' ? [
                'count' => $tab(OrderList::filtered($request))->withBuyerNote()->count(),
                'url' => route('api.sales.orders.buyer-notes', $request->except(['page', 'per_page'])),
            ] : null,
            'orders' => $orders->getCollection()->map(fn (SalesOrder $order) => OrderRow::toArray($order, $user, (bool) $qcFilter))->values(),
            'pagination' => [
                'total' => $orders->total(),
                'per_page' => $orders->perPage(),
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
            ],
            'can' => [
                'create' => $user->can('sales.create'),
                'fulfill' => $user->can('sales.fulfill'),
                'confirm' => $user->can('sales.confirm'),
                'skip_scan' => $user->can('sales.skip_scan'),
            ],
            'urls' => [
                'blade' => route('sales.orders.index', $request->query()),
                'export' => route('sales.orders.index', [...$request->except(['page', 'ids']), 'export' => 'xlsx']),
                'create' => Frontend::url('sales.orders.create', $outbound ? ['kind' => 'outbound'] : []),
                'bulk_pick' => route('api.sales.orders.pick.bulk'),
                'bulk_shipment' => route('api.sales.orders.shipment.bulk'),
                'bulk_qc_check' => route('api.sales.orders.qc-skip-check.bulk'),
                'labels' => route('sales.orders.shipping-labels'),
                'pick_list_bulk' => route('sales.orders.pick-list.bulk'),
                'invoice' => route('sales.orders.invoice'),
                'pending_tracking' => Frontend::url('sales.orders.pending-tracking'),
                'saved_filter_store' => route('api.sales.orders.saved-filters.store'),
            ],
        ]);
    }

    /** Halaman "Cek Resi Pending": resi terbit sebelum hari ini yang belum diserahkan / belum discan kurir. */
    public function pendingTracking(Request $request): JsonResponse
    {
        return response()->json(PendingTracking::payload($request));
    }

    /** Isi modal "Catatan Pembeli": pesanan Dikonfirmasi yang punya catatan, ikut filter daftar. */
    public function buyerNotes(Request $request): JsonResponse
    {
        OrderList::applyDefaultDates($request);

        $query = OrderList::filtered($request)
            ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
            ->withBuyerNote()
            ->with(['courier:id,name']);
        $total = $query->count();
        OrderList::sorted($query, (string) $request->input('sort'));

        return response()->json([
            'total' => $total,
            'orders' => $query->limit(500)->get()->map(fn (SalesOrder $order) => [
                'id' => $order->id,
                'number' => $order->number,
                'external_number' => $order->external_number,
                'tracking_number' => $order->tracking_number,
                'platform' => $order->marketplacePlatform(),
                'channel' => $order->channel_name ?? 'Manual',
                'courier' => $order->courier?->name,
                'note' => $order->buyerNote(),
                'url' => Frontend::url('sales.orders.show', $order),
            ])->values(),
        ]);
    }

    /** Riwayat operasi satu pesanan untuk panel samping. */
    public function history(SalesOrder $order): JsonResponse
    {
        $logs = $order->activityLogs()->with('user:id,name')->limit(50)->get();

        return response()->json([
            'order' => [
                'number' => $order->number,
                'channel' => $order->channel_name ?? 'Manual',
                'external_number' => $order->external_number,
                'url' => Frontend::url('sales.orders.show', $order),
                'synced_at' => $order->marketplaceSyncedAt()?->format('d/m/Y H:i'),
            ],
            'logs' => $logs->map(fn ($log) => [
                'id' => $log->id,
                'event' => $log->event,
                'event_label' => $log->eventLabel(),
                'description' => $log->description,
                'user' => $log->user?->name ?? $log->user_name ?? 'Sistem',
                'at' => $log->created_at->format('d/m/Y H:i'),
                'at_full' => $log->created_at->format('d/m/Y H:i:s'),
                'changes' => $log->hasDiff() ? $log->diffRows() : [],
            ])->values(),
        ]);
    }

    public function show(SalesOrder $order, OrderDetail $detail, Request $request): JsonResponse
    {
        return response()->json($detail->toArray($order, $request->user()));
    }

    public function confirm(SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        $service->confirm($order);

        return $this->result("Pesanan {$order->number} dikonfirmasi. Stok sudah dicadangkan.");
    }

    /** Kembali ke draft lalu buka form edit, sama seperti tombol Ke Draft di halaman lama. */
    public function reopen(SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        $service->reopen($order);

        return $this->result("{$order->number} dikembalikan ke draft. Cadangan stok dilepas sampai dikonfirmasi lagi.", redirect: Frontend::url('sales.orders.edit', $order));
    }

    /** Data form Pesanan Baru (?kind=outbound untuk Barang Keluar Manual) atau Edit draft. */
    public function form(Request $request, ?SalesOrder $order = null): JsonResponse
    {
        if ($order && ! $order->isEditable()) {
            return response()->json([
                'locked' => true,
                'message' => "{$order->number} sudah {$order->statusLabel()} dan tidak bisa diubah.",
                'redirect' => Frontend::url('sales.orders.show', $order),
            ]);
        }

        $order?->load(['looseItems', 'bundles']);

        return response()->json(Orders::formApi(
            $order,
            $request->query('kind') === 'outbound',
            $request->user(),
            $order ? route('api.sales.orders.update', $order) : route('api.sales.orders.store'),
        ));
    }

    public function store(Request $request, SalesOrderService $service): JsonResponse
    {
        $order = Orders::store($request, $service);

        return $this->saved($request, $order, $service, 'disimpan sebagai draft');
    }

    public function update(Request $request, SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        Orders::update($request, $order, $service);

        return $this->saved($request, $order, $service, 'diperbarui');
    }

    /** Setelah simpan: ke detail; gagal konfirmasi → toast peringatan + alasan ikut di pesan. */
    private function saved(Request $request, SalesOrder $order, SalesOrderService $service, string $verb): JsonResponse
    {
        $result = Orders::afterSave($request, $order, $service, $verb);
        $reasons = collect($result['errors'])->flatten()->implode(' ');

        return $this->result(trim($result['message'].' '.$reasons), $result['type'], Frontend::url('sales.orders.show', $order));
    }

    /** Halaman Picking: usulan bin + stok bebas per bin. Tidak bisa dibuka → {blocked, message, redirect}. */
    public function picking(Request $request, SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        if ($blocked = Picking::blocked($order, $service)) {
            return response()->json(['blocked' => true, 'message' => $blocked, 'redirect' => Frontend::url('sales.orders.show', $order)]);
        }

        return response()->json(['blocked' => false, ...Picking::api($order, $service, $request->user())]);
    }

    public function pick(Request $request, SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        $message = Picking::pick($request, $order, $service);

        return $this->result($message, redirect: Frontend::url('sales.orders.show', $order));
    }

    public function cancel(Request $request, SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        $data = $request->validate(['cancel_reason' => ['nullable', 'string', 'max:255']], [], ['cancel_reason' => 'alasan batal']);

        $service->cancel($order, $data['cancel_reason'] ?? null);

        return $this->result("Pesanan {$order->number} dibatalkan. Cadangan stok dilepas.");
    }

    public function destroy(SalesOrder $order): JsonResponse
    {
        if (! $order->isEditable()) {
            throw ValidationException::withMessages(['order' => "{$order->number} bukan draft sehingga tidak bisa dihapus. Batalkan saja pesanannya."]);
        }

        $order->delete();

        return $this->result("Draft pesanan {$order->number} berhasil dihapus.", redirect: Frontend::url('sales.orders.index', $order->isOutbound() ? ['kind' => 'outbound'] : []));
    }

    public function handToCustomer(Request $request, SalesOrder $order, SalesOrderService $service): JsonResponse
    {
        abort_unless($order->isSelfPickup(), 403, 'Hanya pesanan yang diambil pembeli.');

        $service->ship($order, [], $request->user()->id);
        $order->refresh()->load('movement');

        return $this->result("Pesanan {$order->number} diserahkan ke {$order->customer_name}. Stok keluar lewat {$order->movement->number}.");
    }

    /** Form "Kirim tanpa Serah Terima" di halaman detail. */
    public function ship(Request $request, SalesOrder $order, SalesOrderService $service, FulfillmentScan $scan): JsonResponse
    {
        // Sama dengan serah terima scan: paket yang diajukan batal / belum diatur pengirimannya ditahan.
        $scan->ensureMarketplaceReady($order);

        $data = $request->validate([
            'courier_id' => ['required', 'integer', Rule::exists('couriers', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $order->courier_id))],
            'courier_service' => ['nullable', 'string', 'max:50'],
            'tracking_number' => ['required', 'string', 'max:100'],
        ], [], [
            'courier_id' => 'kurir',
            'courier_service' => 'layanan',
            'tracking_number' => 'nomor resi',
        ]);

        if ($taken = SalesOrder::trackingUsedBy($data['tracking_number'], $order->id)) {
            throw ValidationException::withMessages(['tracking_number' => "Nomor resi ini sudah dipakai {$taken}."]);
        }

        $service->ship($order, [
            'courier_id' => (int) $data['courier_id'],
            'courier_service' => $data['courier_service'] ?? null,
            'tracking_number' => trim($data['tracking_number']),
        ], $request->user()->id);
        $order->refresh()->load('movement');

        return $this->result("Pesanan {$order->number} dikirim. Stok keluar lewat {$order->movement->number}.");
    }

    /** Tandai satu pesanan terlewat QC sudah dicek (banner di halaman detail). */
    public function qcSkipCheck(Request $request, SalesOrder $order): JsonResponse
    {
        $data = $request->validate(['qc_skip_note' => ['nullable', 'string', 'max:255']], [], ['qc_skip_note' => 'catatan']);

        if (! $order->skippedQc()) {
            throw ValidationException::withMessages(['order' => "{$order->number} tidak terlewat QC; pesanan ini dikirim lewat proses gudang biasa."]);
        }

        if ($order->qc_skip_checked_at) {
            throw ValidationException::withMessages(['order' => "{$order->number} sudah dicek oleh {$order->qcSkipChecker?->name} pada {$order->qc_skip_checked_at->format('d/m/Y H:i')}."]);
        }

        $order->update([
            'qc_skip_checked_at' => now(),
            'qc_skip_checked_by' => $request->user()->id,
            'qc_skip_note' => filled($data['qc_skip_note'] ?? null) ? trim($data['qc_skip_note']) : null,
        ]);
        AlertService::forget($request->user());

        return $this->result("Pesanan {$order->number} ditandai sudah dicek.");
    }

    /** Pilihan produk / paket Optima untuk kartu "SKU belum terhubung" (butuh hak pemetaan toko itu). */
    public function skuTargets(Request $request, SalesOrder $order): JsonResponse
    {
        abort_unless($order->isMarketplace(), 404);
        abort_unless($request->user()->can($order->marketplacePlatform().'.mapping'), 403);

        return response()->json(SkuTargets::lookup($request->string('q')->toString()));
    }

    /** Petakan SKU marketplace yang belum terhubung langsung dari halaman detail (OrderSkuMappingController). */
    public function mapSku(Request $request, SalesOrder $order): JsonResponse
    {
        $request->validate(['mapping_id' => ['required', 'integer'], 'target' => ['required', 'string']], [
            'target.required' => 'Pilih produk / paket Optima untuk SKU ini.',
        ]);

        if ($order->shopee_shop_id) {
            abort_unless($request->user()->can('shopee.mapping'), 403);
            $mapping = ShopeeSkuMapping::where('shopee_shop_id', $order->shopee_shop_id)->findOrFail($request->integer('mapping_id'));
        } elseif ($order->tiktok_shop_id) {
            abort_unless($request->user()->can('tiktok.mapping'), 403);
            $mapping = TiktokSkuMapping::where('tiktok_shop_id', $order->tiktok_shop_id)->findOrFail($request->integer('mapping_id'));
        } else {
            abort(404);
        }

        $mapping->update($this->target($request->input('target')));
        $sku = $mapping->shopee_sku ?? $mapping->seller_sku ?? 'SKU';
        $note = $this->relinkOrders();

        $order->refresh();
        if ($order->hasStatus('draft')) {
            $problem = $order->shopee_sync_error ?? $order->tiktok_sync_error;

            return $this->result("{$sku} dipetakan.".$note.($problem ? ' Pesanan ini masih draft: '.$problem : ''), $problem ? 'error' : 'success');
        }

        return $this->result("{$sku} dipetakan.{$note}");
    }

    /**
     * Bentuk hasil aksi satu pesanan, sama dengan aksi massal supaya frontend memakai satu penangan.
     */
    private function result(string $message, string $type = 'success', ?string $redirect = null): JsonResponse
    {
        return response()->json(['type' => $type, 'message' => $message, 'failures' => [], 'redirect' => $redirect]);
    }

    public function bulkPick(Request $request, SalesOrderService $service): JsonResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:'.OrderBulkActions::MAX],
            'orders.*' => ['integer', 'distinct'],
        ], ['orders.required' => 'Pilih pesanan yang akan ditandai Sedang Diambil.', 'orders.max' => 'Maksimal :max pesanan sekali proses.']);

        return response()->json(OrderBulkActions::pick($data['orders'], $service));
    }

    public function bulkShipment(Request $request, ShopeeLogistics $logistics, TiktokLogistics $tiktok): JsonResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:'.OrderBulkActions::MAX],
            'orders.*' => ['integer'],
            'method' => ['required', Rule::in(array_keys(SalesOrder::SHIPPING_METHODS))],
        ], ['orders.required' => 'Pilih pesanan yang akan diatur pengirimannya.']);

        return response()->json(OrderBulkActions::arrangeShipment($data['orders'], $data['method'], $request->user(), $logistics, $tiktok));
    }

    public function bulkQcSkipCheck(Request $request): JsonResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:'.OrderBulkActions::MAX],
            'orders.*' => ['integer', 'distinct'],
            'qc_skip_note' => ['nullable', 'string', 'max:255'],
        ], ['orders.required' => 'Pilih pesanan yang akan ditandai sudah dicek.', 'orders.max' => 'Maksimal :max pesanan sekali proses.'], ['qc_skip_note' => 'catatan']);

        return response()->json(OrderBulkActions::qcSkipCheck($data['orders'], $data['qc_skip_note'] ?? null, $request->user()));
    }

    /** Sinkronkan satu pesanan marketplace dari tombol di daftar. */
    public function resync(SalesOrder $order, MarketplaceOrderRelink $relink): JsonResponse
    {
        abort_unless($order->shopee_shop_id || $order->tiktok_shop_id, 404);

        try {
            $relink->resync($order);
        } catch (ValidationException $e) {
            return response()->json(['type' => 'error', 'message' => collect($e->errors())->flatten()->first(), 'failures' => []]);
        }

        $order->refresh();
        $problem = $order->shopee_sync_error ?? $order->tiktok_sync_error;

        if ($order->hasStatus('draft')) {
            return response()->json(['type' => 'error', 'message' => "{$order->number} sudah disinkron ulang, tapi masih draft".($problem ? ': '.$problem : '.'), 'failures' => []]);
        }

        return response()->json(['type' => 'success', 'message' => "{$order->number} sudah disinkron ulang".($problem ? '. '.$problem : ' dan siap diproses gudang.'), 'failures' => []]);
    }
}
