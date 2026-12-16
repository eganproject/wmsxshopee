<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\Courier;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SavedFilter;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Services\AlertService;
use App\Services\FulfillmentScan;
use App\Services\MarketplaceOrderRelink;
use App\Services\OrderSkuResolver;
use App\Services\SalesOrderService;
use App\Services\WarehouseSupply;
use App\Support\Activity;
use App\Support\Barcodes;
use App\Support\PickPath;
use App\Support\PickWave;
use App\Support\ShopeeIncome;
use App\Support\XlsxCell;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SalesOrderController extends Controller
{
    /** Pilihan jumlah baris per halaman di daftar pesanan. */
    public const PER_PAGE = [20, 50, 100];

    /** Kolom pencarian daftar pesanan (seperti pilihan "No. Pesanan / Resi / SKU" di Ginee). */
    public const SEARCH_FIELDS = [
        '' => 'Semua kolom',
        'number' => 'No. pesanan',
        'tracking' => 'No. resi',
        'sku' => 'SKU',
        'customer' => 'Pembeli',
    ];

    /** Jenis waktu untuk filter tanggal. */
    public const DATE_FIELDS = [
        '' => 'Tanggal pesanan',
        'deadline' => 'Batas kirim',
        'shipped' => 'Tanggal dikirim',
        'printed' => 'Tanggal cetak resi',
    ];

    /** Urutan daftar pesanan. */
    public const SORTS = [
        '' => 'Terbaru',
        'oldest' => 'Terlama',
        'deadline' => 'Batas kirim terdekat',
    ];

    /** Rentang tanggal bawaan daftar pesanan: 30 hari terakhir. */
    public static function defaultDates(): array
    {
        return ['from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()];
    }

    /** Batas jumlah nomor yang ditempel sekaligus di kotak cari. */
    private const MAX_SEARCH_TERMS = 500;

    public function index(Request $request): View|BinaryFileResponse|RedirectResponse
    {
        // Tautan lama sebelum status "Sudah Diambil" berganti nama jadi "Sedang Diambil".
        if ($request->input('status') === 'picked') {
            return redirect()->route('sales.orders.index', ['status' => 'picking', ...$request->except('status')]);
        }

        // Bawaan: 30 hari terakhir (tanggal pesanan), kecuali sedang mencari nomor, membuka tautan
        // antrean kerja (notifikasi, Terlewat QC) atau memilih "Semua tanggal" (dates=all).
        if (! $request->hasAny(['from', 'to', 'dates', 'search', 'shopee', 'qc'])) {
            $request->merge(self::defaultDates());
        }
        $defaultDates = $request->only(['from', 'to']) === self::defaultDates() && blank($request->input('date_by'));

        $query = $this->filtered($request)
            ->with(['warehouse', 'courier', 'looseItems.variant.product', 'bundles.bundle'])
            ->withSum('items', 'qty')
            ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')));
        $this->sorted($query, (string) $request->input('sort'));

        if ($request->input('export') === 'xlsx') {
            return $this->export($request, $query);
        }

        $perPage = in_array($request->integer('per_page'), self::PER_PAGE, true) ? $request->integer('per_page') : self::PER_PAGE[0];
        $orders = $query->paginate($perPage)->withQueryString();

        // Jumlah per tab mengikuti filter yang sedang dipakai (selain tab status itu sendiri).
        $counts = $this->filtered($request)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
        // Tab Selesai diambil dari tab Dikirim, supaya jumlah Semua tetap sama.
        $counts['completed'] = $this->filtered($request)->inListTab('completed')->count();
        $counts['shipped'] = ($counts['shipped'] ?? 0) - $counts['completed'];

        // Jumlah per chip status marketplace: ikut tab status gudang & filter lain, kecuali chip itu sendiri.
        $marketplaceBase = fn () => $this->filtered($request, false)
            ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')));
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

        return view('sales.orders.index', [
            'orders' => $orders,
            'defaultDates' => $defaultDates,
            'counts' => $counts,
            'marketplaceCounts' => $marketplaceCounts,
            'outOfSyncCount' => $marketplaceBase()->outOfSync()->count(),
            // Chip "Terlewat QC": belum dicek supervisor, mengikuti filter lain kecuali filter QC itu sendiri.
            'qcSkipCount' => $this->filtered($request->duplicate(collect($request->query())->except(['qc', 'page'])->all()))
                ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
                ->qcSkipped('unchecked')->count(),
            // Banner "Pembeli minta batal": tidak ikut filter/tab, supaya selalu terlihat di semua tab.
            'cancelRequests' => SalesOrder::query()->cancelRequestedOpen()
                ->with('warehouse:id,code')
                ->orderByRaw("CASE status WHEN 'packed' THEN 0 WHEN 'picking' THEN 1 ELSE 2 END")
                ->orderBy('id')
                ->get(['id', 'number', 'status', 'warehouse_id', 'shopee_shop_id', 'tiktok_shop_id', 'shopee_order_status', 'tiktok_order_status', 'tiktok_cancel_requested', 'tracking_number']),
            // Data per baris untuk aksi massal: tombol hanya muncul untuk pesanan yang bisa diproses.
            'bulkRows' => $orders->getCollection()->mapWithKeys(fn (SalesOrder $order) => [$order->id => [
                'arrange' => $order->canBulkArrangeShipment(),
                'arranged' => $order->shipmentAlreadyArranged(),
                'manual' => ! $order->isMarketplace() && $order->canArrangeShipment(),
                'label' => $order->hasShippingLabel(),
                'reprint' => $order->hasShippingLabel() && $order->isLabelPrinted(),
                'pick' => $order->canBulkPick(),
                'picklist' => $order->hasStatus(...SalesOrder::RESERVING),
                'qc' => $order->needsQcSkipCheck(),
            ]]),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'shops' => $this->shopChips($request),
            'couriers' => $this->courierChips($request),
            'expeditions' => $this->expeditionChips($request),
            'savedFilters' => SavedFilter::where('user_id', $request->user()->id)->where('page', OrderSavedFilterController::PAGE)->orderBy('name')->get(),
            'searchTerms' => count($this->searchTerms($request)),
            // Tombol "Catatan Pembeli" di tab Dikonfirmasi: jumlah pesanan yang punya catatan, ikut filter yang dipakai.
            'buyerNotesCount' => $request->input('status') === 'confirmed' ? $this->filtered($request)->inListTab('confirmed')->withBuyerNote()->count() : 0,
        ]);
    }

    /**
     * Isi modal "Catatan Pembeli": nomor resi + catatan pesanan yang punya catatan saja,
     * mengikuti tab dan filter daftar yang sedang dibuka (dimuat lewat fetch).
     */
    public function buyerNotes(Request $request): View
    {
        if (! $request->hasAny(['from', 'to', 'dates', 'search', 'shopee', 'qc'])) {
            $request->merge(self::defaultDates());
        }

        $query = $this->filtered($request)
            ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
            ->withBuyerNote()
            ->with(['courier:id,name']);
        $total = $query->count();
        $this->sorted($query, (string) $request->input('sort'));

        return view('sales.orders._buyer-notes', [
            'orders' => $query->limit(500)->get(),
            'total' => $total,
        ]);
    }

    public function create(Request $request): View
    {
        $outbound = $request->query('kind') === 'outbound';

        return view('sales.orders.create', [
            'order' => new SalesOrder($outbound
                ? ['order_date' => now(), 'delivery_type' => 'courier', 'kind' => 'outbound']
                : ['order_date' => now(), 'delivery_type' => 'courier', 'payment_status' => 'unpaid', 'kind' => 'sale']),
            ...$this->formData(),
        ]);
    }

    public function store(Request $request, SalesOrderService $service): RedirectResponse
    {
        $data = $this->validated($request);

        $order = DB::transaction(function () use ($request, $data, $service) {
            $order = SalesOrder::create([
                ...$data['header'],
                'number' => SalesOrder::nextNumber($data['header']['kind']),
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $service->fillLines($order, $data['items'], $data['bundles']);

            return $order;
        });

        return $this->afterSave($request, $order, $service, 'disimpan sebagai draft');
    }

    public function show(SalesOrder $order, SalesOrderService $service, WarehouseSupply $supply, OrderSkuResolver $skus): View
    {
        $order->load(['warehouse', 'courier', 'creator', 'movement', 'arranger', 'qcChecker', 'handover', 'items.variant.product.unit', 'items.picks.location', 'bundles.bundle.items', 'returns.items', 'qcHolder', 'qcSubstitutions.fromVariant', 'qcSubstitutions.toVariant', 'qcSubstitutions.user', 'qcManualCounts.variant', 'qcManualCounts.user']);

        $draft = $order->hasStatus('draft');

        return view('sales.orders.show', [
            'order' => $order,
            // Stok yang bisa dipesan: gudang ini + gudang cadangannya (bila ada).
            'availability' => $draft ? $supply->sellable($order->warehouse_id, $order->items->pluck('product_variant_id')->all(), $order->id)->map(fn ($row) => ['available' => $row['sellable']]) : collect(),
            'bundleAvailability' => $draft ? $supply->bundleSellable($order->warehouse_id, $order->bundles->pluck('bundle')->unique('id')) : collect(),
            // Pesanan yang diterima dari stok gudang cadangan: menunggu transfer sebelum picking.
            'shortage' => $order->hasStatus('confirmed') ? $service->shortage($order) : collect(),
            // SKU marketplace yang belum terhubung, dengan saran produk mirip.
            'unmappedSkus' => $draft ? $skus->unmapped($order) : collect(),
            'couriers' => Courier::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($order->courier_id, fn ($q) => $q->orWhere('id', $order->courier_id)))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function edit(SalesOrder $order): View|RedirectResponse
    {
        if (! $order->isEditable()) {
            return redirect()->route('sales.orders.show', $order)->with('error', "{$order->number} sudah {$order->statusLabel()} dan tidak bisa diubah.");
        }

        $order->load(['looseItems', 'bundles']);

        return view('sales.orders.edit', ['order' => $order, ...$this->formData($order)]);
    }

    public function update(Request $request, SalesOrder $order, SalesOrderService $service): RedirectResponse
    {
        abort_unless($order->isEditable(), 403, 'Hanya pesanan draft yang bisa diubah.');

        $data = $this->validated($request, $order);

        Activity::track($order, fn () => DB::transaction(function () use ($order, $data, $service) {
            // Diisi manual: tidak lagi dihubungkan ulang otomatis dari item marketplace.
            $order->update([...$data['header'], 'unmapped_skus' => null]);
            $service->fillLines($order, $data['items'], $data['bundles']);
        }));

        return $this->afterSave($request, $order, $service, 'diperbarui');
    }

    public function destroy(SalesOrder $order): RedirectResponse
    {
        if (! $order->isEditable()) {
            return back()->with('error', "{$order->number} bukan draft sehingga tidak bisa dihapus. Batalkan saja pesanannya.");
        }

        $order->delete();

        return redirect()->route('sales.orders.index')->with('success', "Draft pesanan {$order->number} berhasil dihapus.");
    }

    public function confirm(SalesOrder $order, SalesOrderService $service): RedirectResponse
    {
        $service->confirm($order);

        return redirect()->route('sales.orders.show', $order)->with('success', "Pesanan {$order->number} dikonfirmasi. Stok sudah dicadangkan.");
    }

    public function picking(SalesOrder $order, SalesOrderService $service): View|RedirectResponse
    {
        if (! $order->hasStatus('confirmed')) {
            return redirect()->route('sales.orders.show', $order)->with('error', "{$order->number} tidak dalam status Dikonfirmasi.");
        }

        // Pembeli minta batal / sudah batal di marketplace: jangan sampai barang diambil dari bin.
        try {
            $service->ensureNotCancelRequested($order);
        } catch (ValidationException $e) {
            return redirect()->route('sales.orders.show', $order)->with('error', collect($e->errors())->flatten()->first());
        }

        $order->load(['warehouse', 'items.variant.product.unit', 'items.bundleLine.bundle']);
        $variantIds = $order->items->pluck('product_variant_id')->all();

        return view('sales.orders.picking', [
            'order' => $order,
            'shortage' => $service->shortage($order),
            'suggestion' => $service->suggestPicks($order),
            'slots' => $service->freeByLocation($order->warehouse_id, $variantIds, $order->id),
        ]);
    }

    public function pick(Request $request, SalesOrder $order, SalesOrderService $service): RedirectResponse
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

        return redirect()->route('sales.orders.show', $order)->with('success', "Picking {$order->number} selesai. Lanjut kemas barangnya.");
    }

    /**
     * Tandai banyak pesanan Sedang Diambil dari daftar pesanan, memakai bin usulan
     * otomatis seperti di halaman Picking. Tiap pesanan diproses dalam transaksinya
     * sendiri: yang gagal (stok bin kurang, status berubah, dibatalkan di marketplace)
     * dilewati dan dilaporkan tanpa membatalkan pesanan lain.
     */
    public function bulkPick(Request $request, SalesOrderService $service): RedirectResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:100'],
            'orders.*' => ['integer', 'distinct'],
        ], ['orders.required' => 'Pilih pesanan yang akan ditandai Sedang Diambil.', 'orders.max' => 'Maksimal :max pesanan sekali proses.']);

        // Scope gudang: pesanan di gudang yang tidak bisa diakses user tidak ikut terambil.
        $orders = SalesOrder::whereKey($data['orders'])->orderBy('id')->get();
        $picked = [];
        $skipped = [];
        $failed = [];

        foreach ($orders as $order) {
            if (! $order->hasStatus('confirmed')) {
                $skipped[] = $order->number;

                continue;
            }

            if ($order->marketplaceCancelPending()) {
                $failed[$order->number] = 'Pembeli mengajukan pembatalan di marketplace. Cek pesanan sebelum picking.';

                continue;
            }

            try {
                $service->pickSuggested($order);
                $picked[] = $order->number;
            } catch (ValidationException $e) {
                $failed[$order->number] = collect($e->errors())->flatten()->first();
            }
        }

        $messages = [];
        if ($picked) {
            $messages[] = count($picked).' pesanan ditandai Sedang Diambil. Lanjut kemas barangnya.';
        }
        if ($skipped) {
            $messages[] = count($skipped).' pesanan dilewati karena tidak berstatus Dikonfirmasi ('.implode(', ', $skipped).').';
        }
        if ($missing = count($data['orders']) - $orders->count()) {
            $messages[] = "{$missing} pesanan tidak ditemukan.";
        }

        $type = match (true) {
            (bool) $picked => 'success',
            ! $failed => 'info',
            default => 'error',
        };
        $redirect = back()->with($type, implode(' ', $messages) ?: count($failed).' pesanan belum bisa ditandai Sedang Diambil.');

        if ($failed) {
            $redirect->with('pick_failures', $failed);
        }

        return $redirect;
    }

    public function pickList(SalesOrder $order, SalesOrderService $service): View
    {
        abort_unless($order->hasStatus(...SalesOrder::RESERVING), 404);

        $order->load(['warehouse', 'courier', 'items.variant.product.unit', 'items.picks.location', 'items.bundleLine.bundle']);
        $suggestion = $order->hasStatus('confirmed') ? $service->suggestPicks($order) : null;
        $locationIds = $suggestion
            ? collect($suggestion)->flatten(1)->pluck('warehouse_location_id')
            : $order->items->flatMap(fn ($item) => $item->picks->pluck('warehouse_location_id'));
        $paths = PickPath::for($locationIds);

        // Satu baris per (barang, bin), diurutkan sesuai jalur gudang (zona → rak → level → posisi).
        $lines = $order->items->flatMap(function ($item) use ($suggestion, $paths) {
            $rows = $suggestion
                ? collect($suggestion[$item->id])->map(fn ($row) => ['location_id' => $row['warehouse_location_id'], 'qty' => $row['qty']])
                : $item->picks->map(fn ($pick) => ['location_id' => $pick->warehouse_location_id, 'qty' => $pick->qty]);

            return $rows->map(fn ($row) => [
                'location_id' => $row['location_id'],
                'code' => $paths[$row['location_id']]['code'] ?? null,
                'rack' => $paths[$row['location_id']]['rack_code'] ?? null,
                'zone' => $paths[$row['location_id']]['zone_code'] ?? null,
                'qty' => $row['qty'],
                'item' => $item,
            ]);
        })->sortBy(fn ($line) => ($paths[$line['location_id']]['key'] ?? PickPath::NO_BIN).'|'.$line['item']->variant->sku)->values();

        return view('sales.orders.pick-list', ['order' => $order, 'lines' => $lines]);
    }

    /**
     * Picking list gelombang: beberapa pesanan yang dicentang di daftar digabung jadi
     * satu daftar ambil per rak (urut jalur gudang) dengan total qty per SKU per bin
     * dan rincian pesanan mana saja. Pesanan Dikonfirmasi memakai usulan bin bersama,
     * yang sudah diambil / dikemas memakai bin hasil picking-nya.
     */
    public function pickListBulk(Request $request, PickWave $wave): View
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:100'],
            'orders.*' => ['integer', 'distinct'],
        ], ['orders.required' => 'Pilih pesanan yang akan dicetak picking list-nya.', 'orders.max' => 'Maksimal :max pesanan dalam satu gelombang.']);

        // Scope gudang berlaku; pesanan yang belum / sudah lewat tahap ambil barang dilewati.
        $orders = SalesOrder::with(['warehouse', 'courier'])->whereKey($data['orders'])->get();
        $skipped = $orders->reject(fn (SalesOrder $order) => $order->hasStatus(...SalesOrder::RESERVING))->values();
        $orders = $orders->filter(fn (SalesOrder $order) => $order->hasStatus(...SalesOrder::RESERVING))->sortBy('number')->values();
        abort_if($orders->isEmpty(), 404, 'Tidak ada pesanan Dikonfirmasi / Sedang Diambil / Dikemas yang dipilih.');

        $lines = $wave->lines($orders);

        return view('sales.orders.pick-list-wave', [
            'orders' => $orders,
            'skipped' => $skipped,
            'warehouses' => $orders->pluck('warehouse')->unique('id')->values(),
            'groups' => $wave->grouped($lines),
            'totalQty' => $lines->sum('qty'),
        ]);
    }

    public function ship(Request $request, SalesOrder $order, SalesOrderService $service, FulfillmentScan $scan): RedirectResponse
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

        return redirect()->route('sales.orders.show', $order)
            ->with('success', "Pesanan {$order->number} dikirim. Stok keluar lewat {$order->movement->number}.");
    }

    /**
     * Supervisor menandai pesanan yang terlewat QC (dikirim otomatis mengikuti
     * marketplace) sudah dicek. Tercatat di log aktivitas pesanan.
     */
    public function checkQcSkip(Request $request, SalesOrder $order): RedirectResponse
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

        return redirect()->back()->with('success', "Pesanan {$order->number} ditandai sudah dicek.");
    }

    /**
     * Tandai banyak pesanan terlewat QC sudah dicek sekaligus dari daftar pesanan,
     * dengan satu catatan yang sama (cth. kasus kurir instan mengambil paket
     * sebelum scan). Pesanan yang tidak terlewat QC atau sudah dicek dilewati.
     */
    public function bulkCheckQcSkip(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'max:100'],
            'orders.*' => ['integer', 'distinct'],
            'qc_skip_note' => ['nullable', 'string', 'max:255'],
        ], ['orders.required' => 'Pilih pesanan yang akan ditandai sudah dicek.', 'orders.max' => 'Maksimal :max pesanan sekali proses.'], ['qc_skip_note' => 'catatan']);

        $note = filled($data['qc_skip_note'] ?? null) ? trim($data['qc_skip_note']) : null;

        // Scope gudang: pesanan di gudang yang tidak bisa diakses user tidak ikut terambil.
        $orders = SalesOrder::whereKey($data['orders'])->orderBy('id')->get();
        $checked = [];
        $skipped = [];

        foreach ($orders as $order) {
            if (! $order->needsQcSkipCheck()) {
                $skipped[] = $order->number;

                continue;
            }

            $order->update([
                'qc_skip_checked_at' => now(),
                'qc_skip_checked_by' => $request->user()->id,
                'qc_skip_note' => $note,
            ]);
            $checked[] = $order->number;
        }

        if ($checked) {
            AlertService::forget($request->user());
        }

        $messages = [];
        if ($checked) {
            $messages[] = count($checked).' pesanan ditandai sudah dicek.';
        }
        if ($skipped) {
            $messages[] = count($skipped).' pesanan dilewati karena tidak terlewat QC atau sudah dicek ('.implode(', ', $skipped).').';
        }
        if ($missing = count($data['orders']) - $orders->count()) {
            $messages[] = "{$missing} pesanan tidak ditemukan.";
        }

        return back()->with($checked ? 'success' : 'info', implode(' ', $messages));
    }

    /** Pesanan diambil pembeli: setelah dikemas langsung diserahkan, tanpa kurir dan resi. */
    public function handToCustomer(Request $request, SalesOrder $order, SalesOrderService $service): RedirectResponse
    {
        abort_unless($order->isSelfPickup(), 403, 'Hanya pesanan yang diambil pembeli.');

        $service->ship($order, [], $request->user()->id);

        $order->refresh()->load('movement');

        return redirect()->route('sales.orders.show', $order)
            ->with('success', "Pesanan {$order->number} diserahkan ke {$order->customer_name}. Stok keluar lewat {$order->movement->number}.");
    }

    public function cancel(Request $request, SalesOrder $order, SalesOrderService $service): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['nullable', 'string', 'max:255']], [], ['cancel_reason' => 'alasan batal']);

        $service->cancel($order, $data['cancel_reason'] ?? null);

        return redirect()->route('sales.orders.show', $order)->with('success', "Pesanan {$order->number} dibatalkan. Cadangan stok dilepas.");
    }

    /** Tombol "Sinkronkan ulang" untuk pesanan Shopee / TikTok. */
    public function resync(Request $request, SalesOrder $order, MarketplaceOrderRelink $relink): RedirectResponse
    {
        abort_unless($order->shopee_shop_id || $order->tiktok_shop_id, 404);

        // Dari tombol "Sinkronkan" di daftar: kembali ke daftar dengan filter yang sama.
        $back = fn () => $request->boolean('from_list') ? redirect()->back() : redirect()->route('sales.orders.show', $order);

        try {
            $relink->resync($order);
        } catch (ValidationException $e) {
            return $back()->with('error', collect($e->errors())->flatten()->first());
        }

        $order->refresh();
        $problem = $order->shopee_sync_error ?? $order->tiktok_sync_error;

        if ($order->hasStatus('draft')) {
            return $back()
                ->with('error', "{$order->number} sudah disinkron ulang, tapi masih draft".($problem ? ': '.$problem : '.'));
        }

        return $back()->with('success', "{$order->number} sudah disinkron ulang".($problem ? '. '.$problem : ' dan siap diproses gudang.'));
    }

    /** Riwayat operasi satu pesanan, dimuat ke panel samping di daftar pesanan. */
    public function history(SalesOrder $order): View
    {
        return view('sales.orders._history', ['order' => $order]);
    }

    public function reopen(SalesOrder $order, SalesOrderService $service): RedirectResponse
    {
        $service->reopen($order);

        return redirect()->route('sales.orders.edit', $order)->with('success', "{$order->number} dikembalikan ke draft. Cadangan stok dilepas sampai dikonfirmasi lagi.");
    }

    /** Tombol "Simpan & Konfirmasi" langsung mencadangkan stok setelah draft tersimpan. */
    private function afterSave(Request $request, SalesOrder $order, SalesOrderService $service, string $verb): RedirectResponse
    {
        if ($request->input('action') === 'confirm') {
            abort_unless($request->user()->can('sales.confirm'), 403);

            try {
                $service->confirm($order);
            } catch (ValidationException $e) {
                return redirect()->route('sales.orders.show', $order)
                    ->withErrors($e->errors())
                    ->with('error', "Pesanan {$order->number} tersimpan sebagai draft, tapi belum bisa dikonfirmasi.");
            }

            return redirect()->route('sales.orders.show', $order)->with('success', "Pesanan {$order->number} disimpan dan dikonfirmasi. Stok sudah dicadangkan.");
        }

        return redirect()->route('sales.orders.show', $order)->with('success', "Pesanan {$order->number} berhasil {$verb}.");
    }

    /**
     * Ekspor Excel daftar pesanan: mengikuti tab, pencarian, semua filter & urutan yang sedang dipakai,
     * atau hanya pesanan yang dicentang (?ids=1,2,3). Isi: sheet Pesanan (1 baris per pesanan),
     * sheet Item (1 baris per SKU) dan sheet Info (filter yang dipakai).
     *
     * @param  Builder<SalesOrder>  $query
     */
    private function export(Request $request, Builder $query): BinaryFileResponse
    {
        $ids = $this->exportIds($request);
        $query->when($ids !== [], fn ($q) => $q->whereIn('sales_orders.id', $ids))
            ->with(['items.variant.product', 'items.bundleLine.bundle', 'bundles.bundle']);
        // Id pesanan yang diekspor, untuk rekap SKU & ringkasan tanpa memuat ulang semua baris.
        $orderIds = fn () => (clone $query)->reorder()->setEagerLoads([])->select('sales_orders.id');

        // Kolom pendapatan Shopee hanya untuk user dengan hak sales.income.
        $income = $request->user()->can('sales.income');
        $platforms = ['shopee' => 'Shopee', 'tiktok' => 'TikTok'];
        $total = (clone $query)->count();

        $orders = (clone $query)->lazy(500)->map(fn (SalesOrder $o) => [
            $o->number, $o->external_number, $o->order_date, $o->createdTime(),
            XlsxCell::tone($o->statusLabel(), SalesOrder::STATUSES[$o->status]['color'] ?? null),
            XlsxCell::tone($o->marketplaceStatusLabel(), SalesOrder::MARKETPLACE_STATUSES[$o->marketplaceStatus()]['color'] ?? null),
            $o->marketplaceRawStatus(),
            $platforms[$o->marketplacePlatform()] ?? 'Manual', $o->channel_name,
            $o->customer_name, $o->customer_phone, $o->shipping_address,
            $o->deliveryTypeLabel(), $o->shippingMethodLabel(), $o->warehouse?->code, $o->courier?->name, $o->courier_service, $o->tracking_number,
            $o->shopee_ship_by ?? $o->tiktok_ship_by, $o->shipped_at,
            $o->shipping_label_printed_at
                ? new XlsxCell('Sudah'.($o->shipping_label_print_count > 1 ? " ({$o->shipping_label_print_count}x)" : ''), '047857')
                : new XlsxCell('Belum', 'B45309'),
            $o->shipping_label_printed_at,
            $o->bundles->toBase()->map(fn ($line) => ($line->bundle?->sku ?? '-').' x'.$line->qty)
                ->merge($o->items->whereNull('sales_order_bundle_id')->map(fn ($item) => ($item->variant?->sku ?? '-').' x'.$item->qty))
                ->implode(', '),
            (int) $o->items_sum_qty, $o->subtotal(), (float) $o->discount, (float) $o->shipping_fee, $o->grandTotal(),
            $o->paymentMethodLabel(),
            XlsxCell::tone($o->paymentStatusLabel(), SalesOrder::PAYMENT_STATUSES[$o->payment_status]['color'] ?? null),
            ...($income ? [$o->shopee_income ? ShopeeIncome::fees($o->shopee_income) : null, $o->shopee_escrow_amount !== null ? (float) $o->shopee_escrow_amount : null] : []),
            $o->notes,
        ]);

        // Satu baris per SKU: barang biasa, paket, lalu isi paketnya (harga isi paket 0, harga ada di baris paket).
        $items = (clone $query)->lazy(200)->flatMap(function (SalesOrder $o) {
            $head = fn () => [$o->number, $o->external_number, $o->order_date, XlsxCell::tone($o->statusLabel(), SalesOrder::STATUSES[$o->status]['color'] ?? null), $o->channel_name, $o->warehouse?->code, $o->tracking_number];
            $rows = [];
            foreach ($o->items->whereNull('sales_order_bundle_id') as $item) {
                $rows[] = [...$head(), 'Barang', $item->variant?->sku, $item->variant?->fullName(), null, $item->qty, (float) $item->price, $item->qty * (float) $item->price, $item->notes];
            }
            foreach ($o->bundles as $line) {
                $rows[] = [...$head(), new XlsxCell('Paket', '6D28D9', null, true), $line->bundle?->sku, $line->bundle?->name, null, $line->qty, (float) $line->price, $line->qty * (float) $line->price, $line->notes];
                foreach ($o->items->where('sales_order_bundle_id', $line->id) as $item) {
                    $rows[] = [...$head(), new XlsxCell('Isi paket', '64748B'), $item->variant?->sku, $item->variant?->fullName(), $line->bundle?->sku, $item->qty, 0.0, 0.0, $item->notes];
                }
            }

            return $rows;
        });

        // Rekap barang fisik yang perlu diambil dari rak: barang biasa + isi paket, dijumlah per SKU.
        $recap = SalesOrderItem::query()
            ->whereIn('sales_order_id', $orderIds())
            ->groupBy('product_variant_id')
            ->selectRaw('product_variant_id, SUM(qty) as qty, COUNT(DISTINCT sales_order_id) as orders')
            ->with('variant.product')
            ->get()
            ->sortBy(fn ($row) => $row->variant?->sku)
            ->map(fn ($row) => [$row->variant?->sku, $row->variant?->fullName(), (int) $row->orders, (int) $row->qty]);

        // Ringkasan untuk sheet Info: jumlah per status gudang & per toko.
        $byStatus = SalesOrder::whereIn('id', $orderIds())->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
        $byShop = SalesOrder::whereIn('id', $orderIds())->toBase()->groupBy('channel_name')->selectRaw('channel_name, COUNT(*) as total')
            ->orderByDesc('total')->pluck('total', 'channel_name');

        $money = fn (string $label) => [$label, 'money'];

        return XlsxExport::workbook('pesanan-'.now()->format('Ymd-His').'.xlsx', [
            [
                'name' => 'Pesanan',
                'header' => ['No. SO', 'No. Referensi', ['Tanggal', 'date'], ['Waktu Pesanan', 'datetime'], 'Status Gudang', 'Status Marketplace', 'Kode Status Marketplace',
                    'Platform', 'Saluran / Toko', 'Pembeli', ['Telepon', 'text'], 'Alamat', 'Pengiriman', 'Metode Kirim', 'Gudang', 'Kurir', 'Layanan', ['No. Resi', 'text'],
                    ['Batas Kirim', 'datetime'], ['Tanggal Dikirim', 'datetime'], 'Cetak Resi', ['Waktu Cetak Resi', 'datetime'],
                    'SKU (Qty)', ['Total Qty', 'number'], $money('Subtotal'), $money('Diskon'), $money('Ongkir'), $money('Total'), 'Metode Bayar', 'Status Bayar',
                    ...($income ? [$money('Biaya Shopee'), $money('Dana Diterima Shopee')] : []), 'Catatan'],
                'rows' => $orders,
                'totals' => ['Total Qty', 'Subtotal', 'Diskon', 'Ongkir', 'Total', 'Biaya Shopee', 'Dana Diterima Shopee'],
                'freeze' => 'B',
            ],
            [
                'name' => 'Item',
                'header' => ['No. SO', 'No. Referensi', ['Tanggal', 'date'], 'Status Gudang', 'Saluran / Toko', 'Gudang', ['No. Resi', 'text'],
                    'Jenis', ['SKU', 'text'], 'Nama Barang', ['Dari Paket', 'text'], ['Qty', 'number'], $money('Harga'), $money('Subtotal'), 'Catatan'],
                'rows' => $items,
                'totals' => ['Qty', 'Subtotal'],
                'freeze' => 'B',
            ],
            [
                'name' => 'Rekap SKU',
                'header' => [['SKU', 'text'], 'Nama Barang', ['Jumlah Pesanan', 'number'], ['Total Qty', 'number']],
                'rows' => $recap,
                'totals' => ['Total Qty'],
            ],
            [
                'name' => 'Info',
                'type' => 'info',
                'rows' => [
                    ['Ekspor Pesanan'],
                    ['Diekspor', now()],
                    ['Oleh', $request->user()->name],
                    ['Isi', $ids !== [] ? 'Pesanan yang dipilih' : 'Semua pesanan sesuai filter'],
                    ['Jumlah pesanan', $total],
                    [''],
                    ['Filter yang dipakai'],
                    ...($this->exportFilters($request) ?: [['Filter', 'Tanpa filter']]),
                    [''],
                    ['Jumlah per status gudang'],
                    ...collect(SalesOrder::STATUSES)->filter(fn ($meta, $key) => isset($byStatus[$key]))->map(fn ($meta, $key) => [$meta['label'], (int) $byStatus[$key]])->values(),
                    [''],
                    ['Jumlah per toko'],
                    ...$byShop->map(fn ($count, $shop) => [$shop ?: 'Tanpa toko', (int) $count])->values(),
                    [''],
                    ['Petunjuk'],
                    ['Pesanan', '1 baris per pesanan. Baris Total di paling bawah ikut berubah saat kolom difilter.'],
                    ['Item', '1 baris per SKU: barang, paket, dan isi paket (harga isi paket 0, harga ada di baris paket).'],
                    ['Rekap SKU', 'Total barang fisik per SKU (barang biasa + isi paket) untuk persiapan ambil barang.'],
                ],
            ],
        ]);
    }

    /** @return list<int> Pesanan yang dicentang, dari ?ids=1,2,3 atau ?ids[]=1. */
    private function exportIds(Request $request): array
    {
        $raw = $request->input('ids');
        $ids = is_array($raw) ? $raw : preg_split('/[\s,]+/', (string) $raw);

        return collect($ids)->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id)->unique()->take(1000)->values()->all();
    }

    /**
     * Filter aktif dalam bahasa yang sama dengan halaman, untuk sheet Info.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function exportFilters(Request $request): array
    {
        $rows = [];
        $add = function (string $label, ?string $value) use (&$rows) {
            if ($value !== null && $value !== '') {
                $rows[] = [$label, $value];
            }
        };

        $add('Status gudang', SalesOrder::LIST_TABS[(string) $request->input('status')]['label'] ?? null);
        $mp = (string) $request->input('mp');
        $add('Status marketplace', $mp === 'out_of_sync' ? 'Tidak sinkron' : (SalesOrder::MARKETPLACE_STATUSES[$mp]['label'] ?? null));
        if ($request->filled('shopee')) {
            $legacy = ['courier_pending' => 'Belum discan kurir', 'courier_overdue' => 'Belum discan kurir > '.config('alerts.courier_scan_hours').' jam',
                'shopee_ahead' => 'Dikirim di Shopee, belum di gudang', 'unmapped' => 'SKU belum dipetakan'];
            $shopee = (string) $request->input('shopee');
            $add('Status Shopee', $legacy[$shopee] ?? (SalesOrder::SHOPEE_STATUSES[$shopee]['label'] ?? $shopee));
        }
        $add('Jenis', SalesOrder::KINDS[(string) $request->input('kind')] ?? null);
        $add('Tujuan', SalesOrder::OUTBOUND_PURPOSES[(string) $request->input('purpose')] ?? null);
        $add('Platform', ['shopee' => 'Shopee', 'tiktok' => 'TikTok', 'manual' => 'Manual'][(string) $request->input('platform')] ?? null);
        $add('Toko', $request->filled('channel') ? (string) $request->input('channel') : null);
        $add('Gudang', $request->filled('warehouse') ? Warehouse::find($request->integer('warehouse'))?->code : null);
        $courier = (string) $request->input('courier');
        $add('Kurir', $courier === 'none' ? 'Tanpa kurir' : (ctype_digit($courier) ? Courier::find((int) $courier)?->name : null));
        $shipment = (string) $request->input('shipment');
        $add('Pengiriman', $shipment === 'unarranged' ? 'Belum diatur' : (SalesOrder::SHIPPING_METHODS[$shipment]['label'] ?? null));
        $speed = (string) $request->input('speed');
        $add('Ekspedisi', SalesOrder::EXPEDITION_FILTERS[$speed]['label'] ?? null);
        $add('Cetak resi', ['printed' => 'Sudah cetak resi', 'unprinted' => 'Belum cetak resi'][(string) $request->input('label')] ?? null);
        $add('QC', ['skipped' => 'Terlewat QC', 'unchecked' => 'Terlewat QC, belum dicek', 'checked' => 'Terlewat QC, sudah dicek'][(string) $request->input('qc')] ?? null);
        if ($request->filled('from') || $request->filled('to')) {
            $add(self::DATE_FIELDS[(string) $request->input('date_by')] ?? self::DATE_FIELDS[''],
                ($request->date('from')?->format('d/m/Y') ?? '…').' s/d '.($request->date('to')?->format('d/m/Y') ?? '…'));
        }
        $terms = $this->searchTerms($request);
        if ($terms !== []) {
            $add('Cari ('.(self::SEARCH_FIELDS[(string) $request->input('search_by')] ?? self::SEARCH_FIELDS['']).')',
                count($terms) > 1 ? count($terms).' nomor: '.implode(', ', array_slice($terms, 0, 20)).(count($terms) > 20 ? ', …' : '') : $terms[0]);
        }
        $add('Urutan', $request->filled('sort') ? (self::SORTS[(string) $request->input('sort')] ?? null) : null);

        return $rows;
    }

    /** @return Collection<int, string> */
    /**
     * Filter daftar pesanan selain tab status: dipakai untuk daftar dan jumlah per tab.
     *
     * @return Builder<SalesOrder>
     */
    private function filtered(Request $request, bool $withMarketplaceStatus = true): Builder
    {
        $marketplace = (string) $request->input('mp');

        return SalesOrder::query()
            ->when(isset(SalesOrder::KINDS[(string) $request->input('kind')]), fn ($query) => $query->where('kind', $request->input('kind')))
            ->when($request->filled('purpose'), fn ($query) => $query->where('outbound_purpose', $request->input('purpose')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('channel'), fn ($query) => $query->where('channel_name', $request->input('channel')))
            ->when($request->input('platform') === 'shopee', fn ($query) => $query->whereNotNull('shopee_shop_id'))
            ->when($request->input('platform') === 'tiktok', fn ($query) => $query->whereNotNull('tiktok_shop_id'))
            ->when($request->input('platform') === 'manual', fn ($query) => $query->whereNull('shopee_shop_id')->whereNull('tiktok_shop_id'))
            ->when($request->input('courier') === 'none', fn ($query) => $query->whereNull('courier_id'))
            ->when(ctype_digit((string) $request->input('courier')), fn ($query) => $query->where('courier_id', $request->integer('courier')))
            ->tap(fn ($query) => $this->dateFilter($query, $request))
            ->when($request->input('shipment') === 'unarranged', fn ($query) => $query
                ->whereIn('status', SalesOrder::RESERVING)
                ->where('delivery_type', 'courier')
                ->whereNull('shipment_arranged_at')
                ->where(fn ($q) => $q->whereNull('shopee_shop_id')->orWhere('shopee_order_status', 'READY_TO_SHIP'))
                ->where(fn ($q) => $q->whereNull('tiktok_shop_id')->orWhere('tiktok_order_status', 'AWAITING_SHIPMENT')))
            ->when(isset(SalesOrder::EXPEDITION_FILTERS[(string) $request->input('speed')]), fn ($query) => $query->deliverySpeed((string) $request->input('speed')))
            ->when($request->filled('shopee'), fn ($query) => $query->shopeeFilter((string) $request->input('shopee')))
            ->when(in_array($request->input('qc'), ['skipped', 'unchecked', 'checked'], true), fn ($query) => $query->qcSkipped($request->input('qc') === 'skipped' ? 'all' : (string) $request->input('qc')))
            ->when(in_array($request->input('label'), ['printed', 'unprinted'], true), fn ($query) => $query->labelPrintFilter((string) $request->input('label')))
            ->when($withMarketplaceStatus && $marketplace === 'out_of_sync', fn ($query) => $query->outOfSync())
            ->when($withMarketplaceStatus && isset(SalesOrder::MARKETPLACE_STATUSES[$marketplace]), fn ($query) => $query->whereMarketplaceStatus($marketplace))
            ->when(in_array($request->input('shipment'), array_keys(SalesOrder::SHIPPING_METHODS), true), fn ($query) => $query->where('shipping_method', $request->input('shipment')))
            ->tap(fn ($query) => $this->searchFilter($query, $request));
    }

    /**
     * Isi kotak cari dipecah per baris / koma, supaya banyak nomor pesanan atau resi bisa ditempel sekaligus.
     * Pencarian pembeli hanya dipecah per baris dan koma karena nama memakai spasi.
     *
     * @return list<string>
     */
    private function searchTerms(Request $request): array
    {
        $raw = (string) $request->input('search');
        $field = (string) $request->input('search_by');
        $pattern = in_array($field, ['number', 'tracking', 'sku'], true) ? '/[\s,;]+/' : '/[\r\n,;]+/';

        return collect(preg_split($pattern, $raw) ?: [])
            ->map(fn ($term) => trim($term))
            ->filter(fn ($term) => $term !== '')
            ->unique()
            ->take(self::MAX_SEARCH_TERMS)
            ->values()
            ->all();
    }

    /** @param  Builder<SalesOrder>  $query */
    private function searchFilter(Builder $query, Request $request): void
    {
        $terms = $this->searchTerms($request);
        if ($terms === []) {
            return;
        }

        $field = (string) $request->input('search_by');
        $multiple = count($terms) > 1;

        // Banyak nomor sekaligus dicocokkan persis supaya hasilnya tepat nomor yang ditempel.
        match ($field) {
            'number' => $query->where(fn ($q) => $multiple
                ? $q->whereIn('number', $terms)->orWhereIn('external_number', $terms)
                : $q->where('number', 'like', "%{$terms[0]}%")->orWhere('external_number', 'like', "%{$terms[0]}%")),
            'tracking' => $multiple
                ? $query->whereIn('tracking_number', $terms)
                : $query->where('tracking_number', 'like', "%{$terms[0]}%"),
            'sku' => $query->where(fn ($q) => $q
                ->whereHas('items.variant', fn ($v) => $multiple ? $v->whereIn('sku', $terms) : $v->where('sku', 'like', "%{$terms[0]}%"))
                ->orWhereHas('bundles.bundle', fn ($b) => $multiple ? $b->whereIn('sku', $terms) : $b->where('sku', 'like', "%{$terms[0]}%"))),
            'customer' => $query->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->orWhere('customer_name', 'like', "%{$term}%");
                }
            }),
            default => $query->where(function ($q) use ($terms, $multiple) {
                if ($multiple) {
                    $q->whereIn('number', $terms)
                        ->orWhereIn('external_number', $terms)
                        ->orWhereIn('tracking_number', $terms)
                        ->orWhereHas('items.variant', fn ($v) => $v->whereIn('sku', $terms))
                        ->orWhereHas('bundles.bundle', fn ($b) => $b->whereIn('sku', $terms));

                    return;
                }

                $search = $terms[0];
                $q->where('number', 'like', "%{$search}%")
                    ->orWhere('external_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('tracking_number', 'like', "%{$search}%")
                    ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', "%{$search}%"))
                    ->orWhereHas('bundles.bundle', fn ($b) => $b->where('sku', 'like', "%{$search}%"));
            }),
        };
    }

    /** @param  Builder<SalesOrder>  $query */
    private function dateFilter(Builder $query, Request $request): void
    {
        $from = $request->filled('from') ? $request->date('from')?->toDateString() : null;
        $to = $request->filled('to') ? $request->date('to')?->toDateString() : null;
        if (! $from && ! $to) {
            return;
        }

        match ((string) $request->input('date_by')) {
            'deadline' => $query
                ->when($from, fn ($q) => $q->whereRaw('DATE(COALESCE(shopee_ship_by, tiktok_ship_by)) >= ?', [$from]))
                ->when($to, fn ($q) => $q->whereRaw('DATE(COALESCE(shopee_ship_by, tiktok_ship_by)) <= ?', [$to])),
            'shipped' => $query
                ->when($from, fn ($q) => $q->whereDate('shipped_at', '>=', $from))
                ->when($to, fn ($q) => $q->whereDate('shipped_at', '<=', $to)),
            // Waktu cetak terakhir dari Optima; pesanan yang belum pernah dicetak tidak ikut.
            'printed' => $query
                ->when($from, fn ($q) => $q->whereDate('shipping_label_printed_at', '>=', $from))
                ->when($to, fn ($q) => $q->whereDate('shipping_label_printed_at', '<=', $to)),
            default => $query
                ->when($from, fn ($q) => $q->whereDate('order_date', '>=', $from))
                ->when($to, fn ($q) => $q->whereDate('order_date', '<=', $to)),
        };
    }

    /** @param  Builder<SalesOrder>  $query */
    private function sorted(Builder $query, string $sort): void
    {
        match ($sort) {
            'oldest' => $query->oldest('order_date')->oldest('id'),
            // Yang paling mendesak di atas; pesanan tanpa batas kirim (manual / sudah lewat proses) di bawah.
            'deadline' => $query
                ->orderByRaw('COALESCE(shopee_ship_by, tiktok_ship_by) IS NULL')
                ->orderByRaw('COALESCE(shopee_ship_by, tiktok_ship_by)')
                ->latest('order_date')
                ->latest('id'),
            default => $query->latest('order_date')->latest('id'),
        };
    }

    /**
     * Chip Instan / Reguler di atas daftar, supaya pesanan instan yang masih pending langsung terlihat.
     * Jumlahnya mengikuti semua filter lain (termasuk tab status), kecuali filter ekspedisi itu sendiri.
     *
     * @return Collection<string, array{label: string, hint: string, count: int}>
     */
    private function expeditionChips(Request $request): Collection
    {
        $others = $request->duplicate(collect($request->query())->except(['speed', 'page'])->all());

        return collect(SalesOrder::EXPEDITION_FILTERS)->map(fn (array $meta, string $key) => [
            ...$meta,
            'count' => $this->filtered($others)
                ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
                ->deliverySpeed($key)
                ->count(),
        ]);
    }

    /**
     * Chip kurir di atas daftar: kurir yang dipakai pesanan sesuai filter, beserta jumlahnya.
     *
     * @return Collection<int, array{value: string, name: string, count: int}>
     */
    private function courierChips(Request $request): Collection
    {
        // Jumlah per kurir mengikuti semua filter lain (termasuk tab status), kecuali filter kurir itu sendiri.
        $others = $request->duplicate(collect($request->query())->except(['courier', 'page'])->all());
        $counts = $this->filtered($others)
            ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
            ->toBase()
            ->groupBy('courier_id')
            ->selectRaw('courier_id, COUNT(*) as total')
            ->pluck('total', 'courier_id');

        $selected = $request->integer('courier');
        $chips = Courier::query()
            ->whereIn('id', $counts->keys()->filter()->push($selected)->all())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Courier $courier) => ['value' => (string) $courier->id, 'name' => $courier->name, 'count' => (int) ($counts[$courier->id] ?? 0)]);

        // Pesanan tanpa kurir: ambil sendiri / belum diatur pengirimannya.
        if (($counts[''] ?? 0) || $request->input('courier') === 'none') {
            $chips->push(['value' => 'none', 'name' => 'Tanpa kurir', 'count' => (int) ($counts[''] ?? 0)]);
        }

        return $chips->values();
    }

    /**
     * @return Collection<int, array{name: string, platform: ?string}>
     */
    private function shopChips(Request $request): Collection
    {
        return SalesOrder::query()->toBase()
            ->whereNotNull('channel_name')
            ->when($request->input('platform') === 'shopee', fn ($query) => $query->whereNotNull('shopee_shop_id'))
            ->when($request->input('platform') === 'tiktok', fn ($query) => $query->whereNotNull('tiktok_shop_id'))
            ->when($request->input('platform') === 'manual', fn ($query) => $query->whereNull('shopee_shop_id')->whereNull('tiktok_shop_id'))
            ->groupBy('channel_name')
            ->selectRaw('channel_name, MAX(CASE WHEN shopee_shop_id IS NOT NULL THEN 1 ELSE 0 END) as shopee, MAX(CASE WHEN tiktok_shop_id IS NOT NULL THEN 1 ELSE 0 END) as tiktok')
            ->orderBy('channel_name')
            ->get()
            ->map(fn ($row) => ['name' => $row->channel_name, 'platform' => $row->shopee ? 'shopee' : ($row->tiktok ? 'tiktok' : null)]);
    }

    private function channels(): Collection
    {
        return SalesOrder::query()->whereNotNull('channel_name')->distinct()->orderBy('channel_name')->pluck('channel_name');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?SalesOrder $order = null): array
    {
        return [
            'warehouses' => Warehouse::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($order, fn ($q) => $q->orWhere('id', $order->warehouse_id)))
                ->orderBy('code')
                ->get(),
            'couriers' => Courier::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($order?->courier_id, fn ($q) => $q->orWhere('id', $order->courier_id)))
                ->orderBy('name')
                ->get(),
            'channels' => $this->channels(),
            'variants' => ProductVariant::query()
                ->with('product:id,name')
                ->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->orderBy('sku')
                ->get()
                ->map(fn ($variant) => ['ref' => "v:{$variant->id}", 'sku' => $variant->sku, 'barcode' => $variant->barcode, 'aliases' => Barcodes::aliasesOf($variant->id), 'label' => $variant->displayName(), 'price' => null])
                ->concat(Bundle::query()
                    ->where(fn ($q) => $q->where('is_active', true)->when($order, fn ($q) => $q->orWhereIn('id', $order->bundles()->select('bundle_id'))))
                    ->whereHas('items')
                    ->orderBy('sku')
                    ->get()
                    ->map(fn ($bundle) => ['ref' => "b:{$bundle->id}", 'sku' => $bundle->sku, 'barcode' => $bundle->barcode, 'label' => '[Paket] '.$bundle->displayName(), 'price' => (float) $bundle->price]))
                ->values(),
        ];
    }

    /**
     * Baris berisi product_variant_id (barang biasa) atau bundle_id (produk paket).
     *
     * @return array{header: array<string, mixed>, items: array<int, array<string, mixed>>, bundles: array<int, array<string, mixed>>}
     */
    private function validated(Request $request, ?SalesOrder $order = null): array
    {
        $active = fn (string $table, ?int $current) => Rule::exists($table, 'id')
            ->where(fn ($q) => $q->where('is_active', true)->when($current, fn ($q) => $q->orWhere('id', $current)));

        // Jenis dokumen ditentukan saat dibuat dan tidak berubah saat diedit.
        $kind = $order ? ($order->kind ?: 'sale') : ($request->input('kind') === 'outbound' ? 'outbound' : 'sale');
        $outbound = $kind === 'outbound';

        $data = $request->validate([
            'outbound_purpose' => [Rule::requiredIf($outbound), 'nullable', Rule::in(array_keys(SalesOrder::OUTBOUND_PURPOSES))],
            'warehouse_id' => ['required', 'integer', $active('warehouses', $order?->warehouse_id), new AccessibleRecord(Warehouse::class)],
            'order_date' => ['required', 'date', 'before_or_equal:today'],
            'channel_name' => ['nullable', 'string', 'max:100'],
            'external_number' => ['nullable', 'string', 'max:100'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'delivery_type' => ['nullable', Rule::in(array_keys(SalesOrder::DELIVERY_TYPES))],
            'shipping_address' => ['nullable', 'string', 'max:1000'],
            'courier_id' => ['nullable', 'integer', $active('couriers', $order?->courier_id)],
            'courier_service' => ['nullable', 'string', 'max:50'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'payment_method' => ['nullable', Rule::in(array_keys(SalesOrder::PAYMENT_METHODS))],
            'payment_status' => ['nullable', Rule::in(array_keys(SalesOrder::PAYMENT_STATUSES))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['nullable', 'required_without:items.*.bundle_id', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.bundle_id' => ['nullable', 'integer', Rule::exists('bundles', 'id')->where(fn ($q) => $q
                ->where('is_active', true)
                ->when($order, fn ($q) => $q->orWhereIn('id', $order->bundles()->select('bundle_id'))))],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.product_variant_id.required_without' => 'Pilih barang atau paket.',
            'order_date.before_or_equal' => 'Tanggal pesanan tidak boleh di masa depan.',
        ], [
            'outbound_purpose' => 'tujuan barang keluar',
            'warehouse_id' => 'gudang',
            'order_date' => 'tanggal pesanan',
            'channel_name' => 'saluran / toko',
            'external_number' => 'no. referensi',
            'delivery_type' => 'pengiriman',
            'discount' => 'diskon',
            'payment_method' => 'metode bayar',
            'payment_status' => 'status bayar',
            'customer_name' => 'nama pembeli',
            'customer_phone' => 'telepon',
            'shipping_address' => 'alamat kirim',
            'courier_id' => 'kurir',
            'courier_service' => 'layanan',
            'shipping_fee' => 'ongkir',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.bundle_id' => 'paket',
            'items.*.qty' => 'jumlah',
            'items.*.price' => 'harga',
            'items.*.notes' => 'keterangan',
        ]);

        // Barang keluar manual bukan penjualan: tanpa harga, diskon, pembayaran, maupun saluran.
        if ($outbound) {
            $data = [...$data, 'channel_name' => null, 'discount' => 0, 'payment_method' => null, 'payment_status' => null];
            $data['items'] = collect($data['items'])->map(fn ($row) => [...$row, 'price' => 0])->all();
        }

        $this->ensureUniqueExternal($data['channel_name'] ?? null, $data['external_number'] ?? null, $order?->id);

        // Diambil pembeli: tidak ada kurir maupun ongkir.
        $delivery = $data['delivery_type'] ?? 'courier';
        $pickup = $delivery === 'self_pickup';

        return [
            'header' => [
                'kind' => $kind,
                'outbound_purpose' => $outbound ? $data['outbound_purpose'] : null,
                'warehouse_id' => (int) $data['warehouse_id'],
                'order_date' => $data['order_date'],
                'channel_name' => filled($data['channel_name'] ?? null) ? trim($data['channel_name']) : null,
                'external_number' => filled($data['external_number'] ?? null) ? trim($data['external_number']) : null,
                'customer_name' => trim($data['customer_name']),
                'customer_phone' => $data['customer_phone'] ?? null,
                'delivery_type' => $delivery,
                'shipping_address' => $data['shipping_address'] ?? null,
                'courier_id' => ! $pickup && isset($data['courier_id']) ? (int) $data['courier_id'] : null,
                'courier_service' => $pickup ? null : ($data['courier_service'] ?? null),
                'shipping_fee' => $pickup ? 0 : ($data['shipping_fee'] ?? 0),
                'discount' => $data['discount'] ?? 0,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_status' => $data['payment_status'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => collect($data['items'])->filter(fn ($row) => blank($row['bundle_id'] ?? null))->map(fn ($row) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                'qty' => (int) $row['qty'],
                'price' => $row['price'] ?? 0,
                'notes' => $row['notes'] ?? null,
            ])->values()->all(),
            'bundles' => collect($data['items'])->filter(fn ($row) => filled($row['bundle_id'] ?? null))->map(fn ($row) => [
                'bundle_id' => (int) $row['bundle_id'],
                'qty' => (int) $row['qty'],
                'price' => $row['price'] ?? 0,
                'notes' => $row['notes'] ?? null,
            ])->values()->all(),
        ];
    }

    /**
     * @throws ValidationException
     */
    private function ensureUniqueExternal(?string $channel, ?string $external, ?int $exceptId): void
    {
        if (blank($external)) {
            return;
        }

        $duplicate = SalesOrder::duplicateOf($channel, $external, $exceptId);

        if ($duplicate) {
            throw ValidationException::withMessages(['external_number' => "No. pesanan ini sudah dipakai di {$duplicate}."]);
        }
    }
}
