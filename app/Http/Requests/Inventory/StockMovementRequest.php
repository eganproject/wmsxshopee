<?php

namespace App\Http\Requests\Inventory;

use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Mutasi manual (saat ini hanya Transfer Lokasi) untuk Blade dan API. */
class StockMovementRequest extends FormRequest
{
    /** Hanya transfer lokasi yang dicatat manual; jenis lain 404 sebelum validasi, seperti halaman lama. */
    protected function prepareForValidation(): void
    {
        abort_unless(in_array($this->type(), StockMovement::MANUAL_TYPES, true), 404);
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('inventory.create');
    }

    public function type(): string
    {
        return (string) $this->input('type', 'transfer');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $warehouseId = $this->integer('warehouse_id');
        $location = fn () => Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouseId);

        return [
            'type' => ['required', Rule::in(StockMovement::MANUAL_TYPES)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
            'movement_date' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            // Mengambil dari lokasi nonaktif tetap boleh (untuk mengosongkan); menaruh hanya ke lokasi aktif.
            'items.*.from_location_id' => ['nullable', 'integer', $location()],
            'items.*.to_location_id' => ['nullable', 'integer', $location()->where('is_active', true)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'movement_date.before_or_equal' => 'Tanggal mutasi tidak boleh di masa depan.',
            'items.*.to_location_id.exists' => 'Lokasi tujuan harus lokasi aktif di gudang yang dipilih.',
            'items.*.from_location_id.exists' => 'Lokasi asal harus berada di gudang yang dipilih.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'gudang', 'movement_date' => 'tanggal', 'reference' => 'referensi', 'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang', 'items.*.from_location_id' => 'lokasi asal', 'items.*.to_location_id' => 'lokasi tujuan',
            'items.*.qty' => 'jumlah', 'items.*.notes' => 'keterangan',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('items', []) as $index => $row) {
                if (is_array($row) && (string) ($row['from_location_id'] ?? '') === (string) ($row['to_location_id'] ?? '')) {
                    $validator->errors()->add("items.{$index}.to_location_id", 'Lokasi tujuan harus berbeda dari lokasi asal.');
                }
            }
        }];
    }

    /** @return array{header: array<string, mixed>, items: array<int, array<string, mixed>>} */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'header' => [
                'type' => $data['type'],
                'warehouse_id' => (int) $data['warehouse_id'],
                'movement_date' => $data['movement_date'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => collect($data['items'])->values()->map(fn ($row) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                // Lokasi bin opsional: kosong berarti stok "Tanpa bin" di level gudang.
                'from_location_id' => filled($row['from_location_id'] ?? null) ? (int) $row['from_location_id'] : null,
                'to_location_id' => filled($row['to_location_id'] ?? null) ? (int) $row['to_location_id'] : null,
                'qty' => (int) $row['qty'],
                'notes' => $row['notes'] ?? null,
            ])->all(),
        ];
    }
}
