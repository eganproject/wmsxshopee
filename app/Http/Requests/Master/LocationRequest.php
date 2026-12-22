<?php

namespace App\Http\Requests\Master;

use App\Models\WarehouseLocation;
use App\Models\WarehouseRack;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form Lokasi bin, dipakai halaman Blade maupun API Next.js. */
class LocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    private function rack(): ?WarehouseRack
    {
        return WarehouseRack::with('zone')->find($this->integer('warehouse_rack_id'));
    }

    public function rules(): array
    {
        $location = $this->route('location');
        $rack = $this->rack();

        return [
            'warehouse_rack_id' => ['required', 'integer', Rule::exists('warehouse_racks', 'id'), new AccessibleRecord(WarehouseRack::class)],
            'code' => ['required', 'string', 'alpha_dash', 'max:50',
                Rule::unique('warehouse_locations')->where('warehouse_id', $rack?->zone->warehouse_id)->ignore($location instanceof WarehouseLocation ? $location : null)],
            'level' => ['nullable', 'integer', 'min:1', 'max:'.($rack->levels ?? 50)],
            'position' => ['nullable', 'integer', 'min:1', 'max:999'],
            'type' => ['required', Rule::in(array_keys(WarehouseLocation::TYPES))],
            'max_qty' => ['nullable', 'integer', 'min:0'],
            'max_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.unique' => 'Kode lokasi sudah dipakai di gudang ini.'];
    }

    public function attributes(): array
    {
        return [
            'warehouse_rack_id' => 'rak',
            'code' => 'kode lokasi',
            'level' => 'level',
            'position' => 'posisi',
            'type' => 'jenis lokasi',
            'max_qty' => 'kapasitas maksimum',
            'max_weight_kg' => 'berat maksimum',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();

        return [...$data, 'warehouse_id' => $this->rack()?->zone->warehouse_id, 'is_active' => $data['is_active'] ?? false];
    }
}
