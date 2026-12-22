<?php

namespace App\Http\Requests\Master;

use App\Models\Courier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validasi form Kurir beserta baris layanannya, dipakai halaman Blade maupun API Next.js. */
class CourierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            // Buang baris layanan yang kosong dari form.
            'services' => collect($this->input('services', []))
                ->map(fn ($service) => [
                    'code' => strtoupper(trim((string) ($service['code'] ?? ''))),
                    'name' => trim((string) ($service['name'] ?? '')),
                ])
                ->reject(fn ($service) => $service['code'] === '' && $service['name'] === '')
                ->values()
                ->all(),
        ]);
    }

    public function rules(): array
    {
        $courier = $this->route('courier');

        return [
            'code' => ['required', 'string', 'alpha_dash', 'max:20', Rule::unique('couriers')->ignore($courier instanceof Courier ? $courier : null)],
            'name' => ['required', 'string', 'max:255'],
            'services' => ['array', 'max:30'],
            'services.*.code' => ['required', 'string', 'alpha_dash', 'max:20', 'distinct'],
            'services.*.name' => ['required', 'string', 'max:100'],
            'tracking_url' => ['nullable', 'string', 'starts_with:http://,https://', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'pickup_cutoff' => ['nullable', 'date_format:H:i'],
            'shopee_logistics_channel_id' => ['nullable', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['services.*.code.distinct' => 'Kode layanan tidak boleh duplikat.'];
    }

    public function attributes(): array
    {
        return [
            'code' => 'kode kurir',
            'name' => 'nama kurir',
            'services.*.code' => 'kode layanan',
            'services.*.name' => 'nama layanan',
            'tracking_url' => 'URL lacak',
            'contact_name' => 'nama kontak',
            'contact_phone' => 'no. telepon kontak',
            'pickup_cutoff' => 'batas jam pickup',
            'shopee_logistics_channel_id' => 'ID channel logistik Shopee',
            'notes' => 'catatan',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();

        return [...$data, 'services' => $data['services'] ?? [], 'is_active' => $data['is_active'] ?? false];
    }
}
