<?php

namespace App\Support\Inventory;

use App\Models\StockLedger;
use App\Models\StockMovement;
use App\Models\StockMovementItem;
use App\Models\User;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Support\AreaContents;
use App\Support\Frontend;
use App\Support\StockAnalytics;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Halaman isi zona, rak, dan bin (tujuan QR label): data yang dipakai Blade
 * (Inventory\AreaController) dan payload API untuk halaman Next.js
 * (Api\Inventory\AreaController). Angka dan rekomendasi dihitung AreaContents.
 */
class Areas
{
    public const LEDGER_PER_PAGE = 50;

    /**
     * Ringkasan per rak di sebuah zona: jumlah bin, bin terisi, qty, dan SKU unik.
     *
     * @return Collection<int, array{rack: WarehouseRack, bins: int, filled: int, qty: int, skus: int}>
     */
    public static function racks(WarehouseZone $zone, AreaContents $contents): Collection
    {
        $bins = $contents->bins()->groupBy('rack');

        return $zone->racks->map(function (WarehouseRack $rack) use ($bins) {
            $rows = $bins->get($rack->code, collect());

            return [
                'rack' => $rack,
                'bins' => $rows->count(),
                'filled' => $rows->where('qty', '>', 0)->count(),
                'qty' => (int) $rows->sum('qty'),
                'skus' => $rows->flatMap(fn ($bin) => collect($bin['items'])->pluck('id'))->unique()->count(),
            ];
        });
    }

    /** Bin dengan kode ini di gudang yang boleh dibuka; ?w=id membatasi ke satu gudang. */
    public static function binMatches(Request $request, string $code): Collection
    {
        return WarehouseLocation::query()
            ->with(['warehouse', 'rack.zone'])
            ->where('code', $code)
            ->when($request->filled('w'), fn ($q) => $q->where('warehouse_id', $request->integer('w')))
            ->get()
            ->sortBy(fn (WarehouseLocation $bin) => $bin->warehouse->code)
            ->values();
    }

