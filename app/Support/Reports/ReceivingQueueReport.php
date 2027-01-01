<?php

namespace App\Support\Reports;

use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Support\Frontend;
use App\Support\XlsxExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Antrean penerimaan: dokumen yang menunggu persetujuan kepala gudang atau menunggu
 * putaway dari Area Terima (selalu tampil), plus penerimaan yang sudah selesai dalam
 * rentang tanggal untuk melihat lama putaway.
 */
class ReceivingQueueReport extends Report
{
    public const OPEN_STATUSES = ['pending_approval', 'putaway'];

    private Carbon $from;

    private Carbon $to;

    public static function key(): string
    {
        return 'receiving-queue';
    }

    public function viewName(): string
    {
        return 'reports.declarative';
    }

    protected function filterNames(): array
    {
        return ['search', 'warehouse', 'status', 'from', 'to'];
    }

    private function status(): ?string
    {
        $status = $this->request->input('status');

        return $status !== 'draft' && isset(GoodsReceipt::STATUSES[$status]) ? $status : null;
    }

    /** Semua dokumen yang masuk laporan (tanpa filter status), untuk kartu. */
    private function baseQuery(): Builder
    {
        [$this->from, $this->to] = $this->range(now()->subDays(30));
        $toExclusive = $this->to->copy()->addDay();

        return GoodsReceipt::query()
            ->where('status', '!=', 'draft')
            // Yang masih menunggu selalu tampil; yang sudah selesai dibatasi tanggal diterima.
            ->where(fn ($q) => $q->whereIn('status', self::OPEN_STATUSES)
                ->orWhere(fn ($q) => $q->where('received_at', '>=', $this->from)->where('received_at', '<', $toExclusive)))
            ->when($this->warehouseId(), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->tap(fn (Builder $q) => $this->applySearch($q,
                fn ($q, string $search, string $like) => $q->where('number', 'like', $like)
                    ->orWhere('supplier_reference', 'like', $like)
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like))
                    ->orWhereHas('items.variant', fn ($v) => $v->where('sku', 'like', $like)
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like))),
                fn ($q, array $terms) => $q->whereIn('number', $terms)
                    ->orWhereIn('supplier_reference', $terms)
                    ->orWhereHas('items.variant', fn ($v) => $v->whereIn('sku', $terms)->orWhereIn('barcode', $terms)
                        ->orWhereHas('product', fn ($p) => $p->whereIn('name', $terms)))));
    }

    public function query(): Builder
    {
        return $this->baseQuery()
            ->when($this->status(), fn ($q, $status) => $q->where('status', $status))
            ->with(['warehouse:id,code,name', 'supplier:id,name', 'submitter:id,name', 'approver:id,name', 'receiver:id,name'])
            ->withSum('items as qty_total', 'qty_received')
            ->withSum('items as qty_putaway_total', 'qty_putaway')
            ->withCount(['cartons as cartons_pending' => fn ($q) => $q->where('status', 'pending')])
            // Menunggu persetujuan dulu (stok belum masuk), lalu menunggu putaway, lalu yang sudah selesai; terlama di atas.
            ->orderByRaw("CASE status WHEN 'pending_approval' THEN 0 WHEN 'putaway' THEN 1 ELSE 2 END")
            ->orderByRaw('COALESCE(received_at, submitted_at, updated_at)')
            ->orderBy('id');
    }

    private function totals(): object
    {
        $base = $this->baseQuery();

        $totals = (clone $base)->reorder()->toBase()
            ->selectRaw("SUM(CASE WHEN goods_receipts.status = 'pending_approval' THEN 1 ELSE 0 END) as approval_docs,
                SUM(CASE WHEN goods_receipts.status = 'putaway' THEN 1 ELSE 0 END) as putaway_docs,
                SUM(CASE WHEN goods_receipts.status = 'completed' AND goods_receipts.receiving_putaway = 'staged' THEN 1 ELSE 0 END) as completed_docs,
                SUM(CASE WHEN goods_receipts.status = 'completed' AND COALESCE(goods_receipts.receiving_putaway, 'direct') <> 'staged' THEN 1 ELSE 0 END) as received_docs,
                MIN(CASE WHEN goods_receipts.status = 'pending_approval' THEN goods_receipts.submitted_at END) as oldest_approval,
                MIN(CASE WHEN goods_receipts.status = 'putaway' THEN goods_receipts.received_at END) as oldest_putaway")
            ->first();

        $itemSums = fn (string $status, string $expr) => (int) (clone $base)->reorder()->where('goods_receipts.status', $status)->toBase()
            ->join('goods_receipt_items', 'goods_receipt_items.goods_receipt_id', '=', 'goods_receipts.id')
            ->selectRaw("COALESCE(SUM({$expr}), 0) as total")->value('total');
        $totals->approval_qty = $itemSums('pending_approval', 'goods_receipt_items.qty_received');
        $totals->putaway_remaining = $itemSums('putaway', 'goods_receipt_items.qty_received - goods_receipt_items.qty_putaway');

        $totals->cartons_pending = Carton::query()->where('status', 'pending')
            ->whereIn('goods_receipt_id', (clone $base)->reorder()->select('goods_receipts.id'))->count();

        // Lama putaway: diterima ke Area Terima → semua naik rak, dihitung di PHP (SQLite & MySQL beda fungsi tanggal).
        $completed = (clone $base)->reorder()->where('status', 'completed')->where('receiving_putaway', 'staged')->whereNotNull('completed_at')->whereNotNull('received_at')->get(['received_at', 'completed_at']);
        $totals->avg_putaway_hours = $completed->isEmpty() ? null : $completed->avg(fn ($r) => $r->received_at->diffInMinutes($r->completed_at, true)) / 60;

        return $totals;
    }

    private function receiptUrl(GoodsReceipt $receipt): ?string
    {
        return $this->can('receipts.view') ? Frontend::url('inventory.receipts.show', $receipt) : null;
    }

    /** Lama menunggu / lama proses sesuai status dokumen. */
    private static function waiting(GoodsReceipt $receipt): array
    {
        return match ($receipt->status) {
            'pending_approval' => $receipt->submitted_at
                ? ['text' => self::duration($receipt->submitted_at), 'sub' => 'sejak diajukan', 'tone' => $receipt->submitted_at->lt(now()->subDay()) ? 'rose' : 'amber']
                : ['text' => null, 'tone' => 'muted'],
            'putaway' => $receipt->received_at
                ? ['text' => self::duration($receipt->received_at), 'sub' => 'di Area Terima', 'tone' => $receipt->received_at->lt(now()->subDay()) ? 'rose' : 'amber']
                : ['text' => null, 'tone' => 'muted'],
            'completed' => $receipt->stagesPutaway() && $receipt->received_at && $receipt->completed_at
                ? ['text' => self::duration($receipt->received_at, $receipt->completed_at), 'sub' => 'lama putaway', 'tone' => 'emerald']
                : ['text' => 'langsung ke rak', 'tone' => 'muted'],
            default => ['text' => 'langsung ke rak', 'tone' => 'muted'],
        };
    }

    public function export(): BinaryFileResponse
    {
        return XlsxExport::download('antrean-penerimaan-'.now()->format('Ymd-His').'.xlsx',
            ['No. Penerimaan', 'Gudang', 'Supplier', 'Ref. Supplier', 'Status', 'Diajukan', 'Disetujui Oleh', 'Diterima', 'Selesai Putaway', 'Qty Diterima', 'Sisa Putaway', 'Koli Menunggu', 'Lama (jam)'],
            $this->query()->lazy(200)->map(function (GoodsReceipt $r) {
                $start = $r->status === 'pending_approval' ? $r->submitted_at : $r->received_at;
                $end = $r->status === 'completed' ? ($r->stagesPutaway() ? $r->completed_at : $start) : now();

                return [
                    $r->number, $r->warehouse?->code, $r->supplier?->name, $r->supplier_reference ?? '', $r->statusLabel(),
                    $r->submitted_at?->format('d/m/Y H:i') ?? '', $r->approver?->name ?? '', $r->received_at?->format('d/m/Y H:i') ?? '', $r->completed_at?->format('d/m/Y H:i') ?? '',
                    (int) $r->qty_total, $r->status === 'putaway' ? (int) $r->qty_total - (int) $r->qty_putaway_total : 0, (int) $r->cartons_pending,
                    $start && $end ? round($start->diffInMinutes($end, true) / 60, 1) : '',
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
        $rows->setCollection($rows->getCollection()->map(function (GoodsReceipt $r) {
            $remaining = $r->status === 'putaway' ? max(0, (int) $r->qty_total - (int) $r->qty_putaway_total) : 0;
            $wait = self::waiting($r);
            $meta = GoodsReceipt::STATUSES[$r->status] ?? ['label' => $r->status, 'color' => 'slate'];
            $who = match ($r->status) {
                'pending_approval' => $r->submitter ? "diajukan {$r->submitter->name}" : null,
                default => $r->approver && $r->receiving_approval ? "disetujui {$r->approver->name}" : ($r->receiver ? "diterima {$r->receiver->name}" : null),
            };

            return [
                'number' => self::cell($r->number, ['mono' => true, 'bold' => true, 'href' => $this->receiptUrl($r), 'sub' => $r->supplier?->name]),
                'warehouse' => self::cell($r->warehouse?->code, ['title' => $r->warehouse?->name]),
                'status' => self::cell($meta['label'], [...self::badge($meta['label'], $meta['color']), 'sub' => $who]),
                'date' => self::cell(($r->received_at ?? $r->submitted_at)?->format('d/m/Y H:i'), ['sub' => $r->received_at ? 'diterima' : ($r->submitted_at ? 'diajukan' : null)]),
                'qty' => self::cell(self::fmt($r->qty_total), ['unit' => 'pcs']),
                'remaining' => self::cell(self::fmt($remaining), ['bold' => $remaining > 0, 'tone' => $remaining > 0 ? 'amber' : 'muted',
                    'sub' => $r->status === 'putaway' && $r->qty_total > 0 ? round(((int) $r->qty_putaway_total) / (int) $r->qty_total * 100).'% sudah naik rak' : null]),
                'cartons' => self::cell($r->cartons_pending > 0 ? self::fmt($r->cartons_pending) : '—', ['tone' => $r->cartons_pending > 0 ? 'amber' : 'muted', 'unit' => $r->cartons_pending > 0 ? 'koli' : null]),
                'waiting' => self::cell($wait['text'] ?? null, ['tone' => $wait['tone'] ?? null, 'sub' => $wait['sub'] ?? null, 'bold' => ($wait['tone'] ?? null) === 'rose']),
            ];
        }));

        $statusOptions = [['value' => '', 'text' => 'Semua status'], ...collect(GoodsReceipt::STATUSES)->except('draft')->map(fn ($m, $k) => ['value' => $k, 'text' => $m['label']])->values()->all()];
        $oldest = collect([$totals->oldest_approval, $totals->oldest_putaway])->filter()->map(fn ($v) => Carbon::parse($v))->sort()->first();

        return [
            'description' => 'Penerimaan yang masih menunggu persetujuan kepala gudang atau menunggu putaway dari Area Terima selalu tampil; penerimaan yang sudah diterima / selesai dibatasi tanggal diterima '.$this->from->translatedFormat('d M Y').' – '.$this->to->translatedFormat('d M Y').'.',
            'filters' => [
                $this->searchFilter('Cari no. penerimaan, supplier, SKU...'),
                $this->warehouseFilter(),
                $this->selectFilter('status', $statusOptions, 'Status', 'lg:w-56'),
                $this->dateFilter('from', $this->from->toDateString(), 'Diterima dari tanggal'),
                $this->dateFilter('to', $this->to->toDateString(), 'Sampai tanggal'),
            ],
            'cards' => [
                self::card('Menunggu persetujuan', self::fmt($totals->approval_docs), ['tone' => $totals->approval_docs > 0 ? 'amber' : null, 'sub' => self::fmt($totals->approval_qty).' pcs belum masuk stok', 'href' => $this->toggleUrl('status', 'pending_approval'), 'active' => $this->status() === 'pending_approval',
                    'hint' => 'Dokumen yang sudah diajukan petugas tapi belum disetujui. Stoknya belum bertambah.']),
                self::card('Menunggu putaway', self::fmt($totals->putaway_docs), ['tone' => $totals->putaway_docs > 0 ? 'amber' : null, 'sub' => self::fmt($totals->putaway_remaining).' pcs di Area Terima', 'href' => $this->toggleUrl('status', 'putaway'), 'active' => $this->status() === 'putaway',
                    'hint' => 'Stok sudah masuk ke Area Terima tapi belum dipindah ke rak, jadi belum bisa dipakai picking.']),
                self::card('Koli di Area Terima', self::fmt($totals->cartons_pending), ['tone' => $totals->cartons_pending > 0 ? 'amber' : null,
                    'hint' => 'Koli utuh berlabel yang masih menunggu discan ke rak di menu Putaway.']),
                self::card('Terlama menunggu', $oldest ? self::duration($oldest) : '—', ['tone' => $oldest && $oldest->lt(now()->subDay()) ? 'rose' : null, 'sub' => $oldest ? 'sejak '.$oldest->format('d/m/Y H:i') : 'tidak ada antrean',
                    'hint' => 'Dokumen paling lama yang masih menunggu persetujuan atau putaway.']),
                self::card('Rata-rata lama putaway', $totals->avg_putaway_hours === null ? '—' : self::dec($totals->avg_putaway_hours, 1), ['unit' => $totals->avg_putaway_hours === null ? null : 'jam', 'sub' => self::fmt($totals->completed_docs).' dokumen selesai', 'href' => $this->toggleUrl('status', 'completed'), 'active' => $this->status() === 'completed',
                    'hint' => 'Dari diterima ke Area Terima sampai semua barang naik rak, untuk dokumen Selesai dalam rentang tanggal.']),
            ],
            'columns' => [
                self::column('number', 'No. Penerimaan'), self::column('warehouse', 'Gudang'), self::column('status', 'Status'),
                self::column('date', 'Waktu', ['hint' => 'Waktu diterima (stok masuk) atau, bila masih menunggu persetujuan, waktu diajukan.']),
                self::column('qty', 'Qty', ['align' => 'right', 'hint' => 'Total pcs barang baik di dokumen ini.']),
                self::column('remaining', 'Sisa Putaway', ['align' => 'right', 'hint' => 'Pcs yang masih di Area Terima dan belum naik rak.']),
                self::column('cartons', 'Koli Menunggu', ['align' => 'right', 'hint' => 'Koli utuh yang belum discan ke rak.']),
                self::column('waiting', 'Lama', ['hint' => 'Menunggu: lama sejak diajukan / diterima sampai sekarang (merah bila lebih dari 1 hari). Selesai: lama putaway.']),
            ],
            'rows' => $rows,
            'empty' => ['title' => 'Tidak ada antrean penerimaan', 'description' => 'Tidak ada dokumen yang menunggu persetujuan atau putaway, dan tidak ada penerimaan pada rentang tanggal ini.'],
            'note' => 'Barang di Area Terima tidak dihitung sebagai stok yang bisa di-picking sampai dipindah ke rak lewat menu Putaway (web atau aplikasi Android).',
        ];
    }
}
