<?php

namespace App\Support\Inventory;

use App\Models\SalesOrder;
use App\Models\Stock;
use App\Models\StockRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Services\FixedBins;
use App\Services\HeldOrderRetry;
use App\Services\WarehouseSupply;
use App\Support\WarehouseAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Logika Transfer Antar Gudang yang dipakai bersama halaman Blade dan API Next.js. */
class Transfers
{
    public const PER_PAGE = 20;

    public static function query(Request $request): Builder
    {
        return WarehouseTransfer::query()
            ->with(['fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'), 'toWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'), 'creator'])
            ->withSum('items', 'qty')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            // Perlu diterima: Dalam Perjalanan ke gudang yang bisa diakses user (kiriman masuk, bukan kiriman keluar).
            ->when($request->boolean('inbox'), fn ($q) => $q->where('status', 'sent')->when(WarehouseAccess::ids() !== null, fn ($q) => $q->whereIn('to_warehouse_id', WarehouseAccess::ids() ?? [])))
            ->when($request->filled('warehouse'), fn ($q) => $q->where(fn ($q) => $q->where('from_warehouse_id', $request->integer('warehouse'))->orWhere('to_warehouse_id', $request->integer('warehouse'))))
            ->when($request->filled('from'), fn ($q) => $q->where('from_warehouse_id', $request->integer('from')))
            ->when($request->filled('to'), fn ($q) => $q->where('to_warehouse_id', $request->integer('to')))
            ->when($request->filled('creator'), fn ($q) => $q->where('created_by', $request->integer('creator')))
            ->when(ListDates::from($request), fn ($q, $date) => $q->whereDate('transfer_date', '>=', $date))
            ->when(ListDates::to($request), fn ($q, $date) => $q->whereDate('transfer_date', '<=', $date))
            // Sumber: transfer yang memenuhi Permintaan Barang vs transfer manual (tanpa PB).
            ->when($request->input('source') === 'request', fn ($q) => $q->whereHas('items', fn ($i) => $i->whereNotNull('stock_request_item_id')))
            ->when($request->input('source') === 'manual', fn ($q) => $q->whereDoesntHave('items', fn ($i) => $i->whereNotNull('stock_request_item_id')))
            // Cari nomor transfer, nomor surat jalan (SJ-… dipetakan ke TAG-…), referensi, catatan, SKU atau nama produk.
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$request->string('search').'%')
                ->orWhere('number', 'like', '%'.WarehouseTransfer::numberFromDeliveryNote($request->string('search')).'%')
                ->orWhere('reference', 'like', '%'.$request->string('search').'%')
                ->orWhere('notes', 'like', '%'.$request->string('search').'%')
                ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', '%'.$request->string('search').'%')
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$request->string('search').'%')))))
            // Filter per permintaan: id atau nomor PB (cocok sebagian, mis. "PB-202612").
            ->when($request->filled('request'), fn ($q) => $q->whereHas('items.requestItem.request', fn ($r) => is_numeric($request->input('request'))
                ? $r->where('stock_requests.id', $request->integer('request'))
                : $r->where('stock_requests.number', 'like', '%'.trim((string) $request->input('request')).'%')))
            ->latest('transfer_date')->latest('id');
    }

    public static function filtered(Request $request): bool
    {
        return $request->hasAny(['search', 'status', 'inbox', 'warehouse', 'from', 'to', 'creator', 'date_from', 'date_to', 'source', 'request']);
    }

    /**
     * Jumlah transfer per status (untuk pil filter) + `inbox` = Dalam Perjalanan ke gudang yang bisa
     * diakses user (perlu diterima), dalam gudang yang bisa diakses.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        $rows = WarehouseTransfer::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $ids = WarehouseAccess::ids();
        $inbox = WarehouseTransfer::query()->where('status', 'sent')->when($ids !== null, fn ($q) => $q->whereIn('to_warehouse_id', $ids ?? []))->count();

        return collect(WarehouseTransfer::STATUSES)->keys()->mapWithKeys(fn ($key) => [$key => (int) ($rows[$key] ?? 0)])->put('inbox', $inbox)->all();
    }

    /**
     * Saran bin tujuan saat menerima: bin utama lokasi tetap tiap SKU di gudang tujuan, [id varian => id bin].
     * Dipakai form Terima web & Android untuk mengisi bin otomatis (baris yang pengirimnya tidak memilih bin).
     *
     * @return array<int, int>
     */
    public static function suggestedBins(WarehouseTransfer $transfer): array
    {
        $variantIds = $transfer->items->pluck('product_variant_id')->unique()->values()->all();
        $storable = self::receiveLocations($transfer)->pluck('id')->flip();

        return app(FixedBins::class)->for([$transfer->to_warehouse_id], $variantIds)
            ->mapWithKeys(function ($bins, $key) use ($storable) {
                $variant = (int) explode(':', $key)[1];
                $first = $bins->first(fn ($bin) => $storable->has($bin['location_id']));

                return $first ? [$variant => (int) $first['location_id']] : [];
            })->all();
    }

    /** Pilihan filter "Sumber" di daftar transfer. */
    public const SOURCE_OPTIONS = [
        ['value' => 'request', 'label' => 'Dari Permintaan Barang'],
        ['value' => 'manual', 'label' => 'Manual (tanpa PB)'],
    ];

    /**
     * Pengguna yang pernah membuat transfer (dalam gudang yang bisa diakses), untuk filter "Dibuat oleh".
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public static function creators(): Collection
    {
        return User::whereIn('id', WarehouseTransfer::query()->select('created_by'))->orderBy('name')->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name]);
    }

    /**
     * Nomor permintaan yang dipenuhi tiap transfer di daftar: [transfer id => [nomor, ...]].
     *
     * @param  Collection<int, WarehouseTransfer>  $transfers
     * @return array<int, list<string>>
     */
    public static function requestNumbers(Collection $transfers): array
    {
        if ($transfers->isEmpty()) {
            return [];
        }

        return WarehouseTransferItem::query()
            ->join('stock_request_items', 'stock_request_items.id', '=', 'warehouse_transfer_items.stock_request_item_id')
            ->join('stock_requests', 'stock_requests.id', '=', 'stock_request_items.stock_request_id')
            ->whereIn('warehouse_transfer_items.warehouse_transfer_id', $transfers->pluck('id'))
            ->distinct()
            ->orderBy('stock_requests.number')
            ->get(['warehouse_transfer_items.warehouse_transfer_id as transfer_id', 'stock_requests.number'])
            ->groupBy('transfer_id')
            ->map(fn ($rows) => $rows->pluck('number')->all())
            ->all();
    }

    /**
     * Saran isi ulang untuk tiap gudang (yang bisa diakses) yang punya gudang cadangan.
     *
     * @return Collection<int, array{warehouse: Warehouse, rows: Collection}>
     */
    public static function suggestions(WarehouseSupply $supply): Collection
    {
        return Warehouse::whereNotNull('supply_warehouse_id')->where('is_active', true)->orderBy('code')->get()
            ->map(fn (Warehouse $warehouse) => ['warehouse' => $warehouse, 'rows' => $supply->suggestions($warehouse)])
            ->filter(fn ($group) => $group['rows']->isNotEmpty())
            ->values();
    }

    /**
     * Data form transfer baru: gudang asal/tujuan, baris awal (?suggest= / ?held=), lokasi, lokasi tetap, varian.
     *
     * @return array<string, mixed>
     */
    public static function formData(Request $request, WarehouseSupply $supply): array
    {
        $sources = Warehouse::where('is_active', true)->orderBy('code')->get();
        $destinations = Warehouse::withoutGlobalScope('warehouse_access')->where('is_active', true)->orderBy('code')->get();
        $items = [];
        $heldOrder = null;
        $requests = null;
        $skuExcess = collect();
        $from = $request->integer('from') ?: null;
        $to = $request->integer('to') ?: null;

        // ?request=1,2: kirim (sebagian) sisa Permintaan Barang; beberapa PB dengan pemasok & peminta sama jadi satu transfer.
        if ($request->filled('request') && ($picked = StockRequests::forTransfer((string) $request->input('request')))) {
            $from = $picked['from'];
            $to = $picked['to'];
            $requests = $picked['requests'];
            $items = self::prefill($from, $to, $requests->flatMap(fn (StockRequest $pb) => $pb->items->filter(fn ($item) => $item->remaining() > 0)->map(fn ($item) => (object) [
                'variant' => $item->variant,
                'qty' => $item->remaining(),
                'urgent' => false,
                'note' => null,
                'request_item' => $item,
            ]))->values());
        }

        // ?from=&to=&sku=12:30,15:8 (dari tampilan Permintaan per SKU): jumlah per SKU dibagi otomatis ke baris PB terbuka rute itu.
        if ($request->filled('sku') && $from && $to && ($picked = StockRequests::allocate($from, $to, StockRequests::parseSkuParam((string) $request->input('sku'))))) {
            $requests = $picked['requests'];
            $skuExcess = $picked['excess'];
            $items = self::prefill($from, $to, $picked['rows']);
        }

        // ?suggest={gudang kecil}: isi otomatis dari saran isi ulang.
        if ($request->filled('suggest') && ($target = Warehouse::find($request->integer('suggest'))) && $target->supply_warehouse_id) {
            $to = $target->id;
            $from = $target->supply_warehouse_id;
            $items = self::prefill($from, $to, $supply->suggestions($target)->filter(fn ($row) => $row->qty > 0));
        }

        // ?held={pesanan}: tutup kekurangan pesanan marketplace yang tertahan stok.
        if ($request->filled('held') && ($order = SalesOrder::find($request->integer('held')))) {
            $retry = app(HeldOrderRetry::class);
            $shortages = $retry->shortages($order);
            $source = $retry->bestSource($order, $shortages);

            if ($source && $sources->contains('id', $source->id)) {
                $from = $source->id;
                $to = $order->warehouse_id;
                $items = self::prefill($from, $to, $shortages->map(fn ($row) => (object) [
                    'variant' => $row->variant,
                    'qty' => min($row->short, (int) ($row->sources->firstWhere('warehouse.id', $source->id)?->available ?? 0)),
                    'urgent' => true,
                    'note' => "Untuk pesanan {$order->number} yang tertahan stok",
                ])->filter(fn ($row) => $row->qty > 0)->values());
                $heldOrder = $order;
            }
        }

        return [
            'heldOrder' => $heldOrder,
            'requests' => $requests,
            // Jumlah dari tampilan per SKU yang melebihi sisa PB dan tidak jadi baris: [{sku, qty, allocated}].
            'skuExcess' => $skuExcess,
            'sources' => $sources,
            'destinations' => $destinations,
            'from' => $from,
            'to' => $to,
            'prefill' => $items,
            // Bin tujuan yang bisa dipilih: bukan Area Terima (stok masuk ke sana otomatis di gudang berputaway terpisah).
            'locations' => WarehouseLocation::withoutGlobalScope('warehouse_access')
                ->whereIn('warehouse_id', $destinations->pluck('id'))
                ->where('is_receiving', false)
                ->orderBy('code')
                ->get(['id', 'warehouse_id', 'code', 'type', 'is_active'])
                ->map(fn ($l) => ['id' => $l->id, 'warehouse_id' => $l->warehouse_id, 'code' => $l->code, 'active' => $l->is_active])
                ->values(),
            // Lokasi tetap SKU di gudang tujuan: [gudang, varian, [[lokasi, sisa ruang], ...]] urut prioritas.
            'defaults' => app(FixedBins::class)->forForm($destinations->pluck('id')->all()),
            'variants' => GoodsReceipts::variantOptions(withCarton: true),
        ];
    }

    /** Pengguna boleh menerima transfer ini (punya akses gudang tujuan). */
    public static function canReceive(WarehouseTransfer $transfer): bool
    {
        $ids = WarehouseAccess::ids();

        return $ids === null || in_array($transfer->to_warehouse_id, $ids, true);
    }

    /** Pengguna boleh membatalkan transfer ini (punya akses gudang asal). */
    public static function canCancel(WarehouseTransfer $transfer): bool
    {
        $ids = WarehouseAccess::ids();

        return $ids === null || in_array($transfer->from_warehouse_id, $ids, true);
    }

    /** Bin simpan aktif gudang tujuan (tanpa Area Terima) untuk pilihan saat menerima. */
    public static function receiveLocations(WarehouseTransfer $transfer): Collection
    {
        return WarehouseLocation::withoutGlobalScope('warehouse_access')->where('warehouse_id', $transfer->to_warehouse_id)
            ->storable()->orderBy('code')->get(['id', 'code']);
    }

    /**
     * Transfer ini lewat Area Terima gudang tujuan: sedang Menunggu Putaway, atau sudah Selesai
     * dengan catatan putaway (ada baris yang pernah dinaikkan dari Area Terima).
     */
    public static function usesPutaway(WarehouseTransfer $transfer): bool
    {
        return $transfer->awaitsPutaway() || ($transfer->status === 'completed' && $transfer->items()->where('qty_putaway', '>', 0)->exists());
    }

    /** Pesan setelah Terima, sesuai alur gudang tujuan. */
    public static function receivedMessage(WarehouseTransfer $transfer): string
    {
        return $transfer->awaitsPutaway()
            ? "Transfer {$transfer->number} diterima, stok masuk ke Area Terima dan menunggu putaway (menu Putaway di Android atau tombol Taruh di bawah)."
            : "Transfer {$transfer->number} diterima, stok masuk ke gudang tujuan.";
    }

    /** Gudang tujuan mewajibkan bin untuk setiap barang yang diterima (setelan "Lokasi bin wajib diisi"). */
    public static function binRequiredOnReceive(WarehouseTransfer $transfer): bool
    {
        return (bool) $transfer->toWarehouse()->withoutGlobalScope('warehouse_access')->value('receiving_bin_required');
    }

    public static function loadDetail(WarehouseTransfer $transfer): WarehouseTransfer
    {
        return $transfer->load([
            'fromWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'toWarehouse' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'creator', 'receiver', 'outMovement', 'inMovement', 'returnMovement',
            'items.variant.product.unit',
            'items.carton' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'items.requestItem.request' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'items.fromLocation' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
            'items.toLocation' => fn ($q) => $q->withoutGlobalScope('warehouse_access'),
        ]);
    }

    /**
     * Baris awal dari saran: lokasi asal = bin dengan stok terbanyak di gudang
     * cadangan, lokasi tujuan = lokasi tetap SKU di gudang tujuan (bin utama
     * sampai penuh, sisanya ke bin cadangan).
     *
     * @return list<array<string, mixed>>
     */
    public static function prefill(int $from, int $to, $rows): array
    {
        $ids = $rows->pluck('variant.id')->all();
        $bins = Stock::withoutGlobalScope('warehouse_access')->where('warehouse_id', $from)->whereIn('product_variant_id', $ids)->where('qty', '>', 0)
            ->orderByDesc('qty')->get()->groupBy('product_variant_id');
        $fixed = app(FixedBins::class);
        $targets = $fixed->for([$to], $ids);

        return $rows->flatMap(function ($row) use ($bins, $fixed, $targets, $to) {
            $split = $fixed->split($targets[$to.':'.$row->variant->id] ?? [], (int) $row->qty) ?: [['location_id' => null, 'qty' => (int) $row->qty]];

            return collect($split)->map(fn ($part) => [
                'product_variant_id' => (string) $row->variant->id,
                'from_location_id' => (string) ($bins[$row->variant->id][0]->warehouse_location_id ?? ''),
                'to_location_id' => (string) ($part['location_id'] ?? ''),
                'qty' => $part['qty'],
                'notes' => $row->urgent ? ($row->note ?? 'Untuk pesanan yang menunggu') : '',
                // Baris dari Permintaan Barang: nomor PB & sisa yang boleh dikirim ikut ke form.
                ...(isset($row->request_item) ? [
                    'stock_request_item_id' => (string) $row->request_item->id,
                    'request_number' => $row->request_item->request->number,
                    'request_remaining' => $row->request_item->remaining(),
                ] : []),
            ]);
        })->values()->all();
    }
}
