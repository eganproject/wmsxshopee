<?php

namespace App\Http\Requests\Master;

use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form Supplier, dipakai halaman Blade maupun API Next.js. */
class SupplierRequest extends FormRequest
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
        $supplier = $this->route('supplier');

        return [
            'code' => ['required', 'string', 'alpha_dash', 'max:20', Rule::unique('suppliers')->ignore($supplier instanceof Supplier ? $supplier : null)],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'payment_term_days' => ['nullable', 'integer', 'between:0,365'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'kode supplier',
            'name' => 'nama supplier',
            'contact_name' => 'nama kontak',
            'phone' => 'no. telepon',
            'address' => 'alamat',
            'city' => 'kota',
            'npwp' => 'NPWP',
            'payment_term_days' => 'termin bayar',
            'notes' => 'catatan',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();

        return [...$data, 'is_active' => $data['is_active'] ?? false];
    }
}
