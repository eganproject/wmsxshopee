<?php

namespace App\Http\Requests\Master;

use App\Models\Bundle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form Produk Paket beserta isinya, dipakai halaman Blade maupun API Next.js. */
class BundleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => strtoupper(trim((string) $this->input('sku'))),
            'barcode' => trim((string) $this->input('barcode')) ?: null,
            'items' => collect($this->input('items', []))->filter(fn ($row) => filled($row['product_variant_id'] ?? null) || filled($row['qty'] ?? null))->values()->all(),
        ]);
    }

    public function rules(): array
    {
        $bundle = $this->route('bundle');
        $bundle = $bundle instanceof Bundle ? $bundle : null;

        return [
            'sku' => ['required', 'string', 'alpha_dash', 'max:50', Rule::unique('bundles')->ignore($bundle), Rule::unique('product_variants', 'sku'), Rule::unique('product_barcodes', 'barcode')],
            'name' => ['required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'alpha_dash', 'max:50', Rule::unique('bundles')->ignore($bundle), Rule::unique('product_variants', 'barcode'), Rule::unique('product_barcodes', 'barcode')],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_variant_id' => ['required', 'integer', 'distinct', Rule::exists('product_variants', 'id')],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.unique' => 'SKU :input sudah dipakai paket, varian produk atau barcode alias lain.',
            'barcode.unique' => 'Barcode :input sudah dipakai paket, varian produk atau barcode alias lain.',
            'items.required' => 'Isi paket minimal satu barang.',
            'items.*.product_variant_id.distinct' => 'Barang yang sama tidak boleh dimasukkan dua kali; tambahkan jumlahnya saja.',
        ];
    }

    public function attributes(): array
    {
        return [
            'sku' => 'SKU paket',
            'name' => 'nama paket',
            'barcode' => 'barcode',
            'price' => 'harga jual',
            'description' => 'deskripsi',
            'items.*.product_variant_id' => 'barang',
            'items.*.qty' => 'jumlah',
        ];
    }

    /** @return array{bundle: array<string, mixed>, items: array<int, array{product_variant_id: int, qty: int, sort_order: int}>} */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'bundle' => [
                'sku' => $data['sku'],
                'name' => trim($data['name']),
                'barcode' => $data['barcode'] ?? null,
                'price' => $data['price'] ?? 0,
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? false,
            ],
            'items' => collect($data['items'])->values()->map(fn ($row, $index) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                'qty' => (int) $row['qty'],
                'sort_order' => $index,
            ])->all(),
        ];
    }
}
