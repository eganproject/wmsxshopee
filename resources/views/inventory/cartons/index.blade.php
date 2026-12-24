@php
    $badge = fn (string $color) => match ($color) {
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-amber-50 text-amber-700',
        'sky' => 'bg-sky-50 text-sky-700',
        'violet' => 'bg-violet-50 text-violet-700',
        default => 'bg-slate-100 text-slate-600',
    };
@endphp

<x-layouts.app title="Koli">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span>Inventori</span>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Koli</span>
    </x-slot:breadcrumb>

    <x-page-header title="Koli" description="Koli berlabel QR: isi tiap koli, rak tempatnya, dan riwayatnya. Stok tetap dihitung pcs; koli hanya menunjukkan isi mana yang masih utuh." icon="heroicon-o-archive-box">
        @can('cartons.manage')
            <a href="{{ route('inventory.cartons.import') }}" class="btn-secondary"><x-heroicon-o-arrow-up-tray class="size-5" /> Impor koli lama</a>
        @endcan
    </x-page-header>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card p-4"><p class="text-xs text-slate-500">Koli utuh di rak</p><p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($summary['stored'], 0, ',', '.') }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Koli dibuka</p><p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($summary['opened'], 0, ',', '.') }}</p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Isi koli berisi</p><p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($summary['pcs'], 0, ',', '.') }} <span class="text-sm font-normal text-slate-500">pcs</span></p></div>
        <div class="card p-4"><p class="text-xs text-slate-500">Koli tanpa rak</p><p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($summary['no_bin'], 0, ',', '.') }}</p></div>
    </div>

    <div class="card">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center">
            <div class="relative flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari kode koli, SKU, rak, atau no. penerimaan..." class="form-input pl-8">
            </div>
            <select name="status" class="form-input lg:w-40" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach ($options['statuses'] as $status)
                    <option value="{{ $status['value'] }}" @selected(request('status') === $status['value'])>{{ $status['label'] }}</option>
                @endforeach
            </select>
            <select name="warehouse" class="form-input lg:w-40" onchange="this.form.submit()">
                <option value="">Semua gudang</option>
                @foreach ($options['warehouses'] as $warehouse)
                    <option value="{{ $warehouse['id'] }}" @selected(request('warehouse') == $warehouse['id'])>{{ $warehouse['code'] }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button type="submit" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> Filter</button>
                @if (request()->hasAny(['search', 'status', 'warehouse', 'receipt', 'variant']))
                    <a href="{{ route('inventory.cartons.index') }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">Kode Koli</th>
                        <th class="h-8 px-4 py-0 font-normal">SKU / Barang</th>
                        <th class="h-8 px-4 py-0 font-normal">Gudang</th>
                        <th class="h-8 px-4 py-0 font-normal">Rak</th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Isi <x-hint text="Isi sekarang / isi awal koli (pcs)." /></span></th>
                        <th class="h-8 px-4 py-0 font-normal">Status</th>
                        <th class="h-8 px-4 py-0 font-normal">Asal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($cartons as $carton)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2.5 font-mono font-medium text-slate-900"><a href="{{ route('inventory.cartons.show', $carton) }}" class="hover:text-brand-600">{{ $carton->code }}</a></td>
                            <td class="px-4 py-2.5"><p class="font-mono text-slate-900">{{ $carton->variant->sku }}</p><p class="text-xs text-slate-500">{{ $carton->variant->fullName() }}</p></td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $carton->warehouse->code }}</td>
                            <td @class(['px-4 py-2.5', 'font-mono text-slate-700' => $carton->location, 'text-slate-400' => ! $carton->location])>{{ $carton->location?->code ?? 'Tanpa bin' }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-slate-700">{{ number_format($carton->qty_current, 0, ',', '.') }} <span class="text-xs text-slate-400">/ {{ number_format($carton->qty_initial, 0, ',', '.') }}</span></td>
                            <td class="px-4 py-2.5"><span class="inline-flex cursor-help items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap {{ $badge($carton->statusColor()) }}" data-hint="{{ \App\Models\Carton::STATUSES[$carton->status]['hint'] ?? '' }}">{{ $carton->statusLabel() }}</span></td>
                            <td class="px-4 py-2.5 text-slate-600">
                                @if ($carton->receipt)
                                    <a href="{{ route('inventory.receipts.show', $carton->receipt) }}" class="font-mono text-brand-600 hover:underline">{{ $carton->receipt->number }}</a>
                                @else
                                    {{ $carton->sourceLabel() }}
                                @endif
                                <span class="block text-xs text-slate-400">{{ $carton->received_at?->format('d/m/Y H:i') }}</span>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="7" icon="heroicon-o-archive-box" title="Belum ada koli" description="Koli tercatat saat penerimaan di gudang bermode koli dengan label QR diterima, atau lewat impor koli lama." />
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($cartons->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $cartons->links() }}</div>
        @endif
    </div>
</x-layouts.app>
