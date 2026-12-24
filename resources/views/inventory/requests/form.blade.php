@php
    $blank = ['product_variant_id' => '', 'qty_requested' => '', 'notes' => ''];
    $items = collect(old('items', $record['items']))->map(fn ($row) => [...$blank, ...$row])->values();
    $rowErrors = collect($errors->getMessages())->filter(fn ($messages, $key) => str_starts_with($key, 'items.'))->map(fn ($messages) => $messages[0]);
    $edit = $record['id'] !== null;
@endphp

<x-layouts.app :title="$edit ? 'Ubah '.$record['number'] : 'Buat Permintaan Barang'">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('inventory.requests.index') }}" class="hover:text-slate-700">Permintaan Barang</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $edit ? 'Ubah '.$record['number'] : 'Buat Permintaan' }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$edit ? 'Ubah '.$record['number'] : 'Buat Permintaan Barang'" description="Catat barang yang dibutuhkan gudang peminta. Stok belum berubah; gudang pemasok mengirimnya lewat Transfer Antar Gudang." icon="heroicon-o-clipboard-document-list">
        <a href="{{ route('inventory.requests.index') }}" class="btn-secondary"><x-heroicon-o-arrow-left class="size-5" /> Kembali</a>
    </x-page-header>

    <form method="POST" action="{{ $edit ? route('inventory.requests.update', $record['id']) : route('inventory.requests.store') }}" data-dirty-guard class="space-y-6"
          x-data="{
              to: @js((string) old('to_warehouse_id', $record['to_warehouse_id'] ?? '')),
              from: @js((string) old('from_warehouse_id', $record['from_warehouse_id'] ?? '')),
              supplyOf: @js((object) $supply_of),
              items: @js($items->isEmpty() ? [$blank] : $items),
              variants: @js($variants),
              errors: @js($rowErrors),
              blank() { return @js($blank) },
              get variantOptions() { return this.variants.map(v => ({ value: v.id, text: v.label })); },
              pickRequester() { if (! this.from && this.supplyOf[this.to]) this.from = String(this.supplyOf[this.to]); },
          }">
        @csrf
        @if ($edit) @method('PUT') @endif
        <x-form-errors />

        <div class="card">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-base font-semibold text-slate-900">Informasi Permintaan</h2><p class="mt-0.5 text-sm text-slate-500">Nomor permintaan (PB) dibuat otomatis.</p></div>
            <div class="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="form-label" for="to_warehouse_id">Gudang Peminta *</label>
                    <select id="to_warehouse_id" name="to_warehouse_id" class="form-input" x-model="to" @change="pickRequester()" required>
                        <option value="">Pilih gudang</option>
                        @foreach ($requesters as $w)<option value="{{ $w->id }}">{{ $w->code }} · {{ $w->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="from_warehouse_id">Gudang Pemasok *</label>
                    <select id="from_warehouse_id" name="from_warehouse_id" class="form-input" x-model="from" required>
                        <option value="">Pilih gudang</option>
                        @foreach ($suppliers as $w)<option value="{{ $w->id }}">{{ $w->code }} · {{ $w->name }}</option>@endforeach
                    </select>
                </div>
                <div><label class="form-label" for="request_date">Tanggal Permintaan *</label><input id="request_date" type="date" name="request_date" value="{{ old('request_date', $record['request_date']) }}" class="form-input" required></div>
                <div><label class="form-label" for="needed_by">Dibutuhkan Sebelum</label><input id="needed_by" type="date" name="needed_by" value="{{ old('needed_by', $record['needed_by']) }}" class="form-input"></div>
                <div class="sm:col-span-2"><label class="form-label" for="reference">Referensi</label><input id="reference" name="reference" value="{{ old('reference', $record['reference']) }}" maxlength="100" class="form-input" placeholder="cth. PO toko / nomor permintaan lama"></div>
                <div class="sm:col-span-2"><label class="form-label" for="notes">Catatan</label><textarea id="notes" name="notes" rows="2" class="form-input">{{ old('notes', $record['notes']) }}</textarea></div>
            </div>
        </div>

        <div class="card">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-base font-semibold text-slate-900">Barang Diminta</h2></div>
            <div class="overflow-x-auto p-5 pt-4">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-[13px] text-slate-500">
                        <tr><th class="py-2 pr-2">Barang *</th><th class="px-2 py-2">Jumlah (pcs) *</th><th class="px-2 py-2">Keterangan</th><th class="py-2 pl-2"></th></tr>
                    </thead>
                    <tbody>
                        <template x-for="(item, index) in items" :key="index">
                            <tr class="align-top">
                                <td class="py-1.5 pr-2">
                                    <select class="form-input min-w-64" :name="`items[${index}][product_variant_id]`" x-model="item.product_variant_id"
                                            x-tom-select="{ options: variantOptions, value: item.product_variant_id }" data-placeholder="Cari SKU / nama barang"></select>
                                    <p class="mt-1 text-xs text-rose-600" x-show="errors[`items.${index}.product_variant_id`]" x-text="errors[`items.${index}.product_variant_id`]"></p>
                                </td>
                                <td class="px-2 py-1.5">
                                    <input type="number" step="1" min="1" class="form-input w-28" :name="`items[${index}][qty_requested]`" x-model="item.qty_requested">
                                    <p class="mt-1 text-xs text-rose-600" x-show="errors[`items.${index}.qty_requested`]" x-text="errors[`items.${index}.qty_requested`]"></p>
                                </td>
                                <td class="px-2 py-1.5"><input type="text" class="form-input min-w-40" maxlength="255" :name="`items[${index}][notes]`" x-model="item.notes"></td>
                                <td class="py-1.5 pl-2"><button type="button" class="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus baris" x-show="items.length > 1" @click="items.splice(index, 1); errors = {}"><x-heroicon-o-trash class="size-5" /></button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <button type="button" class="btn-secondary mt-3" @click="items.push(blank())"><x-heroicon-o-plus class="size-5" /> Tambah Baris</button>
            </div>
        </div>

        <div class="sticky bottom-0 flex items-center justify-end gap-3 border-t border-slate-200 bg-slate-50/90 py-4 backdrop-blur">
            <a href="{{ route('inventory.requests.index') }}" class="btn-secondary">Batal</a>
            <button type="submit" class="btn-primary"><x-heroicon-o-check class="size-5" /> {{ $edit ? 'Simpan Perubahan' : 'Simpan Permintaan' }}</button>
        </div>
    </form>
</x-layouts.app>
