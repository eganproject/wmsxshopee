<?php

namespace App\Http\Requests\Inventory;

use App\Models\DamagedDocument;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi header + baris dokumen barang rusak (5 jenis), dipakai controller Blade dan API. */
class DamagedDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Jenis dokumen: dari dokumen yang diubah, atau dari input `type` saat membuat. */
    public function type(): string
    {
        $document = $this->route('document');

        return $document instanceof DamagedDocument ? $document->type : (string) $this->input('type');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = $this->type();
        $location = fn () => Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $this->integer('warehouse_id'));

        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
            'document_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_id' => $type === 'supplier_return' ? ['nullable', 'integer', Rule::exists('suppliers', 'id')] : ['prohibited'],
            'recipient' => $type === 'supplier_return' ? ['nullable', 'required_without:supplier_id', 'string', 'max:150'] : ['nullable'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            // Rework: input = bahan (damaged/good), output = hasil, leftover = sisa bahan (damaged = kembali ke stok rusak, scrap = dibuang).
            'items.*.role' => $type === 'assembly' ? ['required', Rule::in(['input', 'output', 'leftover'])] : ['nullable'],
            'items.*.source' => $type === 'assembly' ? ['nullable', 'required_if:items.*.role,input,leftover', Rule::in(['damaged', 'good', 'scrap'])] : ['nullable'],
            'items.*.product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            // Mengambil dari lokasi nonaktif tetap boleh (untuk mengosongkan); menaruh hanya ke lokasi aktif.
            'items.*.from_location_id' => ['nullable', 'integer', $location()],
            'items.*.to_location_id' => ['nullable', 'integer', $location()->where('is_active', true)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'document_date.before_or_equal' => 'Tanggal dokumen tidak boleh di masa depan.',
            'recipient.required_without' => 'Pilih supplier atau isi nama penerima retur.',
            'items.*.to_location_id.exists' => 'Lokasi tujuan harus lokasi aktif di gudang yang dipilih.',
            'items.*.from_location_id.exists' => 'Lokasi asal harus berada di gudang yang dipilih.',
            'items.*.source.required_if' => 'Pilih asal bahan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'gudang',
            'document_date' => 'tanggal',
            'supplier_id' => 'supplier',
            'recipient' => 'penerima',
            'reference' => 'referensi',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.from_location_id' => 'lokasi asal',
            'items.*.to_location_id' => 'lokasi tujuan',
            'items.*.qty' => 'jumlah',
            'items.*.notes' => 'keterangan',
        ];
    }

    /**
     * Rework / rakit wajib punya bahan dari stok rusak dan minimal satu hasil. Sisa bahan
     * hanya boleh SKU yang memang dibongkar dari stok rusak, dan jumlahnya tidak melebihi bahannya.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->type() !== 'assembly' || $validator->errors()->isNotEmpty()) {
                return;
            }

            $items = collect($this->input('items', []));
            $role = fn ($row) => $row['role'] ?? null;

            if (! $items->contains(fn ($row) => $role($row) === 'input' && ($row['source'] ?? null) === 'damaged')) {
                $validator->errors()->add('items', 'Bahan rework harus berisi minimal satu barang dari stok rusak.');

                return;
            }

            if (! $items->contains(fn ($row) => $role($row) === 'output')) {
                $validator->errors()->add('items', 'Isi minimal satu barang hasil rework / rakit.');

                return;
            }

            $damagedInputs = $items->filter(fn ($row) => $role($row) === 'input' && ($row['source'] ?? null) === 'damaged')
                ->groupBy(fn ($row) => (int) $row['product_variant_id'])
                ->map(fn ($rows) => $rows->sum(fn ($row) => (int) $row['qty']));
            $leftoverTotals = [];

            foreach ($items as $index => $row) {
                if ($role($row) !== 'leftover') {
                    continue;
                }

                if (! in_array($row['source'] ?? null, ['damaged', 'scrap'], true)) {
                    $validator->errors()->add("items.{$index}.source", 'Pilih sisa disimpan ke stok rusak atau dibuang.');

                    continue;
                }

                $variantId = (int) $row['product_variant_id'];

                if (! $damagedInputs->has($variantId)) {
                    $validator->errors()->add("items.{$index}.product_variant_id", 'Sisa bahan harus SKU yang dibongkar dari stok rusak di dokumen ini.');

                    continue;
                }

                $leftoverTotals[$variantId] = ($leftoverTotals[$variantId] ?? 0) + (int) $row['qty'];

                if ($leftoverTotals[$variantId] > $damagedInputs[$variantId]) {
                    $validator->errors()->add("items.{$index}.qty", "Total sisa melebihi bahan rusak yang dibongkar ({$damagedInputs[$variantId]}).");
                }
            }
        }];
    }

    /** @return array{header: array<string, mixed>, items: array<int, array<string, mixed>>} */
    public function payload(): array
    {
        $type = $this->type();
        $data = $this->validated();

        $items = collect($data['items'])->values()->map(function ($row) use ($type) {
            $role = $type === 'assembly' ? $row['role'] : 'input';
            $source = $type === 'assembly' && in_array($role, ['input', 'leftover'], true) ? $row['source'] : ($type === 'intake' ? 'good' : 'damaged');

            return [
                'role' => $role,
                'source' => $role === 'output' ? 'good' : $source,
                'product_variant_id' => (int) $row['product_variant_id'],
                // Lokasi bin opsional: kosong berarti stok baik "Tanpa bin" di level gudang.
                'from_location_id' => ($type === 'intake' || ($role === 'input' && $source === 'good')) && filled($row['from_location_id'] ?? null) ? (int) $row['from_location_id'] : null,
                'to_location_id' => ($type === 'repair' || $role === 'output') && filled($row['to_location_id'] ?? null) ? (int) $row['to_location_id'] : null,
                'qty' => (int) $row['qty'],
                'notes' => $row['notes'] ?? null,
            ];
        })->all();

        return [
            'header' => [
                'warehouse_id' => (int) $data['warehouse_id'],
                'document_date' => $data['document_date'],
                'supplier_id' => $type === 'supplier_return' && filled($data['supplier_id'] ?? null) ? (int) $data['supplier_id'] : null,
                'recipient' => $type === 'supplier_return' && blank($data['supplier_id'] ?? null) ? ($data['recipient'] ?? null) : null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => $items,
        ];
    }
}
