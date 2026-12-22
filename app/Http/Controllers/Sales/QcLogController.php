<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\QcExemptVariant;
use App\Models\QcManualCount;
use App\Models\QcSubstitution;
use App\Models\SalesOrder;
use App\Models\ScanDuplicateAttempt;
use App\Models\Warehouse;
use App\Support\Sales\QcLogs;
use App\Support\XlsxExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Riwayat & pengaturan QC kemas: substitusi SKU, percobaan scan resi ganda,
 * dan daftar SKU yang dikecualikan dari scan QC.
 */
class QcLogController extends Controller
{
    public function substitutions(Request $request): View|BinaryFileResponse
    {
        [$from, $to] = QcLogs::range($request);
        $query = QcLogs::substitutions($request);

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download('substitusi-qc-'.now()->format('Ymd-His').'.xlsx',
                ['Waktu', 'Pesanan', 'Resi', 'Gudang', 'SKU Asal', 'SKU Pengganti', 'Qty', 'Alasan', 'Oleh'],
                $query->lazy(500)->map(fn (QcSubstitution $row) => [
                    $row->created_at->format('d/m/Y H:i'), $row->order?->number, $row->order?->tracking_number, $row->order?->warehouse?->code,
                    $row->fromVariant?->sku, $row->toVariant?->sku, $row->qty, $row->reason, $row->user?->name,
                ]));
        }

        return view('sales.qc.substitutions', [
            'rows' => $query->paginate(50)->withQueryString(),
            'from' => $from,
            'to' => $to,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    /** Barang yang dihitung manual (tombol + / −, tanpa scan) saat QC, beserta alasan dan petugasnya. */
    public function manual(Request $request): View|BinaryFileResponse
    {
        [$from, $to] = QcLogs::range($request);
        $query = QcLogs::manual($request);

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download('hitung-manual-qc-'.now()->format('Ymd-His').'.xlsx',
                ['Waktu', 'Pesanan', 'Resi', 'Gudang', 'SKU', 'Nama', 'Qty Manual', 'Alasan', 'Sumber', 'Oleh'],
                $query->lazy(500)->map(fn (QcManualCount $row) => [
                    $row->created_at->format('d/m/Y H:i'), $row->order?->number, $row->order?->tracking_number, $row->order?->warehouse?->code,
                    $row->variant?->sku, $row->variant?->fullName(), $row->qty, $row->reason, $row->sourceLabel(), $row->user?->name,
                ]));
        }

        $byUser = QcLogs::manualByUser($request);

        return view('sales.qc.manual', [
            'rows' => $query->paginate(50)->withQueryString(),
            'byUser' => $byUser,
            'from' => $from,
            'to' => $to,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function duplicates(Request $request): View|BinaryFileResponse
    {
        [$from, $to] = QcLogs::range($request);
        $query = QcLogs::duplicates($request);

        if ($request->input('export') === 'xlsx') {
            return XlsxExport::download('scan-resi-ganda-'.now()->format('Ymd-His').'.xlsx',
                ['Waktu', 'Kode Di-scan', 'Tempat Scan', 'Pesanan', 'Status Saat Di-scan', 'Gudang', 'Oleh'],
                $query->lazy(500)->map(fn (ScanDuplicateAttempt $row) => [
                    $row->created_at->format('d/m/Y H:i'), $row->code, $row->contextLabel(), $row->order?->number,
                    SalesOrder::STATUSES[$row->order_status]['label'] ?? $row->order_status, $row->warehouse?->code, $row->user?->name,
                ]));
        }

        return view('sales.qc.duplicates', [
            'rows' => $query->paginate(50)->withQueryString(),
            'from' => $from,
            'to' => $to,
            'warehouses' => Warehouse::orderBy('code')->get(),
        ]);
    }

    public function exempt(Request $request): View
    {
        return view('sales.qc.exempt', ['rows' => QcLogs::exempt($request)->paginate(QcLogs::PER_PAGE)->withQueryString()]);
    }

    public function storeExempt(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id'), Rule::unique('qc_exempt_variants', 'product_variant_id')],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['product_variant_id.unique' => 'SKU ini sudah ada di daftar tanpa scan QC.'], ['product_variant_id' => 'varian', 'reason' => 'alasan']);

        QcExemptVariant::create([...$data, 'created_by' => $request->user()->id]);

        return back()->with('success', ProductVariant::whereKey($data['product_variant_id'])->value('sku').' tidak perlu di-scan lagi saat QC kemas.');
    }

    public function destroyExempt(QcExemptVariant $exempt): RedirectResponse
    {
        $exempt->load('variant');
        $exempt->delete();

        return back()->with('success', "{$exempt->variant?->sku} kembali wajib di-scan saat QC kemas.");
    }
}
