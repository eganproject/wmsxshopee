<?php

namespace App\Services;

use App\Models\Carton;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Support\Inventory\Cartons;
use App\Support\SpreadsheetImport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Impor koli dari sistem lama (sekali saat pindah): kode QR lama dipakai apa adanya
 * supaya label yang sudah menempel di koli tetap bisa discan. Stok TIDAK diubah
 * (stok awal diimpor lewat Impor Stok Awal); impor ini hanya mendaftarkan koli,
 * isinya, dan rak tempatnya.
 */
class CartonImporter
{
    public const MAX_ROWS = 3000;

    public const ALIASES = [
        'kode' => ['kode', 'kode koli', 'code', 'carton', 'koli', 'qr'],
        'sku' => ['sku', 'kode sku', 'barcode'],
        'isi' => ['isi', 'qty', 'jumlah', 'isi koli', 'pcs'],
        'rak' => ['rak', 'bin', 'lokasi', 'kode rak', 'lokasi bin', 'location'],
        'catatan' => ['catatan', 'keterangan', 'notes'],
    ];

    public const HEADER = ['Kode', 'SKU', 'Isi', 'Rak', 'Catatan'];

    public const SAMPLES = [
        ['WMS-000123', 'KAOS-M', 24, 'A01-01-01', 'dari sistem lama'],
        ['WMS-000124', 'KAOS-M', 18, 'A01-01-01', ''],
        ['WMS-000125', 'KAOS-L', 24, '', 'belum naik rak'],
    ];

    /**
     * Baca & periksa file. Mengembalikan baris siap simpan dan daftar kesalahan per baris;
     * bila ada kesalahan, tidak ada yang disimpan.
     *
     * @return array{rows: list<array<string, mixed>>, errors: list<string>}
     */
    public function analyze(string $path, string $extension, Warehouse $warehouse): array
    {
        $records = SpreadsheetImport::records($path, $extension, self::ALIASES, ['kode', 'sku', 'isi'], self::MAX_ROWS, 'File tidak berisi koli.');

        $variants = ProductVariant::query()->where('is_active', true)->get(['id', 'sku', 'barcode'])
            ->keyBy(fn ($v) => mb_strtolower($v->sku));
        $byBarcode = ProductVariant::query()->where('is_active', true)->whereNotNull('barcode')->get(['id', 'barcode'])->keyBy(fn ($v) => mb_strtolower($v->barcode));
        $locations = WarehouseLocation::query()->where('warehouse_id', $warehouse->id)->where('is_active', true)->get(['id', 'code'])->keyBy(fn ($l) => mb_strtolower($l->code));

        $codes = $records->map(fn ($r) => mb_strtolower(trim((string) $r['kode'])))->filter()->values();
        $existing = Carton::withoutGlobalScope('warehouse_access')
            ->whereIn(DB::raw('LOWER(code)'), $codes->unique()->all())
            ->pluck('code')->map(fn ($c) => mb_strtolower($c))->flip();

        $rows = [];
        $errors = [];
        $seen = [];

        foreach ($records as $record) {
            $line = "Baris {$record['line']}";
            $code = trim((string) $record['kode']);
            $sku = trim((string) $record['sku']);
            $qty = SpreadsheetImport::number($record['isi']);
            $bin = trim((string) ($record['rak'] ?? ''));

            if (! preg_match(Cartons::CODE_PATTERN, $code)) {
                $errors[] = "{$line}: kode koli \"{$code}\" tidak valid (huruf, angka, titik, strip, garis bawah; 3-60 karakter).";

                continue;
            }
            $key = mb_strtolower($code);
            if (isset($seen[$key])) {
                $errors[] = "{$line}: kode koli {$code} muncul dua kali di file.";

                continue;
            }
            $seen[$key] = true;
            if (isset($existing[$key])) {
                $errors[] = "{$line}: kode koli {$code} sudah terdaftar di Optima.";

                continue;
            }

            $variant = $variants[mb_strtolower($sku)] ?? $byBarcode[mb_strtolower($sku)] ?? null;
            if (! $variant) {
                $errors[] = "{$line}: SKU \"{$sku}\" tidak ditemukan atau nonaktif.";

                continue;
            }
            if (! is_numeric($qty) || (float) $qty != (int) $qty || (int) $qty < 1 || (int) $qty > 100000) {
                $errors[] = "{$line}: isi koli \"{$record['isi']}\" harus angka bulat 1-100000.";

                continue;
            }
            $location = null;
            if ($bin !== '') {
                $location = $locations[mb_strtolower($bin)] ?? null;
                if (! $location) {
                    $errors[] = "{$line}: rak \"{$bin}\" tidak ada / nonaktif di gudang {$warehouse->code}.";

                    continue;
                }
            }

            $rows[] = [
                'code' => $code,
                'product_variant_id' => $variant->id,
                'sku' => $variant->sku,
                'warehouse_location_id' => $location?->id,
                'bin' => $location?->code,
                'qty' => (int) $qty,
                'notes' => mb_substr(trim((string) ($record['catatan'] ?? '')), 0, 255) ?: null,
            ];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Simpan koli hasil analisis (semua atau tidak sama sekali).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function apply(array $rows, Warehouse $warehouse, int $userId): int
    {
        return DB::transaction(function () use ($rows, $warehouse, $userId) {
            foreach ($rows as $row) {
                $carton = Carton::create([
                    'code' => $row['code'],
                    'warehouse_id' => $warehouse->id,
                    'product_variant_id' => $row['product_variant_id'],
                    'warehouse_location_id' => $row['warehouse_location_id'],
                    'qty_initial' => $row['qty'],
                    'qty_current' => $row['qty'],
                    'status' => 'stored',
                    'source' => 'import',
                    'reference' => 'Impor '.now()->format('d/m/Y'),
                    'received_at' => now(),
                    'created_by' => $userId,
                    'notes' => $row['notes'],
                ]);
                Cartons::event($carton, 'imported', $row['qty'], null, $row['warehouse_location_id'], null, 'Diimpor dari sistem lama', $userId);
            }

            return count($rows);
        });
    }

    /** @return Collection<int, array<string, mixed>> */
    public static function preview(array $rows, int $limit = 50): Collection
    {
        return collect($rows)->take($limit)->values();
    }

    /** @throws ValidationException */
    public static function failIfErrors(array $analysis): void
    {
        if ($analysis['errors']) {
            throw ValidationException::withMessages(['file' => array_slice($analysis['errors'], 0, 30)]);
        }
    }
}
