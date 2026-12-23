<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\ShipmentHandover;
use App\Services\FulfillmentScan;
use App\Support\Sales\Handovers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Serah terima paket ke ekspedisi (Blade): cukup scan resi / no. pesanan. Tiap scan langsung
 * mengirim pesanan dan otomatis masuk manifest harian per gudang & kurir. Logika di App\Support\Sales\Handovers.
 */
class HandoverController extends Controller
{
    public function index(Request $request): View
    {
        return view('sales.handovers.index', [
            'handovers' => Handovers::paginate($request),
            'ready' => Handovers::ready(),
            'recent' => Handovers::recent(),
            'todayCount' => Handovers::todayCount(),
        ]);
    }

    public function scan(Request $request, FulfillmentScan $scan): RedirectResponse
    {
        [$type, $message] = Handovers::scan($request, $scan);

        // Umpan balik tampil di bawah kolom scan, bukan toast, supaya tidak menumpuk saat scan beruntun.
        return back()->with($type === 'success' ? 'scan_ok' : 'scan_error', $message);
    }

    public function show(ShipmentHandover $handover): View
    {
        $handover->load(['warehouse', 'courier', 'creator', 'orders.courier']);

        return view('sales.handovers.show', ['handover' => $handover]);
    }

    public function manifest(ShipmentHandover $handover): View
    {
        $handover->load(['warehouse', 'courier', 'creator', 'orders.courier', 'orders.items']);

        return view('sales.handovers.manifest', ['handover' => $handover]);
    }
}
