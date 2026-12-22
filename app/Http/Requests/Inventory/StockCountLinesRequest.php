<?php

namespace App\Http\Requests\Inventory;

use App\Models\StockCount;
use App\Models\WarehouseLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Hasil hitung lembar opname. Blade mengirim baris sebagai satu JSON `payload`
 * (supaya lembar besar tidak terpotong max_input_vars), API mengirim `lines`.
 */
class StockCountLinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function count(): StockCount
    {
        return $this->route('count');
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        if ($this->has('payload')) {
            $payload = json_decode((string) $this->input('payload'), true);

            return ['lines' => is_array($payload) ? $payload : null, 'action' => $this->input('action')];
        }

        return ['lines' => $this->input('lines'), 'action' => $this->input('action')];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $location = fn () => Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $this->count()->warehouse_id);

        return [
            'lines' => ['present', 'array', 'max:5000'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.product_variant_id' => ['required_without:lines.*.id', 'nullable', 'integer', Rule::exists('product_variants', 'id')],
            'lines.*.warehouse_location_id' => ['nullable', 'integer', $location()],
            'lines.*.counted_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'lines.*.target_location_id' => ['nullable', 'integer', $location()->where('is_active', true)],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'lines.present' => 'Data lembar hitung tidak terbaca, muat ulang halaman.',
            'lines.*.product_variant_id.required_without' => 'Pilih barang.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'lines.*.product_variant_id' => 'barang',
            'lines.*.warehouse_location_id' => 'lokasi',
            'lines.*.counted_qty' => 'hasil hitung',
            'lines.*.target_location_id' => 'bin tujuan',
            'lines.*.notes' => 'catatan',
        ];
    }

    /** Baris baru hanya boleh di lokasi yang masuk cakupan lembar. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $count = $this->count();
            foreach ($validator->validated()['lines'] as $index => $line) {
                if (! empty($line['id'])) {
                    continue;
                }
                $location = filled($line['warehouse_location_id'] ?? null) ? WarehouseLocation::with('rack')->find($line['warehouse_location_id']) : null;
                if (! $count->coversLocation($location)) {
                    $validator->errors()->add("lines.{$index}.warehouse_location_id", 'Lokasi di luar cakupan opname ini.');
                }
            }
        }];
    }

    /** @return array<int, array<string, mixed>> */
    public function lines(): array
    {
        return array_values($this->validated()['lines']);
    }

    public function wantsPost(): bool
    {
        return $this->input('action') === 'post';
    }
}
