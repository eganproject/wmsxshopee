<?php

namespace App\Http\Requests\Inventory;

use App\Models\Carton;
use App\Models\StockRequestItem;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Rules\AccessibleRecord;
use App\Support\Inventory\Cartons;
use App\Support\ScanCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validasi Transfer Antar Gudang baru, dipakai controller Blade dan API. */
class WarehouseTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Baris koli: klien hanya mengirim kode koli (hasil scan QR). Barang, bin asal dan
     * jumlah diisi dari koli itu sendiri agar tidak bisa diubah manual.
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        $from = (int) $this->input('from_warehouse_id');
        foreach ($items as $i => $row) {
            $code = is_array($row) ? trim((string) ($row['carton_code'] ?? '')) : '';
            if ($code === '') {
                continue;
            }
            $carton = Carton::withoutGlobalScope('warehouse_access')->where('code', mb_strtoupper(ScanCode::normalize($code)))->first();
            $items[$i]['carton_code'] = $carton?->code ?? $code;
            $items[$i]['carton_id'] = $carton && $carton->warehouse_id === $from && $carton->isActive() ? $carton->id : null;
            if ($items[$i]['carton_id']) {
                $items[$i]['product_variant_id'] = $carton->product_variant_id;
                $items[$i]['from_location_id'] = $carton->warehouse_location_id;
                $items[$i]['qty'] = $carton->qty_current;
            }
        }

        $this->merge(['items' => $items]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $from = $this->integer('from_warehouse_id');
        $to = $this->integer('to_warehouse_id');

        return [
            'from_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), new AccessibleRecord(Warehouse::class)],
            'to_warehouse_id' => ['required', 'integer', 'different:from_warehouse_id', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'transfer_date' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'print_delivery_note' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.from_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $from)],
            'items.*.to_location_id' => ['nullable', 'integer', Rule::exists('warehouse_locations', 'id')->where('warehouse_id', $to)->where('is_active', true)->where('is_receiving', 0)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.carton_code' => ['nullable', 'string', 'max:100'],
            'items.*.carton_id' => ['nullable', 'integer'],
            'items.*.stock_request_item_id' => ['nullable', 'integer', Rule::exists('stock_request_items', 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu barang.',
            'to_warehouse_id.different' => 'Gudang tujuan harus berbeda dari gudang asal.',
            'transfer_date.before_or_equal' => 'Tanggal kirim tidak boleh di masa depan.',
            'items.*.from_location_id.exists' => 'Lokasi asal harus berada di gudang asal.',
            'items.*.to_location_id.exists' => 'Lokasi tujuan harus bin simpan aktif di gudang tujuan (bukan Area Terima).',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'from_warehouse_id' => 'gudang asal',
            'to_warehouse_id' => 'gudang tujuan',
            'transfer_date' => 'tanggal kirim',
            'reference' => 'referensi',
            'notes' => 'catatan',
            'items.*.product_variant_id' => 'barang',
            'items.*.from_location_id' => 'lokasi asal',
            'items.*.to_location_id' => 'lokasi tujuan',
            'items.*.qty' => 'jumlah',
            'items.*.notes' => 'keterangan',
            'items.*.carton_code' => 'kode koli',
            'items.*.stock_request_item_id' => 'baris permintaan',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            // Kode koli harus koli aktif di gudang asal dan tidak ditulis dua kali.
            $from = (int) $this->input('from_warehouse_id');
            $seen = [];
            foreach ($this->input('items', []) as $i => $row) {
                $code = trim((string) ($row['carton_code'] ?? ''));
                if ($code === '') {
                    continue;
                }
                if (empty($row['carton_id'])) {
                    $carton = Carton::withoutGlobalScope('warehouse_access')->where('code', $code)->first();
                    $validator->errors()->add("items.{$i}.carton_code", match (true) {
                        ! $carton => "Koli {$code} tidak ditemukan.",
                        $carton->warehouse_id !== $from => "Koli {$code} berada di gudang lain, bukan gudang asal.",
                        default => "Koli {$code} sudah {$carton->statusLabel()}, tidak bisa dikirim.",
                    });
                } elseif (isset($seen[$code])) {
                    $validator->errors()->add("items.{$i}.carton_code", "Koli {$code} ditulis dua kali.");
                }
                $seen[$code] = true;
            }

            // Baris Permintaan Barang: PB harus masih terbuka, pemasok & peminta sama dengan transfer,
            // SKU sama dengan baris PB, dan total yang dikirim untuk baris itu tidak melebihi sisanya.
            $this->validateRequestItems($validator, $from, (int) $this->input('to_warehouse_id'));

            // Baris pcs tanpa scan koli hanya boleh mengambil stok lepas di bin asal; isi koli ber-QR
            // harus dikirim dengan scan QR koli supaya catatan koli ikut berpindah.
            $this->validateLooseStock($validator, $from);

            // Satu SKU boleh beberapa baris dari bin asal yang sama asal bin tujuannya beda (bin utama & cadangan),
            // atau memenuhi baris Permintaan Barang yang berbeda (dua PB untuk SKU yang sama dalam satu surat jalan).
            $keys = collect($this->input('items', []))->reject(fn ($r) => filled($r['carton_code'] ?? null))->map(fn ($r) => ($r['product_variant_id'] ?? '').':'.($r['from_location_id'] ?? '').':'.($r['to_location_id'] ?? '').':'.($r['stock_request_item_id'] ?? ''));
            if ($keys->duplicates()->isNotEmpty()) {
                $validator->errors()->add('items', 'SKU yang sama dari lokasi asal ke lokasi tujuan yang sama ditulis lebih dari sekali; gabungkan jadi satu baris.');
            }
        }];
    }

    /**
     * Di bin yang berisi koli ber-QR, pcs yang bisa dikirim tanpa scan hanya sebanyak stok lepas
     * (stok bin − isi koli aktif). Baris yang melebihi ditolak dengan petunjuk scan koli.
     */
    private function validateLooseStock(Validator $validator, int $from): void
    {
        if (! $from) {
            return;
        }
        $rows = collect($this->input('items', []))
            ->reject(fn ($r) => filled($r['carton_code'] ?? null) || empty($r['product_variant_id']))
            ->map(fn ($r, $i) => ['index' => $i, 'variant' => (int) $r['product_variant_id'], 'location' => filled($r['from_location_id'] ?? null) ? (int) $r['from_location_id'] : null, 'qty' => (int) ($r['qty'] ?? 0)]);
        if ($rows->isEmpty()) {
            return;
        }

        $loose = Cartons::looseByLocation($from);
        if ($loose->isEmpty()) {
            return;
        }

        $totals = $rows->groupBy(fn ($r) => $r['variant'].':'.($r['location'] ?? ''))->map(fn ($g) => $g->sum('qty'));
        $bins = WarehouseLocation::withoutGlobalScope('warehouse_access')->whereIn('id', $rows->pluck('location')->filter()->unique()->all())->pluck('code', 'id');

        foreach ($rows as $row) {
            $key = $row['variant'].':'.($row['location'] ?? '');
            $info = $loose[$key] ?? null;
            if (! $info || $totals[$key] <= $info['loose']) {
                continue;
            }
            $bin = $row['location'] ? 'bin '.($bins[$row['location']] ?? $row['location']) : 'stok tanpa bin';
            $validator->errors()->add("items.{$row['index']}.qty", match (true) {
                $info['stock'] < $info['carton_pcs'] => "Di {$bin} tercatat {$info['cartons']} koli ber-QR berisi {$info['carton_pcs']} pcs, lebih dari stok bin ({$info['stock']} pcs). Scan QR koli untuk mengirim koli utuh, atau perbaiki isi koli lewat menu Koli dulu.",
                $info['loose'] === 0 => "Semua stok di {$bin} ({$info['stock']} pcs) ada di {$info['cartons']} koli ber-QR. Scan QR koli untuk mengirimnya; pcs tanpa scan tidak tersedia.",
                default => "Di {$bin} hanya {$info['loose']} pcs lepas yang bisa dikirim tanpa scan; {$info['carton_pcs']} pcs lainnya ada di {$info['cartons']} koli ber-QR. Kurangi jumlah jadi maksimal {$info['loose']} atau scan QR koli untuk mengirim koli utuh.",
            });
        }
    }

    private function validateRequestItems(Validator $validator, int $from, int $to): void
    {
        $rows = collect($this->input('items', []))->filter(fn ($r) => filled($r['stock_request_item_id'] ?? null));
        if ($rows->isEmpty()) {
            return;
        }

        $items = StockRequestItem::with(['request' => fn ($q) => $q->withoutGlobalScope('warehouse_access')])
            ->whereIn('id', $rows->pluck('stock_request_item_id')->map(fn ($v) => (int) $v))->get()->keyBy('id');
        $totals = $rows->groupBy(fn ($r) => (int) $r['stock_request_item_id'])->map(fn ($g) => $g->sum(fn ($r) => (int) ($r['qty'] ?? 0)));

        foreach ($rows as $i => $row) {
            $item = $items->get((int) $row['stock_request_item_id']);
            $pb = $item?->request;
            $error = match (true) {
                ! $item || ! $pb => 'Baris permintaan tidak ditemukan.',
                ! $pb->isOpen() => "{$pb->number} berstatus {$pb->statusLabel()}, tidak bisa dikirimi barang lagi.",
                $pb->from_warehouse_id !== $from || $pb->to_warehouse_id !== $to => "{$pb->number} meminta dari gudang {$pb->fromWarehouse()->withoutGlobalScope('warehouse_access')->value('code')} ke {$pb->toWarehouse()->withoutGlobalScope('warehouse_access')->value('code')}, tidak cocok dengan gudang transfer ini.",
                (int) ($row['product_variant_id'] ?? 0) !== $item->product_variant_id => "Barang di baris ini bukan SKU yang diminta di {$pb->number}.",
                $totals[$item->id] > $item->remaining() => "Sisa {$pb->number} untuk SKU ini tinggal {$item->remaining()}; total yang dikirim ({$totals[$item->id]}) melebihi sisa.",
                default => null,
            };
            if ($error) {
                $validator->errors()->add("items.{$i}.qty", $error);
            }
        }
    }

    /**
     * @return array{header: array<string, mixed>, items: list<array<string, mixed>>}
     */
    /** Setelah dikirim, buka surat jalan otomatis (dialog cetak) di halaman detail. */
    public function wantsDeliveryNote(): bool
    {
        return $this->boolean('print_delivery_note');
    }

    public function payload(): array
    {
        $data = $this->validated();

        return [
            'header' => [
                'from_warehouse_id' => (int) $data['from_warehouse_id'],
                'to_warehouse_id' => (int) $data['to_warehouse_id'],
                'transfer_date' => $data['transfer_date'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            'items' => collect($data['items'])->map(fn ($row) => [
                'product_variant_id' => (int) $row['product_variant_id'],
                'from_location_id' => filled($row['from_location_id'] ?? null) ? (int) $row['from_location_id'] : null,
                'to_location_id' => filled($row['to_location_id'] ?? null) ? (int) $row['to_location_id'] : null,
                'qty' => (int) $row['qty'],
                'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
                'carton_id' => filled($row['carton_id'] ?? null) ? (int) $row['carton_id'] : null,
                'stock_request_item_id' => filled($row['stock_request_item_id'] ?? null) ? (int) $row['stock_request_item_id'] : null,
            ])->values()->all(),
        ];
    }
}
