<?php

namespace App\Support\Inventory;

use App\Models\ProductVariant;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Support\Barcodes;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kartu stok satu varian: saldo awal, setiap mutasi dan saldo berjalan.
 * Dipakai halaman Blade (Inventory\StockCardController) dan API Next.js.
 */
class StockCard
{
    public const PER_PAGE = 100;

    public readonly CarbonInterface $from;

    public readonly CarbonInterface $to;

    public readonly ?ProductVariant $variant;

    /** Kode yang di-scan tapi tidak dikenali (untuk pesan "tidak ditemukan"). */
    public readonly ?string $missingCode;

    public readonly int $opening;

    /** Saldo awal halaman ini (saldo akhir halaman sebelumnya). */
    public readonly int $carried;

    public readonly int $totalIn;

    public readonly int $totalOut;

    /** @var LengthAwarePaginator<int, StockLedger>|null */
    public readonly ?LengthAwarePaginator $rows;

    public function __construct(private Request $request)
    {
        $this->from = $request->date('from') ?? now()->startOfMonth();
        $this->to = $request->date('to') ?? now();

        $variant = null;
        $missing = null;
        if ($request->filled('variant')) {
            $variant = ProductVariant::with('product.unit')->find($request->integer('variant'));
        } elseif ($request->filled('code')) {
            // Bisa langsung scan SKU varian, barcode atau barcode alias.
            $code = strtoupper(trim($request->string('code')->toString()));
            $variant = ProductVariant::findByCode($code)?->load('product.unit');
            if (! $variant) {
                Barcodes::recordMiss($code, 'stock', $request->user()->id);
                $missing = $request->string('code')->toString();
            }
        }
        $this->variant = $variant;
        $this->missingCode = $missing;

        if (! $variant) {
            [$this->opening, $this->carried, $this->totalIn, $this->totalOut, $this->rows] = [0, 0, 0, 0, null];

            return;
        }

        // qty_in/qty_out unsigned: di MySQL selisih per baris yang minus ditolak, jadi jumlahkan dulu.
        $this->opening = (int) $this->scope()->whereDate('movement_date', '<', $this->from)->value(DB::raw('COALESCE(SUM(qty_in), 0) - COALESCE(SUM(qty_out), 0)'));

        $totals = $this->inPeriod()->selectRaw('COALESCE(SUM(qty_in), 0) AS qty_in, COALESCE(SUM(qty_out), 0) AS qty_out')->first();
        $this->totalIn = (int) $totals->qty_in;
        $this->totalOut = (int) $totals->qty_out;

        $rows = $this->inPeriod()
            ->with(['movement', 'location', 'warehouse'])
            ->orderBy('movement_date')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Saldo berjalan di halaman 2 dst. dimulai dari saldo akhir halaman sebelumnya.
        $before = ($rows->currentPage() - 1) * $rows->perPage();
        $carried = $this->opening;
        if ($before > 0) {
            $earlier = DB::query()->fromSub(
                $this->inPeriod()->orderBy('movement_date')->orderBy('id')->limit($before)->select(['qty_in', 'qty_out']),
                'earlier',
            )->selectRaw('COALESCE(SUM(qty_in), 0) AS qty_in, COALESCE(SUM(qty_out), 0) AS qty_out')->first();
            $carried += (int) $earlier->qty_in - (int) $earlier->qty_out;
        }
        $this->carried = $carried;

        $balance = $carried;
        $rows->getCollection()->each(function (StockLedger $row) use (&$balance) {
            $balance += $row->qty_in - $row->qty_out;
            $row->setAttribute('balance', $balance);
        });
        $this->rows = $rows;
    }

    public function closing(): int
    {
        return $this->opening + $this->totalIn - $this->totalOut;
    }

    /** @return Collection<int, Warehouse> */
    public function warehouses(): Collection
    {
        return Warehouse::orderBy('code')->get();
    }

    /** Bin di gudang terpilih (atau semua) untuk pilihan filter lokasi. */
    public function locations(): Collection
    {
        return WarehouseLocation::query()
            ->when($this->request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $this->request->integer('warehouse')))
            ->orderBy('code')
            ->get();
    }

    private function scope(): Builder
    {
        return StockLedger::query()
            ->where('product_variant_id', $this->variant->id)
            ->when($this->request->filled('warehouse'), fn ($query) => $query->where('warehouse_id', $this->request->integer('warehouse')))
            ->when($this->request->input('location') === 'none', fn ($query) => $query->whereNull('warehouse_location_id'))
            ->when($this->request->filled('location') && $this->request->input('location') !== 'none', fn ($query) => $query->where('warehouse_location_id', $this->request->integer('location')));
    }

    private function inPeriod(): Builder
    {
        return $this->scope()
            ->whereDate('movement_date', '>=', $this->from)
            ->whereDate('movement_date', '<=', $this->to);
    }
}
