@php
    $title = 'Cetak Label';
    $config = [
        'items' => $items,
        'sizes' => ['a6' => ['label' => 'A6 (105 × 148 mm)', 'width' => 105, 'height' => 148]],
        'size' => 'a6',
        'printUrl' => route('labels.areas.print'),
        'lookupUrl' => route('labels.areas.lookup'),
        'options' => ['show_children' => true, 'show_url' => true, 'show_type' => true],
    ];
@endphp

<x-layouts.app :title="$title">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $title }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$title" description="Label zona dan rak ukuran A6 berlogo Optima. QR di label membuka halaman isi zona/rak: barang, SKU, stok, dan rekomendasi restock (perlu login)." icon="heroicon-o-qr-code" />

    <x-labels.tabs />

    @error('qty')
        <div class="mb-4 flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-700">
            <x-heroicon-o-exclamation-triangle class="size-5" /> {{ $message }}
        </div>
    @enderror

    <form method="POST" action="{{ $config['printUrl'] }}" target="_blank" x-data="labelBuilder(@js($config))" @submit="if (! total) $event.preventDefault()">
        @csrf
        <div class="grid gap-5 lg:grid-cols-3">
            {{-- Daftar label --}}
            <div class="card lg:col-span-2">
                <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900">
                            <x-heroicon-o-queue-list class="size-5 text-slate-400" /> Daftar Label
                        </h2>
                        <p class="mt-0.5 text-sm text-slate-500">Satu zona atau satu rak = satu lembar A6. Pilih dari halaman Zona / Rak, cari di bawah, atau tambahkan semua zona di satu gudang / semua rak di satu zona.</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2" x-show="items.length" x-cloak>
                        <div class="flex items-center gap-1">
                            <input type="number" min="1" max="999" x-model.number="bulkQty" class="form-input w-16 text-center" data-native aria-label="Jumlah per item">
                            <button type="button" class="btn-secondary" @click="applyBulkQty()">Set semua</button>
                        </div>
                        <button type="button" class="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Kosongkan daftar" @click="items = []">
                            <x-heroicon-o-trash class="size-5" />
                        </button>
                    </div>
                </div>

                <div class="grid gap-3 border-b border-slate-100 p-4 lg:grid-cols-3">
                    <div>
                        <label class="form-label" for="label-search">Tambah zona atau rak</label>
                        <select id="label-search" x-ref="search" class="form-input" data-native data-remote="{{ $config['lookupUrl'] }}"
                                data-placeholder="Cari kode atau nama zona / rak..."></select>
                    </div>
                    <div>
                        <label class="form-label" for="label-warehouse">Semua zona di gudang</label>
                        <div class="flex gap-2">
                            <select id="label-warehouse" x-ref="warehouse" class="form-input">
                                <option value="">Pilih gudang</option>
                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}">{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                                @endforeach
                            </select>
                            <button type="button" class="btn-secondary" @click="addGroup({ warehouse: $refs.warehouse.value })" :disabled="loading" title="Tambah semua zona">
                                <x-heroicon-o-plus class="size-5" />
                            </button>
                        </div>
                    </div>
                    <div>
                        <label class="form-label" for="label-zone">Semua rak di zona</label>
                        <div class="flex gap-2">
                            <select id="label-zone" x-ref="zone" class="form-input">
                                <option value="">Pilih zona</option>
                                @foreach ($zones as $zone)
                                    <option value="{{ $zone['value'] }}">{{ $zone['text'] }}</option>
                                @endforeach
                            </select>
                            <button type="button" class="btn-secondary" @click="addGroup({ zone: $refs.zone.value })" :disabled="loading" title="Tambah semua rak">
                                <x-heroicon-o-plus class="size-5" />
                            </button>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                            <tr>
                                <th class="h-8 px-4 py-0 font-normal">Zona / Rak</th>
                                <th class="h-8 px-4 py-0 font-normal">Lokasi</th>
                                <th class="h-8 px-4 py-0 font-normal">Keterangan</th>
                                <th class="h-8 w-24 px-4 py-0 text-center font-normal"><span class="whitespace-nowrap">Lembar <x-hint text="Berapa lembar A6 yang dicetak untuk baris ini." /></span></th>
                                <th class="h-8 w-12 px-4 py-0"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(item, index) in items" :key="item.key">
                                <tr class="transition-colors" :class="item.key === flashKey ? 'bg-amber-50' : 'hover:bg-slate-50/60'">
                                    <td class="px-4 py-2 whitespace-nowrap">
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-medium ring-1" :class="item.kind === 'zone' ? 'bg-brand-50 text-brand-700 ring-brand-100' : 'bg-slate-100 text-slate-600 ring-slate-200'" x-text="item.type"></span>
                                        <span class="ml-1 font-mono font-medium text-slate-900" x-text="item.code"></span>
                                        <span class="ml-1 text-xs text-slate-500" x-show="item.name" x-text="item.name"></span>
                                        <span x-show="! item.active" class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-500">Nonaktif</span>
                                    </td>
                                    <td class="px-4 py-2 whitespace-nowrap text-slate-600" x-text="item.path"></td>
                                    <td class="px-4 py-2 whitespace-nowrap text-slate-500"><span x-text="item.detail"></span><span x-show="item.area" class="text-slate-400"> · </span><span x-text="item.area"></span></td>
                                    <td class="px-4 py-1.5">
                                        <input type="number" min="0" max="999" :name="`qty[${item.key}]`" x-model.number="item.qty" class="form-input w-20 text-center" data-native>
                                    </td>
                                    <td class="px-4 py-1.5 text-right">
                                        <button type="button" class="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus dari daftar" @click="items.splice(index, 1)">
                                            <x-heroicon-o-x-mark class="size-5" />
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="! items.length">
                                <td colspan="5" class="px-5 py-14 text-center">
                                    <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400"><x-heroicon-o-qr-code class="size-6" /></span>
                                    <p class="mt-4 font-medium text-slate-800">Belum ada label</p>
                                    <p class="text-sm text-slate-500">
                                        Pilih dari halaman <a href="{{ route('master.zones.index') }}" class="text-brand-600 hover:underline">Zona</a>
                                        atau <a href="{{ route('master.racks.index') }}" class="text-brand-600 hover:underline">Rak</a>, atau cari di atas.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Pengaturan & pratinjau --}}
            <div class="space-y-5">
                <div class="card">
                    <div class="border-b border-slate-100 px-5 py-3">
                        <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-adjustments-horizontal class="size-5 text-slate-400" /> Pengaturan</h2>
                    </div>
                    <div class="space-y-4 p-5">
                        <div class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">
                            <p class="font-medium text-slate-900">Kertas A6 · 105 × 148 mm · tegak</p>
                            <p class="mt-0.5 text-xs text-slate-500">Satu label per lembar. Atur kertas A6, margin <em>None</em>, skala 100% di dialog cetak. Bisa juga dicetak 2 label per lembar A5 atau 4 per A4 lewat opsi <em>Pages per sheet</em> di printer.</p>
                        </div>

                        <div class="space-y-2">
                            <p class="form-label mb-0">Tampilkan</p>
                            @foreach (['show_type' => 'Jenis zona / jumlah level & bin', 'show_children' => 'Daftar rak (label zona) atau bin (label rak)', 'show_url' => 'Alamat halaman di bawah QR'] as $name => $text)
                                <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-700">
                                    <input type="hidden" name="{{ $name }}" value="0">
                                    <input type="checkbox" name="{{ $name }}" value="1" x-model="options.{{ $name }}" class="form-checkbox">
                                    {{ $text }}
                                </label>
                            @endforeach
                        </div>

                        <p class="text-xs text-slate-500">QR berisi tautan ke halaman isi zona/rak. Yang membuka harus login dulu; yang belum login diarahkan ke halaman login lalu kembali ke halaman itu.</p>
                    </div>
                </div>

                <div class="card">
                    <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                        <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-eye class="size-5 text-slate-400" /> Pratinjau</h2>
                        <span class="text-xs text-slate-500">105 × 148 mm</span>
                    </div>
                    <div class="p-4">
                        <div class="flex items-center justify-center rounded-lg bg-slate-100 p-2" :style="`aspect-ratio: ${previewRatio}`">
                            <template x-if="previewUrl">
                                <iframe :src="previewUrl" class="size-full" title="Pratinjau label"></iframe>
                            </template>
                            <p x-show="! previewUrl" class="text-center text-xs text-slate-400">Pratinjau muncul setelah ada label di daftar.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="sticky bottom-0 mt-6 flex items-center justify-between gap-3 border-t border-slate-200 bg-white/90 py-3 backdrop-blur">
            <p class="text-sm text-slate-600">
                <span class="font-semibold text-slate-900" x-text="total.toLocaleString('id-ID')"></span> lembar A6
            </p>
            <button type="submit" class="btn-primary" :disabled="! total">
                <x-heroicon-o-printer class="size-5" /> Cetak Label
            </button>
        </div>
    </form>
</x-layouts.app>
