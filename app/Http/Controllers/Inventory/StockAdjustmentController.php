<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockAdjustmentRequest;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\StockAdjustmentService;
use App\Support\Activity;
use App\Support\Frontend;
use App\Support\Inventory\Adjustments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Penyesuaian Stok: draft dibuat & diajukan (adjustments.create), lalu disetujui
 * atau ditolak (adjustments.approve). Stok berubah hanya saat disetujui.
 * Logika daftar / form / validasi ada di App\Support\Inventory\Adjustments dan
 * StockAdjustmentRequest (dipakai juga oleh API Next.js).
 */
class StockAdjustmentController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = Adjustments::query($request);

        if ($request->input('export') === 'xlsx') {
            return Adjustments::export($query);
        }

        return view('inventory.adjustments.index', [
            'adjustments' => $query->paginate(Adjustments::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'counts' => Adjustments::counts(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('inventory.adjustments.form', [
            ...Adjustments::formData(),
            'adjustment' => null,
            'lines' => [],
            'prefill' => ['warehouse' => $request->query('warehouse'), 'variant' => $request->query('variant')],
        ]);
    }

    public function store(StockAdjustmentRequest $request, StockAdjustmentService $service): RedirectResponse
    {
        $data = $request->payload();
        $submit = $request->input('action') === 'submit';

        $adjustment = $service->draft([...$data['header'], 'created_by' => $request->user()->id], $data['items'], $submit);

        return redirect()->to(Frontend::url('inventory.adjustments.show', $adjustment))->with('success', $submit
            ? "Penyesuaian {$adjustment->number} diajukan dan menunggu approval."
            : "Draft penyesuaian {$adjustment->number} disimpan.");
    }

    public function show(StockAdjustment $adjustment, StockAdjustmentService $service): View
    {
        $adjustment->load(['warehouse', 'creator', 'submitter', 'approver', 'rejecter', 'movement', 'items.variant.product.unit', 'items.location']);

        return view('inventory.adjustments.show', ['adjustment' => $adjustment, 'current' => Adjustments::currentBalances($adjustment, $service)]);
    }

    public function edit(StockAdjustment $adjustment): View|RedirectResponse
    {
        if (! $adjustment->isDraft()) {
            return redirect()->to(Frontend::url('inventory.adjustments.show', $adjustment))
                ->with('error', "{$adjustment->number} berstatus {$adjustment->statusLabel()} dan tidak bisa diubah.");
        }

        $adjustment->load('items');

        return view('inventory.adjustments.form', [
            ...Adjustments::formData($adjustment),
            'adjustment' => $adjustment,
            'lines' => Adjustments::lines($adjustment),
            'prefill' => ['warehouse' => $adjustment->warehouse_id, 'variant' => null],
        ]);
    }

    public function update(StockAdjustmentRequest $request, StockAdjustment $adjustment, StockAdjustmentService $service): RedirectResponse
    {
        $data = $request->payload();

        try {
            Activity::track($adjustment, fn () => $service->updateDraft($adjustment, $data['header'], $data['items']));
            if ($request->input('action') === 'submit') {
                $service->submit($adjustment, $request->user()->id);
            }
        } catch (ValidationException $e) {
            throw $e->redirectTo(Frontend::url('inventory.adjustments.show', $adjustment));
        }

        return redirect()->to(Frontend::url('inventory.adjustments.show', $adjustment))->with('success', $request->input('action') === 'submit'
            ? "Penyesuaian {$adjustment->number} diajukan dan menunggu approval."
            : "Draft penyesuaian {$adjustment->number} diperbarui.");
    }

    public function submit(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service): RedirectResponse
    {
        $this->attempt($adjustment, fn () => $service->submit($adjustment, $request->user()->id));

        return redirect()->to(Frontend::url('inventory.adjustments.show', $adjustment))->with('success', "Penyesuaian {$adjustment->number} diajukan dan menunggu approval.");
    }

    public function recall(StockAdjustment $adjustment, StockAdjustmentService $service): RedirectResponse
    {
        $this->attempt($adjustment, fn () => $service->recall($adjustment));

        return redirect()->to(Frontend::url('inventory.adjustments.show', $adjustment))->with('success', "Pengajuan {$adjustment->number} ditarik kembali ke draft.");
    }

    public function approve(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service): RedirectResponse
    {
        $this->attempt($adjustment, fn () => $service->approve($adjustment, $request->user()->id));
        $adjustment->refresh()->load('movement');

        return redirect()->to(Frontend::url('inventory.adjustments.show', $adjustment))
            ->with('success', "Penyesuaian {$adjustment->number} disetujui. Stok sudah diperbarui (mutasi {$adjustment->movement?->number}).");
    }

    public function reject(Request $request, StockAdjustment $adjustment, StockAdjustmentService $service): RedirectResponse
    {
        $data = $request->validate(
            ['rejection_reason' => ['required', 'string', 'max:500']],
            ['rejection_reason.required' => 'Isi alasan penolakan.'],
            ['rejection_reason' => 'alasan penolakan'],
        );

        $this->attempt($adjustment, fn () => $service->reject($adjustment, $request->user()->id, $data['rejection_reason']));

        return redirect()->to(Frontend::url('inventory.adjustments.show', $adjustment))->with('success', "Penyesuaian {$adjustment->number} ditolak. Stok tidak berubah.");
    }

    public function destroy(StockAdjustment $adjustment, StockAdjustmentService $service): RedirectResponse
    {
        if (! $adjustment->isDraft()) {
            return back()->with('error', "{$adjustment->number} berstatus {$adjustment->statusLabel()} sehingga tidak bisa dihapus.");
        }

        $this->attempt($adjustment, fn () => $service->deleteDraft($adjustment));

        return redirect()->to(Frontend::url('inventory.adjustments.index'))->with('success', "Draft {$adjustment->number} dihapus.");
    }

    /** Jalankan aksi status; pesan gagal (status berubah / stok kurang) kembali ke halaman detail. */
    private function attempt(StockAdjustment $adjustment, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            throw $e->redirectTo(Frontend::url('inventory.adjustments.show', $adjustment));
        }
    }
}
