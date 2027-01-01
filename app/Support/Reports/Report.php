<?php

namespace App\Support\Reports;

use App\Models\Warehouse;
use App\Support\Frontend;
use App\Support\ReportsMenu;
use App\Support\SearchTerms;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as PaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Satu laporan stok: query + ringkasan dipakai bersama halaman Blade (viewData),
 * ekspor Excel (export) dan API untuk frontend Next.js (api). Bentuk JSON untuk
 * Next.js bersifat deklaratif (filter, kartu, kolom, sel) supaya satu komponen
 * halaman bisa menampilkan semua laporan.
 */
abstract class Report
{
    public const PER_PAGE = 50;

    public function __construct(protected Request $request) {}

    /** Kunci laporan = akhiran nama route (reports.{key}). */
    abstract public static function key(): string;

    /** Data untuk view Blade (nama variabel mengikuti view lama). */
    abstract public function viewData(): array;

    abstract public function export(): BinaryFileResponse;

    /**
     * Isi halaman untuk Next.js.
     *
     * @return array{description: string, filters: list<array<string, mixed>>, cards: list<array<string, mixed>>, columns: list<array<string, mixed>>, rows: PaginatorContract, empty: array{title: string, description: string}, note?: string, actions?: list<array<string, mixed>>, submit_label?: string}
     */
    abstract public function api(): array;

    /** Nama-nama query string yang dipakai filter (untuk tombol Reset). */
    abstract protected function filterNames(): array;

    /**
     * View Blade laporan ini. Laporan lama punya view sendiri (reports.{key}); laporan
     * baru cukup memakai view deklaratif yang merender hasil api() apa adanya.
     */
    public function viewName(): string
    {
        return 'reports.'.static::key();
    }

    /** Data view deklaratif: hasil api() + judul & ikon dari menu laporan. */
    protected function declarativeViewData(): array
    {
        $menu = collect(ReportsMenu::items())->firstWhere('route', 'reports.'.static::key());

        return ['data' => $this->api(), 'title' => $menu['label'] ?? static::key(), 'icon' => $menu['icon'] ?? 'heroicon-o-chart-bar'];
    }

    public function wantsExport(): bool
    {
        return $this->request->input('export') === 'xlsx';
    }

    public function exportUrl(): string
    {
        return route('reports.'.static::key(), [...$this->request->except(['export', 'page']), 'export' => 'xlsx']);
    }

    public function filtered(): bool
    {
        return $this->request->hasAny($this->filterNames());
    }

    /* ---------- Helper request ---------- */

    protected function warehouseId(): ?int
    {
        return $this->request->filled('warehouse') ? $this->request->integer('warehouse') : null;
    }

    protected function like(): string
    {
        return SearchTerms::like((string) $this->request->input('search'));
    }

    protected function hasSearch(): bool
    {
        return $this->searchTerms() !== [];
    }

    /** @return list<string> */
    protected function searchTerms(): array
    {
        return SearchTerms::fromRequest($this->request);
    }

    /**
     * Pencarian SKU gaya Ginee: satu kata → "mengandung" lewat $single(q, term, like);
     * banyak kata (per baris / koma) → cocok persis lewat $multiple(q, terms).
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     */
    protected function applySearch($query, Closure $single, Closure $multiple): void
    {
        SearchTerms::apply($query, $this->searchTerms(), $single, $multiple);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function range(Carbon $defaultFrom): array
    {
        $from = ($this->request->date('from') ?? $defaultFrom)->startOfDay();
        $to = ($this->request->date('to') ?? now())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    /**
     * Rentang tanggal opsional: null bila filter dikosongkan (tanpa batas).
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    protected function optionalRange(): array
    {
        $from = $this->request->filled('from') ? $this->request->date('from')?->startOfDay() : null;
        $to = $this->request->filled('to') ? $this->request->date('to')?->startOfDay() : null;
        if ($from && $to && $to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    /** Lama dalam bahasa singkat: "3 jam", "2 hari", "1 hari 4 jam". */
    protected static function duration(Carbon $from, ?Carbon $to = null): string
    {
        $minutes = (int) $from->diffInMinutes($to ?? now(), true);
        if ($minutes < 60) {
            return max($minutes, 1).' mnt';
        }
        $hours = intdiv($minutes, 60);
        if ($hours < 24) {
            return $hours.' jam';
        }
        $days = intdiv($hours, 24);
        $rest = $hours % 24;

        return $days.' hari'.($days < 7 && $rest ? " {$rest} jam" : '');
    }

    protected function can(string $ability): bool
    {
        return (bool) $this->request->user()?->can($ability);
    }

    /** @return Collection<int, Warehouse> */
    protected function warehouses(): Collection
    {
        return Warehouse::orderBy('code')->get();
    }

    /** @param  Collection<int, object>  $rows */
    protected function paginate(Collection $rows): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $rows->forPage(LengthAwarePaginator::resolveCurrentPage(), static::PER_PAGE)->values(),
            $rows->count(), static::PER_PAGE, null, ['path' => $this->request->url(), 'query' => $this->request->query()],
        );
    }

