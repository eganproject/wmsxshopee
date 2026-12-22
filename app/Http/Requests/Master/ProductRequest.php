<?php

namespace App\Http\Requests\Master;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi form Produk beserta varian dan gambarnya, dipakai halaman Blade maupun API Next.js.
 * Produk tanpa varian disimpan sebagai satu varian default ber-SKU sama.
 */
class ProductRequest extends FormRequest
{
    /** Batas gambar per produk, mengikuti batas foto produk di Shopee. */
    public const MAX_IMAGES = 9;

    public function authorize(): bool
    {
        return true;
    }

    /** Produk yang diubah, atau produk baru (belum tersimpan) saat tambah. */
    public function product(): Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : new Product;
    }

    protected function prepareForValidation(): void
    {
        $sku = strtoupper(trim((string) $this->input('sku')));
        $variants = collect($this->input('variants', []))->values();

        if (! $this->boolean('has_variants')) {
            $variants = $variants->take(1)->map(fn ($row) => [...(array) $row, 'sku' => $sku, 'name' => null]);
        }

        $this->merge([
            'sku' => $sku,
            'variants' => $variants
                ->map(fn ($row) => [
                    ...(array) $row,
                    'sku' => strtoupper(trim((string) ($row['sku'] ?? ''))),
                    'barcode' => trim((string) ($row['barcode'] ?? '')) ?: null,
                ])
                ->all(),
        ]);
    }

    public function rules(): array
    {
        $product = $this->product();
        $hasVariants = $this->boolean('has_variants');

        // SKU & barcode varian unik secara global, kecuali milik produk ini sendiri
        // (varian bisa ditukar urutan/diganti dalam satu kali simpan).
        $notThisProduct = fn ($column) => Rule::unique('product_variants', $column)
            ->where(fn ($q) => $q->where('product_id', '!=', $product->id ?? 0));

        return [
            'sku' => ['required', 'string', 'alpha_dash', 'max:50', Rule::unique('products')->ignore($product->exists ? $product : null)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:100'],
            'unit_id' => ['required', Rule::exists('units', 'id')],
            'has_variants' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],

            'variants' => ['required', 'array', 'min:1', 'max:100'],
            'variants.*.id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')->where('product_id', $product->id ?? 0)],
            'variants.*.sku' => ['required', 'string', 'alpha_dash', 'max:50', 'distinct', $notThisProduct('sku'), Rule::unique('bundles', 'sku'), Rule::unique('product_barcodes', 'barcode')],
            'variants.*.name' => [$hasVariants ? 'required' : 'nullable', 'string', 'max:100', 'distinct'],
            'variants.*.barcode' => ['nullable', 'string', 'alpha_dash', 'max:50', 'distinct', $notThisProduct('barcode'), Rule::unique('bundles', 'barcode'), Rule::unique('product_barcodes', 'barcode')],
            'variants.*.weight_gram' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.length_cm' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'variants.*.width_cm' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'variants.*.height_cm' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'variants.*.min_stock' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.pcs_per_carton' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'variants.*.is_active' => ['nullable', 'boolean'],

            'images' => ['array'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_images' => ['array'],
            'remove_images.*' => ['integer'],
            'primary_image' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'variants.required' => 'Isi minimal satu varian.',
            'variants.*.sku.distinct' => 'SKU varian tidak boleh duplikat.',
            'variants.*.sku.unique' => 'SKU varian :input sudah dipakai produk, paket atau barcode alias lain.',
            'variants.*.name.distinct' => 'Nama varian tidak boleh duplikat.',
            'variants.*.barcode.distinct' => 'Barcode tidak boleh duplikat.',
            'variants.*.barcode.unique' => 'Barcode :input sudah dipakai produk, paket atau barcode alias lain.',
            'images.*.max' => 'Ukuran gambar maksimal 2 MB.',
        ];
    }

    public function attributes(): array
    {
        return [
            'sku' => 'SKU induk',
            'name' => 'nama produk',
            'category' => 'kategori',
            'brand' => 'merek',
            'unit_id' => 'satuan',
            'description' => 'deskripsi',
            'notes' => 'catatan',
            'variants.*.sku' => 'SKU varian',
            'variants.*.name' => 'nama varian',
            'variants.*.barcode' => 'barcode',
            'variants.*.weight_gram' => 'berat',
            'variants.*.length_cm' => 'panjang',
            'variants.*.width_cm' => 'lebar',
            'variants.*.height_cm' => 'tinggi',
            'variants.*.min_stock' => 'stok minimum',
            'variants.*.pcs_per_carton' => 'isi per koli',
            'images.*' => 'gambar',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $product = $this->product();

                // Varian yang sudah punya riwayat stok atau jadi isi paket tidak boleh dibuang dari produk.
                if ($product->exists && ! $validator->errors()->has('variants')) {
                    $keepIds = collect($this->input('variants', []))->pluck('id')->filter()->map(fn ($id) => (int) $id);
                    $locked = $product->variants()->whereNotIn('id', $keepIds)->whereHas('ledgers')->pluck('sku');

                    if ($locked->isNotEmpty()) {
                        $validator->errors()->add('variants', 'Varian '.$locked->join(', ').' sudah punya riwayat stok sehingga tidak bisa dihapus. Nonaktifkan saja.');
                    } else {
                        $bundled = $product->variants()->whereNotIn('id', $keepIds)->whereHas('bundleItems')->pluck('sku');

                        if ($bundled->isNotEmpty()) {
                            $validator->errors()->add('variants', 'Varian '.$bundled->join(', ').' masih menjadi isi produk paket. Keluarkan dari paket dulu atau nonaktifkan saja.');
                        }
                    }
                }

                $removeIds = collect($this->input('remove_images', []))->map(fn ($id) => (int) $id)->all();
                $remaining = $product->exists ? $product->images()->whereNotIn('id', $removeIds)->count() : 0;

                if ($remaining + count($this->file('images', [])) > self::MAX_IMAGES) {
                    $validator->errors()->add('images', 'Maksimal '.self::MAX_IMAGES.' gambar per produk.');
                }
            },
        ];
    }

    /**
     * @return array{product: array<string, mixed>, variants: array<int, array<string, mixed>>, remove_images: array<int, int>, primary_image: ?string}
     */
    public function payload(): array
    {
        $data = $this->validated();
        $hasVariants = $this->boolean('has_variants');

        return [
            'product' => [
                ...collect($data)->only(['sku', 'name', 'category', 'brand', 'unit_id', 'description', 'notes'])->all(),
                'has_variants' => $hasVariants,
                'is_active' => $data['is_active'] ?? false,
            ],
            'variants' => collect($data['variants'])
                ->map(fn ($row) => [
                    'id' => $row['id'] ?? null,
                    'sku' => $row['sku'],
                    'name' => $row['name'] ?? null,
                    'barcode' => $row['barcode'] ?? null,
                    'weight_gram' => $row['weight_gram'] ?? null,
                    'length_cm' => $row['length_cm'] ?? null,
                    'width_cm' => $row['width_cm'] ?? null,
                    'height_cm' => $row['height_cm'] ?? null,
                    'min_stock' => $row['min_stock'] ?? null,
                    'pcs_per_carton' => $row['pcs_per_carton'] ?? null,
                    // Varian produk tanpa varian selalu aktif; status ikut produk.
                    'is_active' => $hasVariants ? (bool) ($row['is_active'] ?? false) : true,
                ])
                ->all(),
            'remove_images' => collect($data['remove_images'] ?? [])->map(fn ($id) => (int) $id)->all(),
            'primary_image' => $data['primary_image'] ?? null,
        ];
    }
}
