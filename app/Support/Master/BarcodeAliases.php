<?php

namespace App\Support\Master;

use App\Models\BarcodeScanMiss;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Support\Barcodes;
use App\Support\Frontend;
use App\Support\SearchTerms;
use App\Support\XlsxExport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Barcode alias per varian dan barcode yang di-scan tapi tidak dikenali:
 * query, ekspor, dan aksi (tambah, hapus, selesaikan) yang dipakai halaman
 * Blade (Master\BarcodeController) maupun API Next.js (Api\Master\BarcodeController).
 */
class BarcodeAliases
{
    public const PER_PAGE = 50;

    /** Daftar alias, urut barcode; ?search mencari barcode, catatan, SKU, atau nama produk. */
    public static function query(Request $request): Builder
    {
        return ProductBarcode::query()
            ->with(['variant.product', 'creator'])
            ->tap(fn (Builder $query) => SearchTerms::apply($query, SearchTerms::fromRequest($request),
                fn (Builder $q, string $search, string $like) => $q
                    ->where('barcode', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereHas('variant', fn (Builder $v) => $v->where('sku', 'like', $like)
                        ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $like))),
                // Banyak kode sekaligus: cocok persis alias, SKU, barcode utama, atau nama produk.
                fn (Builder $q, array $terms) => $q
                    ->whereIn('barcode', $terms)
                    ->orWhereHas('variant', fn (Builder $v) => $v->whereIn('sku', $terms)->orWhereIn('barcode', $terms)
                        ->orWhereHas('product', fn (Builder $p) => $p->whereIn('name', $terms)))))
            ->orderBy('barcode');
    }

    public static function export(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('barcode-alias-'.now()->format('Ymd-His').'.xlsx',
            ['SKU', 'Produk / Varian', 'Barcode Utama', 'Barcode Alias', 'Catatan', 'Ditambahkan Oleh', 'Ditambahkan'],
            $query->lazy(500)->map(fn (ProductBarcode $alias) => [
                $alias->variant?->sku, $alias->variant?->fullName(), $alias->variant?->barcode, $alias->barcode,
                $alias->notes, $alias->creator?->name, $alias->created_at?->format('d/m/Y H:i'),
            ]));
    }

    /** Payload daftar alias untuk halaman Next.js. */
    public static function api(Request $request, LengthAwarePaginator $aliases): array
    {
        $user = $request->user();

        return [
            'filtered' => $request->filled('search'),
            'open_misses' => self::openMisses(),
            'rows' => collect($aliases->items())->map(fn (ProductBarcode $alias) => [
                'id' => $alias->id,
                'barcode' => $alias->barcode,
                'sku' => $alias->variant?->sku,
                'name' => $alias->variant?->fullName(),
                'primary_barcode' => $alias->variant?->barcode,
                'notes' => $alias->notes,
                'created_at' => $alias->created_at?->format('d/m/Y H:i'),
                'creator' => $alias->creator?->name,
            ])->all(),
            'can' => ['edit' => $user->can('products.edit')],
            'urls' => [
                'export' => route('master.barcodes.index', [...$request->except('page'), 'export' => 'xlsx']),
                'import' => route('master.barcodes.import'),
                'lookup' => route('master.barcodes.lookup'),
                'misses' => Frontend::url('master.barcodes.misses'),
            ],
        ];
    }

    public static function openMisses(): int
    {
        return BarcodeScanMiss::query()->open()->count();
    }

    /** Simpan alias baru; barcode tidak dikenali yang sama otomatis ditutup. Mengembalikan pesan sukses. */
    public static function store(Request $request): string
    {
        $data = self::validated($request);

        $variant = ProductVariant::findOrFail($data['product_variant_id']);
        DB::transaction(function () use ($data, $request, $variant) {
            ProductBarcode::create([...$data, 'created_by' => $request->user()->id]);
            BarcodeScanMiss::query()->open()->where('code', $data['barcode'])->get()
                ->each(fn (BarcodeScanMiss $miss) => self::closeMiss($miss, 'alias', "Ditambahkan sebagai alias {$variant->sku}", $request->user()->id));
        });

        return "Barcode {$data['barcode']} ditambahkan ke {$variant->sku}.";
    }

    public static function destroy(ProductBarcode $barcode): string
    {
        $barcode->load('variant');
        $barcode->delete();

        return "Barcode alias {$barcode->barcode} milik {$barcode->variant?->sku} dihapus.";
    }

    /** Barcode yang di-scan tapi tidak dikenali: ?status=open|resolved|all, ?context, ?search. */
    public static function missesQuery(Request $request): Builder
    {
        $status = self::status($request);
        $search = trim((string) $request->input('search'));

        return BarcodeScanMiss::query()
            ->with(['warehouse', 'user', 'resolver', 'order'])
            ->when($status === 'open', fn ($q) => $q->whereNull('resolved_at'))
            ->when($status === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->when($request->filled('context'), fn ($q) => $q->where('context', $request->input('context')))
            ->when($search !== '', fn ($q) => $q->where('code', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->orderByRaw('resolved_at IS NOT NULL')
            ->latest('last_seen_at')
            ->latest('id');
    }

    public static function status(Request $request): string
    {
        $status = (string) $request->input('status', 'open');

        return in_array($status, ['open', 'resolved', 'all'], true) ? $status : 'open';
    }

    public static function missesExport(Builder $query): BinaryFileResponse
    {
        return XlsxExport::download('barcode-tidak-dikenali-'.now()->format('Ymd-His').'.xlsx',
            ['Kode', 'Tempat Scan', 'Jumlah Scan', 'Terakhir Di-scan', 'Gudang', 'Pesanan', 'Di-scan Oleh', 'Status', 'Penyelesaian', 'Catatan', 'Diselesaikan Oleh'],
            $query->lazy(500)->map(fn (BarcodeScanMiss $miss) => [
                $miss->code, $miss->contextLabel(), $miss->scan_count, $miss->last_seen_at?->format('d/m/Y H:i'),
                $miss->warehouse?->code, $miss->order?->number, $miss->user?->name,
                $miss->resolved_at ? 'Selesai' : 'Terbuka', $miss->resolutionLabel(), $miss->resolution_note, $miss->resolver?->name,
            ]));
    }

    /** Payload daftar barcode tidak dikenali untuk halaman Next.js. */
    public static function missesApi(Request $request, LengthAwarePaginator $misses): array
    {
        $user = $request->user();
        $canSales = $user->can('sales.view');

        return [
            'status' => self::status($request),
            'filtered' => $request->hasAny(['search', 'context']) || self::status($request) !== 'open',
            'open_misses' => self::openMisses(),
            'options' => [
                'statuses' => [
                    ['value' => 'open', 'label' => 'Belum selesai'],
                    ['value' => 'resolved', 'label' => 'Sudah selesai'],
                    ['value' => 'all', 'label' => 'Semua'],
                ],
                'contexts' => collect(BarcodeScanMiss::CONTEXTS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
                'resolutions' => collect(BarcodeScanMiss::RESOLUTIONS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            ],
            'rows' => collect($misses->items())->map(fn (BarcodeScanMiss $miss) => [
                'id' => $miss->id,
                'code' => $miss->code,
                'context' => $miss->contextLabel(),
                'scan_count' => (int) $miss->scan_count,
                'last_seen_at' => $miss->last_seen_at?->format('d/m/Y H:i'),
                'user' => $miss->user?->name,
                'warehouse' => $miss->warehouse?->code,
                'order' => $miss->order ? ['number' => $miss->order->number, 'url' => $canSales ? Frontend::url('sales.orders.show', $miss->order) : null] : null,
                'resolved' => $miss->resolved_at !== null,
                'resolution' => $miss->resolved_at ? [
                    'label' => $miss->resolutionLabel(),
                    'by' => $miss->resolver?->name,
                    'at' => $miss->resolved_at->format('d/m/Y H:i'),
                    'note' => $miss->resolution_note,
                ] : null,
            ])->all(),
            'can' => ['edit' => $user->can('products.edit')],
            'urls' => [
                'export' => route('master.barcodes.misses', [...$request->except('page'), 'export' => 'xlsx']),
                'lookup' => route('master.barcodes.lookup'),
                'aliases' => Frontend::url('master.barcodes.index'),
            ],
        ];
    }

    /**
     * Selesaikan barcode tidak dikenali: jadikan alias sebuah varian, atau
     * tandai selesai (master data sudah dibetulkan / diabaikan) dengan catatan.
     *
     * @return array{type: string, message: string}
     */
    public static function resolve(Request $request, BarcodeScanMiss $miss): array
    {
        if ($miss->resolved_at) {
            return ['type' => 'error', 'message' => "Kode {$miss->code} sudah diselesaikan."];
        }

        $data = $request->validate([
            'resolution' => ['required', Rule::in(array_keys(BarcodeScanMiss::RESOLUTIONS))],
            'product_variant_id' => ['required_if:resolution,alias', 'nullable', 'integer', Rule::exists('product_variants', 'id')],
            'resolution_note' => ['nullable', 'string', 'max:255'],
        ], ['product_variant_id.required_if' => 'Pilih varian pemilik barcode ini.'], [
            'resolution' => 'penyelesaian', 'product_variant_id' => 'varian', 'resolution_note' => 'catatan',
        ]);

        DB::transaction(function () use ($request, $miss, $data) {
            if ($data['resolution'] === 'alias') {
                self::ensureFree($miss->code, 'resolution');
                ProductBarcode::create([
                    'product_variant_id' => (int) $data['product_variant_id'],
                    'barcode' => $miss->code,
                    'notes' => $data['resolution_note'] ?? 'Dari barcode tidak dikenali',
                    'created_by' => $request->user()->id,
                ]);
            }

            self::closeMiss($miss, $data['resolution'], $data['resolution_note'] ?? null, $request->user()->id);
        });

        $message = $data['resolution'] === 'alias'
            ? "Kode {$miss->code} dijadikan barcode alias ".ProductVariant::whereKey($data['product_variant_id'])->value('sku').'.'
            : "Kode {$miss->code} ditandai selesai.";

        return ['type' => 'success', 'message' => $message];
    }

    /**
     * @return array{product_variant_id: int, barcode: string, notes: ?string}
     */
    public static function validated(Request $request): array
    {
        $request->merge(['barcode' => trim((string) $request->input('barcode'))]);

        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            'barcode' => ['required', 'string', 'alpha_dash', 'max:50'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['product_variant_id' => 'varian', 'barcode' => 'barcode', 'notes' => 'catatan']);

        self::ensureFree($data['barcode'], 'barcode');

        return ['product_variant_id' => (int) $data['product_variant_id'], 'barcode' => $data['barcode'], 'notes' => $data['notes'] ?? null];
    }

    public static function ensureFree(string $code, string $field): void
    {
        if ($owner = Barcodes::takenBy($code)) {
            throw ValidationException::withMessages([$field => "Barcode {$code} sudah dipakai {$owner}."]);
        }
    }

    public static function closeMiss(BarcodeScanMiss $miss, string $resolution, ?string $note, int $userId): void
    {
        $miss->update([
            'resolved_at' => now(),
            'resolved_by' => $userId,
            'resolution' => $resolution,
            'resolution_note' => $note,
        ]);
    }
}
