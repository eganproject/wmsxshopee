<?php

namespace App\Http\Requests\Inventory;

use App\Models\WarehouseTransfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            // Bin tujuan: bin simpan aktif di gudang tujuan; Area Terima bukan pilihan (hanya untuk penerimaan putaway terpisah).
            'items.*.to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $this->transfer()->to_warehouse_id)->where('is_active', true)->where('is_receiving', 0)],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            // Setelan gudang tujuan "Lokasi bin wajib diisi" berlaku juga saat menerima transfer:
            // baris yang sampai (jumlah > 0) harus punya bin, sama seperti baris penerimaan dari supplier.
            $to = $this->transfer()->toWarehouse()->withoutGlobalScope('warehouse_access')->first();
            if (! $to?->receiving_bin_required) {
                return;
            }
            foreach ($this->input('items', []) as $id => $row) {
                if ((int) ($row['received_qty'] ?? 0) > 0 && blank($row['to_location_id'] ?? null)) {
                    $validator->errors()->add("items.{$id}.to_location_id", "Gudang {$to->code} mewajibkan bin tujuan untuk setiap barang yang diterima.");
                }
            }
        }];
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
