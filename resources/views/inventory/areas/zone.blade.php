@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $title = "Zona {$zone->code}";
@endphp
<x-layouts.app :title="$title">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        @can('warehouses.view')
            <a href="{{ route('master.zones.index', ['warehouse' => $zone->warehouse_id]) }}" class="hover:text-slate-700">Zona</a>
        @else
            <span>Zona</span>
        @endcan
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $zone->code }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$title.($zone->name && $zone->name !== $zone->code ? ' · '.$zone->name : '')" :description="'Gudang '.$zone->warehouse->code.' · '.$zone->warehouse->name.' · '.$zone->typeLabel().($zone->movingAreaLabel() ? ' · '.$zone->movingAreaLabel() : '').' · '.$fmt($zone->racks->count()).' rak'" icon="heroicon-o-squares-2x2">
        @can('warehouses.view')
            <a href="{{ route('labels.areas', ['zones' => [$zone->id]]) }}" class="btn-secondary"><x-heroicon-o-qr-code class="size-5" /> Cetak Label A6</a>
        @endcan
        @can('warehouses.edit')
            <a href="{{ route('master.zones.edit', $zone) }}" class="btn-secondary"><x-heroicon-o-pencil-square class="size-5" /> Edit Zona</a>
        @endcan
    </x-page-header>

    @unless ($zone->is_active)
        <div class="mb-4 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
            <x-heroicon-o-exclamation-triangle class="size-5" /> Zona ini nonaktif; tidak bisa dipilih di transaksi baru.
        </div>
    @endunless

    @include('inventory.areas._summary', ['kind' => 'zona'])

    <div class="card mb-5">
        <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-view-columns class="size-5 text-slate-400" /> Rak di zona ini</h2>
            <p class="text-xs text-slate-500">Klik rak untuk melihat isi per bin.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">Rak</th>
                        <th class="h-8 px-4 py-0 font-normal text-center">Level</th>
                        <th class="h-8 px-4 py-0 font-normal text-center">Bin terisi</th>
                        <th class="h-8 px-4 py-0 font-normal text-right">SKU</th>
                        <th class="h-8 px-4 py-0 font-normal text-right">Qty</th>
                        <th class="h-8 px-4 py-0 font-normal text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($racks as $row)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2.5">
                                <a href="{{ route('areas.rack', $row['rack']) }}" class="font-mono font-medium text-slate-900 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-900">{{ $row['rack']->code }}</a>
                                @if ($row['rack']->name && $row['rack']->name !== $row['rack']->code)
                                    <span class="ml-1 text-xs text-slate-500">{{ $row['rack']->name }}</span>
                                @endif
                                @unless ($row['rack']->is_active)<span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-500">Nonaktif</span>@endunless
                            </td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-slate-600">{{ $row['rack']->levels }}</td>
                            <td class="px-4 py-2.5 text-center tabular-nums text-slate-600">{{ $fmt($row['filled']) }} / {{ $fmt($row['bins']) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-slate-900">{{ $fmt($row['skus']) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums font-semibold text-slate-900">{{ $fmt($row['qty']) }}</td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('areas.rack', $row['rack']) }}" class="btn-icon" title="Lihat isi rak"><x-heroicon-o-eye class="size-5" /></a>
                                    @can('warehouses.view')
                                        <a href="{{ route('labels.areas', ['racks' => [$row['rack']->id]]) }}" class="btn-icon" title="Cetak label A6 rak"><x-heroicon-o-qr-code class="size-5" /></a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-sm text-slate-500">Belum ada rak di zona ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @include('inventory.areas._skus')
</x-layouts.app>