    /**
     * Riwayat mutasi bin (terbaru di atas), baris mutasi lawannya untuk transfer,
     * dan ringkasan 30 hari terakhir.
     *
     * @return array{ledger: LengthAwarePaginator, items: Collection<int, StockMovementItem>, recent: array{moves: int, in: int, out: int, last_at: ?string}}
     */
    public static function binHistory(WarehouseLocation $bin): array
    {
        $ledger = StockLedger::query()
            ->with(['movement', 'variant.product'])
            ->where('warehouse_location_id', $bin->id)
            ->orderByDesc('movement_date')
            ->orderByDesc('id')
            ->paginate(self::LEDGER_PER_PAGE)
            ->withQueryString();

        // Transfer: tampilkan bin lawan (dari/ke) dari baris mutasinya.
        $items = StockMovementItem::query()
            ->with(['fromLocation:id,code', 'toLocation:id,code'])
            ->whereIn('id', $ledger->getCollection()->pluck('stock_movement_item_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $since = now()->subDays(30)->startOfDay();
        $recent = StockLedger::query()
            ->where('warehouse_location_id', $bin->id)
            ->where('movement_date', '>=', $since)
            ->selectRaw('COUNT(*) as moves, COALESCE(SUM(qty_in), 0) as qty_in, COALESCE(SUM(qty_out), 0) as qty_out')
            ->first();

        return [
            'ledger' => $ledger,
            'items' => $items,
            'recent' => [
                'moves' => (int) ($recent->moves ?? 0),
                'in' => (int) ($recent->qty_in ?? 0),
                'out' => (int) ($recent->qty_out ?? 0),
                'last_at' => StockLedger::query()->where('warehouse_location_id', $bin->id)->max('movement_date'),
            ],
        ];
    }

    /** Bin lawan pada baris transfer ("ke A-01-02" / "dari A-01-01"), atau null. */
    public static function counterpart(StockLedger $row, ?StockMovementItem $item): ?string
    {
        if (! $item || $row->type !== 'transfer') {
            return null;
        }

        return $row->qty_out > 0
            ? ($item->toLocation ? 'ke '.$item->toLocation->code : null)
            : ($item->fromLocation ? 'dari '.$item->fromLocation->code : null);
    }

    // ---- Payload API (halaman Next.js) -------------------------------------

    public static function zoneApi(WarehouseZone $zone, User $user): array
    {
        $zone->load(['warehouse', 'racks' => fn ($q) => $q->orderBy('code'), 'racks.locations']);
        $contents = AreaContents::forZone($zone);
        $canView = $user->can('warehouses.view');

        return [
            'zone' => [
                'id' => $zone->id,
                'code' => $zone->code,
                'name' => $zone->name !== $zone->code ? $zone->name : null,
                'type' => $zone->typeLabel(),
                'moving_area' => $zone->movingAreaLabel(),
                'is_active' => (bool) $zone->is_active,
                'racks_count' => $zone->racks->count(),
                'warehouse' => ['id' => $zone->warehouse_id, 'code' => $zone->warehouse->code, 'name' => $zone->warehouse->name],
            ],
            'summary' => $contents->summary(),
            'classes' => self::classes(),
            'skus' => self::skus($contents, $zone->warehouse_id),
            'missing' => $contents->missing()->values()->all(),
            'racks' => self::racks($zone, $contents)->map(fn (array $row) => [
                'id' => $row['rack']->id,
                'code' => $row['rack']->code,
                'name' => $row['rack']->name && $row['rack']->name !== $row['rack']->code ? $row['rack']->name : null,
                'levels' => (int) $row['rack']->levels,
                'is_active' => (bool) $row['rack']->is_active,
                'bins' => $row['bins'],
                'filled' => $row['filled'],
                'qty' => $row['qty'],
                'skus' => $row['skus'],
                'url' => Frontend::url('areas.rack', $row['rack']),
                'label_url' => $canView ? route('labels.areas', ['racks' => [$row['rack']->id]]) : null,
            ])->values()->all(),
            'urls' => [
                'zones' => $canView ? Frontend::url('master.zones.index', ['warehouse' => $zone->warehouse_id]) : null,
                'labels' => $canView ? route('labels.areas', ['zones' => [$zone->id]]) : null,
                'edit' => $user->can('warehouses.edit') ? Frontend::url('master.zones.edit', $zone) : null,
            ],
        ];
    }

    public static function rackApi(WarehouseRack $rack, User $user): array
    {
        $rack->load(['zone.warehouse', 'locations']);
        $zone = $rack->zone;
        $contents = AreaContents::forRack($rack);
        $canView = $user->can('warehouses.view');

        return [
            'rack' => [
                'id' => $rack->id,
                'code' => $rack->code,
                'name' => $rack->name && $rack->name !== $rack->code ? $rack->name : null,
                'levels' => (int) $rack->levels,
                'bins_count' => $rack->locations->count(),
                'is_active' => (bool) $rack->is_active,
            ],
            'zone' => [
                'id' => $zone->id,
                'code' => $zone->code,
                'name' => $zone->name && $zone->name !== $zone->code ? $zone->name : null,
                'moving_area' => $zone->movingAreaLabel(),
                'url' => Frontend::url('areas.zone', $zone),
                'warehouse' => ['id' => $zone->warehouse_id, 'code' => $zone->warehouse->code, 'name' => $zone->warehouse->name],
            ],
            'summary' => $contents->summary(),
            'classes' => self::classes(),
            'skus' => self::skus($contents, $zone->warehouse_id),
            'missing' => $contents->missing()->values()->all(),
            'bins' => $contents->bins()->map(fn (array $bin) => [
                ...collect($bin)->except('rack', 'type')->all(),
                'url' => Frontend::url('areas.bin', ['code' => $bin['code'], 'w' => $zone->warehouse_id]),
            ])->values()->all(),
            'urls' => [
                'labels' => $canView ? route('labels.areas', ['racks' => [$rack->id]]) : null,
                'edit' => $user->can('warehouses.edit') ? Frontend::url('master.racks.edit', $rack) : null,
            ],
        ];
    }

    /**
     * Halaman bin: bila kode ada di beberapa gudang → {choose: [...]} agar user
     * memilih gudangnya; kalau tidak → isi bin + riwayat mutasinya.
     */
    public static function binApi(Request $request, Collection $matches, User $user): array
    {
        if ($matches->count() > 1) {
            return [
                'code' => $matches->first()->code,
                'choose' => $matches->map(fn (WarehouseLocation $bin) => [
                    'warehouse' => "{$bin->warehouse->code} · {$bin->warehouse->name}",
                    'path' => trim(($bin->rack?->zone ? 'Zona '.$bin->rack->zone->code.' · ' : '').($bin->rack ? 'Rak '.$bin->rack->code : 'Tanpa rak')),
                    'url' => Frontend::url('areas.bin', ['code' => $bin->code, 'w' => $bin->warehouse_id]),
                ])->values()->all(),
            ];
        }

        /** @var WarehouseLocation $bin */
        $bin = $matches->first();
        $rack = $bin->rack;
        $zone = $rack?->zone;
        $contents = new AreaContents($bin->warehouse_id, collect([$bin]), $zone?->moving_area);
        $history = self::binHistory($bin);
        $canView = $user->can('warehouses.view');
        $canInventory = $user->can('inventory.view');
        $lastAt = $history['recent']['last_at'] ? Carbon::parse($history['recent']['last_at']) : null;

        return [
            'code' => $bin->code,
            'choose' => null,
            'bin' => [
                'id' => $bin->id,
                'code' => $bin->code,
                'level' => $bin->level,
                'position' => $bin->position,
                'type' => $bin->typeLabel(),
                'max_qty' => $bin->max_qty,
                'is_active' => (bool) $bin->is_active,
                'warehouse' => ['id' => $bin->warehouse_id, 'code' => $bin->warehouse->code, 'name' => $bin->warehouse->name],
                'zone' => $zone ? ['id' => $zone->id, 'code' => $zone->code, 'url' => Frontend::url('areas.zone', $zone)] : null,
                'rack' => $rack ? ['id' => $rack->id, 'code' => $rack->code, 'url' => Frontend::url('areas.rack', $rack)] : null,
            ],
            'summary' => $contents->summary(),
            'classes' => self::classes(),
            'skus' => self::skus($contents, $bin->warehouse_id),
            'missing' => $contents->missing()->values()->all(),
            'recent' => [
                ...$history['recent'],
                'last_at' => $lastAt?->translatedFormat('d M'),
                'last_at_human' => $lastAt?->diffForHumans(),
            ],
            'ledger' => [
                'rows' => collect($history['ledger']->items())->map(function (StockLedger $row) use ($history, $canInventory) {
                    $item = $row->stock_movement_item_id ? $history['items']->get($row->stock_movement_item_id) : null;
                    $meta = StockMovement::TYPES[$row->type] ?? null;

                    return [
                        'id' => $row->id,
                        'date' => $row->movement_date->format('d/m/Y'),
                        'type' => ['key' => $row->type, 'label' => $meta['label'] ?? $row->type, 'color' => $meta['color'] ?? 'slate', 'hint' => $meta['hint'] ?? null],
                        'counterpart' => self::counterpart($row, $item),
                        'sku' => $row->variant?->sku,
                        'name' => $row->variant?->fullName(),
                        'qty_in' => (int) $row->qty_in,
                        'qty_out' => (int) $row->qty_out,
                        'movement' => [
                            'number' => $row->movement?->number,
                            'reference' => $row->movement?->reference,
                            'url' => $canInventory && $row->stock_movement_id ? Frontend::url('inventory.movements.show', $row->stock_movement_id) : null,
                        ],
                    ];
                })->all(),
                'pagination' => [
                    'total' => $history['ledger']->total(),
                    'per_page' => $history['ledger']->perPage(),
                    'current_page' => $history['ledger']->currentPage(),
                    'last_page' => $history['ledger']->lastPage(),
                    'from' => $history['ledger']->firstItem(),
                    'to' => $history['ledger']->lastItem(),
                ],
            ],
            'urls' => [
                'labels' => $canView ? route('labels.locations', ['locations' => [$bin->id]]) : null,
                'edit' => $user->can('warehouses.edit') ? Frontend::url('master.locations.edit', $bin) : null,
            ],
        ];
    }

    /** @return list<array{key: string, label: string, short: string, color: string}> */
    public static function classes(): array
    {
        $short = ['fast' => 'Fast', 'medium' => 'Medium', 'slow' => 'Slow', 'dead' => 'Dead'];

        return collect(StockAnalytics::MOVING_CLASSES)
            ->map(fn ($meta, $key) => ['key' => $key, 'label' => $meta['label'], 'short' => $short[$key] ?? $meta['label'], 'color' => $meta['color']])
            ->values()->all();
    }

    /** Baris SKU dengan tautan halaman bin pada tiap bin-nya. */
    private static function skus(AreaContents $contents, int $warehouseId): array
    {
        return $contents->skus()->map(fn (array $row) => [
            ...$row,
            'bins' => collect($row['bins'])->map(fn (array $bin) => [...$bin, 'url' => Frontend::url('areas.bin', ['code' => $bin['code'], 'w' => $warehouseId])])->all(),
        ])->values()->all();
    }
}
