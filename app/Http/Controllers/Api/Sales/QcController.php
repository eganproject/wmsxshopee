<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\ScanDuplicateAttempt;
use App\Services\FulfillmentScan;
use App\Services\QcControl;
use App\Support\Activity;
use App\Support\Barcodes;
use App\Support\Frontend;
use App\Support\Sales\QcQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * QC kemas untuk frontend Next.js (/app/qc): antrean, hasil scan resi, halaman scan barang
 * per pesanan, tahan / lepas tahan, ganti SKU dan selesai QC. Aturannya sama dengan
 * Sales\QcController; hasil aksi berbentuk {type, message, failures, redirect?}.
 */
class QcController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $queue = new QcQueue($request);
        $rows = $queue->paginate();
        $user = $request->user();

        return response()->json([
            'query' => collect($request->query())->except('page')->filter(fn ($v) => is_string($v) && $v !== '')->all(),
            'warehouse_id' => $queue->warehouseId,
            'filtered' => $queue->filtered(),
            'held' => $queue->held,
            'held_count' => $queue->heldCount(),
            'waiting_hours' => QcQueue::waitingHours(),
            'options' => [
                'warehouses' => $queue->warehouses->map(fn ($w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name])->values(),
                'couriers' => $queue->couriers()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                'shipping_methods' => collect(SalesOrder::SHIPPING_METHODS)->map(fn (array $meta, string $key) => ['value' => $key, 'label' => $meta['label']])->values(),
            ],
            'rows' => $rows->getCollection()->map(fn (SalesOrder $order) => [
                'id' => $order->id,
                'number' => $order->number,
                'external_number' => $order->external_number,
                'customer_name' => $order->customer_name,
                'warehouse' => $order->warehouse?->code,
                'courier' => $order->courier?->name,
                'tracking_number' => $order->tracking_number,
                'shipment' => $order->shippingMethodLabel() ?? ($order->shopeeShipmentArranged() ? 'Diatur di Shopee' : null),
                'picking_at' => $order->picking_at?->format('d/m H:i'),
                'picking_since' => $order->picking_at?->diffForHumans(short: true),
                'age' => QcQueue::age($order),
                'qty' => (int) $order->items_sum_qty,
                'hold' => $order->isQcHeld() ? [
                    'reason' => $order->qc_hold_reason,
                    'by' => $order->qcHolder?->name,
                    'at' => $order->qc_held_at?->format('d/m H:i'),
                ] : null,
                'url' => Frontend::url('sales.qc.show', $order),
            ])->values(),
            'pagination' => [
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'from' => $rows->firstItem(),
                'to' => $rows->lastItem(),
            ],
            'can' => ['qc_settings' => $user->can('sales.qc_settings')],
            'urls' => [
                'lookup' => route('api.sales.qc.lookup'),
                'blade' => route('sales.qc.index', $request->query()),
            ],
        ]);
    }

    /** Hasil scan resi / no. SO: ke halaman QC pesanan itu, atau pesan kenapa tidak bisa. */
    public function lookup(Request $request): JsonResponse
    {
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:100']], [], ['code' => 'resi'])['code']);
        $order = SalesOrder::findByScan($code);

        if (! $order) {
            throw ValidationException::withMessages(['code' => "Resi / pesanan \"{$code}\" tidak ditemukan."]);
        }

        if ($order->hasStatus('packed', 'shipped')) {
            ScanDuplicateAttempt::record($order, $code, 'qc', $request->user()->id);

            throw ValidationException::withMessages(['code' => "Scan ganda: {$order->number} sudah lolos QC ({$order->statusLabel()}). Jangan kemas paket kedua."]);
        }

        if (! $order->hasStatus('picking')) {
            throw ValidationException::withMessages(['code' => "{$order->number} berstatus {$order->statusLabel()}. QC hanya untuk pesanan yang Sedang Diambil (picking selesai)."]);
        }

        if ($order->cancelRequested()) {
            throw ValidationException::withMessages(['code' => "{$order->number}: pembeli mengajukan pembatalan di ".($order->isTiktok() ? 'TikTok' : 'Shopee').'. Jangan dikemas, sisihkan barangnya sampai ada keputusan di Seller Center.']);
        }

        return response()->json(['redirect' => Frontend::url('sales.qc.show', $order)]);
    }

    public function show(Request $request, SalesOrder $order, FulfillmentScan $scan): JsonResponse
    {
        $user = $request->user();
        $order->load(['warehouse', 'courier', 'qcHolder', 'qcSubstitutions.fromVariant', 'qcSubstitutions.toVariant', 'qcSubstitutions.user']);
        $expected = $scan->expected($order);

        return response()->json([
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'warehouse_id' => $order->warehouse_id,
                'description' => ($order->isOutbound() ? 'Barang Keluar Manual ('.$order->outboundPurposeLabel().') · ' : '')
                    .$order->customer_name.' · '.($order->courier?->name ?? 'tanpa kurir').($order->tracking_number ? ' · resi '.$order->tracking_number : ''),
                'detail_url' => $user->can('sales.view') ? Frontend::url('sales.orders.show', $order) : null,
                'queue_url' => Frontend::url('sales.qc.index'),
            ],
            // Bukan Sedang Diambil: halaman Blade mengarahkan kembali ke antrean dengan pesan ini.
            'not_picking' => $order->hasStatus('picking') ? null : "{$order->number} berstatus {$order->statusLabel()}, tidak perlu QC.",
            'hold' => $order->isQcHeld() ? [
                'reason' => $order->qc_hold_reason,
                'by' => $order->qcHolder?->name ?? '—',
                'at' => $order->qc_held_at?->translatedFormat('d M Y H:i'),
            ] : null,
            'lines' => $expected['lines'],
            'bundles' => (object) $expected['bundles'],
            'substitutions' => $order->qcSubstitutions->map(fn ($s) => [
                'qty' => (int) $s->qty,
                'from' => $s->fromVariant?->sku,
                'to' => $s->toVariant?->sku,
                'reason' => $s->reason,
                'user' => $s->user?->name,
                'at' => $s->created_at->format('d/m H:i'),
            ])->values(),
            'can' => ['substitute' => $user->can('sales.qc_substitute')],
            'urls' => [
                'complete' => route('api.sales.qc.store', $order),
                'hold' => route('api.sales.qc.hold', $order),
                'release' => route('api.sales.qc.release', $order),
                'substitute' => $user->can('sales.qc_substitute') ? route('api.sales.qc.substitute', $order) : null,
                'scan_miss' => route('scan-misses.store'),
            ],
        ]);
    }

    public function hold(Request $request, SalesOrder $order, QcControl $qc): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'alasan']);
        $qc->hold($order, $data['reason'], $request->user()->id);

        return $this->result("QC {$order->number} ditahan: {$data['reason']}.", redirect: Frontend::url('sales.qc.index'));
    }

    public function release(SalesOrder $order, QcControl $qc): JsonResponse
    {
        $qc->release($order);

        return $this->result("Tahanan QC {$order->number} dilepas. Lanjutkan scan barang.");
    }

    /** Ganti barang pesanan dengan SKU lain; halaman memuat ulang daftar barang dan mempertahankan hasil scan lainnya. */
    public function substitute(Request $request, SalesOrder $order, QcControl $qc): JsonResponse
    {
        $data = $request->validate([
            'from_variant_id' => ['required', 'integer'],
            'to_code' => ['required', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ], [], ['from_variant_id' => 'barang asal', 'to_code' => 'SKU pengganti', 'qty' => 'jumlah', 'reason' => 'alasan']);

        $to = ProductVariant::findByCode($data['to_code']);
        if (! $to) {
            Barcodes::recordMiss($data['to_code'], 'qc', $request->user()->id, $order->warehouse_id, $order->id);

            throw ValidationException::withMessages(['to_code' => "SKU / barcode {$data['to_code']} tidak ditemukan."]);
        }

        $qc->substitute($order, (int) $data['from_variant_id'], $to->id, (int) $data['qty'], $data['reason'], $request->user()->id);

        return $this->result("{$data['qty']} barang diganti {$to->sku}. Scan barang pengganti untuk melanjutkan QC.");
    }

    public function store(Request $request, SalesOrder $order, FulfillmentScan $scan): JsonResponse
    {
        $data = $request->validate([
            'scanned' => ['present', 'array'],
            'scanned.*' => ['integer', 'min:0'],
        ]);

        Activity::track($order, fn () => $scan->completeQc($order, $data['scanned'], $request->user()->id));

        return $this->result("QC {$order->number} cocok. Pesanan Sudah Dikemas dan siap diserahkan ke kurir.", redirect: Frontend::url('sales.qc.index'));
    }

    private function result(string $message, string $type = 'success', ?string $redirect = null): JsonResponse
    {
        return response()->json(['type' => $type, 'message' => $message, 'failures' => [], 'redirect' => $redirect]);
    }
}
