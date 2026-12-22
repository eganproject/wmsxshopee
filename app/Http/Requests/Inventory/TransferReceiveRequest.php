<?php

namespace App\Http\Requests\Inventory;

use App\Models\WarehouseTransfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi penerimaan transfer di gudang tujuan: jumlah yang sampai dan bin tujuan per baris. */
class TransferReceiveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function transfer(): WarehouseTransfer
    {
        return $this->route('transfer');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array'],
            'items.*.received_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $this->transfer()->to_warehouse_id)->where('is_active', true)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['items.*.to_location_id.exists' => 'Lokasi tujuan harus lokasi aktif di gudang tujuan.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['items.*.received_qty' => 'jumlah diterima', 'items.*.to_location_id' => 'lokasi tujuan'];
    }

    /** @return array<int, array{received_qty: int, to_location_id: ?int}> per item id */
    public function payload(): array
    {
        return collect($this->validated()['items'])->map(fn ($row) => [
            'received_qty' => (int) $row['received_qty'],
            'to_location_id' => filled($row['to_location_id'] ?? null) ? (int) $row['to_location_id'] : null,
        ])->all();
    }
}
