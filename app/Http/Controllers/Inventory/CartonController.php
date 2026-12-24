<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Carton;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Services\CartonImporter;
use App\Services\StockService;
use App\Support\Frontend;
use App\Support\Inventory\Cartons;
use App\Support\SpreadsheetImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Koli berlabel di web: halaman QR koli (/k/KODE), daftar, detail dengan aksi
 * ambil sebagian / pindah rak, dan impor koli dari sistem lama. Bila frontend
 * Next.js aktif, halaman daftar & detail dialihkan ke sana.
 */
class CartonController extends Controller
{
    /** Tujuan QR label koli: ke halaman Next.js bila aktif, selain itu halaman Blade. */
    public function qr(Request $request, string $code): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('cartons.qr', ['code' => $code])) {
            return redirect($next);
        }

        return $this->show($request, $this->find($code));
    }

    public function index(Request $request): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('inventory.cartons.index', $request->query())) {
            return redirect($next);
        }

        return view('inventory.cartons.index', [
            'cartons' => Cartons::query($request)->paginate(Cartons::PER_PAGE)->withQueryString(),
            'summary' => Cartons::summary($request->filled('warehouse') ? $request->integer('warehouse') : null),
            'options' => Cartons::filterOptions(),
        ]);
    }

    public function show(Request $request, Carton $carton): View|RedirectResponse
    {
        if ($next = Frontend::pathFor('cartons.qr', ['code' => $carton->code])) {
            return redirect($next);
        }

        return view('inventory.cartons.show', ['data' => Cartons::detail($carton, $request->user())]);
    }

    public function take(Request $request, Carton $carton): RedirectResponse
    {
        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['qty' => 'jumlah diambil', 'notes' => 'catatan']);

        Cartons::take($carton, (int) $data['qty'], $data['notes'] ?? null, $request->user()->id);

        return redirect()->route('inventory.cartons.show', $carton)->with('success', "{$data['qty']} pcs diambil dari koli {$carton->code}. Isi sekarang {$carton->fresh()->qty_current} pcs.");
    }

    public function move(Request $request, Carton $carton, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'to_location_id' => ['required', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $carton->warehouse_id)],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['to_location_id.exists' => 'Rak tujuan harus rak di gudang koli ini.'], ['to_location_id' => 'rak tujuan', 'notes' => 'catatan']);

        $to = WarehouseLocation::withoutGlobalScope('warehouse_access')->findOrFail($data['to_location_id']);
        $movement = Cartons::move($carton, $to, $request->user()->id, $stock, $data['notes'] ?? null);

        return redirect()->route('inventory.cartons.show', $carton)->with('success', "Koli {$carton->code} dipindah ke {$to->code} (Transfer Lokasi {$movement->number}).");
    }

    public function import(Request $request): View
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('code')->get();

        return view('inventory.cartons.import', [
            'warehouses' => $warehouses,
            'warehouse' => $warehouses->firstWhere('id', $request->integer('warehouse')) ?? $warehouses->first(),
            'header' => CartonImporter::HEADER,
            'samples' => CartonImporter::SAMPLES,
        ]);
    }

    public function template(string $format): BinaryFileResponse|StreamedResponse
    {
        return SpreadsheetImport::template($format, 'template-koli-lama', CartonImporter::HEADER, CartonImporter::SAMPLES);
    }

    public function storeImport(Request $request, CartonImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], [], ['warehouse_id' => 'gudang', 'file' => 'file']);

        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        $file = $request->file('file');
        $analysis = $importer->analyze($file->getRealPath(), SpreadsheetImport::extension($file), $warehouse);
        CartonImporter::failIfErrors($analysis);

        $count = $importer->apply($analysis['rows'], $warehouse, $request->user()->id);

        return redirect()->route('inventory.cartons.import', ['warehouse' => $warehouse->id])
            ->with('import_result', ['count' => $count, 'warehouse' => $warehouse->code, 'list_url' => Frontend::url('inventory.cartons.index', ['warehouse' => $warehouse->id, 'status' => 'active'])]);
    }

    private function find(string $code): Carton
    {
        $carton = Carton::findByCode($code);
        abort_unless($carton, 404);
        // Akses gudang: koli gudang lain tetap 404 seperti route model binding.
        abort_unless(Carton::whereKey($carton->id)->exists(), 404);

        return $carton;
    }
}
