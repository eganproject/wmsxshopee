{{-- Kartu ringkasan isi zona/rak. Variabel: $summary, $kind ('zona'|'rak'). --}}
@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $classes = \App\Support\StockAnalytics::MOVING_CLASSES;
    $text = ['emerald' => 'text-emerald-600', 'sky' => 'text-sky-600', 'amber' => 'text-amber-600', 'slate' => 'text-slate-500'];
@endphp
<div class="mb-5 grid gap-3 grid-cols-2 lg:grid-cols-4">
    <div class="card p-4">
        <p class="text-xs text-slate-500">SKU di {{ $kind }} ini</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $fmt($summary['skus']) }}</p>
        <p class="mt-1 text-xs text-slate-500">Total {{ $fmt($summary['qty']) }} pcs</p>
    </div>
    <div class="card p-4">
        <p class="text-xs text-slate-500">Bin terisi</p>
        <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $fmt($summary['filled']) }} <span class="text-sm font-normal text-slate-500">/ {{ $fmt($summary['bins']) }}</span></p>
        <p class="mt-1 text-xs text-slate-500">{{ $fmt($summary['empty']) }} bin kosong</p>
    </div>
    <div class="card p-4">
        <p class="flex items-center gap-1 text-xs text-slate-500">Perlu restock <x-hint text="SKU di sini yang saran belinya > 0 menurut laporan Saran Pembelian (stok minimum per gudang + rata-rata penjualan)." /></p>
        <p class="mt-1 text-2xl font-semibold tabular-nums {{ $summary['restock'] ? 'text-rose-600' : 'text-emerald-600' }}">{{ $fmt($summary['restock']) }}</p>
        <p class="mt-1 text-xs text-slate-500">{{ $summary['missing'] ? $fmt($summary['missing']).' SKU seharusnya di sini tapi kosong' : 'Semua lokasi tetap terisi' }}</p>
    </div>
    <div class="card p-4">
        <p class="flex items-center gap-1 text-xs text-slate-500">Perputaran {{ $summary['lookback'] }} hari <x-hint text="Kelas Fast / Medium / Slow / Tidak Bergerak dari laporan Fast/Slow Moving gudang ini." /></p>
        <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-sm tabular-nums">
            @foreach ($classes as $key => $meta)
                <span class="{{ $text[$meta['color']] }}"><span class="font-semibold">{{ $fmt($summary['classes'][$key]) }}</span> <span class="text-xs">{{ ['fast' => 'Fast', 'medium' => 'Medium', 'slow' => 'Slow', 'dead' => 'Dead'][$key] }}</span></span>
            @endforeach
        </div>
        @if ($summary['area'])
            <p class="mt-1 text-xs text-slate-500">Ditandai {{ \App\Models\WarehouseZone::MOVING_AREAS[$summary['area']] ?? $summary['area'] }}</p>
        @endif
    </div>
</div>
