<x-layouts.app title="Zona Gudang">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('master.warehouses.index') }}" class="hover:text-slate-700">Master Gudang</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Zona</span>
    </x-slot:breadcrumb>

    <x-page-header title="Zona Gudang" description="Pembagian area di setiap gudang. Klik nama zona untuk melihat isinya." icon="heroicon-o-squares-2x2">
        <a href="{{ route('labels.areas', request()->only(['search', 'warehouse', 'type']) + ['all' => 'zones']) }}" class="btn-secondary" title="Cetak label A6 berlogo dengan QR untuk semua zona hasil filter">
            <x-heroicon-o-qr-code class="size-5" /> Cetak Label A6 ({{ number_format($zones->total(), 0, ',', '.') }})
        </a>
        @can('warehouses.create')
            <a href="{{ route('master.locations.import') }}" class="btn-secondary">
                <x-heroicon-o-arrow-up-tray class="size-5" /> Impor Excel / CSV
            </a>
            <a href="{{ route('master.zones.create', ['warehouse' => request('warehouse')]) }}" class="btn-primary">
                <x-heroicon-o-plus class="size-5" /> Tambah Zona
            </a>
        @endcan
    </x-page-header>

    <x-master.warehouse-tabs />

    <div class="card" x-data="{ selected: [] }">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-center">
            <div class="relative flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari kode atau nama zona..." class="form-input pl-8">
            </div>
            <select name="warehouse" class="form-input md:w-56" onchange="this.form.submit()">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected(request('warehouse') == $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                @endforeach
            </select>
            <select name="type" class="form-input md:w-52" onchange="this.form.submit()">
                <option value="">Semua jenis</option>
                @foreach (\App\Models\WarehouseZone::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button type="submit" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> Filter</button>
                @if (request()->hasAny(['search', 'warehouse', 'type']))
                    <a href="{{ route('master.zones.index') }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
                @endif
            </div>
        </form>

        <x-labels.selection-bar route="labels.areas" param="zones">
            @can('warehouses.delete')
                <form id="bulk-delete-zones" method="POST" action="{{ route('master.zones.destroy.bulk', request()->only(['warehouse', 'type', 'search'])) }}">
                    @csrf @method('DELETE')
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="zones[]" :value="id">
                    </template>
                    <button type="button" class="btn-secondary text-rose-600 hover:bg-rose-50"
                            @click="$dispatch('confirm', {
                                form: 'bulk-delete-zones',
                                title: 'Hapus zona terpilih?',
                                message: `${selected.length} zona akan dihapus permanen beserta rak dan bin kosong di dalamnya.\nZona yang masih berisi stok, dipakai sebagai lokasi tetap SKU, atau dirujuk dokumen akan dilewati dan dilaporkan.`,
                                confirmText: 'Hapus',
                            })">
                        <x-heroicon-o-trash class="size-5" /> Hapus Terpilih
                    </button>
                </form>
            @endcan
        </x-labels.selection-bar>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <x-labels.select-all :ids="$zones->pluck('id')" />
                        <th class="h-8 px-4 py-0 font-normal">Zona</th>
                        <th class="h-8 px-4 py-0 font-normal">Gudang</th>
                        <th class="h-8 px-4 py-0 font-normal"><span class="whitespace-nowrap">Jenis <x-hint text="Fungsi area, misalnya Penerimaan, Penyimpanan, Picking, Packing, Pengiriman, Karantina atau Retur." /></span></th>
                        <th class="h-8 px-4 py-0 font-normal text-center"><span class="whitespace-nowrap">Rak <x-hint text="Jumlah rak di zona ini." /></span></th>
                        <th class="h-8 px-4 py-0 font-normal text-center"><span class="whitespace-nowrap">Jalur <x-hint text="Nomor urut zona di jalur jalan picker. Picking list diurutkan zona → rak → level → posisi memakai nomor ini; kosong = urut kode." /></span></th>
                        <th class="h-8 px-4 py-0 font-normal"><span class="whitespace-nowrap">Status <x-hint text="Data nonaktif tidak bisa dipilih di transaksi baru, tapi riwayatnya tetap tersimpan." /></span></th>
                        <th class="h-8 px-4 py-0 font-normal text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($zones as $zone)
                        <tr class="hover:bg-slate-50/60">
                            <td class="w-10 py-2.5 pr-0 pl-4"><input type="checkbox" class="form-checkbox block" value="{{ $zone->id }}" x-model="selected" aria-label="Pilih"></td>
                            <td class="px-4 py-2.5">
                                <a href="{{ \App\Support\Frontend::url('areas.zone', $zone) }}" class="font-medium text-slate-900 hover:underline">{{ $zone->name }}</a>
                                <p class="font-mono text-xs text-slate-500">{{ $zone->code }}</p>
                            </td>
                            <td class="cell-wrap px-4 py-2.5 text-slate-600">{{ $zone->warehouse->code }} · {{ $zone->warehouse->name }}</td>
                            <td class="px-4 py-2.5">
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{{ $zone->typeLabel() }}</span>
                                @if ($zone->moving_area)
                                    <span class="ml-1 rounded-full px-2.5 py-0.5 text-xs font-medium {{ match ($zone->moving_area) { 'fast' => 'bg-emerald-50 text-emerald-700', 'slow' => 'bg-amber-50 text-amber-700', default => 'bg-slate-100 text-slate-600' } }}">{{ $zone->movingAreaLabel() }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                <a href="{{ route('master.racks.index', ['zone' => $zone->id]) }}" class="font-medium text-slate-900 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-900">{{ $zone->racks_count }}</a>
                            </td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-slate-700">{{ $zone->sort_order ?? '—' }}</td>
                            <td class="px-4 py-2.5"><x-status-badge :active="$zone->is_active" /></td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ \App\Support\Frontend::url('areas.zone', $zone) }}" class="btn-icon" title="Lihat isi zona">
                                        <x-heroicon-o-eye class="size-5" />
                                    </a>
                                    <a href="{{ route('labels.areas', ['zones' => [$zone->id]]) }}" class="btn-icon" title="Cetak label A6">
                                        <x-heroicon-o-qr-code class="size-5" />
                                    </a>
                                    @can('warehouses.create')
                                        <a href="{{ route('master.racks.create', ['zone' => $zone->id]) }}" class="btn-icon" title="Tambah rak di zona ini">
                                            <x-heroicon-o-plus-circle class="size-5" />
                                        </a>
                                    @endcan
                                    @can('warehouses.edit')
                                        <a href="{{ route('master.zones.edit', $zone) }}" class="btn-icon" title="Edit">
                                            <x-heroicon-o-pencil-square class="size-5" />
                                        </a>
                                    @endcan
                                    @can('warehouses.delete')
                                        <form id="delete-{{ $zone->id }}" method="POST" action="{{ route('master.zones.destroy', $zone) }}">
                                            @csrf @method('DELETE')
                                        </form>
                                        <button type="button" class="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus"
                                                @click="$dispatch('confirm', {
                                                    form: 'delete-{{ $zone->id }}',
                                                    title: 'Hapus zona?',
                                                    message: @js("Zona {$zone->name} akan dihapus permanen".($zone->racks_count ? " beserta {$zone->racks_count} rak dan bin kosong di dalamnya." : '.')),
                                                    confirmText: 'Hapus',
                                                })">
                                            <x-heroicon-o-trash class="size-5" />
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="8" icon="heroicon-o-squares-2x2" title="Belum ada zona" description="Tambahkan zona untuk membagi area gudang." :ignore="['warehouse']" :reset-url="route('master.zones.index', ['warehouse' => request('warehouse')])">
                            @can('warehouses.create')
                                <a href="{{ route('master.zones.create', ['warehouse' => request('warehouse')]) }}" class="btn-primary"><x-heroicon-o-plus class="size-5" /> Tambah Zona</a>
                            @endcan
                        </x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($zones->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $zones->links() }}</div>
        @endif
    </div>
</x-layouts.app>
