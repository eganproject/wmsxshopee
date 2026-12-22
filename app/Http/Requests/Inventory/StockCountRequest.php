<?php

namespace App\Http\Requests\Inventory;

use App\Models\StockCount;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Header lembar stock opname baru (Blade dan API). */
class StockCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
            'scope' => ['required', Rule::in(array_keys(StockCount::SCOPES))],
            'warehouse_zone_id' => ['nullable', 'required_if:scope,zone', 'integer', Rule::exists('warehouse_zones', 'id')->where('warehouse_id', $this->integer('warehouse_id'))],
            'count_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'warehouse_zone_id.required_if' => 'Pilih zona yang akan dihitung.',
            'warehouse_zone_id.exists' => 'Zona harus berada di gudang yang dipilih.',
            'count_date.before_or_equal' => 'Tanggal opname tidak boleh di masa depan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['warehouse_id' => 'gudang', 'scope' => 'cakupan', 'warehouse_zone_id' => 'zona', 'count_date' => 'tanggal', 'notes' => 'catatan'];
    }

    /** @return array{warehouse_id: int, scope: string, warehouse_zone_id: ?int, count_date: string, notes: ?string} */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'warehouse_id' => (int) $data['warehouse_id'],
            'scope' => $data['scope'],
            'warehouse_zone_id' => $data['scope'] === 'zone' ? (int) $data['warehouse_zone_id'] : null,
            'count_date' => $data['count_date'],
            'notes' => $data['notes'] ?? null,
        ];
    }
}
