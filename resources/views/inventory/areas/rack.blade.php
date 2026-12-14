@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $title = "Rak {$rack->code}";
    $classes = \App\Support\StockAnalytics::MOVING_CLASSES;
    $dot = ['emerald' => 'bg-emerald-500', 'sky' => 'bg-sky-500', 'amber' => 'bg-amber-500', 'slate' => 'bg-slate-400'];
@endphp
<x-layouts.app :title="$title">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('areas.zone', $zone) }}" class="hover:text-slate-700">Zona {{ $zone->code }}</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $rack->code }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$title.($rack->name && $rack->name !== $rack->code ? ' · '.$rack->name : '')" :description="'Gudang '.$zone->warehouse->code.' · Zona '.$zone->code.($zone->name && $zone->name !== $zone->code ? ' ('.$zone->name.')' : '').($zone->movingAreaLabel() ? ' · '.$zone->movingAreaLabel() : '').' · '.$fmt($rack->levels).' level · '.$fmt($rack->locations->count()).' bin'" icon="heroicon-o-view-columns">
        <a href="{{ route('areas.zone', $zone) }}" class="btn-secondary"><x-heroicon-o-squares-2x2 class="size-5" /> Isi Zona</a>
        @can('warehouses.view')
            <a href="{{ route('labels.areas', ['racks' => [$rack->id]]) }}" class="btn-secondary"><x-heroicon-o-qr-code class="size-5" /> Cetak Label A6</a>
        @endcan
        @can('warehouses.edit')
            <a href="{{ route('master.racks.edit', $rack) }}" class="btn-secondary"><x-heroicon-o-pencil-square class="size-5" /> Edit Rak</a>
        @endcan
    </x-page-header>

    @unless ($rack->is_active)
        <div class="mb-4 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
            <x-heroicon-o-exclamation-triangle class="size-5" /> Rak ini nonaktif; tidak bisa dipilih di transaksi baru.
        </div>
    @endunless

    @include('inventory.areas._summary', ['kind' => 'rak'])

    <div class="card mb-5">
        <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-map-pin class="size-5 text-slate-400" /> Isi per bin</h2>
            <p class="text-xs text-slate-500">Urut level lalu posisi. Titik warna = kelas perputaran SKU.</p>
        </div>
        @if ($bins->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-slate-500">Rak ini belum punya lokasi bin.</p>
        @else
            <div class="grid gap-px bg-slate-100 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($bins as $bin)
                    <div class="bg-white p-3 {{ $bin['qty'] ? '' : 'bg-slate-50/70' }}">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-mono text-sm font-semibold text-slate-900"><a href="{{ route('areas.bin', ['code' => $bin['code'], 'w' => $zone->warehouse_id]) }}" class="hover:underline">{{ $bin['code'] }}</a>
                                @unless ($bin['active'])<span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 font-sans text-[11px] font-normal text-slate-500">Nonaktif</span>@endunless
                            </p>
                            <p class="text-xs text-slate-500">
                                @if ($bin['level'])Lv {{ $bin['level'] }}@endif @if ($bin['position'])· P{{ $bin['position'] }}@endif
                                · <span class="{{ $bin['qty'] ? 'font-semibold text-slate-900' : '' }}">{{ $bin['qty'] ? $fmt($bin['qty']).' pcs' : 'kosong' }}</span>@if ($bin['max_qty']) <span class="text-slate-400">/ {{ $fmt($bin['max_qty']) }}</span>@endif
                            </p>
                        </div>
                        @if ($bin['items'])
                            <ul class="mt-2 space-y-1">
                                @foreach ($bin['items'] as $item)
                                    <li class="flex items-start justify-between gap-2 text-xs">
                                        <span class="flex min-w-0 items-start gap-1.5">
                                            <span class="mt-1 size-2 shrink-0 rounded-full {{ $item['class'] ? $dot[$classes[$item['class']]['color']] : 'bg-slate-200' }}" title="{{ $item['class'] ? $classes[$item['class']]['label'] : 'Belum ada data perputaran' }}"></span>
                                            <span class="min-w-0"><span class="font-mono font-medium text-slate-900">{{ $item['sku'] }}</span> <span class="text-slate-500">{{ $item['name'] }}</span></span>
                                        </span>
                                        <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ $fmt($item['qty']) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @include('inventory.areas._skus')
</x-layouts.app>
