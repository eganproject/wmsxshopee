{{-- Tab halaman Cetak Label: produk, lokasi bin, zona & rak (sesuai hak akses). --}}
@php
    $tabs = array_filter([
        auth()->user()->can('products.view') ? ['label' => 'Label Produk', 'route' => 'labels.products', 'icon' => 'heroicon-o-cube'] : null,
        auth()->user()->can('warehouses.view') ? ['label' => 'Label Lokasi Bin', 'route' => 'labels.locations', 'icon' => 'heroicon-o-map-pin'] : null,
        auth()->user()->can('warehouses.view') ? ['label' => 'Label Zona & Rak (A6)', 'route' => 'labels.areas', 'icon' => 'heroicon-o-squares-2x2'] : null,
    ]);
@endphp
<nav class="mb-5 flex gap-5 overflow-x-auto border-b border-slate-200">
    @foreach ($tabs as $tab)
        @php($active = request()->routeIs($tab['route']))
        <a href="{{ route($tab['route']) }}"
           @class([
               '-mb-px flex items-center gap-1.5 border-b-[1.5px] pt-1 pb-2.5 text-sm whitespace-nowrap transition',
               'border-slate-900 text-slate-900' => $active,
               'border-transparent text-slate-500 hover:text-slate-900' => ! $active,
           ])>
            <x-dynamic-component :component="$tab['icon']" class="size-4" /> {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
