<?php

namespace App\Http\Controllers;

use App\Models\Bundle;
use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseZone;
use App\Support\Barcode;
use App\Support\ScanCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Cetak label: label SKU untuk varian produk & produk paket, dan label lokasi bin.
 *
 * Halaman pengaturan menampung daftar label (dipilih dari halaman daftar atau
 * dicari di sini), lalu halaman cetak menyusun label sesuai ukuran kertas di
 * config/labels.php. Kunci item: "v-{id}" varian, "b-{id}" paket, "l-{id}" lokasi.
 *
 * Label zona & rak (kunci "z-{id}" dan "r-{id}") berbeda: selalu satu lembar A6
 * per zona/rak, berlogo, dengan QR yang membuka halaman isi zona/rak di Optima.
 */
class LabelController extends Controller
{
    public function products(Request $request): View
    {
        $variantIds = ProductVariant::query()
            ->whereIn('product_id', $this->ids($request, 'products'))
            ->pluck('id')
            ->merge($this->ids($request, 'variants'));

        $items = $this->variantItems($variantIds)
            ->merge($this->bundleItems($this->ids($request, 'bundles')))
            ->values();

        return view('labels.builder', [
            'kind' => 'products',
            'items' => $items,
            'sizes' => config('labels.sizes'),
            'defaultSize' => config('labels.default_size.products'),
        ]);
    }

