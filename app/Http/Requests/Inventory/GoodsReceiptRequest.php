<?php

namespace App\Http\Requests\Inventory;

use App\Models\Carton;
use App\Models\GoodsReceipt;
use App\Models\Warehouse;
use App\Rules\AccessibleRecord;
use App\Support\Inventory\Cartons;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi header + baris Penerimaan Barang, dipakai controller Blade dan API. */
class GoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function receipt(): ?GoodsReceipt
    {
        $receipt = $this->route('receipt');

        return $receipt instanceof GoodsReceipt ? $receipt : null;
    }

    private ?Warehouse $targetWarehouse = null;

    /** Gudang tujuan yang dipilih, untuk membaca setelan alur penerimaannya. */
    public function targetWarehouse(): ?Warehouse
    {
        return $this->targetWarehouse ??= Warehouse::withoutGlobalScope('warehouse_access')->find($this->integer('warehouse_id'));
    }

    /** Gudang bermode koli: baris boleh membawa rincian isi tiap koli + pcs lepas. */
    public function receivesCartons(): bool
    {
        return (bool) $this->targetWarehouse()?->receivesCartons();
    }

    /** Gudang scan QR koli yang sudah ada: tiap koli wajib membawa kodenya. */
    public function scansCartons(): bool
    {
        return $this->receivesCartons() && $this->targetWarehouse()?->carton_label === 'scan';
    }

    protected function prepareForValidation(): void
    {
        // Baris koli: jumlah diterima = isi semua koli + pcs lepas, dihitung di server
        // supaya klien tidak bisa mengirim total yang tidak cocok dengan rinciannya.
        if (! $this->receivesCartons() || ! is_array($this->input('items'))) {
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
                $row['carton_codes'] = $this->scansCartons() ? $keptCodes : null;
                $row['qty_received'] = $sum + (is_numeric($row['loose_qty'] ?? null) ? (int) $row['loose_qty'] : 0);
            }
            $items[$key] = $row;
        }
        $this->merge(['items' => $items]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $receipt = $this->receipt();
        $warehouseId = $this->integer('warehouse_id');
        $active = fn (string $table, ?int $current) => Rule::exists($table, 'id')
            ->where(fn ($q) => $q->where('is_active', true)->when($current, fn ($q) => $q->orWhere('id', $current)));

        return [
            'supplier_id' => ['required', 'integer', $active('suppliers', $receipt?->supplier_id)],
            'warehouse_id' => ['required', 'integer', $active('warehouses', $receipt?->warehouse_id), new AccessibleRecord(Warehouse::class)],
            'receipt_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'remove_attachment' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            // Bin wajib hanya berlaku bila barang langsung naik rak saat Terima; putaway terpisah mengisi rak saat scan.
            'items.*.warehouse_location_id' => [$this->targetWarehouse()?->receiving_bin_required && ! $this->targetWarehouse()?->stagesPutaway() ? 'required' : 'nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $warehouseId)->where('is_active', true)],
            'items.*.carton_qtys' => ['nullable', 'array', 'max:500'],
            'items.*.carton_qtys.*' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.carton_codes' => ['nullable', 'array', 'max:500'],
            'items.*.carton_codes.*' => [$this->scansCartons() ? 'required' : 'nullable', 'string', 'regex:'.Cartons::CODE_PATTERN],
            'items.*.loose_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.qty_ordered' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.qty_received' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.qty_damaged' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'receipt_date.before_or_equal' => 'Tanggal terima tidak boleh di masa depan.',
            'items.*.warehouse_location_id.exists' => 'Lokasi bin harus lokasi aktif di gudang yang dipilih.',
            'items.*.warehouse_location_id.required' => 'Gudang ini mewajibkan lokasi bin di setiap baris.',
            'items.*.carton_qtys.*.required' => 'Isi tiap koli harus diisi.',
            'items.*.carton_codes.*.required' => 'Gudang ini scan QR koli: setiap koli harus punya kode. Scan label koli satu per satu.',
            'items.*.carton_codes.*.regex' => 'Kode koli hanya boleh huruf, angka, titik, strip dan garis bawah (3-60 karakter).',
            'supplier_id.exists' => 'Supplier tidak ditemukan atau nonaktif.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'supplier',
            'warehouse_id' => 'gudang',
            'receipt_date' => 'tanggal terima',
            'supplier_reference' => 'no. PO / surat jalan',
            'notes' => 'catatan',
            'attachment' => 'lampiran',
            'items.*.product_variant_id' => 'barang',
            'items.*.warehouse_location_id' => 'lokasi bin',
            'items.*.qty_ordered' => 'jumlah dipesan',
            'items.*.qty_received' => 'jumlah diterima',
            'items.*.qty_damaged' => 'jumlah rusak',
            'items.*.carton_qtys' => 'isi koli',
            'items.*.carton_qtys.*' => 'isi koli',
            'items.*.carton_codes' => 'kode koli',
            'items.*.carton_codes.*' => 'kode koli',
            'items.*.loose_qty' => 'pcs lepas',
            'items.*.notes' => 'keterangan',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->items() as $i => $row) {
                if ($row['qty_received'] + $row['qty_damaged'] === 0) {
                    $validator->errors()->add("items.{$i}.qty_received", $row['unit'] === 'carton' ? 'Isi jumlah koli, pcs lepas, atau rusak.' : 'Isi jumlah diterima atau rusak.');

                    return;
                }
            }
            $this->checkCartonCodes($validator);
        }];
    }

    /** Mode scan: kode koli tidak boleh dobel dalam dokumen dan belum dipakai koli lain (kecuali koli dokumen ini sendiri saat diedit). */
    protected function checkCartonCodes(Validator $validator): void
    {
        if (! $this->scansCartons()) {
            return;
        }

        $seen = [];
        $receiptId = $this->receipt()?->id;
        foreach ($this->items() as $i => $row) {
            foreach ($row['carton_codes'] ?? [] as $j => $code) {
                $key = mb_strtolower($code);
                if (isset($seen[$key])) {
                    $validator->errors()->add("items.{$i}.carton_codes.{$j}", "Kode koli {$code} discan dua kali di dokumen ini.");

                    return;
                }
                $seen[$key] = true;

                $existing = Carton::findByCode($code);
                if ($existing && $existing->goods_receipt_id !== $receiptId) {
                    $validator->errors()->add("items.{$i}.carton_codes.{$j}", "Kode koli {$code} sudah terdaftar ({$existing->statusLabel()}, gudang ".($existing->warehouse()->withoutGlobalScope('warehouse_access')->value('code') ?? '?').').');

                    return;
                }
            }
        }
    }

    /**
     * @return array{header: array<string, mixed>, items: list<array<string, mixed>>}
     */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'header' => [
                'supplier_id' => (int) $data['supplier_id'],
                'warehouse_id' => (int) $data['warehouse_id'],
                // Salinan setelan gudang saat dokumen dibuat: dokumen lama tetap terbaca benar bila setelan diubah.
                'receiving_unit' => $this->receivesCartons() ? 'carton' : 'pcs',
                'carton_label' => $this->receivesCartons() ? ($this->targetWarehouse()?->carton_label ?? 'none') : 'none',
                'carton_storage' => $this->targetWarehouse()?->storesWholeCartons() ? 'whole' : 'pcs',
                'receiving_putaway' => $this->targetWarehouse()?->stagesPutaway() ? 'staged' : 'direct',
                'receiving_approval' => (bool) $this->targetWarehouse()?->requiresApproval(),
                'putaway_rack_scan' => $this->targetWarehouse()?->putaway_rack_scan ?? 'optional',
                'receipt_date' => $data['receipt_date'],
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => $this->items(),
        ];
    }

    /** @return list<array<string, mixed>> */
    protected function items(): array
    {
        $cartons = $this->receivesCartons();

        return collect($this->input('items', []))->map(function ($row) use ($cartons) {
            // Baris koli hanya bila gudang bermode koli DAN klien mengirim rinciannya;
            // klien lama (form Blade) tetap bisa mengirim jumlah pcs seperti biasa.
            $isCarton = $cartons && is_array($row['carton_qtys'] ?? null);

            return [
                'product_variant_id' => (int) ($row['product_variant_id'] ?? 0),
                'warehouse_location_id' => filled($row['warehouse_location_id'] ?? null) ? (int) $row['warehouse_location_id'] : null,
                'unit' => $isCarton ? 'carton' : 'pcs',
                'carton_qtys' => $isCarton ? array_map('intval', $row['carton_qtys']) : null,
                'carton_codes' => $isCarton && is_array($row['carton_codes'] ?? null) ? array_map(fn ($c) => trim((string) $c), $row['carton_codes']) : null,
                'loose_qty' => $isCarton ? (int) ($row['loose_qty'] ?? 0) : 0,
                'qty_ordered' => filled($row['qty_ordered'] ?? null) ? (int) $row['qty_ordered'] : null,
                'qty_received' => (int) ($row['qty_received'] ?? 0),
                'qty_damaged' => (int) ($row['qty_damaged'] ?? 0),
                'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
            ];
        })->values()->all();
    }
}
