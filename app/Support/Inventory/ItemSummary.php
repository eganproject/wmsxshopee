<?php

namespace App\Support\Inventory;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan barang per dokumen untuk kolom "Barang" di daftar (Transfer, Permintaan Barang,
 * Penerimaan): SKU digabung per varian dengan jumlahnya, urut jumlah terbesar, dibatasi agar
 * baris daftar tetap ringan. Satu query untuk semua dokumen di halaman itu.
 */
class ItemSummary
{
    public const LIMIT = 12;

    /**
     * @param  iterable<int>  $documentIds
     * @param  string  $qty  Ekspresi SQL jumlah per baris, mis. `qty` atau `qty_received + qty_damaged`.
     * @return array<int, array{items: list<array{sku: string, name: string, qty: int}>, count: int, more: int}>
     */
    public static function for(iterable $documentIds, string $table, string $foreignKey, string $qty = 'qty'): array
    {
        $ids = collect($documentIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $rows = DB::table($table)
            ->join('product_variants', 'product_variants.id', '=', "{$table}.product_variant_id")
            ->leftJoin('products', 'products.id', '=', 'product_variants.product_id')
            ->whereIn("{$table}.{$foreignKey}", $ids)
            ->groupBy("{$table}.{$foreignKey}", 'product_variants.id', 'product_variants.sku', 'product_variants.name', 'products.name')
            ->selectRaw("{$table}.{$foreignKey} as document_id, product_variants.sku, product_variants.name as variant_name, products.name as product_name, SUM({$qty}) as total")
            ->get()
            ->groupBy('document_id');

        return $ids->mapWithKeys(function (int $id) use ($rows) {
            /** @var Collection $items */
            $items = ($rows[$id] ?? collect())->sortBy([['total', 'desc'], ['sku', 'asc']])->values();

            return [$id => [
                'items' => $items->take(self::LIMIT)->map(fn ($row) => [
                    'sku' => $row->sku,
                    'name' => trim(($row->product_name ?? '').' · '.($row->variant_name ?? ''), ' ·'),
                    'qty' => (int) $row->total,
                ])->all(),
                'count' => $items->count(),
                'more' => max(0, $items->count() - self::LIMIT),
            ]];
        })->all();
    }
}
