<?php

namespace App\Http\Requests\Master;

use App\Models\Warehouse;
use App\Models\WarehouseZone;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form Zona gudang, dipakai halaman Blade maupun API Next.js. */
class ZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        $zone = $this->route('zone');

        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id'), new AccessibleRecord(Warehouse::class)],
            'code' => ['required', 'string', 'alpha_dash', 'max:20',
                Rule::unique('warehouse_zones')->where('warehouse_id', $this->integer('warehouse_id'))->ignore($zone instanceof WarehouseZone ? $zone : null)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(WarehouseZone::TYPES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'moving_area' => ['nullable', Rule::in(array_keys(WarehouseZone::MOVING_AREAS))],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['code.unique' => 'Kode zona sudah dipakai di gudang ini.'];
    }

    public function attributes(): array
    {
        return [
            'warehouse_id' => 'gudang',
            'code' => 'kode zona',
            'name' => 'nama zona',
            'type' => 'jenis zona',
            'sort_order' => 'urutan jalur',
            'moving_area' => 'area pergerakan',
            'description' => 'keterangan',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();

        return [...$data, 'warehouse_id' => (int) $data['warehouse_id'], 'is_active' => $data['is_active'] ?? false, 'moving_area' => $data['moving_area'] ?? null, 'sort_order' => $data['sort_order'] ?? null];
    }
}
