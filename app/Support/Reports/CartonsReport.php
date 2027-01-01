<?php

namespace App\Support\Reports;

use App\Models\Carton;
use App\Models\Stock;
use App\Support\Frontend;
use App\Support\XlsxExport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Koli per SKU & gudang: berapa koli utuh di rak, dibuka, menunggu putaway, pcs yang
 * masih di dalam koli, dibanding stok fisik SKU itu (sisanya = pcs lepas di bin).
 */
class CartonsReport extends Report
{
    public static function key(): string
    {
        return 'cartons';
    }

    public function viewName(): string
    {
        return 'reports.declarative';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'only'];
    }

    /** Hanya SKU dengan koli dibuka / menunggu putaway. */
    private function only(): ?string
    {
        $only = $this->request->input('only');

        return in_array($only, ['opened', 'pending'], true) ? $only : null;
    }

    /** Koli aktif (ikut hak akses gudang) digabung per gudang × SKU. */
    public function query(): Builder
    {
        return Carton::query()->whereIn('cartons.status', Carton::ACTIVE_STATUSES)
            ->when($this->warehouseId(), fn ($q, $id) => $q->where('cartons.warehouse_id', $id))
            ->toBase()
            ->join('warehouses', 'warehouses.id', '=', 'cartons.warehouse_id')
            ->join('product_variants', 'product_variants.id', '=', 'cartons.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('product_variants.sku', 'like', $like)->orWhere('product_variants.barcode', 'like', $like)->orWhere('products.name', 'like', $like),
                fn ($q, array $terms) => $q->whereIn('product_variants.sku', $terms)->orWhereIn('product_variants.barcode', $terms)->orWhereIn('products.name', $terms)))
            ->selectRaw("cartons.warehouse_id, warehouses.code as warehouse_code, warehouses.name as warehouse_name,
                cartons.product_variant_id, product_variants.sku, product_variants.name as variant_name, product_variants.pcs_per_carton, products.name as product_name, units.code as unit_code,
                COUNT(*) as cartons_total,
                SUM(CASE WHEN cartons.status = 'stored' THEN 1 ELSE 0 END) as stored_count,
                SUM(CASE WHEN cartons.status = 'opened' THEN 1 ELSE 0 END) as opened_count,
                SUM(CASE WHEN cartons.status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                COALESCE(SUM(cartons.qty_current), 0) as pcs_in_cartons,
                COALESCE(SUM(CASE WHEN cartons.status = 'opened' THEN cartons.qty_current ELSE 0 END), 0) as pcs_opened,
                MIN(cartons.received_at) as oldest_received_at")
            ->groupBy('cartons.warehouse_id', 'warehouses.code', 'warehouses.name', 'cartons.product_variant_id', 'product_variants.sku', 'product_variants.name', 'product_variants.pcs_per_carton', 'products.name', 'units.code')
            ->when($this->only() === 'opened', fn ($q) => $q->havingRaw("SUM(CASE WHEN cartons.status = 'opened' THEN 1 ELSE 0 END) > 0"))
            ->when($this->only() === 'pending', fn ($q) => $q->havingRaw("SUM(CASE WHEN cartons.status = 'pending' THEN 1 ELSE 0 END) > 0"))
            ->orderBy('warehouses.code')->orderBy('product_variants.sku');
    }

    /** Semua baris + stok fisik per gudang × SKU (satu query stok untuk semua baris). */
    private function rows(): Collection
    {
        $rows = collect($this->query()->get());
        if ($rows->isEmpty()) {
            return $rows;
        }

        $stocks = Stock::withoutGlobalScope('warehouse_access')->toBase()
            ->whereIn('warehouse_id', $rows->pluck('warehouse_id')->unique()->values())
            ->whereIn('product_variant_id', $rows->pluck('product_variant_id')->unique()->values())
            ->groupBy('warehouse_id', 'product_variant_id')
            ->selectRaw('warehouse_id, product_variant_id, COALESCE(SUM(qty), 0) as qty')
            ->get()->keyBy(fn ($s) => $s->warehouse_id.'-'.$s->product_variant_id);

        return $rows->map(function ($row) use ($stocks) {
            $row->on_hand = (int) ($stocks[$row->warehouse_id.'-'.$row->product_variant_id]->qty ?? 0);
            $row->loose = $row->on_hand - (int) $row->pcs_in_cartons;

            return $row;
        });
    }

    private function totals(Collection $rows): object
    {
        return (object) [
            'skus' => $rows->count(),
            'cartons' => (int) $rows->sum('cartons_total'),
            'stored' => (int) $rows->sum('stored_count'),
            'opened' => (int) $rows->sum('opened_count'),
            'pending' => (int) $rows->sum('pending_count'),
            'pcs' => (int) $rows->sum('pcs_in_cartons'),
            'pcs_opened' => (int) $rows->sum('pcs_opened'),
            'on_hand' => (int) $rows->sum('on_hand'),
            'mismatch' => $rows->filter(fn ($r) => $r->loose < 0)->count(),
        ];
    }

    public function export(): BinaryFileResponse
    {
        return XlsxExport::download('koli-per-sku-'.now()->format('Ymd-His').'.xlsx',
            ['Gudang', 'SKU', 'Produk', 'Varian', 'Satuan', 'Isi/Koli Master', 'Koli Aktif', 'Utuh di Rak', 'Dibuka', 'Menunggu Putaway', 'Pcs dalam Koli', 'Pcs di Koli Dibuka', 'Stok Fisik', 'Pcs Lepas', 'Koli Tertua Diterima'],
            $this->rows()->map(fn ($r) => [
                $r->warehouse_code, $r->sku, $r->product_name, $r->variant_name ?? '', $r->unit_code ?? '', $r->pcs_per_carton ?? '',
                (int) $r->cartons_total, (int) $r->stored_count, (int) $r->opened_count, (int) $r->pending_count,
                (int) $r->pcs_in_cartons, (int) $r->pcs_opened, $r->on_hand, $r->loose, self::date($r->oldest_received_at) ?? '',
            ]));
    }

    public function viewData(): array
    {
        return $this->declarativeViewData();
    }

    public function api(): array
    {
        $all = $this->rows();
        $totals = $this->totals($all);
        $canCartons = $this->can('cartons.view');
        $canStock = $this->can('inventory.view');
        $rows = $this->paginate($all);
        $rows->setCollection($rows->getCollection()->map(function ($r) use ($canCartons, $canStock) {
            $cartonsUrl = $canCartons ? Frontend::url('inventory.cartons.index', ['warehouse' => $r->warehouse_id, 'search' => $r->sku]) : null;

            return [
                'warehouse' => self::cell($r->warehouse_code, ['title' => $r->warehouse_name]),
                'sku' => self::cell($r->sku, ['mono' => true, 'bold' => true, 'title' => 'Lihat stok per lokasi', 'href' => $canStock ? Frontend::url('inventory.stocks.index', ['view' => 'location', 'search' => $r->sku, 'warehouse' => $r->warehouse_id]) : null]),
                'product' => self::cell($r->product_name, ['sub' => $r->variant_name ?: null]),
                'cartons' => self::cell(self::fmt($r->cartons_total), ['bold' => true, 'unit' => 'koli', 'href' => $cartonsUrl, 'title' => 'Lihat daftar koli SKU ini']),
                'stored' => self::cell(self::fmt($r->stored_count), ['tone' => $r->stored_count > 0 ? 'emerald' : 'muted']),
                'opened' => self::cell(self::fmt($r->opened_count), ['tone' => $r->opened_count > 0 ? 'amber' : 'muted', 'sub' => $r->opened_count > 0 ? self::fmt($r->pcs_opened).' pcs tersisa' : null]),
                'pending' => self::cell(self::fmt($r->pending_count), ['tone' => $r->pending_count > 0 ? 'amber' : 'muted', 'bold' => $r->pending_count > 0]),
                'pcs' => self::cell(self::fmt($r->pcs_in_cartons), ['unit' => $r->unit_code, 'sub' => $r->pcs_per_carton ? 'isi master '.self::fmt($r->pcs_per_carton).'/koli' : null]),
                'on_hand' => self::cell(self::fmt($r->on_hand), ['bold' => true]),
                'loose' => $r->loose < 0
                    ? self::cell(self::fmt($r->loose), ['tone' => 'rose', 'bold' => true, 'title' => 'Isi koli lebih besar dari stok fisik: cek koli yang isinya belum dikoreksi.'])
                    : self::cell(self::fmt($r->loose), ['tone' => $r->loose > 0 ? null : 'muted']),
                'oldest' => self::cell(self::date($r->oldest_received_at), ['sub' => $r->oldest_received_at ? self::duration(Carbon::parse($r->oldest_received_at)) : null, 'tone' => $r->oldest_received_at ? null : 'muted']),
            ];
        }));

        $share = $totals->on_hand > 0 ? round($totals->pcs / $totals->on_hand * 100) : null;

        return [
            'description' => 'Posisi koli berlabel per SKU dan gudang: koli utuh di rak, koli yang sudah dibuka sebagian, koli yang masih di Area Terima, dan berapa pcs yang masih di dalam koli dibanding stok fisik. Hanya gudang yang melacak koli yang punya data di sini.',
            'filters' => [
                $this->searchFilter(),
                $this->warehouseFilter(),
                $this->selectFilter('only', [['value' => '', 'text' => 'Semua SKU berkoli'], ['value' => 'opened', 'text' => 'Ada koli dibuka'], ['value' => 'pending', 'text' => 'Ada koli menunggu putaway']], 'Tampilkan', 'lg:w-60'),
            ],
            'cards' => [
                self::card('Koli aktif', self::fmt($totals->cartons), ['sub' => self::fmt($totals->skus).' SKU · '.self::fmt($totals->stored).' utuh di rak',
                    'hint' => 'Koli yang masih ada isinya: utuh di rak, dibuka sebagian, atau menunggu putaway. Koli habis / dipecah / dikirim tidak dihitung.']),
                self::card('Pcs dalam koli', self::fmt($totals->pcs), ['sub' => $share === null ? null : $share.'% dari stok fisik SKU berkoli',
                    'hint' => 'Jumlah pcs yang masih tersimpan di dalam koli aktif. Sisanya adalah pcs lepas di bin.']),
                self::card('Koli dibuka', self::fmt($totals->opened), ['tone' => $totals->opened > 0 ? 'amber' : null, 'sub' => self::fmt($totals->pcs_opened).' pcs tersisa di dalamnya', 'href' => $this->toggleUrl('only', 'opened'), 'active' => $this->only() === 'opened',
                    'hint' => 'Koli yang sebagian isinya sudah diambil. Habiskan koli dibuka dulu sebelum membuka koli baru supaya rak rapi.']),
                self::card('Menunggu putaway', self::fmt($totals->pending), ['tone' => $totals->pending > 0 ? 'amber' : null, 'href' => $this->toggleUrl('only', 'pending'), 'active' => $this->only() === 'pending',
                    'hint' => 'Koli utuh yang masih di Area Terima dan belum discan ke rak.']),
                self::card('Isi koli > stok', self::fmt($totals->mismatch), ['tone' => $totals->mismatch > 0 ? 'rose' : null, 'unit' => 'SKU',
                    'hint' => 'SKU yang total isi kolinya melebihi stok fisik gudang. Biasanya karena barang diambil dari koli tanpa dicatat di halaman koli; koreksi isi koli lewat Ambil Sebagian.']),
            ],
            'columns' => [
                self::column('warehouse', 'Gudang'), self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'),
                self::column('cartons', 'Koli Aktif', ['align' => 'right']),
                self::column('stored', 'Utuh di Rak', ['align' => 'right']),
                self::column('opened', 'Dibuka', ['align' => 'right', 'hint' => 'Koli yang sebagian isinya sudah diambil.']),
                self::column('pending', 'Menunggu Putaway', ['align' => 'right']),
                self::column('pcs', 'Pcs dalam Koli', ['align' => 'right', 'hint' => 'Isi sekarang semua koli aktif SKU ini.']),
                self::column('on_hand', 'Stok Fisik', ['align' => 'right', 'hint' => 'Stok fisik SKU di gudang ini (semua bin, termasuk Area Terima).']),
                self::column('loose', 'Pcs Lepas', ['align' => 'right', 'hint' => 'Stok fisik − pcs dalam koli: barang satuan di bin. Merah bila negatif (isi koli belum dikoreksi).']),
                self::column('oldest', 'Koli Tertua', ['hint' => 'Tanggal terima koli aktif paling lama; pakai untuk FIFO.']),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Belum ada koli aktif', 'description' => 'Tidak ada koli berlabel yang masih berisi di gudang / filter ini. Koli tercatat saat penerimaan di gudang yang menyalakan label koli, atau lewat impor koli lama.'],
            'note' => 'Stok tetap dihitung per pcs; koli hanya lapisan pelacakan. Mengambil barang dari koli tanpa mencatatnya di halaman koli membuat kolom Pcs Lepas negatif.',
        ];
    }
}
