<?php

namespace App\Http\Requests\Inventory;

use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi Permintaan Barang baru / ubah, dipakai controller Blade dan API. */
class StockRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Gudang peminta harus gudang yang bisa diakses pembuat; gudang pemasok boleh gudang mana pun yang aktif.
            'to_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
            'from_warehouse_id' => ['required', 'integer', 'different:to_warehouse_id', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'request_date' => ['required', 'date'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:request_date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.qty_requested' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'from_warehouse_id.different' => 'Gudang pemasok harus berbeda dari gudang peminta.',
            'needed_by.after_or_equal' => 'Tanggal dibutuhkan tidak boleh sebelum tanggal permintaan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'to_warehouse_id' => 'gudang peminta',
            'from_warehouse_id' => 'gudang pemasok',
            'request_date' => 'tanggal permintaan',
            'needed_by' => 'tanggal dibutuhkan',
            'reference' => 'referensi',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.qty_requested' => 'jumlah',
            'items.*.notes' => 'keterangan',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $keys = collect($this->input('items', []))->map(fn ($r) => (string) ($r['product_variant_id'] ?? ''));
            if ($keys->filter()->duplicates()->isNotEmpty()) {
                $validator->errors()->add('items', 'SKU yang sama ditulis lebih dari sekali; gabungkan jadi satu baris.');
            }
        }];
    }

    /**
     * @return array{header: array<string, mixed>, items: list<array<string, mixed>>}
     */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'header' => [
                'from_warehouse_id' => (int) $data['from_warehouse_id'],
                'to_warehouse_id' => (int) $data['to_warehouse_id'],
                'request_date' => $data['request_date'],
                'needed_by' => $data['needed_by'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => collect($data['items'])->map(fn ($row) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                'qty_requested' => (int) $row['qty_requested'],
                'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
            ])->values()->all(),
        ];
    }
}
