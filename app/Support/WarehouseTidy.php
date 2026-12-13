<?php

namespace App\Support;

use App\Models\ProductVariant;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\WarehouseLocation;
use App\Models\WarehouseZone;
use App\Services\FixedBins;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rapikan Gudang: daftar tugas pindah barang yang dihitung dari posisi stok
 * sebenarnya di satu gudang, bukan dari centang petugas.
 *
 * Untuk tiap SKU ditentukan "rumah"-nya: bin lokasi tetap utama bila area
 * zonanya cocok dengan kelas fast/slow/dead SKU itu, atau saran bin kosong di
 * zona yang bertanda area tersebut. Stok yang berada di luar rumah menjadi
 * tugas pindah dengan alasan: belum masuk rak, area tidak sesuai kelas, di
 * luar lokasi tetap, atau tercecer di banyak bin. Begitu stok benar-benar
 * dipindah (Transfer Lokasi), tugasnya hilang sendiri.
 */
class WarehouseTidy
{
    /** Referensi dokumen Transfer Lokasi yang dibuat dari menu ini. */
    public const REFERENCE = 'Rapikan Gudang';

    /** Area tujuan beserta kelas yang masuk ke dalamnya. */
    public const AREAS = [
        'fast' => ['label' => 'Area Fast Moving', 'short' => 'Fast', 'classes' => ['fast', 'medium'], 'tone' => 'ok'],
        'slow' => ['label' => 'Area Slow Moving', 'short' => 'Slow', 'classes' => ['slow'], 'tone' => 'warn'],
        'dead' => ['label' => 'Area Dead Stock', 'short' => 'Dead', 'classes' => ['dead'], 'tone' => 'plain'],
    ];

    /** Alasan tugas pindah, urut prioritas tampil. */
    public const REASONS = [
        'nobin' => ['label' => 'Belum masuk rak', 'tone' => 'warn', 'hint' => 'Stok tercatat tanpa bin'],
        'area' => ['label' => 'Area tidak sesuai kelas', 'tone' => 'bad', 'hint' => 'Barang berada di area fast/slow/dead yang salah'],
        'fixed' => ['label' => 'Di luar lokasi tetap', 'tone' => 'info', 'hint' => 'Stok ada di bin yang bukan lokasi tetap SKU'],
        'scatter' => ['label' => 'Tercecer di banyak bin', 'tone' => 'plain', 'hint' => 'SKU tanpa lokasi tetap tersebar di 3 bin atau lebih'],
    ];

    /** Jumlah bin minimal supaya SKU tanpa lokasi tetap dianggap tercecer. */
    private const SCATTER_BINS = 3;

    private ?Collection $classes = null;

    private ?Collection $bins = null;

    private ?Collection $stocks = null;

    private ?Collection $fixed = null;

    private ?Collection $allocated = null;

    private ?Collection $variants = null;

    private ?bool $tagged = null;

    /** @var array<int, array{home: ?int, set_fixed: bool, tasks: list<array<string, mixed>>}>|null */
    private ?array $plan = null;

    /** @var array<int, true> bin kosong yang sudah disarankan ke SKU lain dalam rencana ini */
    private array $reserved = [];

    public function __construct(
        private readonly int $warehouseId,
        private readonly CarbonInterface $from,
        private readonly CarbonInterface $to,
        private readonly int $fastShare = 80,
        private readonly int $mediumShare = 95,
    ) {}

    public static function targetArea(string $class): string
    {
        foreach (self::AREAS as $area => $meta) {
            if (in_array($class, $meta['classes'], true)) {
                return $area;
            }
        }

        return 'slow';
    }

