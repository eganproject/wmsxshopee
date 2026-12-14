<x-layouts.app :title="'Bin '.$code">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Bin {{ $code }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="'Bin '.$code" description="Kode bin ini ada di beberapa gudang. Pilih gudangnya." icon="heroicon-o-map-pin" />

    <div class="card divide-y divide-slate-100">
        @foreach ($bins as $bin)
            <a href="{{ route('areas.bin', ['code' => $code, 'w' => $bin->warehouse_id]) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50/60">
                <span>
                    <span class="font-medium text-slate-900">{{ $bin->warehouse->code }} · {{ $bin->warehouse->name }}</span>
                    <span class="block text-xs text-slate-500">{{ $bin->rack?->zone ? 'Zona '.$bin->rack->zone->code.' · ' : '' }}{{ $bin->rack ? 'Rak '.$bin->rack->code : 'Tanpa rak' }}</span>
                </span>
                <x-heroicon-o-chevron-right class="size-5 text-slate-400" />
            </a>
        @endforeach
    </div>
</x-layouts.app>
