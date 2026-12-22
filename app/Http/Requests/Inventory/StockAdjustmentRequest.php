<?php

namespace App\Http\Requests\Inventory;

use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi header + baris Penyesuaian Stok, dipakai controller Blade dan API. */
class StockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $location = Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $this->integer('warehouse_id'));

        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
            'adjustment_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', Rule::in(array_keys(StockAdjustment::REASONS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000', 'required_if:reason,other'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            // Penyesuaian minus boleh di lokasi nonaktif (mengosongkan); yang plus dicek di after().
            'items.*.warehouse_location_id' => ['nullable', 'integer', $location],
            'items.*.qty' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'adjustment_date.before_or_equal' => 'Tanggal penyesuaian tidak boleh di masa depan.',
            'notes.required_if' => 'Jelaskan alasannya di catatan bila memilih Lainnya.',
            'items.*.warehouse_location_id.exists' => 'Lokasi harus berada di gudang yang dipilih.',
            'items.*.qty.not_in' => 'Jumlah penyesuaian tidak boleh 0.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'gudang',
            'adjustment_date' => 'tanggal',
            'reason' => 'alasan',
            'reference' => 'referensi',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.warehouse_location_id' => 'lokasi',
            'items.*.qty' => 'jumlah',
            'items.*.notes' => 'keterangan',
        ];
    }

    /** Baris plus ke lokasi nonaktif ditolak; barang + lokasi yang sama tidak boleh dua kali. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $items = collect($this->input('items', []))->values();
            $inactive = WarehouseLocation::whereIn('id', $items->pluck('warehouse_location_id')->filter())->where('is_active', false)->pluck('id')->all();
            $seen = [];

            foreach ($items as $index => $row) {
                $locationId = filled($row['warehouse_location_id'] ?? null) ? (int) $row['warehouse_location_id'] : null;

                if ((int) $row['qty'] > 0 && in_array($locationId, $inactive, true)) {
                    $validator->errors()->add("items.{$index}.warehouse_location_id", 'Penyesuaian plus harus ke lokasi aktif. Lokasi nonaktif hanya bisa dikurangi.');

                    return;
                }

                $key = $row['product_variant_id'].':'.($locationId ?? 'none');
                if (isset($seen[$key])) {
                    $validator->errors()->add("items.{$index}.product_variant_id", 'Barang & lokasi ini sudah ada di baris '.($seen[$key] + 1).'. Gabungkan jumlahnya.');

                    return;
                }
                $seen[$key] = $index;
            }
        }];
    }

    /** @return array{header: array<string, mixed>, items: array<int, array<string, mixed>>} */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'header' => [
                'warehouse_id' => (int) $data['warehouse_id'],
                'adjustment_date' => $data['adjustment_date'],
                'reason' => $data['reason'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => collect($data['items'])->values()->map(fn ($row) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                'warehouse_location_id' => filled($row['warehouse_location_id'] ?? null) ? (int) $row['warehouse_location_id'] : null,
                'qty' => (int) $row['qty'],
                'notes' => $row['notes'] ?? null,
            ])->all(),
        ];
    }
}
