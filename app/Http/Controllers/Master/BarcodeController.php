<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\BarcodeScanMiss;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Support\Barcodes;
use App\Support\Master\BarcodeAliases;
use App\Support\SkuTargets;
use App\Support\SpreadsheetImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Barcode alias per varian (satu SKU bisa punya banyak barcode) dan daftar
 * barcode yang di-scan tapi tidak dikenali, yang bisa dijadikan alias atau
 * ditandai selesai.
 */
class BarcodeController extends Controller
{
    private const IMPORT_COLUMNS = [
        'sku' => 'Wajib. SKU varian pemilik barcode.',
        'barcode' => 'Wajib. Barcode tambahan: huruf, angka, - dan _ (maks. 50), belum dipakai barang lain.',
        'catatan' => 'Opsional, cth. "barcode supplier lama".',
    ];

    private const IMPORT_ALIASES = [
        'sku' => ['sku_varian', 'kode_barang'],
        'barcode' => ['barcode_alias', 'alias', 'ean'],
        'catatan' => ['keterangan', 'notes', 'catatan_barcode'],
    ];

    public function index(Request $request): View|BinaryFileResponse
    {
        $query = BarcodeAliases::query($request);

        if ($request->input('export') === 'xlsx') {
            return BarcodeAliases::export($query);
        }

        return view('master.barcodes.index', [
            'aliases' => $query->paginate(BarcodeAliases::PER_PAGE)->withQueryString(),
            'openMisses' => BarcodeAliases::openMisses(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return back()->with('success', BarcodeAliases::store($request));
    }

    public function destroy(ProductBarcode $barcode): RedirectResponse
    {
        return back()->with('success', BarcodeAliases::destroy($barcode));
    }

    /** Pilihan varian untuk form (Tom Select AJAX): SKU, barcode, alias atau nama. */
    public function lookup(Request $request): JsonResponse
    {
        return response()->json(SkuTargets::variants($request->string('q')->toString()));
    }

    /** Barcode yang di-scan tapi tidak dikenali. */
    public function misses(Request $request): View|BinaryFileResponse
    {
        $query = BarcodeAliases::missesQuery($request);

        if ($request->input('export') === 'xlsx') {
            return BarcodeAliases::missesExport($query);
        }

        return view('master.barcodes.misses', [
            'misses' => $query->paginate(BarcodeAliases::PER_PAGE)->withQueryString(),
            'status' => BarcodeAliases::status($request),
            'openMisses' => BarcodeAliases::openMisses(),
        ]);
    }

    /** Selesaikan barcode tidak dikenali: jadikan alias sebuah varian, atau tandai selesai. */
    public function resolve(Request $request, BarcodeScanMiss $miss): RedirectResponse
    {
        $result = BarcodeAliases::resolve($request, $miss);

        return back()->with($result['type'], $result['message']);
    }

    public function importCreate(): View
    {
        return view('imports.page', [
            'title' => 'Impor Barcode Alias',
            'description' => 'Tambah banyak barcode alias sekaligus dari Excel/CSV. Satu baris = satu barcode tambahan untuk satu SKU.',
            'back' => route('master.barcodes.index'),
            'backLabel' => 'Barcode',
            'action' => route('master.barcodes.import.store'),
            'template' => fn ($format) => route('master.barcodes.import.template', $format),
            'columns' => self::IMPORT_COLUMNS,
            'note' => 'Baris pertama harus judul kolom; urutan kolom bebas. Satu SKU boleh punya banyak baris. Bila ada baris yang salah, tidak ada yang disimpan.',
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['file.mimes' => 'File harus .xlsx atau .csv.'], ['file' => 'file']);

        $file = $request->file('file');
        $records = SpreadsheetImport::records($file->getRealPath(), SpreadsheetImport::extension($file), self::IMPORT_ALIASES, ['sku', 'barcode'], SpreadsheetImport::MAX_ROWS, 'File tidak berisi baris barcode.');

        $skus = $records->pluck('sku')->map(fn ($v) => SpreadsheetImport::text($v))->filter()->unique();
        $variants = ProductVariant::whereIn('sku', $skus)->get(['id', 'sku'])->keyBy(fn ($v) => mb_strtoupper($v->sku));
        $errors = [];
        $seen = [];
        $rows = [];

        foreach ($records as $record) {
            $line = $record['line'];
            $sku = SpreadsheetImport::text($record['sku']);
            $barcode = SpreadsheetImport::text($record['barcode']);
            $variant = $sku ? $variants[mb_strtoupper($sku)] ?? null : null;

            if (! $sku || ! $barcode) {
                $errors[] = "Baris {$line}: sku dan barcode wajib diisi.";
            } elseif (! $variant) {
                $errors[] = "Baris {$line}: SKU {$sku} tidak ada di master produk.";
            } elseif (! preg_match('/^[A-Za-z0-9_-]+$/', $barcode) || mb_strlen($barcode) > 50) {
                $errors[] = "Baris {$line}: barcode {$barcode} hanya boleh huruf, angka, - dan _ (maks. 50 karakter).";
            } elseif (isset($seen[mb_strtoupper($barcode)])) {
                $errors[] = "Baris {$line}: barcode {$barcode} dobel dengan baris {$seen[mb_strtoupper($barcode)]}.";
            } elseif ($owner = Barcodes::takenBy($barcode)) {
                $errors[] = "Baris {$line}: barcode {$barcode} sudah dipakai {$owner}.";
            } else {
                $seen[mb_strtoupper($barcode)] = $line;
                $rows[] = ['product_variant_id' => $variant->id, 'barcode' => $barcode, 'notes' => SpreadsheetImport::text($record['catatan']), 'sku' => $variant->sku];
            }

            if (count($errors) >= 50) {
                break;
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['rows' => $errors]);
        }

        DB::transaction(function () use ($rows, $request) {
            foreach ($rows as $row) {
                ProductBarcode::create([...collect($row)->except('sku')->all(), 'created_by' => $request->user()->id]);
                BarcodeScanMiss::query()->open()->where('code', $row['barcode'])->get()
                    ->each(fn (BarcodeScanMiss $miss) => BarcodeAliases::closeMiss($miss, 'alias', "Diimpor sebagai alias {$row['sku']}", $request->user()->id));
            }
        });

        return redirect()->route('master.barcodes.import')
            ->with('import_summary', [
                ['label' => 'Barcode alias baru', 'value' => count($rows), 'items' => collect($rows)->map(fn ($r) => "{$r['barcode']} → {$r['sku']}")->all(), 'tone' => 'success'],
            ])
            ->with('success', count($rows).' barcode alias berhasil diimpor.');
    }

    public function template(string $format): BinaryFileResponse|StreamedResponse
    {
        return SpreadsheetImport::template($format, 'template-impor-barcode-alias', array_keys(self::IMPORT_COLUMNS), [
            ['KAOS-M', '8991234567890', 'Barcode supplier lama'],
            ['KAOS-M', 'KM-001', ''],
            ['TUMBLER', '8999876543210', ''],
        ]);
    }
}
