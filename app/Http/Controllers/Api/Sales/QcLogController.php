<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\QcExemptVariant;
use App\Models\QcManualCount;
use App\Models\QcSubstitution;
use App\Models\SalesOrder;
use App\Models\ScanDuplicateAttempt;
use App\Models\Warehouse;
use App\Support\Frontend;
use App\Support\Sales\QcLogs;
use App\Support\SkuTargets;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tab riwayat & pengaturan QC kemas untuk frontend Next.js (/app/qc/...). Ekspor Excel tetap lewat route web. */
class QcLogController extends Controller
{
    public function substitutions(Request $request): JsonResponse
    {
        $rows = QcLogs::substitutions($request)->paginate(QcLogs::PER_PAGE)->withQueryString();
        $canView = $request->user()->can('sales.view');

        return response()->json($this->page($request, $rows, 'sales.qc.substitutions') + [
            'rows' => $rows->getCollection()->map(fn (QcSubstitution $row) => [
                'id' => $row->id,
                'at' => $row->created_at->format('d/m/Y H:i'),
                'order' => $this->order($row->order, $canView),
                'from' => ['sku' => $row->fromVariant?->sku, 'name' => $row->fromVariant?->fullName()],
                'to' => ['sku' => $row->toVariant?->sku, 'name' => $row->toVariant?->fullName()],
                'qty' => (int) $row->qty,
                'reason' => $row->reason,
                'user' => $row->user?->name,
            ])->values(),
        ]);
    }

    public function manual(Request $request): JsonResponse
    {
        $rows = QcLogs::manual($request)->paginate(QcLogs::PER_PAGE)->withQueryString();
        $canView = $request->user()->can('sales.view');

        return response()->json($this->page($request, $rows, 'sales.qc.manual') + [
            'by_user' => QcLogs::manualByUser($request)->take(4)->map(fn ($stat) => [
                'user_id' => $stat->user_id,
                'name' => $stat->user?->name,
                'rows' => (int) $stat->rows_count,
                'qty' => (int) $stat->qty_sum,
            ])->values(),
            'rows' => $rows->getCollection()->map(fn (QcManualCount $row) => [
                'id' => $row->id,
                'at' => $row->created_at->format('d/m/Y H:i'),
                'order' => $this->order($row->order, $canView),
                'variant' => ['sku' => $row->variant?->sku, 'name' => $row->variant?->fullName()],
                'qty' => (int) $row->qty,
                'reason' => $row->reason,
                'source' => $row->sourceLabel(),
                'user' => $row->user?->name,
            ])->values(),
        ]);
    }

    public function duplicates(Request $request): JsonResponse
    {
        $rows = QcLogs::duplicates($request)->paginate(QcLogs::PER_PAGE)->withQueryString();
        $canView = $request->user()->can('sales.view');

        return response()->json($this->page($request, $rows, 'sales.qc.duplicates') + [
            'contexts' => collect(ScanDuplicateAttempt::CONTEXTS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values(),
            'rows' => $rows->getCollection()->map(fn (ScanDuplicateAttempt $row) => [
                'id' => $row->id,
                'at' => $row->created_at->format('d/m/Y H:i:s'),
                'code' => $row->code,
                'context' => $row->contextLabel(),
                'order' => $this->order($row->order, $canView),
                'order_status' => SalesOrder::STATUSES[$row->order_status]['label'] ?? $row->order_status,
                'warehouse' => $row->warehouse?->code,
                'user' => $row->user?->name,
            ])->values(),
        ]);
    }

    public function exempt(Request $request): JsonResponse
    {
        $rows = QcLogs::exempt($request)->paginate(QcLogs::PER_PAGE)->withQueryString();

        return response()->json([
            'query' => $this->query($request),
            'can' => ['qc_settings' => $request->user()->can('sales.qc_settings')],
            'urls' => [
                'store' => route('api.sales.qc.exempt.store'),
                'variants' => route('api.sales.qc.exempt.variants'),
            ],
            'rows' => $rows->getCollection()->map(fn (QcExemptVariant $row) => [
                'id' => $row->id,
                'sku' => $row->variant?->sku,
                'name' => $row->variant?->fullName(),
                'reason' => $row->reason,
                'created_at' => $row->created_at?->format('d/m/Y H:i'),
                'creator' => $row->creator?->name,
                'delete_url' => route('api.sales.qc.exempt.destroy', $row),
            ])->values(),
            'pagination' => $this->pagination($rows),
        ]);
    }

    public function variants(Request $request): JsonResponse
    {
        return response()->json(SkuTargets::variants($request->string('q')->toString()));
    }

    public function storeExempt(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id'), Rule::unique('qc_exempt_variants', 'product_variant_id')],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['product_variant_id.unique' => 'SKU ini sudah ada di daftar tanpa scan QC.'], ['product_variant_id' => 'varian', 'reason' => 'alasan']);

        QcExemptVariant::create([...$data, 'created_by' => $request->user()->id]);

        return response()->json(['type' => 'success', 'message' => ProductVariant::whereKey($data['product_variant_id'])->value('sku').' tidak perlu di-scan lagi saat QC kemas.', 'failures' => []]);
    }

    public function destroyExempt(QcExemptVariant $exempt): JsonResponse
    {
        $exempt->load('variant');
        $exempt->delete();

        return response()->json(['type' => 'success', 'message' => "{$exempt->variant?->sku} kembali wajib di-scan saat QC kemas.", 'failures' => []]);
    }

    /**
     * Bagian yang sama untuk tiga tab riwayat: filter aktif, rentang tanggal, pilihan gudang, tautan ekspor & halaman.
     *
     * @return array<string, mixed>
     */
    private function page(Request $request, LengthAwarePaginator $rows, string $route): array
    {
        [$from, $to] = QcLogs::range($request);

        return [
            'query' => $this->query($request),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name']),
            'export_url' => route($route, [...$request->except('page'), 'export' => 'xlsx']),
            'pagination' => $this->pagination($rows),
        ];
    }

    /** @return array<string, string> */
    private function query(Request $request): array
    {
        return collect($request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all();
    }

    /** @return array<string, mixed> */
    private function pagination(LengthAwarePaginator $rows): array
    {
        return [
            'total' => $rows->total(),
            'per_page' => $rows->perPage(),
            'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),
            'from' => $rows->firstItem(),
            'to' => $rows->lastItem(),
        ];
    }

    /** @return array{number: string, tracking_number: ?string, warehouse: ?string, url: ?string}|null */
    private function order(?SalesOrder $order, bool $canView): ?array
    {
        return $order ? [
            'number' => $order->number,
            'tracking_number' => $order->tracking_number,
            'warehouse' => $order->warehouse?->code,
            'url' => $canView ? Frontend::url('sales.orders.show', $order) : null,
        ] : null;
    }
}