    /** Apakah gudang ini sudah punya zona bertanda area fast/slow/dead. */
    public function hasTaggedZones(): bool
    {
        return $this->tagged ??= WarehouseZone::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $this->warehouseId)
            ->whereNotNull('moving_area')
            ->exists();
    }

    /* ---------- Hasil ---------- */

    /**
     * Semua tugas pindah di gudang ini, urut alasan lalu SKU.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function tasks(): Collection
    {
        $order = array_flip(array_keys(self::REASONS));

        return collect($this->plan())
            ->flatMap(fn ($entry) => $entry['tasks'])
            ->sortBy([fn ($a, $b) => ($order[$a['reason']] <=> $order[$b['reason']]) ?: strcmp($a['variant']['sku'], $b['variant']['sku'])])
            ->values();
    }

    /**
     * Ringkasan: jumlah tugas per alasan, SKU tanpa lokasi tetap, dan pindahan hari ini.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $tasks = $this->tasks();
        $reasons = [];
        foreach (self::REASONS as $key => $meta) {
            $reasons[$key] = $tasks->where('reason', $key)->count();
        }

        return [
            'total' => $tasks->count(),
            'skus' => $tasks->pluck('variant.id')->unique()->count(),
            'reasons' => $reasons,
            'without_to' => $tasks->whereNull('to')->count(),
            'unslotted' => $this->suggestions()->count(),
            'moved_today' => $this->movedToday(),
            'tagged' => $this->hasTaggedZones(),
            'period' => ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()],
        ];
    }

    /**
     * Saran slotting: SKU berstok yang belum punya lokasi tetap, beserta bin yang
     * disarankan (bin tempat stoknya sekarang bila areanya cocok, atau bin kosong
     * di area kelasnya). Menetapkan saran hanya mengubah lokasi tetap, bukan stok.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function suggestions(): Collection
    {
        $plan = $this->plan();

        return collect($plan)
            ->filter(fn ($entry, $variantId) => $this->fixedOf($variantId)->isEmpty())
            ->map(function ($entry, $variantId) {
                $home = $entry['home'] !== null ? $this->binRow($entry['home']) : null;
                $stockHere = $home ? $this->stockAt($variantId, $entry['home']) : 0;

                return [
                    'variant' => $this->variantRow($variantId),
                    'bins' => $this->stockRows($variantId),
                    'suggested' => $home ? [
                        ...$home,
                        'reason' => $stockHere > 0
                            ? 'Stok sudah di bin ini'
                            : ($home['area'] ? 'Bin kosong di '.self::AREAS[$home['area']]['label'] : 'Bin kosong'),
                    ] : null,
                ];
            })
            ->sortBy(fn ($row) => ($row['suggested'] ? '0' : '1').$row['variant']['sku'])
            ->values();
    }

    /**
     * Rincian satu SKU untuk layar scan: kelas, stok per bin, lokasi tetap,
     * tugas pindahnya, dan rumah yang disarankan.
     *
     * @return array<string, mixed>
     */
    public function variant(int $variantId): array
    {
        $entry = $this->plan()[$variantId] ?? ['home' => null, 'set_fixed' => false, 'tasks' => []];
        $fixed = $this->fixedOf($variantId);

        return [
            'variant' => $this->variantRow($variantId),
            'bins' => $this->stockRows($variantId),
            'fixed' => $fixed->map(fn ($bin) => [...$this->binRow($bin['location_id']), 'priority' => $bin['priority'], 'capacity' => $bin['capacity'], 'room' => $bin['room']])->values()->all(),
            'home' => $entry['home'] !== null ? [...$this->binRow($entry['home']), 'set_fixed' => $entry['set_fixed']] : null,
            'tasks' => $entry['tasks'],
        ];
    }

    /**
     * Cek Rak: isi satu bin menurut sistem beserta masalahnya, dan SKU yang
     * seharusnya ada di bin ini (lokasi tetap) tapi stoknya kosong di sini.
     *
     * @return array<string, mixed>
     */
    public function rack(WarehouseLocation $location): array
    {
        $plan = $this->plan();
        $bin = $this->binRow($location->id);

        $items = $this->stocks()->filter(fn ($rows) => $rows->contains('location_id', $location->id))
            ->map(function ($rows, $variantId) use ($location, $plan) {
                $row = $rows->firstWhere('location_id', $location->id);
                $task = collect($plan[$variantId]['tasks'] ?? [])->first(fn ($t) => ($t['from']['id'] ?? null) === $location->id);

                return [
                    'variant' => $this->variantRow($variantId),
                    'qty' => $row['qty'],
                    'movable' => $row['movable'],
                    'fixed' => $this->fixedOf($variantId)->contains('location_id', $location->id),
                    'has_fixed' => $this->fixedOf($variantId)->isNotEmpty(),
                    'task' => $task,
                ];
            })
            ->sortBy(fn ($row) => ($row['task'] ? '0' : '1').$row['variant']['sku'])
            ->values();

        $expected = $this->fixed()
            ->filter(fn ($bins) => $bins->contains('location_id', $location->id))
            ->keys()
            ->map(fn ($key) => (int) explode(':', $key)[1])
            ->filter(fn ($variantId) => $this->stockAt($variantId, $location->id) <= 0)
            ->map(fn ($variantId) => [
                'variant' => $this->variantRow($variantId),
                'bins' => $this->stockRows($variantId),
                'on_hand' => $this->stockRows($variantId)->sum('qty'),
            ])
            ->sortBy('variant.sku')
            ->values();

        return [
            'location' => [...$bin, 'max_qty' => $location->max_qty, 'total_qty' => $items->sum('qty'), 'skus' => $items->count()],
            'items' => $items->all(),
            'expected' => $expected->all(),
            'issues' => $items->whereNotNull('task')->count(),
        ];
    }

    /**
     * Bin kosong (atau yang sudah berisi SKU ini) di zona bertanda area tujuan,
     * untuk saran tujuan pindah / slotting. Null bila tidak ada.
     */
    public function suggestSlot(int $variantId, string $area, bool $reserve = true): ?int
    {
        $candidates = $this->bins()->filter(fn ($bin) => $bin['active'] && $bin['area'] === $area && ! isset($this->reserved[$bin['id']]));

        // 1) Bin di area itu yang sudah berisi SKU ini: gabungkan ke sana.
        $own = $candidates->first(fn ($bin) => $this->stockAt($variantId, $bin['id']) > 0);
        if ($own) {
            return $own['id'];
        }

        // 2) Bin kosong di area itu (urut kode), yang kapasitas rak-nya belum penuh.
        $empty = $candidates->first(fn ($bin) => $bin['occupied'] === 0 && ($bin['max_qty'] === null || $bin['max_qty'] > 0));
        if ($empty) {
            if ($reserve) {
                $this->reserved[$empty['id']] = true;
            }

            return $empty['id'];
        }

        return null;
    }

    /** Jumlah pindahan dari menu ini yang tercatat hari ini di gudang ini. */
    public function movedToday(): int
    {
        return StockMovement::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $this->warehouseId)
            ->where('type', 'transfer')
            ->where('reference', self::REFERENCE)
            ->whereDate('created_at', today())
            ->count();
    }

    /* ---------- Rencana ---------- */

    /**
     * Rumah dan tugas pindah per SKU berstok.
     *
     * @return array<int, array{home: ?int, set_fixed: bool, tasks: list<array<string, mixed>>}>
     */
    private function plan(): array
    {
        if ($this->plan !== null) {
            return $this->plan;
        }

        $this->plan = [];
        $this->reserved = [];
        $tagged = $this->hasTaggedZones();

        foreach ($this->stocks()->sortKeys() as $variantId => $rows) {
            $target = $this->targetOf($variantId);
            $fixed = $this->fixedOf($variantId);
            $areaOk = fn (?int $locationId) => ! $tagged || $target === null || $locationId === null
                || ($this->bins()[$locationId]['area'] ?? null) === null
                || $this->bins()[$locationId]['area'] === $target;
            $usable = fn (?int $locationId) => $locationId !== null && ($this->bins()[$locationId]['active'] ?? false);

            // Rumah: lokasi tetap utama (atau cadangan) yang areanya cocok, lalu bin kosong di area kelasnya.
            $home = $fixed->first(fn ($bin) => $usable($bin['location_id']) && $areaOk($bin['location_id']))['location_id'] ?? null;
            $setFixed = false;

            if ($home === null && $tagged && $target !== null) {
                $home = $this->suggestSlot($variantId, $target);
                $setFixed = $home !== null;
            }

            if ($home === null && $fixed->isEmpty()) {
                // Tanpa lokasi tetap dan tanpa area: bin berisi terbanyak yang areanya cocok jadi rumah.
                $home = $rows->filter(fn ($r) => $usable($r['location_id']) && $areaOk($r['location_id']))
                    ->sortByDesc('qty')->first()['location_id'] ?? null;
            }

            $located = $rows->whereNotNull('location_id')->count();
            $tasks = [];

            foreach ($rows as $row) {
                $from = $row['location_id'];
                if (($from !== null && $from === $home) || $row['movable'] <= 0) {
                    continue;
                }
                $inFixed = $fixed->contains('location_id', $from);

                $reason = match (true) {
                    $from === null => 'nobin',
                    ! $areaOk($from) => 'area',
                    $fixed->isNotEmpty() && ! $inFixed => 'fixed',
                    $fixed->isEmpty() && $located >= self::SCATTER_BINS => 'scatter',
                    default => null,
                };
                if ($reason === null) {
                    continue;
                }

                $tasks[] = $this->task($variantId, $reason, $row, $home, $setFixed || ($home !== null && ! $fixed->contains('location_id', $home)));
            }

            $this->plan[$variantId] = ['home' => $home, 'set_fixed' => $setFixed, 'tasks' => $tasks];
        }

        return $this->plan;
    }

    /**
     * @param  array{location_id: ?int, qty: int, movable: int}  $row
     * @return array<string, mixed>
     */
    private function task(int $variantId, string $reason, array $row, ?int $home, bool $setFixed): array
    {
        $variant = $this->variantRow($variantId);
        $to = $home !== null ? $this->binRow($home) : null;
        $qty = $row['movable'];

        if ($to) {
            $fixedBin = $this->fixedOf($variantId)->firstWhere('location_id', $home);
            $room = $fixedBin['room'] ?? null;
            if ($room === null && $to['max_qty'] !== null) {
                $room = max(0, $to['max_qty'] - $to['occupied']);
            }
            $to['room'] = $room;
            $to['empty'] = $to['occupied'] === 0;
            if ($room !== null && $room > 0 && $room < $qty) {
                $qty = $room;
            }
        }

        $meta = self::REASONS[$reason];
        $detail = match ($reason) {
            'nobin' => 'Stok tercatat tanpa bin, masukkan ke rak.',
            'area' => sprintf('Barang %s masih di %s.', $variant['class_label'] ?? 'kelas lain', self::AREAS[$row['area'] ?? '']['label'] ?? 'area lain'),
            'fixed' => 'Bin ini bukan lokasi tetap SKU, gabungkan ke lokasi tetap.',
            'scatter' => 'SKU tersebar di banyak bin, gabungkan ke satu bin.',
        };

        return [
            'key' => $variantId.':'.($row['location_id'] ?? 0),
            'variant' => $variant,
            'reason' => $reason,
            'reason_label' => $meta['label'],
            'reason_tone' => $meta['tone'],
            'detail' => $detail,
            'from' => $row['location_id'] !== null
                ? [...$this->binRow($row['location_id']), 'qty' => $row['qty'], 'movable' => $row['movable']]
                : ['id' => null, 'code' => 'Tanpa bin', 'zone' => null, 'area' => null, 'active' => true, 'qty' => $row['qty'], 'movable' => $row['movable']],
            'to' => $to,
            'to_hint' => $to === null
                ? ($variant['target'] && $this->hasTaggedZones()
                    ? 'Tidak ada bin kosong di '.self::AREAS[$variant['target']]['label'].'. Scan rak tujuan.'
                    : 'Belum ada rak tujuan. Scan rak tujuan.')
                : null,
            'qty' => $qty,
            'set_fixed' => $setFixed,
        ];
    }

    /* ---------- Data ---------- */

    /** @return Collection<int, object> kelas per varian (id => baris laporan Fast/Slow) */
    private function classes(): Collection
    {
        return $this->classes ??= StockAnalytics::movingClasses($this->from, $this->to, $this->warehouseId, $this->fastShare, $this->mediumShare)->keyBy('id');
    }

    private function targetOf(int $variantId): ?string
    {
        $class = $this->classes()->get($variantId)?->class;

        return $class ? self::targetArea($class) : null;
    }

    /**
     * Semua bin gudang beserta zona, area, dan isi saat ini.
     *
     * @return Collection<int, array{id: int, code: string, zone: ?string, area: ?string, active: bool, max_qty: ?int, occupied: int, skus: int}>
     */
    private function bins(): Collection
    {
        if ($this->bins !== null) {
            return $this->bins;
        }

        $occupancy = Stock::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $this->warehouseId)
            ->where('qty', '>', 0)
            ->whereNotNull('warehouse_location_id')
            ->groupBy('warehouse_location_id')
            ->selectRaw('warehouse_location_id, SUM(qty) as qty, COUNT(*) as skus')
            ->toBase()
            ->get()
            ->keyBy('warehouse_location_id');

        return $this->bins = WarehouseLocation::withoutGlobalScope('warehouse_access')
            ->leftJoin('warehouse_racks as rack', 'rack.id', '=', 'warehouse_locations.warehouse_rack_id')
            ->leftJoin('warehouse_zones as zone', 'zone.id', '=', 'rack.warehouse_zone_id')
            ->where('warehouse_locations.warehouse_id', $this->warehouseId)
            ->orderBy('warehouse_locations.code')
            ->toBase()
            ->get(['warehouse_locations.id', 'warehouse_locations.code', 'warehouse_locations.is_active', 'warehouse_locations.max_qty', 'zone.code as zone', 'zone.moving_area as area'])
            ->mapWithKeys(fn ($b) => [(int) $b->id => [
                'id' => (int) $b->id,
                'code' => $b->code,
                'zone' => $b->zone,
                'area' => $b->area,
                'active' => (bool) $b->is_active,
                'max_qty' => $b->max_qty !== null ? (int) $b->max_qty : null,
                'occupied' => (int) ($occupancy[$b->id]->qty ?? 0),
                'skus' => (int) ($occupancy[$b->id]->skus ?? 0),
            ]]);
    }

    /** @return array{id: ?int, code: string, zone: ?string, area: ?string, active: bool, max_qty: ?int, occupied: int} */
    private function binRow(int $locationId): array
    {
        $bin = $this->bins()->get($locationId);

        return $bin ? [
            'id' => $bin['id'], 'code' => $bin['code'], 'zone' => $bin['zone'], 'area' => $bin['area'],
            'area_label' => $bin['area'] ? self::AREAS[$bin['area']]['short'] : null,
            'active' => $bin['active'], 'max_qty' => $bin['max_qty'], 'occupied' => $bin['occupied'], 'skus' => $bin['skus'],
        ] : ['id' => $locationId, 'code' => '#'.$locationId, 'zone' => null, 'area' => null, 'area_label' => null, 'active' => false, 'max_qty' => null, 'occupied' => 0, 'skus' => 0];
    }

    /**
     * Stok per varian per bin (qty > 0), beserta qty yang bisa dipindah
     * (dikurangi yang sudah dialokasikan picking pesanan).
     *
     * @return Collection<int, Collection<int, array{location_id: ?int, qty: int, movable: int, area: ?string}>>
     */
    private function stocks(): Collection
    {
        if ($this->stocks !== null) {
            return $this->stocks;
        }

        $allocated = $this->allocated();

        return $this->stocks = Stock::withoutGlobalScope('warehouse_access')
            ->where('warehouse_id', $this->warehouseId)
            ->where('qty', '>', 0)
            ->toBase()
            ->get(['product_variant_id', 'warehouse_location_id', 'qty'])
            ->groupBy('product_variant_id')
            ->map(fn ($rows) => $rows->map(function ($r) use ($allocated) {
                $locationId = $r->warehouse_location_id !== null ? (int) $r->warehouse_location_id : null;
                $picked = (int) ($allocated[$r->product_variant_id.':'.($locationId ?? 0)] ?? 0);

                return [
                    'location_id' => $locationId,
                    'qty' => (int) $r->qty,
                    'movable' => max(0, (int) $r->qty - $picked),
                    'area' => $locationId !== null ? ($this->bins()[$locationId]['area'] ?? null) : null,
                ];
            })->sortBy(fn ($r) => $r['location_id'] === null ? '' : $this->bins()[$r['location_id']]['code'] ?? '')->values())
            ->mapWithKeys(fn ($rows, $id) => [(int) $id => $rows]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function stockRows(int $variantId): Collection
    {
        return ($this->stocks()->get($variantId) ?? collect())->map(fn ($r) => [
            ...($r['location_id'] !== null ? $this->binRow($r['location_id']) : ['id' => null, 'code' => 'Tanpa bin', 'zone' => null, 'area' => null, 'area_label' => null, 'active' => true]),
            'qty' => $r['qty'],
            'movable' => $r['movable'],
            'fixed' => $r['location_id'] !== null && $this->fixedOf($variantId)->contains('location_id', $r['location_id']),
        ])->values();
    }

    private function stockAt(int $variantId, int $locationId): int
    {
        return (int) (($this->stocks()->get($variantId) ?? collect())->firstWhere('location_id', $locationId)['qty'] ?? 0);
    }

    /** Qty yang sudah dialokasikan picking per "varian:lokasi" (pesanan diambil / dikemas). */
    private function allocated(): Collection
    {
        return $this->allocated ??= DB::table('sales_order_picks')
            ->join('sales_order_items', 'sales_order_items.id', '=', 'sales_order_picks.sales_order_item_id')
            ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_items.sales_order_id')
            ->where('sales_orders.warehouse_id', $this->warehouseId)
            ->whereIn('sales_orders.status', ['picking', 'packed'])
            ->groupBy('sales_order_items.product_variant_id', 'sales_order_picks.warehouse_location_id')
            ->selectRaw('sales_order_items.product_variant_id, sales_order_picks.warehouse_location_id, SUM(sales_order_picks.qty) as qty')
            ->get()
            ->mapWithKeys(fn ($r) => [$r->product_variant_id.':'.((int) $r->warehouse_location_id) => (int) $r->qty]);
    }

    /** @return Collection<string, Collection<int, array{location_id: int, priority: int, capacity: ?int, room: ?int}>> */
    private function fixed(): Collection
    {
        return $this->fixed ??= app(FixedBins::class)->for([$this->warehouseId]);
    }

    /** @return Collection<int, array{location_id: int, priority: int, capacity: ?int, room: ?int}> */
    private function fixedOf(int $variantId): Collection
    {
        return $this->fixed()->get($this->warehouseId.':'.$variantId) ?? collect();
    }

    /** @return array<string, mixed> */
    private function variantRow(int $variantId): array
    {
        $class = $this->classes()->get($variantId);
        $variant = $this->variants()->get($variantId);
        $target = $class ? self::targetArea($class->class) : null;

        return [
            'id' => $variantId,
            'sku' => $variant?->sku ?? $class?->sku ?? '#'.$variantId,
            'name' => $variant?->fullName() ?? trim(($class?->product_name ?? '').($class?->variant_name ? ' / '.$class->variant_name : '')),
            'barcode' => $variant?->barcode,
            'unit' => $variant?->product?->unit?->code ?? $class?->unit_code,
            'class' => $class?->class,
            'class_label' => $class ? (StockAnalytics::MOVING_CLASSES[$class->class]['label'] ?? $class->class) : null,
            'class_tone' => $class ? match (StockAnalytics::MOVING_CLASSES[$class->class]['color'] ?? '') {
                'emerald' => 'ok', 'amber' => 'warn', 'sky' => 'info', default => 'plain',
            } : 'plain',
            'sold' => $class ? (int) $class->sold : 0,
            'target' => $target,
            'target_label' => $target ? self::AREAS[$target]['label'] : null,
            'target_short' => $target ? self::AREAS[$target]['short'] : null,
            'on_hand' => (int) ($this->stocks()->get($variantId)?->sum('qty') ?? 0),
        ];
    }

    /** @return Collection<int, ProductVariant> */
    private function variants(): Collection
    {
        return $this->variants ??= ProductVariant::query()
            ->with('product:id,name,unit_id', 'product.unit:id,code')
            ->whereIn('id', $this->stocks()->keys()->merge($this->fixed()->keys()->map(fn ($k) => (int) explode(':', $k)[1]))->unique()->all())
            ->get()
            ->keyBy('id');
    }
}