    public function locations(Request $request): View
    {
        $query = WarehouseLocation::query();

        if ($request->boolean('all')) {
            // "Cetak semua hasil filter" dari halaman Lokasi Bin.
            $this->filterLocations($query, $request);
        } else {
            $query->whereIn('id', $this->ids($request, 'locations'));
        }

        return view('labels.builder', [
            'kind' => 'locations',
            'items' => $this->locationItems($query->limit(config('labels.max_labels'))),
            'sizes' => config('labels.sizes'),
            'defaultSize' => config('labels.default_size.locations'),
            'racks' => WarehouseRack::with('zone.warehouse')->orderBy('code')->get()
                ->sortBy(fn (WarehouseRack $rack) => $rack->zone->warehouse->code.' '.$rack->code)
                ->map(fn (WarehouseRack $rack) => ['value' => $rack->id, 'text' => "{$rack->zone->warehouse->code} · Zona {$rack->zone->code} · Rak {$rack->code}"])
                ->values(),
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /** Cari varian & paket untuk ditambahkan ke daftar label. */
    public function productLookup(Request $request): JsonResponse
    {
        $search = trim($request->string('q')->toString());
        if ($search === '') {
            return response()->json([]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

        $variantIds = ProductVariant::query()
            ->where(fn (Builder $query) => $query
                ->where('sku', 'like', $like)
                ->orWhere('barcode', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhereHas('product', fn (Builder $query) => $query->where('name', 'like', $like)->orWhere('sku', 'like', $like)))
            ->orderBy('sku')
            ->limit(25)
            ->pluck('id');

        $bundleIds = Bundle::query()
            ->where(fn (Builder $query) => $query
                ->where('sku', 'like', $like)
                ->orWhere('barcode', 'like', $like)
                ->orWhere('name', 'like', $like))
            ->orderBy('sku')
            ->limit(10)
            ->pluck('id');

        return response()->json($this->asOptions($this->variantItems($variantIds)->merge($this->bundleItems($bundleIds))));
    }

    /** Cari lokasi untuk ditambahkan; dengan ?rack= mengembalikan semua lokasi di rak itu. */
    public function locationLookup(Request $request): JsonResponse
    {
        $search = trim($request->string('q')->toString());

        $query = WarehouseLocation::query();
        if ($request->filled('rack')) {
            $query->where('warehouse_rack_id', $request->integer('rack'));
        } elseif ($search !== '') {
            $query->where('code', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%')->limit(30);
        } else {
            return response()->json([]);
        }

        return response()->json($this->asOptions($this->locationItems($query)));
    }

    public function printProducts(Request $request): View
    {
        $options = $request->validate($this->optionRules() + [
            'content' => ['required', Rule::in(['barcode', 'sku'])],
            'show_name' => ['boolean'],
            'show_variant' => ['boolean'],
            'show_sku' => ['boolean'],
        ]);

        $quantities = $this->quantities($request);
        $items = $this->variantItems($this->idsOfType($quantities, 'v'))
            ->merge($this->bundleItems($this->idsOfType($quantities, 'b')));

        $labels = $this->expand($items, $quantities, fn (array $item) => [
            ...$item,
            'value' => $options['content'] === 'sku' ? $item['sku'] : $item['code'],
        ]);

        return $this->sheet('products', $labels, $options, $request);
    }

    public function printLocations(Request $request): View
    {
        $options = $request->validate($this->optionRules() + [
            'show_path' => ['boolean'],
            'qr_link' => ['boolean'],
        ]);

        $quantities = $this->quantities($request);
        $items = $this->locationItems(WarehouseLocation::whereIn('id', $this->idsOfType($quantities, 'l')));

        // QR berisi tautan halaman bin (stok & mutasi) kecuali dimatikan; barcode tetap kode bin.
        $link = (bool) ($options['qr_link'] ?? true);
        $labels = $this->expand($items, $quantities, fn (array $item) => [...$item, 'value' => $item['code'], 'qr_value' => $link ? ScanCode::binUrl($item['code']) : $item['code']]);

        return $this->sheet('locations', $labels, $options, $request);
    }

    /**
     * Label koli: QR berisi tautan halaman koli (/k/KODE) + kode, SKU, nama, isi,
     * nomor penerimaan, tanggal & jam. ?receipt=id mencetak semua koli satu
     * penerimaan, ?cartons[]=id koli pilihan. Bawaan thermal 100 × 50 mm, QR saja.
     */
    public function printCartons(Request $request): View
    {
        $options = $request->validate([
            'size' => ['nullable', Rule::in(array_keys(config('labels.sizes')))],
            'symbol' => ['nullable', Rule::in(['barcode', 'qr', 'both'])],
            'offset' => ['nullable', 'integer', 'min:0', 'max:200'],
            'preview' => ['boolean'],
            'receipt' => ['nullable', 'integer'],
            'transfer' => ['nullable', 'integer'],
            'cartons' => ['nullable', 'array', 'max:500'],
            'cartons.*' => ['integer'],
            'copies' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);
        $options['size'] ??= 'thermal-100x50';
        $options['symbol'] ??= 'qr';

        $cartons = Carton::query()
            ->with(['variant.product', 'warehouse:id,code', 'location:id,code', 'receipt:id,number,receipt_date', 'creator:id,name'])
            ->when(filled($options['receipt'] ?? null), fn ($q) => $q->where('goods_receipt_id', GoodsReceipt::query()->findOrFail($options['receipt'])->id))
            // Koli yang tiba / dibuat lewat transfer antar gudang: label dicetak di gudang tujuan.
            ->when(filled($options['transfer'] ?? null), function ($q) use ($options) {
                $transfer = WarehouseTransfer::query()->findOrFail($options['transfer']);
                $q->where('warehouse_transfer_id', $transfer->id)->where('warehouse_id', $transfer->to_warehouse_id);
            })
            ->when(! empty($options['cartons']), fn ($q) => $q->whereIn('id', $options['cartons']))
            ->when(! filled($options['receipt'] ?? null) && ! filled($options['transfer'] ?? null) && empty($options['cartons']), fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('id')
            ->get();

        $copies = (int) ($options['copies'] ?? 1);
        $labels = $cartons->flatMap(fn (Carton $carton) => array_fill(0, $copies, [
            'key' => "k-{$carton->id}",
            'kind' => 'carton',
            'code' => $carton->code,
            'value' => $carton->code,
            'qr_value' => $carton->qrUrl(),
            'sku' => $carton->variant->sku,
            'title' => $carton->variant->fullName(),
            'qty' => $carton->qty_initial,
            'warehouse' => $carton->warehouse->code,
            'path' => $carton->warehouse->code.($carton->location ? ' · '.$carton->location->code : ''),
            'detail' => collect([$carton->reference, ($carton->received_at ?? $carton->created_at)?->format('d/m/Y H:i'), $carton->creator?->name])->filter()->join(' · '),
        ]))->values();

        return $this->sheet('cartons', $labels, $options, $request);
    }

    /** Halaman susun label A6 zona & rak. ?all=zones|racks mengambil semua hasil filter halaman daftar. */
    public function areas(Request $request): View
    {
        $zones = WarehouseZone::query();
        $racks = WarehouseRack::query();

        if ($request->input('all') === 'zones') {
            $zones
                ->when($request->filled('warehouse'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse')))
                ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
                ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', '%'.$request->string('search').'%')->orWhere('name', 'like', '%'.$request->string('search').'%')));
            $racks->whereRaw('1 = 0');
        } elseif ($request->input('all') === 'racks') {
            $racks
                ->when($request->filled('warehouse'), fn ($q) => $q->whereHas('zone', fn ($q) => $q->where('warehouse_id', $request->integer('warehouse'))))
                ->when($request->filled('zone'), fn ($q) => $q->where('warehouse_zone_id', $request->integer('zone')))
                ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', '%'.$request->string('search').'%')->orWhere('name', 'like', '%'.$request->string('search').'%')));
            $zones->whereRaw('1 = 0');
        } else {
            $zones->whereIn('id', $this->ids($request, 'zones'));
            $racks->whereIn('id', $this->ids($request, 'racks'));
        }

        $limit = config('labels.max_labels');

        return view('labels.areas', [
            'items' => $this->zoneItems($zones->limit($limit))->merge($this->rackItems($racks->limit($limit)))->values(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'zones' => WarehouseZone::with('warehouse')->orderBy('code')->get()
                ->sortBy(fn (WarehouseZone $zone) => $zone->warehouse->code.' '.$zone->code)
                ->map(fn (WarehouseZone $zone) => ['value' => $zone->id, 'text' => "{$zone->warehouse->code} · Zona {$zone->code}".($zone->name && $zone->name !== $zone->code ? " · {$zone->name}" : '')])
                ->values(),
        ]);
    }

    /** Cari zona & rak; ?warehouse= semua zona di gudang itu, ?zone= semua rak di zona itu. */
    public function areaLookup(Request $request): JsonResponse
    {
        $search = trim($request->string('q')->toString());

        if ($request->filled('warehouse')) {
            return response()->json($this->asOptions($this->zoneItems(WarehouseZone::where('warehouse_id', $request->integer('warehouse')))));
        }
        if ($request->filled('zone')) {
            return response()->json($this->asOptions($this->rackItems(WarehouseRack::where('warehouse_zone_id', $request->integer('zone')))));
        }
        if ($search === '') {
            return response()->json([]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
        $match = fn (Builder $query) => $query->where(fn (Builder $q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like))->limit(20);

        return response()->json($this->asOptions(
            $this->zoneItems($match(WarehouseZone::query()))->merge($this->rackItems($match(WarehouseRack::query())))
        ));
    }

    public function printAreas(Request $request): View
    {
        $options = $request->validate([
            'show_children' => ['boolean'],
            'show_url' => ['boolean'],
            'show_type' => ['boolean'],
            'preview' => ['boolean'],
        ]);

        $quantities = $this->quantities($request);
        $items = $this->zoneItems(WarehouseZone::whereIn('id', $this->idsOfType($quantities, 'z')))
            ->merge($this->rackItems(WarehouseRack::whereIn('id', $this->idsOfType($quantities, 'r'))));

        $labels = $this->expand($items, $quantities, fn (array $item) => $item);
        $preview = $request->boolean('preview');

        if ($preview) {
            $labels = $labels->take(1);
        } elseif ($labels->isEmpty()) {
            throw ValidationException::withMessages(['qty' => 'Belum ada label yang dipilih untuk dicetak.']);
        }

        return view('labels.areas-print', [
            'labels' => $labels->map(fn (array $label) => [...$label, 'qr' => Barcode::qr($label['url'])]),
            'options' => $options,
            'preview' => $preview,
            'printedAt' => now(),
        ]);
    }

    /**
     * @param  Builder<WarehouseZone>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private function zoneItems(Builder $query): Collection
    {
        return $query
            ->with(['warehouse:id,code,name', 'racks' => fn ($q) => $q->orderBy('code')])
            ->get()
            ->toBase()
            ->sortBy(fn (WarehouseZone $zone) => [$zone->warehouse->code, $zone->code])
            ->map(fn (WarehouseZone $zone) => [
                'key' => "z-{$zone->id}",
                'kind' => 'zone',
                'type' => 'Zona',
                'code' => $zone->code,
                'name' => $zone->name && $zone->name !== $zone->code ? $zone->name : null,
                'warehouse' => $zone->warehouse->code,
                'warehouse_name' => $zone->warehouse->name,
                'path' => "Gudang {$zone->warehouse->code}",
                'detail' => $zone->typeLabel(),
                'area' => $zone->movingAreaLabel(),
                'children_label' => 'Rak',
                'children' => $zone->racks->pluck('code')->all(),
                'url' => route('areas.zone', $zone),
                'active' => $zone->is_active,
            ])
            ->values();
    }

    /**
     * @param  Builder<WarehouseRack>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private function rackItems(Builder $query): Collection
    {
        return $query
            ->with(['zone.warehouse:id,code,name', 'locations' => fn ($q) => $q->orderBy('code')])
            ->get()
            ->toBase()
            ->sortBy(fn (WarehouseRack $rack) => [$rack->zone->warehouse->code, $rack->zone->code, $rack->code])
            ->map(fn (WarehouseRack $rack) => [
                'key' => "r-{$rack->id}",
                'kind' => 'rack',
                'type' => 'Rak',
                'code' => $rack->code,
                'name' => $rack->name && $rack->name !== $rack->code ? $rack->name : null,
                'warehouse' => $rack->zone->warehouse->code,
                'warehouse_name' => $rack->zone->warehouse->name,
                'path' => "Gudang {$rack->zone->warehouse->code} · Zona {$rack->zone->code}",
                'detail' => "{$rack->levels} level · ".$rack->locations->count().' bin',
                'area' => $rack->zone->movingAreaLabel(),
                'children_label' => 'Bin',
                'children' => $rack->locations->pluck('code')->all(),
                'url' => route('areas.rack', $rack),
                'active' => $rack->is_active,
            ])
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $labels
     * @param  array<string, mixed>  $options
     */
    private function sheet(string $kind, Collection $labels, array $options, Request $request): View
    {
        $preview = $request->boolean('preview');
        $size = config("labels.sizes.{$options['size']}");

        if ($preview) {
            $labels = $labels->take(1);
        } elseif ($labels->isEmpty()) {
            throw ValidationException::withMessages(['qty' => 'Belum ada label yang dipilih untuk dicetak.']);
        }

        $symbol = $options['symbol'];
        $labels = $labels->map(fn (array $label) => [
            ...$label,
            'barcode' => $symbol !== 'qr' ? Barcode::code128($label['value']) : null,
            'qr' => $symbol !== 'barcode' ? Barcode::qr($label['qr_value'] ?? $label['value']) : null,
        ]);

        // Lembar stiker A4: label pertama bisa digeser untuk memakai sisa stiker di lembar
        // bekas. Lembar yang digunting (A6) tidak punya sisa stiker, jadi tanpa geser.
        $offset = isset($size['sheet']) && empty($size['sheet']['cut']) && ! $preview ? min((int) ($options['offset'] ?? 0), $size['sheet']['columns'] * $size['sheet']['rows'] - 1) : 0;
        $cells = collect(array_fill(0, $offset, null))->merge($labels);

        return view('labels.print', [
            'kind' => $kind,
            'size' => $size,
            'options' => $options,
            'preview' => $preview,
            'count' => $labels->count(),
            'pages' => isset($size['sheet']) ? $cells->chunk($size['sheet']['columns'] * $size['sheet']['rows']) : $cells->map(fn ($label) => collect([$label])),
            'scale' => $this->fontScale($size),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    private function optionRules(): array
    {
        return [
            'size' => ['required', Rule::in(array_keys(config('labels.sizes')))],
            'symbol' => ['required', Rule::in(['barcode', 'qr', 'both'])],
            'offset' => ['nullable', 'integer', 'min:0', 'max:200'],
            'preview' => ['boolean'],
        ];
    }

    /**
     * Jumlah salinan per item dari input qty[kunci] = jumlah.
     *
     * @return array<string, int>
     */
    private function quantities(Request $request): array
    {
        $quantities = collect((array) $request->input('qty', []))
            ->filter(fn ($qty, $key) => is_string($key) && preg_match('/^[vblzr]-\d+$/', $key))
            ->map(fn ($qty) => max(0, min(999, (int) $qty)))
            ->filter();

        if ($quantities->sum() > config('labels.max_labels')) {
            throw ValidationException::withMessages([
                'qty' => 'Maksimal '.number_format(config('labels.max_labels'), 0, ',', '.').' label sekali cetak. Kurangi jumlah atau cetak bertahap.',
            ]);
        }

        return $quantities->all();
    }

    /**
     * @param  array<string, int>  $quantities
     * @return array<int, int>
     */
    private function idsOfType(array $quantities, string $type): array
    {
        return collect(array_keys($quantities))
            ->filter(fn (string $key) => str_starts_with($key, "{$type}-"))
            ->map(fn (string $key) => (int) substr($key, 2))
            ->values()
            ->all();
    }

    /**
     * Ulangi tiap item sebanyak jumlahnya, dengan urutan seperti di daftar.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @param  array<string, int>  $quantities
     * @return Collection<int, array<string, mixed>>
     */
    private function expand(Collection $items, array $quantities, callable $map): Collection
    {
        $byKey = $items->keyBy('key');

        return collect($quantities)
            ->filter(fn (int $qty, string $key) => $byKey->has($key))
            ->flatMap(fn (int $qty, string $key) => array_fill(0, $qty, $map($byKey[$key])))
            ->values();
    }

    /** @return Collection<int, int> */
    private function ids(Request $request, string $name): Collection
    {
        return collect((array) $request->input($name, []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * @param  iterable<int, int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    private function variantItems(iterable $ids): Collection
    {
        $ids = collect($ids)->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return ProductVariant::query()
            ->with('product:id,name,sku')
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (ProductVariant $variant) => [$variant->product->name, $variant->sort_order, $variant->id])
            ->map(fn (ProductVariant $variant) => [
                'key' => "v-{$variant->id}",
                'type' => 'Varian',
                'title' => $variant->product->name,
                'subtitle' => $variant->name,
                'sku' => $variant->sku,
                'barcode_value' => $variant->barcode,
                'code' => $variant->barcode ?: $variant->sku,
                'active' => $variant->is_active,
            ])
            ->values();
    }

    /**
     * @param  iterable<int, int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    private function bundleItems(iterable $ids): Collection
    {
        $ids = collect($ids)->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return Bundle::query()
            ->whereIn('id', $ids)
            ->orderBy('sku')
            ->get()
            ->map(fn (Bundle $bundle) => [
                'key' => "b-{$bundle->id}",
                'type' => 'Paket',
                'title' => $bundle->name,
                'subtitle' => 'Produk paket',
                'sku' => $bundle->sku,
                'barcode_value' => $bundle->barcode,
                'code' => $bundle->barcode ?: $bundle->sku,
                'active' => $bundle->is_active,
            ]);
    }

    /**
     * @param  Builder<WarehouseLocation>  $query
     * @return Collection<int, array<string, mixed>>
     */
    private function locationItems(Builder $query): Collection
    {
        return $query
            ->with(['warehouse:id,code,name', 'rack.zone'])
            ->get()
            ->sortBy(fn (WarehouseLocation $location) => [$location->warehouse->code, $location->code])
            ->map(fn (WarehouseLocation $location) => [
                'key' => "l-{$location->id}",
                'code' => $location->code,
                'warehouse' => $location->warehouse->code,
                'path' => collect([
                    "Gudang {$location->warehouse->code}",
                    $location->rack ? "Zona {$location->rack->zone->code}" : null,
                    $location->rack ? "Rak {$location->rack->code}" : null,
                ])->filter()->join(' · '),
                'detail' => collect([
                    $location->level ? "Level {$location->level}" : null,
                    $location->position ? "Posisi {$location->position}" : null,
                    $location->typeLabel(),
                ])->filter()->join(' · '),
                'active' => $location->is_active,
            ])
            ->values();
    }

    /** Filter yang sama dengan halaman Lokasi Bin. */
    private function filterLocations(Builder $query, Request $request): void
    {
        $query
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('rack'), fn ($query) => $query->where('warehouse_rack_id', $request->integer('rack')))
            ->when($request->filled('status'), fn ($query) => $query->where('is_active', $request->input('status') === 'active'))
            ->when($request->filled('search'), fn ($query) => $query->where('code', 'like', '%'.$request->string('search').'%'));
    }

    /**
     * Opsi Tom Select: { value, text } plus seluruh data item untuk ditambahkan ke daftar.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function asOptions(Collection $items): Collection
    {
        return $items->map(fn (array $item) => [
            'value' => $item['key'],
            'text' => match (true) {
                isset($item['sku']) => "{$item['sku']} · {$item['title']}".($item['subtitle'] && $item['type'] === 'Varian' ? " / {$item['subtitle']}" : '').($item['type'] === 'Paket' ? ' (paket)' : ''),
                isset($item['kind']) => "{$item['type']} {$item['code']}".($item['name'] ? " · {$item['name']}" : '')." · {$item['path']}",
                default => "{$item['code']} · {$item['path']}",
            },
            'item' => $item,
        ])->values();
    }

    /**
     * Skala huruf relatif ke label 50 × 30 mm, supaya isi label proporsional di ukuran lain.
     *
     * @param  array<string, mixed>  $size
     */
    private function fontScale(array $size): float
    {
        return round(max(0.7, min(1.9, min($size['width'] / 50, $size['height'] / 30))), 2);
    }
}
