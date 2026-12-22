<?php

namespace App\Http\Requests\Master;

use App\Models\WarehouseRack;
use App\Models\WarehouseZone;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form Rak termasuk opsi buat bin otomatis, dipakai halaman Blade maupun API Next.js. */
class RackRequest extends FormRequest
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
        $rack = $this->route('rack');

        // Kode rak unik per gudang, karena menjadi awalan kode lokasi bin.
        $zone = WarehouseZone::find($this->integer('warehouse_zone_id'));
        $sameWarehouseZones = $zone ? WarehouseZone::where('warehouse_id', $zone->warehouse_id)->pluck('id') : collect();

        return [
            'warehouse_zone_id' => ['required', 'integer', Rule::exists('warehouse_zones', 'id'), new AccessibleRecord(WarehouseZone::class)],
            'code' => ['required', 'string', 'alpha_dash', 'max:20',
                Rule::unique('warehouse_racks')->whereIn('warehouse_zone_id', $sameWarehouseZones->all())->ignore($rack instanceof WarehouseRack ? $rack : null)],
            'name' => ['nullable', 'string', 'max:255'],
            'levels' => ['required', 'integer', 'min:1', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'generate_locations' => ['nullable', 'boolean'],
            'positions' => ['nullable', 'required_if_accepted:generate_locations', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['code.unique' => 'Kode rak sudah dipakai di gudang ini.'];
    }

    public function attributes(): array
    {
        return [
            'warehouse_zone_id' => 'zona',
            'code' => 'kode rak',
            'name' => 'nama rak',
            'levels' => 'jumlah level',
            'sort_order' => 'urutan jalur',
            'description' => 'keterangan',
            'positions' => 'jumlah bin per level',
        ];
    }

    /** @return array{rack: array<string, mixed>, positions: int} */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'rack' => [
                ...collect($data)->only(['warehouse_zone_id', 'code', 'name', 'levels', 'description'])->all(),
                'sort_order' => $data['sort_order'] ?? null,
                'is_active' => $data['is_active'] ?? false,
            ],
            'positions' => ! empty($data['generate_locations']) ? (int) $data['positions'] : 0,
        ];
    }
}
