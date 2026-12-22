<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\DamagedStockLedger;
use App\Models\Warehouse;
use App\Support\Inventory\DamagedStocks;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Saldo stok rusak per gudang dan kartu stok rusaknya. Logika di App\Support\Inventory\DamagedStocks (dipakai juga API Next.js). */
class DamagedStockController extends Controller
{
    public function index(Request $request): View|BinaryFileResponse
    {
        $query = DamagedStocks::balanceQuery($request);

        if ($request->input('export') === 'xlsx') {
            return DamagedStocks::exportBalances($query);
        }

        return view('inventory.damaged.index', [
            'stocks' => $query->paginate(DamagedStocks::PER_PAGE)->withQueryString(),
            'summary' => DamagedStocks::summary($request),
            'drafts' => DamagedStocks::draftCount($request),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'actions' => DamagedStocks::allowedTypes($request->user()),
        ]);
    }

    public function ledger(Request $request): View|BinaryFileResponse
    {
        $query = DamagedStocks::ledgerQuery($request);

        if ($request->input('export') === 'xlsx') {
            return DamagedStocks::exportLedger($query);
        }

        return view('inventory.damaged.ledger', [
            'ledgers' => $query->paginate(DamagedStocks::PER_PAGE)->withQueryString(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'types' => DamagedStockLedger::types(),
        ]);
    }

    /**
     * Jenis dokumen yang boleh dibuat user ini.
     *
     * @return array<string, array<string, string>>
     */
    public static function allowedTypes(Request $request): array
    {
        return DamagedStocks::allowedTypes($request->user());
    }
}
