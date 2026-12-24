<?php

namespace App\Http\Requests\Master;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi form Gudang termasuk gudang cadangan, dipakai halaman Blade maupun API Next.js. */
class WarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    private function warehouse(): ?Warehouse
    {
        $warehouse = $this->route('warehouse');

        return $warehouse instanceof Warehouse ? $warehouse : null;
    }

    public function rules(): array
    {
        $warehouse = $this->warehouse();

        return [
            'code' => ['required', 'string', 'alpha_dash', 'max:20', Rule::unique('warehouses')->ignore($warehouse)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:30'],
            'pic_name' => ['nullable', 'string', 'max:100'],
            'supply_warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id'), Rule::notIn(array_filter([$warehouse?->id]))],
            'supply_stock_percent' => ['nullable', 'integer', 'between:0,100'],
            'receiving_unit' => ['nullable', Rule::in(array_keys(Warehouse::RECEIVING_UNITS))],
            'carton_label' => ['nullable', Rule::in(array_keys(Warehouse::CARTON_LABELS))],
            'carton_storage' => ['nullable', Rule::in(array_keys(Warehouse::CARTON_STORAGES))],
            'receiving_putaway' => ['nullable', Rule::in(array_keys(Warehouse::PUTAWAY_MODES))],
            'receiving_approval' => ['nullable', 'boolean'],
            'putaway_rack_scan' => ['nullable', Rule::in(array_keys(Warehouse::RACK_SCANS))],
            'receiving_bin_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'kode gudang',
            'name' => 'nama gudang',
            'address' => 'alamat',
            'city' => 'kota',
            'province' => 'provinsi',
            'postal_code' => 'kode pos',
            'phone' => 'no. telepon',
            'pic_name' => 'penanggung jawab',
            'notes' => 'catatan',
            'supply_warehouse_id' => 'gudang cadangan',
            'supply_stock_percent' => 'persentase stok cadangan',
            'receiving_unit' => 'satuan penerimaan',
            'carton_label' => 'label koli',
            'carton_storage' => 'cara simpan koli',
            'receiving_putaway' => 'naik rak (putaway)',
            'receiving_approval' => 'persetujuan',
            'putaway_rack_scan' => 'scan rak saat putaway',
            'receiving_bin_required' => 'lokasi bin wajib',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                // Satu tingkat saja: gudang cadangan tidak boleh memakai gudang ini sebagai cadangannya.
                $supplyId = $this->input('supply_warehouse_id');
                $warehouse = $this->warehouse();

                if (filled($supplyId) && $warehouse && ! $validator->errors()->has('supply_warehouse_id')
                    && Warehouse::withoutGlobalScope('warehouse_access')->whereKey($supplyId)->value('supply_warehouse_id') === $warehouse->id) {
                    $validator->errors()->add('supply_warehouse_id', 'Gudang ini sudah menjadi cadangan gudang tersebut; tidak bisa saling jadi cadangan.');
                }
            },
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            ...$data,
            'supply_warehouse_id' => $data['supply_warehouse_id'] ?? null,
            'supply_stock_percent' => $data['supply_stock_percent'] ?? 100,
            'receiving_unit' => $unit = $data['receiving_unit'] ?? 'pcs',
            // Label & cara simpan koli hanya berarti di gudang koli; koli utuh perlu label.
            'carton_label' => $label = $unit === 'carton' ? ($data['carton_label'] ?? 'none') : 'none',
            'carton_storage' => $label !== 'none' && ($data['carton_storage'] ?? 'pcs') === 'whole' ? 'whole' : 'pcs',
            'receiving_putaway' => $putaway = ($data['receiving_putaway'] ?? 'direct') === 'staged' ? 'staged' : 'direct',
            'receiving_approval' => (bool) ($data['receiving_approval'] ?? false),
            'putaway_rack_scan' => $putaway === 'staged' ? ($data['putaway_rack_scan'] ?? 'optional') : 'optional',
            'receiving_bin_required' => (bool) ($data['receiving_bin_required'] ?? false),
            'is_active' => $data['is_active'] ?? false,
        ];
    }
}