    /* ---------- Format ---------- */

    protected static function fmt(int|float|string|null $value): string
    {
        return number_format((int) $value, 0, ',', '.');
    }

    protected static function dec(int|float|string|null $value, int $decimals = 1): string
    {
        return number_format((float) $value, $decimals, ',', '.');
    }

    protected static function signed(int|float|string|null $value): string
    {
        return ((int) $value > 0 ? '+' : '').self::fmt($value);
    }

    protected static function money(int|float|string|null $value): string
    {
        return 'Rp '.number_format(round((float) $value), 0, ',', '.');
    }

    protected static function date(mixed $value, string $format = 'd/m/Y'): ?string
    {
        return $value ? Carbon::parse($value)->translatedFormat($format) : null;
    }

    /* ---------- Deklarasi untuk Next.js ---------- */

    /** @return list<array{value: string, text: string}> */
    protected function warehouseOptions(string $all = 'Semua gudang'): array
    {
        return [['value' => '', 'text' => $all], ...$this->warehouses()->map(fn ($w) => ['value' => (string) $w->id, 'text' => "{$w->code} · {$w->name}"])->all()];
    }

    protected function searchFilter(string $placeholder = 'Cari SKU atau nama produk...'): array
    {
        return ['type' => 'search', 'name' => 'search', 'value' => (string) $this->request->input('search', ''), 'placeholder' => $placeholder,
            'multi_placeholder' => 'Satu SKU / barcode per baris.'];
    }

    /** @param  list<array{value: string, text: string}>  $options */
    protected function selectFilter(string $name, array $options, string $label, string $width = 'lg:w-48', array $clears = []): array
    {
        return ['type' => 'select', 'name' => $name, 'value' => (string) $this->request->input($name, ''), 'options' => $options, 'label' => $label, 'width' => $width, 'clears' => $clears];
    }

    protected function warehouseFilter(array $clears = []): array
    {
        return $this->selectFilter('warehouse', $this->warehouseOptions(), 'Gudang', 'lg:w-48', $clears);
    }

    protected function dateFilter(string $name, string $value, string $label, ?string $max = null): array
    {
        return ['type' => 'date', 'name' => $name, 'value' => $value, 'label' => $label, 'max' => $max];
    }

    protected function numberFilter(string $name, int $value, string $prefix, string $suffix, int $min, int $max, string $width = 'w-20'): array
    {
        return ['type' => 'number', 'name' => $name, 'value' => (string) $value, 'prefix' => $prefix, 'suffix' => $suffix, 'min' => $min, 'max' => $max, 'width' => $width];
    }

    protected function checkFilter(string $name, string $label): array
    {
        return ['type' => 'check', 'name' => $name, 'value' => $this->request->boolean($name), 'label' => $label];
    }

    /** Kartu ringkasan di atas tabel. */
    protected static function card(string $label, string $value, array $extra = []): array
    {
        return ['label' => $label, 'value' => $value, ...$extra];
    }

    protected static function column(string $key, string $label, array $extra = []): array
    {
        return ['key' => $key, 'label' => $label, ...$extra];
    }

    /** Sel tabel: teks + hiasan opsional (sub, tone, mono, bold, href, unit, badge, link, action). */
    protected static function cell(?string $text, array $extra = []): array
    {
        return ['text' => $text ?? '—', ...$extra];
    }

    protected static function product(object $row): array
    {
        return self::cell($row->product_name, ['sub' => $row->variant_name ?: null]);
    }

    protected static function badge(string $label, string $color): array
    {
        return ['badge' => ['label' => $label, 'color' => $color]];
    }

    /** URL kartu stok (Next bila aktif) dengan parameter kosong dibuang. */
    protected static function stockCardUrl(array $params): string
    {
        return Frontend::url('inventory.stock-card.index', array_filter($params, fn ($v) => $v !== null && $v !== ''));
    }

    /** URL halaman tiap laporan untuk tab / kartu (Next bila aktif). */
    public static function pageUrl(string $route, array $params = []): string
    {
        return Frontend::url($route, $params);
    }

    /** Tautan filter dari kartu: toggle satu nilai dan kembali ke halaman 1, di halaman Next bila aktif. */
    protected function toggleUrl(string $name, string $value): string
    {
        $query = [...$this->request->except(['page', 'export']), $name => $this->request->input($name) === $value ? null : $value];

        return self::pageUrl('reports.'.static::key(), array_filter($query, fn ($v) => $v !== null && $v !== ''));
    }
}
