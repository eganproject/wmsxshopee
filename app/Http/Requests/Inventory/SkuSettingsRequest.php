<?php

namespace App\Http\Requests\Inventory;

use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Support\Inventory\SkuSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Simpan lokasi tetap + stok min/maks per SKU untuk satu gudang (Blade dan API). */
class SkuSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $warehouseId = $this->integer('warehouse_id');

        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id'), new AccessibleRecord(Warehouse::class)],
            'settings' => ['required', 'array', 'max:500'],
            // default_location_id: format lama (satu bin), tetap diterima.
            'settings.*.default_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouseId)],
            'settings.*.bins' => ['nullable', 'array', 'max:10'],
            'settings.*.bins.*.location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouseId)],
            'settings.*.bins.*.capacity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'settings.*.min_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'settings.*.max_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'settings.*.default_location_id.exists' => 'Lokasi tetap harus lokasi di gudang yang dipilih.',
            'settings.*.bins.*.location_id.exists' => 'Lokasi tetap harus lokasi di gudang yang dipilih.',
            'settings.*.bins.max' => 'Lokasi tetap maksimal 10 bin per SKU.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['settings.*.bins.*.capacity' => 'kapasitas bin', 'settings.*.min_qty' => 'stok minimum', 'settings.*.max_qty' => 'stok maksimum'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $settings = $validator->validated()['settings'];
            foreach (SkuSettings::normalizeBins($settings) as $variantId => $rows) {
                if (collect($rows)->pluck('location_id')->duplicates()->isNotEmpty()) {
                    $validator->errors()->add("settings.{$variantId}.bins", 'Bin lokasi tetap yang sama dipilih lebih dari sekali untuk satu SKU.');
                }
            }
            foreach ($settings as $variantId => $row) {
                if (filled($row['min_qty'] ?? null) && filled($row['max_qty'] ?? null) && (int) $row['max_qty'] < (int) $row['min_qty']) {
                    $validator->errors()->add("settings.{$variantId}.max_qty", 'Stok maksimum tidak boleh lebih kecil dari stok minimum.');
                }
            }
        }];
    }
}
