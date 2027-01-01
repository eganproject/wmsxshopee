<?php

namespace App\Support\Sales;

use App\Models\Courier;
use App\Models\SalesOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Filter, pencarian, urutan dan chip daftar Pesanan. Dipakai halaman Blade
 * (SalesOrderController) dan API frontend Next.js (Api\Sales\OrderController)
 * supaya keduanya menampilkan hasil yang persis sama untuk parameter yang sama.
 */
class OrderList
{
    /** Parameter yang, bila ada, mematikan rentang 30 hari bawaan. */
    public const DATE_OVERRIDES = ['from', 'to', 'dates', 'search', 'shopee', 'qc'];

    /** Batas jumlah nomor yang ditempel sekaligus di kotak cari. */
    public const MAX_SEARCH_TERMS = 500;

    /** Rentang tanggal bawaan daftar pesanan: 30 hari terakhir. */
    public static function defaultDates(): array
    {
        return ['from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()];
    }

    /**
     * Isi rentang 30 hari bawaan bila user tidak memilih tanggal, mencari nomor, atau
     * membuka tautan antrean kerja. Mengembalikan true bila rentang bawaan yang dipakai.
     */
    public static function applyDefaultDates(Request $request): bool
    {
        if (! $request->hasAny(self::DATE_OVERRIDES)) {
            $request->merge(self::defaultDates());
        }

        return $request->only(['from', 'to']) === self::defaultDates() && blank($request->input('date_by'));
    }

    /**
     * Filter daftar pesanan selain tab status: dipakai untuk daftar dan jumlah per tab.
     *
     * @return Builder<SalesOrder>
     */
    public static function filtered(Request $request, bool $withMarketplaceStatus = true): Builder
    {
        $marketplace = (string) $request->input('mp');

        return SalesOrder::query()
            ->when(isset(SalesOrder::KINDS[(string) $request->input('kind')]), fn ($query) => $query->where('kind', $request->input('kind')))
            ->when($request->filled('purpose'), fn ($query) => $query->where('outbound_purpose', $request->input('purpose')))
            ->when($request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse')))
            ->when($request->filled('channel'), fn ($query) => $query->where('channel_name', $request->input('channel')))
            ->tap(fn ($query) => self::platformFilter($query, (string) $request->input('platform')))
            ->when($request->input('courier') === 'none', fn ($query) => $query->whereNull('courier_id'))
            ->when(ctype_digit((string) $request->input('courier')), fn ($query) => $query->where('courier_id', $request->integer('courier')))
            ->tap(fn ($query) => self::dateFilter($query, $request))
            ->when($request->input('shipment') === 'unarranged', fn ($query) => $query
                ->whereIn('status', SalesOrder::RESERVING)
                ->where('delivery_type', 'courier')
                ->whereNull('shipment_arranged_at')
                ->where(fn ($q) => $q->whereNull('shopee_shop_id')->orWhere('shopee_order_status', 'READY_TO_SHIP'))
                ->where(fn ($q) => $q->whereNull('tiktok_shop_id')->orWhere('tiktok_order_status', 'AWAITING_SHIPMENT')))
            ->when(SalesOrder::isSpeedFilter($request->input('speed')), fn ($query) => $query->deliverySpeed((string) $request->input('speed')))
            ->when($request->filled('shopee'), fn ($query) => $query->shopeeFilter((string) $request->input('shopee')))
            ->when(in_array($request->input('qc'), ['skipped', 'unchecked', 'checked'], true), fn ($query) => $query->qcSkipped($request->input('qc') === 'skipped' ? 'all' : (string) $request->input('qc')))
            ->when(in_array($request->input('label'), ['printed', 'unprinted'], true), fn ($query) => $query->labelPrintFilter((string) $request->input('label')))
            ->when($withMarketplaceStatus && $marketplace === 'out_of_sync', fn ($query) => $query->outOfSync())
            ->when($withMarketplaceStatus && isset(SalesOrder::MARKETPLACE_STATUSES[$marketplace]), fn ($query) => $query->whereMarketplaceStatus($marketplace))
            ->when(in_array($request->input('shipment'), array_keys(SalesOrder::SHIPPING_METHODS), true), fn ($query) => $query->where('shipping_method', $request->input('shipment')))
            ->tap(fn ($query) => self::searchFilter($query, $request));
    }

    /**
     * Isi kotak cari dipecah per baris / koma, supaya banyak nomor pesanan atau resi bisa ditempel sekaligus.
     * Pencarian pembeli hanya dipecah per baris dan koma karena nama memakai spasi.
     *
     * @return list<string>
     */
    public static function searchTerms(Request $request): array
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
    public static function searchFilter(Builder $query, Request $request): void
    {
        $terms = self::searchTerms($request);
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
    public static function dateFilter(Builder $query, Request $request): void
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
    public static function sorted(Builder $query, string $sort): void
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
    public static function expeditionChips(Request $request): Collection
    {
        $others = $request->duplicate(collect($request->query())->except(['speed', 'page'])->all());

        return collect(SalesOrder::EXPEDITION_FILTERS)->map(fn (array $meta, string $key) => [
            ...$meta,
            'count' => self::filtered($others)
                ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
                ->deliverySpeed($key)
                ->count(),
        ]);
    }

    /**
     * Filter platform: shopee / tiktok / marketplace (Shopee atau TikTok) / manual (bukan marketplace).
     * Nilai lain atau kosong = semua.
     */
    public static function platformFilter(Builder|BaseBuilder $query, string $platform): void
    {
        match ($platform) {
            'shopee' => $query->whereNotNull('shopee_shop_id'),
            'tiktok' => $query->whereNotNull('tiktok_shop_id'),
            'marketplace' => $query->where(fn ($q) => $q->whereNotNull('shopee_shop_id')->orWhereNotNull('tiktok_shop_id')),
            'manual' => $query->whereNull('shopee_shop_id')->whereNull('tiktok_shop_id'),
            default => null,
        };
    }

    /** Kelompok saklar Sumber di atas tab status: kunci = nilai param `platform`. */
    public const SOURCE_GROUPS = [
        '' => ['label' => 'Semua', 'hint' => 'Semua pesanan: Shopee, TikTok, dan penjualan di luar marketplace.'],
        'marketplace' => ['label' => 'Marketplace', 'hint' => 'Pesanan dari toko Shopee dan TikTok yang terhubung.'],
        'manual' => ['label' => 'Manual', 'hint' => 'Penjualan di luar marketplace (WhatsApp, toko offline, reseller) dan barang keluar manual. Saring jenisnya lewat chip Jenis.'],
    ];

    /**
     * Saklar Semua / Marketplace / Manual: jumlah tiap kelompok mengikuti tab status dan filter lain,
     * kecuali platform dan toko (toko hanya ada di marketplace).
     *
     * @return Collection<int, array{key: string, label: string, hint: string, total: int}>
     */
    public static function sourceGroups(Request $request): Collection
    {
        $others = $request->duplicate(collect($request->query())->except(['platform', 'channel', 'page'])->all());
        $count = fn (string $platform) => self::filtered($others)
            ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
            ->tap(fn ($query) => self::platformFilter($query, $platform))
            ->count();

        return collect(self::SOURCE_GROUPS)
            ->map(fn (array $meta, string $key) => ['key' => $key, 'label' => $meta['label'], 'hint' => $meta['hint'], 'total' => $count($key)])
            ->values();
    }

    /**
     * Saklar Semua / Instan / Reguler di atas tab status: jumlah ikut semua filter lain kecuali `speed`.
     *
     * @return Collection<int, array{key: string, label: string, hint: string, total: int}>
     */
    public static function speedGroups(Request $request): Collection
    {
        $others = $request->duplicate(collect($request->query())->except(['speed', 'page'])->all());
        $count = fn (?string $speed) => self::filtered($others)
            ->when($request->filled('status'), fn ($query) => $query->inListTab((string) $request->input('status')))
            ->when($speed !== null, fn ($query) => $query->deliverySpeed($speed))
            ->count();

        return collect(['' => ['label' => 'Semua', 'hint' => 'Semua pesanan, instan maupun ekspedisi (termasuk diambil pembeli).']] + SalesOrder::SPEED_GROUPS)
            ->map(fn (array $meta, string $key) => ['key' => $key, 'label' => $meta['label'], 'hint' => $meta['hint'], 'total' => $count($key === '' ? null : $key)])
            ->values();
    }

    /**
     * Chip kurir di atas daftar: kurir yang dipakai pesanan sesuai filter, beserta jumlahnya.
     *
     * @return Collection<int, array{value: string, name: string, count: int}>
     */
    public static function courierChips(Request $request): Collection
    {
        // Jumlah per kurir mengikuti semua filter lain (termasuk tab status), kecuali filter kurir itu sendiri.
        $others = $request->duplicate(collect($request->query())->except(['courier', 'page'])->all());
        $counts = self::filtered($others)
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
    public static function shopChips(Request $request): Collection
    {
        return SalesOrder::query()->toBase()
            ->whereNotNull('channel_name')
            ->tap(fn ($query) => self::platformFilter($query, (string) $request->input('platform')))
            ->groupBy('channel_name')
            ->selectRaw('channel_name, MAX(CASE WHEN shopee_shop_id IS NOT NULL THEN 1 ELSE 0 END) as shopee, MAX(CASE WHEN tiktok_shop_id IS NOT NULL THEN 1 ELSE 0 END) as tiktok')
            ->orderBy('channel_name')
            ->get()
            ->map(fn ($row) => ['name' => $row->channel_name, 'platform' => $row->shopee ? 'shopee' : ($row->tiktok ? 'tiktok' : null)]);
    }
}
