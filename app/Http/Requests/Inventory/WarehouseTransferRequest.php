<?php

namespace App\Http\Requests\Inventory;

use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi Transfer Antar Gudang baru, dipakai controller Blade dan API. */
class WarehouseTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $from = $this->integer('from_warehouse_id');
        $to = $this->integer('to_warehouse_id');

        return [
            'from_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
            'to_warehouse_id' => ['required', 'integer', 'different:from_warehouse_id', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'transfer_date' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.from_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $from)],
            'items.*.to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $to)->where('is_active', true)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'to_warehouse_id.different' => 'Gudang tujuan harus berbeda dari gudang asal.',
            'transfer_date.before_or_equal' => 'Tanggal kirim tidak boleh di masa depan.',
            'items.*.from_location_id.exists' => 'Lokasi asal harus berada di gudang asal.',
            'items.*.to_location_id.exists' => 'Lokasi tujuan harus lokasi aktif di gudang tujuan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'from_warehouse_id' => 'gudang asal',
            'to_warehouse_id' => 'gudang tujuan',
            'transfer_date' => 'tanggal kirim',
            'reference' => 'referensi',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.from_location_id' => 'lokasi asal',
            'items.*.to_location_id' => 'lokasi tujuan',
            'items.*.qty' => 'jumlah',
            'items.*.notes' => 'keterangan',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            // Satu SKU boleh beberapa baris dari bin asal yang sama asal bin tujuannya beda (bin utama & cadangan).
            $keys = collect($this->input('items', []))->map(fn ($r) => ($r['product_variant_id'] ?? '').':'.($r['from_location_id'] ?? '').':'.($r['to_location_id'] ?? ''));
            if ($keys->duplicates()->isNotEmpty()) {
                $validator->errors()->add('items', 'SKU yang sama dari lokasi asal ke lokasi tujuan yang sama ditulis lebih dari sekali; gabungkan jadi satu baris.');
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
                'transfer_date' => $data['transfer_date'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => collect($data['items'])->map(fn ($row) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                'from_location_id' => filled($row['from_location_id'] ?? null) ? (int) $row['from_location_id'] : null,
                'to_location_id' => filled($row['to_location_id'] ?? null) ? (int) $row['to_location_id'] : null,
                'qty' => (int) $row['qty'],
                'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
            ])->values()->all(),
        ];
    }
}
