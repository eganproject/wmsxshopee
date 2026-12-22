<?php

namespace App\Http\Requests\Master;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form Satuan, dipakai halaman Blade maupun API Next.js. */
class UnitRequest extends FormRequest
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
        $unit = $this->route('unit');

        return [
            'code' => ['required', 'string', 'alpha_dash', 'max:20', Rule::unique('units')->ignore($unit instanceof Unit ? $unit : null)],
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['code' => 'kode satuan', 'name' => 'nama satuan'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();

        return [...$data, 'is_active' => $data['is_active'] ?? false];
    }
}
