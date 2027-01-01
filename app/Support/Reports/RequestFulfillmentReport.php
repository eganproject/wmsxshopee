<?php

namespace App\Support\Reports;

use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Support\Frontend;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pemenuhan Permintaan Barang (PB) antar gudang per baris SKU: diminta, dikirim, diterima,
 * sisa, keterlambatan dari tanggal dibutuhkan, dan lama pemenuhan.
 */
class RequestFulfillmentReport extends Report
{
    /** Pilihan status: nilai filter => [label, hint]. */
    private const STATUS_OPTIONS = [
        'open' => 'Terbuka (diminta / sebagian)',
        'late' => 'Terlambat (terbuka & lewat batas)',
        'requested' => 'Diminta (belum dikirim)',
        'partial' => 'Sebagian',
        'completed' => 'Selesai',
        'closed' => 'Ditutup',
    ];

    private ?Carbon $from = null;

    private ?Carbon $to = null;

    public static function key(): string
    {
        return 'request-fulfillment';
    }

    public function viewName(): string
    {
        return 'reports.declarative';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'to_warehouse', 'status', 'from', 'to'];
    }

    private function status(): ?string
    {
        $status = $this->request->input('status');

        return isset(self::STATUS_OPTIONS[$status]) ? $status : null;
    }

    /** Baris PB tanpa filter status (dipakai kartu), dengan hak akses gudang dari model PB. */
    private function baseQuery(): Builder
    {
        [$this->from, $this->to] = $this->optionalRange();

        return StockRequestItem::query()
            ->join('stock_requests', 'stock_requests.id', '=', 'stock_request_items.stock_request_id')
            ->whereIn('stock_request_items.stock_request_id', StockRequest::query()->select('id'))
            ->when($this->warehouseId(), fn ($q, $id) => $q->where('stock_requests.from_warehouse_id', $id))
            ->when($this->request->filled('to_warehouse'), fn ($q) => $q->where('stock_requests.to_warehouse_id', $this->request->integer('to_warehouse')))
            ->when($this->from, fn ($q) => $q->where('stock_requests.request_date', '>=', $this->from->toDateString()))
            ->when($this->to, fn ($q) => $q->where('stock_requests.request_date', '<', $this->to->copy()->addDay()->toDateString()))
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('stock_requests.number', 'like', $like)
                    ->orWhere('stock_requests.reference', 'like', $like)
                    ->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', $like)->orWhere('barcode', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like))),
                fn ($q, array $terms) => $q->whereIn('stock_requests.number', $terms)
                    ->orWhereIn('stock_requests.reference', $terms)
                    ->orWhereHas('variant', fn ($v) => $v->whereIn('sku', $terms)->orWhereIn('barcode', $terms)
                        ->orWhereHas('product', fn ($p) => $p->whereIn('name', $terms)))));
    }

    private static function applyStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'open' => $query->whereIn('stock_requests.status', StockRequest::OPEN_STATUSES),
            'late' => $query->whereIn('stock_requests.status', StockRequest::OPEN_STATUSES)->where('stock_requests.needed_by', '<', today()->toDateString()),
            null => $query,
            default => $query->where('stock_requests.status', $status),
        };
    }

    public function query(): Builder
    {
        return self::applyStatus($this->baseQuery(), $this->status())
            ->select('stock_request_items.*')
            ->with(['request.fromWarehouse:id,code,name', 'request.toWarehouse:id,code,name', 'variant.product.unit'])
            // Yang masih terbuka dulu, lalu batas terdekat (tanpa batas paling akhir), lalu PB terlama.
            ->orderByRaw("CASE WHEN stock_requests.status IN ('requested', 'partial') THEN 0 ELSE 1 END")
            ->orderByRaw('stock_requests.needed_by IS NULL')
            ->orderBy('stock_requests.needed_by')
            ->orderBy('stock_requests.request_date')
            ->orderBy('stock_requests.id')
            ->orderBy('stock_request_items.id');
    }

    /** Ringkasan untuk kartu: dari baris tanpa filter status supaya kartu bisa jadi tombol filter. */
    private function totals(): object
    {
        $base = $this->baseQuery();
        $today = today()->toDateString();

        $totals = (clone $base)->reorder()->toBase()
            ->selectRaw("COUNT(DISTINCT CASE WHEN stock_requests.status IN ('requested', 'partial') THEN stock_requests.id END) as open_requests,
                SUM(CASE WHEN stock_requests.status IN ('requested', 'partial') THEN 1 ELSE 0 END) as open_lines,
                COALESCE(SUM(CASE WHEN stock_requests.status IN ('requested', 'partial') THEN stock_request_items.qty_requested - stock_request_items.qty_sent ELSE 0 END), 0) as open_remaining,
                COUNT(DISTINCT CASE WHEN stock_requests.status IN ('requested', 'partial') AND stock_requests.needed_by < ? THEN stock_requests.id END) as late_requests,
                COALESCE(SUM(CASE WHEN stock_requests.status IN ('requested', 'partial') AND stock_requests.needed_by < ? THEN stock_request_items.qty_requested - stock_request_items.qty_sent ELSE 0 END), 0) as late_remaining,
                COALESCE(SUM(CASE WHEN stock_requests.status IN ('completed', 'closed') THEN stock_request_items.qty_requested ELSE 0 END), 0) as done_requested,
                COALESCE(SUM(CASE WHEN stock_requests.status IN ('completed', 'closed') THEN stock_request_items.qty_received ELSE 0 END), 0) as done_received", [$today, $today])
            ->first();

        // Lama pemenuhan: tanggal diminta → semua diterima, dihitung di PHP supaya sama di SQLite & MySQL.
        $completed = StockRequest::query()->withoutGlobalScope('warehouse_access')
            ->whereIn('id', (clone $base)->reorder()->select('stock_requests.id'))
            ->whereNotNull('completed_at')
            ->get(['request_date', 'completed_at']);
        $totals->completed_requests = $completed->count();
        $totals->avg_days = $completed->isEmpty() ? null : round($completed->avg(fn ($r) => $r->request_date->startOfDay()->diffInDays($r->completed_at->copy()->startOfDay(), true)), 1);

        return $totals;
    }

    private function requestUrl(StockRequest $request): ?string
    {
        return $this->can('requests.view') ? Frontend::url('inventory.requests.show', $request) : null;
    }

    /** Lama dalam hari penuh antara dua tanggal: "hari ini", "1 hari", "12 hari". */
    private static function days(Carbon $from, Carbon $to): string
    {
        $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay(), true);

        return $days === 0 ? 'hari ini' : "{$days} hari";
    }

    /** Teks batas: "H-3" sebelum batas, "lewat 2 hari" setelahnya, "hari ini" tepat di batas. */
    private static function dueText(?Carbon $neededBy): ?string
    {
        if (! $neededBy) {
            return null;
        }
        $days = (int) today()->diffInDays($neededBy->copy()->startOfDay(), false);

        return $days > 0 ? "H-{$days}" : ($days === 0 ? 'hari ini' : 'lewat '.abs($days).' hari');
    }

    public function export(): BinaryFileResponse
    {
        return XlsxExport::download('pemenuhan-permintaan-'.now()->format('Ymd-His').'.xlsx',
            ['No. PB', 'Referensi', 'Tgl Diminta', 'Dibutuhkan', 'Pemasok', 'Peminta', 'Status', 'SKU', 'Produk', 'Varian', 'Satuan', 'Diminta', 'Dikirim', 'Diterima', 'Sisa', 'Terlambat', 'Selesai Pada', 'Lama (hari)'],
            $this->query()->lazy(500)->map(function (StockRequestItem $item) {
                $pb = $item->request;
                $late = $pb->isOpen() && $pb->needed_by && $pb->needed_by->lt(today());

                return [
                    $pb->number, $pb->reference ?? '', $pb->request_date->format('d/m/Y'), $pb->needed_by?->format('d/m/Y') ?? '',
                    $pb->fromWarehouse?->code, $pb->toWarehouse?->code, $pb->statusLabel(),
                    $item->variant?->sku, $item->variant?->product?->name, $item->variant?->name ?? '', $item->variant?->product?->unit?->code ?? '',
                    $item->qty_requested, $item->qty_sent, $item->qty_received, $pb->isOpen() ? $item->remaining() : 0,
                    $late ? 'Ya' : '', $pb->completed_at?->format('d/m/Y') ?? '',
                    $pb->completed_at ? $pb->request_date->startOfDay()->diffInDays($pb->completed_at->copy()->startOfDay(), true) : '',
                ];
            }));
    }

    public function viewData(): array
    {
        return $this->declarativeViewData();
    }

    public function api(): array
    {
        $totals = $this->totals();
        $rows = $this->query()->paginate(self::PER_PAGE)->withQueryString();
        $rows->setCollection($rows->getCollection()->map(function (StockRequestItem $item) {
            $pb = $item->request;
            $open = $pb->isOpen();
            $late = $open && $pb->needed_by && $pb->needed_by->lt(today());
            $remaining = $open ? $item->remaining() : 0;

            return [
                'request' => self::cell($pb->number, ['mono' => true, 'bold' => true, 'href' => $this->requestUrl($pb), 'sub' => $pb->reference ?: 'diminta '.$pb->request_date->format('d/m/Y')]),
                'route' => self::cell($pb->toWarehouse?->code, ['prefix' => ($pb->fromWarehouse?->code ?? '?').' →', 'title' => 'Gudang pemasok → gudang peminta']),
                'needed_by' => $late
                    ? self::cell($pb->needed_by->format('d/m/Y'), ['tone' => 'rose', 'bold' => true, 'sub' => self::dueText($pb->needed_by)])
                    : self::cell($pb->needed_by?->format('d/m/Y'), ['tone' => $pb->needed_by ? null : 'muted', 'sub' => $open ? self::dueText($pb->needed_by) : null]),
                'sku' => self::cell($item->variant?->sku, ['mono' => true, 'bold' => true]),
                'product' => self::cell($item->variant?->product?->name, ['sub' => $item->variant?->name ?: null]),
                'requested' => self::cell(self::fmt($item->qty_requested), ['unit' => $item->variant?->product?->unit?->code]),
                'sent' => self::cell(self::fmt($item->qty_sent), ['tone' => $item->qty_sent < $item->qty_requested && $open ? 'amber' : null]),
                'received' => self::cell(self::fmt($item->qty_received), ['tone' => $item->qty_received < $item->qty_sent ? 'sky' : null, 'sub' => $item->qty_received < $item->qty_sent ? self::fmt($item->qty_sent - $item->qty_received).' dalam perjalanan' : null]),
                'remaining' => self::cell(self::fmt($remaining), ['bold' => $remaining > 0, 'tone' => $remaining > 0 ? ($late ? 'rose' : 'amber') : 'muted']),
                'status' => self::cell($pb->statusLabel(), [...self::badge($late ? 'Terlambat' : $pb->statusLabel(), $late ? 'rose' : $pb->statusColor()), 'sub' => $pb->status === 'closed' && $pb->close_reason ? $pb->close_reason : null]),
                'lead' => $pb->completed_at
                    ? self::cell(self::days($pb->request_date, $pb->completed_at), ['sub' => 'selesai '.$pb->completed_at->format('d/m/Y')])
                    : ($open ? self::cell(self::days($pb->request_date, now()), ['tone' => 'muted', 'sub' => 'berjalan']) : self::cell(null, ['tone' => 'muted'])),
            ];
        }));

        $statusOptions = [['value' => '', 'text' => 'Semua status'], ...collect(self::STATUS_OPTIONS)->map(fn ($text, $value) => compact('value', 'text'))->values()->all()];
        $rate = $totals->done_requested > 0 ? round($totals->done_received / $totals->done_requested * 100) : null;

        return [
            'description' => 'Permintaan Barang antar gudang per SKU: berapa yang diminta, sudah dikirim pemasok, diterima peminta, sisa yang belum dikirim, keterlambatan dari tanggal dibutuhkan, dan lama pemenuhan. Tanpa rentang tanggal = semua PB.',
            'filters' => [
                $this->searchFilter('Cari no. PB, referensi, SKU, produk...'),
                $this->selectFilter('warehouse', $this->warehouseOptions('Semua pemasok'), 'Gudang pemasok'),
                $this->selectFilter('to_warehouse', $this->warehouseOptions('Semua peminta'), 'Gudang peminta'),
                $this->selectFilter('status', $statusOptions, 'Status', 'lg:w-56'),
                $this->dateFilter('from', $this->from?->toDateString() ?? '', 'Diminta dari tanggal'),
                $this->dateFilter('to', $this->to?->toDateString() ?? '', 'Sampai tanggal'),
            ],
            'cards' => [
                self::card('PB terbuka', self::fmt($totals->open_requests), ['sub' => self::fmt($totals->open_lines).' baris SKU', 'href' => $this->toggleUrl('status', 'open'), 'active' => $this->status() === 'open',
                    'hint' => 'Permintaan berstatus Diminta atau Sebagian: masih ada barang yang belum dikirim atau belum diterima.']),
                self::card('Sisa belum dikirim', self::fmt($totals->open_remaining), ['tone' => $totals->open_remaining > 0 ? 'amber' : null, 'unit' => 'pcs',
                    'hint' => 'Jumlah diminta dikurangi yang sudah dikirim, dari semua PB terbuka. Ini yang masih harus disiapkan gudang pemasok.']),
                self::card('Terlambat', self::fmt($totals->late_requests), ['tone' => $totals->late_requests > 0 ? 'rose' : null, 'sub' => self::fmt($totals->late_remaining).' pcs belum dikirim', 'href' => $this->toggleUrl('status', 'late'), 'active' => $this->status() === 'late',
                    'hint' => 'PB terbuka yang tanggal dibutuhkannya sudah lewat dan masih ada sisa.']),
                self::card('Rata-rata pemenuhan', $totals->avg_days === null ? '—' : self::dec($totals->avg_days, 1), ['unit' => $totals->avg_days === null ? null : 'hari', 'sub' => self::fmt($totals->completed_requests).' PB selesai',
                    'hint' => 'Rata-rata hari dari tanggal diminta sampai semua barang diterima gudang peminta (PB berstatus Selesai).']),
                self::card('Tingkat pemenuhan', $rate === null ? '—' : $rate.'%', ['tone' => $rate !== null && $rate < 90 ? 'amber' : null, 'sub' => self::fmt($totals->done_received).' / '.self::fmt($totals->done_requested).' pcs',
                    'hint' => 'Diterima dibagi diminta untuk PB yang sudah Selesai atau Ditutup. Di bawah 100% berarti ada PB yang ditutup sebelum terpenuhi atau barang kurang saat diterima.']),
            ],
            'columns' => [
                self::column('request', 'No. PB'),
                self::column('route', 'Rute', ['hint' => 'Gudang pemasok → gudang peminta.']),
                self::column('needed_by', 'Dibutuhkan', ['hint' => 'Tanggal barang dibutuhkan gudang peminta. Merah bila sudah lewat dan PB masih terbuka.']),
                self::column('sku', 'SKU'), self::column('product', 'Produk / Varian'),
                self::column('requested', 'Diminta', ['align' => 'right']),
                self::column('sent', 'Dikirim', ['align' => 'right', 'hint' => 'Sudah dikirim lewat Transfer Antar Gudang (transfer batal tidak dihitung).']),
                self::column('received', 'Diterima', ['align' => 'right', 'hint' => 'Sudah diterima gudang peminta. Selisih dengan Dikirim = masih dalam perjalanan.']),
                self::column('remaining', 'Sisa', ['align' => 'right', 'hint' => 'Diminta − dikirim untuk PB yang masih terbuka. PB selesai / ditutup sisanya 0.']),
                self::column('status', 'Status'),
                self::column('lead', 'Lama', ['hint' => 'Dari tanggal diminta sampai semua barang diterima. PB terbuka menampilkan lama berjalan sampai hari ini.']),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Tidak ada permintaan barang', 'description' => 'Belum ada Permintaan Barang yang cocok dengan filter ini.'],
            'note' => 'Sisa dan status dihitung ulang otomatis setiap transfer dikirim, diterima, atau dibatalkan. Kekurangan saat terima dicatat di laporan Barang Hilang dan PB tidak dibuka kembali.',
        ];
    }
}
