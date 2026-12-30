<?php

namespace App\Http\Requests\Inventory;

use App\Models\Carton;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Support\Inventory\Cartons;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi penerimaan transfer di gudang tujuan: jumlah yang sampai dan bin tujuan per baris.
 * Gudang berlabel koli: baris pcs boleh dirinci jadi koli × isi + pcs lepas (carton_qtys /
 * carton_codes / loose_qty); jumlah diterima dihitung ulang di server dari rinciannya.
 */
class TransferReceiveRequest extends FormRequest
{
    private ?Warehouse $destination = null;

    public function authorize(): bool
    {
        return true;
    }

    public function transfer(): WarehouseTransfer
    {
        return $this->route('transfer');
    }

    public function destination(): Warehouse
    {
        return $this->destination ??= $this->transfer()->toWarehouse()->withoutGlobalScope('warehouse_access')->firstOrFail();
    }

    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('items'))) {
            return;
        }

        $items = [];
        foreach ($this->input('items', []) as $key => $row) {
            if (is_array($row) && is_array($row['carton_qtys'] ?? null)) {
                // Koli tanpa isi dibuang; kode koli (mode scan) ikut dibuang pada indeks yang sama.
                $codes = is_array($row['carton_codes'] ?? null) ? $row['carton_codes'] : [];
                $cartons = [];
                $keptCodes = [];
                foreach (array_values($row['carton_qtys']) as $j => $q) {
                    if ($q === null || $q === '') {
                        continue;
                    }
                    $cartons[] = $q;
                    $keptCodes[] = trim((string) ($codes[$j] ?? ''));
                }
                $sum = array_sum(array_map(fn ($q) => is_numeric($q) ? (int) $q : 0, $cartons));
                $row['carton_qtys'] = $cartons;
                $row['carton_codes'] = $this->destination()->carton_label === 'scan' ? $keptCodes : null;
                $row['received_qty'] = $sum + (is_numeric($row['loose_qty'] ?? null) ? (int) $row['loose_qty'] : 0);
            }
            $items[$key] = $row;
        }
        $this->merge(['items' => $items]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array'],
            'items.*.received_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            // Bin tujuan: bin simpan aktif di gudang tujuan; Area Terima bukan pilihan (stok masuk ke sana otomatis di gudang berputaway terpisah).
            'items.*.to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $this->transfer()->to_warehouse_id)->where('is_active', true)->where('is_receiving', 0)],
            'items.*.carton_qtys' => ['nullable', 'array', 'max:200'],
            'items.*.carton_qtys.*' => ['integer', 'min:0', 'max:100000'],
            'items.*.carton_codes' => ['nullable', 'array'],
            'items.*.carton_codes.*' => ['nullable', 'string', 'max:60', 'regex:'.Cartons::CODE_PATTERN],
            'items.*.loose_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $to = $this->destination();
            foreach ($this->input('items', []) as $id => $row) {
                // Setelan gudang tujuan "Lokasi bin wajib diisi" berlaku juga saat menerima transfer:
                // baris yang sampai (jumlah > 0) harus punya bin, kecuali gudang berputaway terpisah (stok ke Area Terima dulu).
                if ($to->receiving_bin_required && ! $to->stagesPutaway() && (int) ($row['received_qty'] ?? 0) > 0 && blank($row['to_location_id'] ?? null)) {
                    $validator->errors()->add("items.{$id}.to_location_id", "Gudang {$to->code} mewajibkan bin tujuan untuk setiap barang yang diterima.");
                }
            }
            $this->checkCartonCodes($validator);
        }];
    }

    /** Mode scan: kode koli tidak boleh dobel dalam dokumen dan belum dipakai koli lain. */
    protected function checkCartonCodes(Validator $validator): void
    {
        if ($this->destination()->carton_label !== 'scan') {
            return;
        }

        $seen = [];
        foreach ($this->input('items', []) as $id => $row) {
            foreach ($row['carton_codes'] ?? [] as $j => $code) {
                if ($code === '' || $code === null) {
                    continue;
                }
                $key = mb_strtolower($code);
                if (isset($seen[$key])) {
                    $validator->errors()->add("items.{$id}.carton_codes.{$j}", "Kode koli {$code} discan dua kali di dokumen ini.");

                    return;
                }
                $seen[$key] = true;

                if ($existing = Carton::findByCode($code)) {
                    $validator->errors()->add("items.{$id}.carton_codes.{$j}", "Kode koli {$code} sudah terdaftar ({$existing->statusLabel()}, gudang ".($existing->warehouse()->withoutGlobalScope('warehouse_access')->value('code') ?? '?').').');

                    return;
                }
            }
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['items.*.to_location_id.exists' => 'Lokasi tujuan harus lokasi aktif di gudang tujuan.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['items.*.received_qty' => 'jumlah diterima', 'items.*.to_location_id' => 'lokasi tujuan', 'items.*.carton_qtys' => 'isi koli', 'items.*.carton_qtys.*' => 'isi koli', 'items.*.carton_codes.*' => 'kode koli', 'items.*.loose_qty' => 'pcs lepas'];
    }

    /** @return array<int, array{received_qty: int, to_location_id: ?int, carton_qtys: ?list<int>, carton_codes: ?list<string>, loose_qty: ?int}> per item id */
    public function payload(): array
    {
        return collect($this->validated()['items'])->map(fn ($row) => [
            'received_qty' => (int) $row['received_qty'],
            'to_location_id' => filled($row['to_location_id'] ?? null) ? (int) $row['to_location_id'] : null,
            'carton_qtys' => isset($row['carton_qtys']) ? array_values(array_map('intval', $row['carton_qtys'])) : null,
            'carton_codes' => isset($row['carton_codes']) ? array_values(array_map(fn ($c) => (string) $c, $row['carton_codes'])) : null,
            'loose_qty' => isset($row['loose_qty']) ? (int) $row['loose_qty'] : null,
        ])->all();
    }
}
