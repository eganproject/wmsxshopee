{{-- Tabel SKU di zona/rak/bin beserta stok per bin, kelas perputaran, dan rekomendasi. Variabel: $skus, $summary, $missing, $warehouseId. --}}
@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $classes = \App\Support\StockAnalytics::MOVING_CLASSES;
    $tone = [
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'sky' => 'bg-sky-50 text-sky-700',
        'amber' => 'bg-amber-50 text-amber-800',
        'rose' => 'bg-rose-50 text-rose-700',
        'slate' => 'bg-slate-100 text-slate-600',
    ];
@endphp
<div class="card">
    <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
        <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-cube class="size-5 text-slate-400" /> Barang di sini</h2>
        <p class="text-xs text-slate-500">Diurutkan dari yang paling perlu perhatian. Tersedia = stok gudang dikurangi cadangan pesanan.</p>
    </div>
    @if ($skus->isEmpty())
        <div class="px-5 py-12 text-center">
            <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400"><x-heroicon-o-cube class="size-6" /></span>
            <p class="mt-4 font-medium text-slate-800">Belum ada barang di sini</p>
            <p class="text-sm text-slate-500">Stok yang diterima atau dipindah ke bin di area ini akan muncul di sini.</p>
        </div>
    @else
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                <tr>
                    <th class="h-8 px-4 py-0 font-normal">SKU / Barang</th>
                    <th class="h-8 px-4 py-0 font-normal text-right"><span class="whitespace-nowrap">Qty di sini <x-hint text="Stok fisik di bin-bin dalam area ini, dirinci per bin." /></span></th>
                    <th class="h-8 px-4 py-0 font-normal text-right"><span class="whitespace-nowrap">Tersedia gudang <x-hint text="Stok seluruh gudang dikurangi cadangan pesanan; angka kecil = stok minimum gudang bila ada." /></span></th>
                    <th class="h-8 px-4 py-0 font-normal"><span class="whitespace-nowrap">Perputaran <x-hint text="Kelas dan qty terjual {{ $summary['lookback'] }} hari terakhir, plus perkiraan berapa hari stok cukup." /></span></th>
                    <th class="h-8 px-4 py-0 font-normal">Rekomendasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($skus as $row)
                    <tr class="align-top hover:bg-slate-50/60">
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            <p class="font-mono font-medium text-slate-900">{{ $row['sku'] }}</p>
                            <p class="max-w-56 truncate text-xs text-slate-500" title="{{ $row['product_name'] }}{{ $row['variant_name'] ? ' / '.$row['variant_name'] : '' }}">{{ $row['product_name'] }}@if ($row['variant_name']) <span class="text-slate-400">/</span> {{ $row['variant_name'] }}@endif</p>
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <p class="font-semibold tabular-nums text-slate-900">{{ $fmt($row['qty']) }} <span class="text-xs font-normal text-slate-500">{{ $row['unit'] }}</span></p>
                            <p class="mt-0.5 flex flex-wrap justify-end gap-1">
                                @foreach ($row['bins'] as $bin)
                                    <a href="{{ route('areas.bin', ['code' => $bin['code'], 'w' => $warehouseId]) }}" class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] text-slate-600 hover:bg-slate-200" title="{{ $bin['fixed'] ? 'Lokasi tetap SKU ini' : 'Bukan lokasi tetap' }}">{{ $bin['code'] }} <span class="font-sans font-semibold text-slate-900">{{ $fmt($bin['qty']) }}</span>@if ($bin['fixed'])<x-heroicon-s-map-pin class="ml-0.5 inline size-3 text-brand-600" />@endif</a>
                                @endforeach
                            </p>
                        </td>
                        <td class="px-4 py-2.5 text-right tabular-nums">
                            <p class="{{ $row['below_min'] ? 'font-semibold text-rose-600' : 'text-slate-900' }}">{{ $fmt($row['available']) }}</p>
                            @if ($row['min_stock'] !== null)
                                <p class="text-xs text-slate-500">min {{ $fmt($row['min_stock']) }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">
                            @if ($row['class'])
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $tone[$classes[$row['class']]['color']] }}">{{ $classes[$row['class']]['label'] }}</span>
                                <p class="mt-1 text-xs text-slate-500">
                                    Terjual {{ $fmt($row['sold']) }}@if ($row['days_left'] !== null && $row['sold'] > 0) · cukup ±{{ $fmt($row['days_left']) }} hari @endif
                                </p>
                            @else
                                <span class="text-xs text-slate-400">Belum ada data</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">
                            <div class="flex flex-col gap-1">
                                @foreach ($row['advice'] as $advice)
                                    <span class="inline-flex w-fit rounded-md px-2 py-0.5 text-xs {{ $tone[$advice['tone']] }}">{{ $advice['text'] }}</span>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

@if ($missing->isNotEmpty())
    <div class="card mt-5">
        <div class="border-b border-slate-100 px-5 py-3">
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-map-pin class="size-5 text-amber-500" /> Seharusnya di sini, tapi kosong</h2>
            <p class="mt-0.5 text-xs text-slate-500">Lokasi tetap SKU ini ada di area ini, stoknya di sini 0, tetapi gudang masih punya stok di tempat lain. Tarik ke sini lewat Transfer Lokasi atau menu Rapikan Gudang di aplikasi Android.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">SKU / Barang</th>
                        <th class="h-8 px-4 py-0 font-normal">Lokasi tetap di sini</th>
                        <th class="h-8 px-4 py-0 font-normal text-right">Tersedia gudang</th>
                        <th class="h-8 px-4 py-0 font-normal">Perputaran</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($missing as $row)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2.5">
                                <p class="font-mono font-medium text-slate-900">{{ $row['sku'] }}</p>
                                <p class="text-xs text-slate-500">{{ $row['name'] }}</p>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs text-slate-700">{{ implode(', ', $row['bins']) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-slate-900">{{ $fmt($row['available']) }} <span class="text-xs text-slate-500">{{ $row['unit'] }}</span></td>
                            <td class="px-4 py-2.5">
                                @if ($row['class'])
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $tone[$classes[$row['class']]['color']] }}">{{ $classes[$row['class']]['label'] }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
