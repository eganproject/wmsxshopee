<x-layouts.app title="Hitung Manual QC">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('sales.qc.index') }}" class="hover:text-slate-700">QC Kemas</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Hitung Manual</span>
    </x-slot:breadcrumb>

    <x-page-header title="QC Kemas" description="Barang yang dihitung lewat tombol + / − di aplikasi (tanpa scan barcode) saat QC, beserta alasan dan petugasnya. Hanya pemilik izin Hitung Manual yang bisa melakukannya." icon="heroicon-o-viewfinder-circle">
        <x-reports.export-button />
    </x-page-header>

    <x-sales.qc-tabs />

    @if ($byUser->isNotEmpty())
        <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($byUser->take(4) as $stat)
                <a href="{{ request()->fullUrlWithQuery(['user' => $stat->user_id, 'page' => null]) }}" @class(['card flex items-center gap-3 px-4 py-3 hover:bg-slate-50', 'ring-2 ring-brand-200' => request('user') == $stat->user_id])>
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600"><x-heroicon-o-hand-raised class="size-5" /></span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-slate-900">{{ $stat->user?->name ?? '—' }}</p>
                        <p class="text-xs text-slate-500">{{ $stat->rows_count }} kali · {{ $stat->qty_sum }} pcs tanpa scan</p>
                    </div>
                </a>
            @endforeach
        </div>
    @endif

    <div class="card">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center">
            @if (request('user'))<input type="hidden" name="user" value="{{ request('user') }}">@endif
            <div class="relative flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari no. SO, resi, SKU atau alasan..." class="form-input pl-8">
            </div>
            <select name="warehouse" class="form-input lg:w-48" onchange="this.form.submit()" aria-label="Gudang">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected(request('warehouse') == $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-input lg:w-40" title="Dari tanggal">
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-input lg:w-40" title="Sampai tanggal">
            <div class="flex gap-2">
                <button type="submit" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> Filter</button>
                @if (request()->hasAny(['search', 'warehouse', 'from', 'to', 'user']))
                    <a href="{{ route('sales.qc.manual') }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">Waktu</th>
                        <th class="h-8 px-4 py-0 font-normal">Pesanan</th>
                        <th class="h-8 px-4 py-0 font-normal">SKU</th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Qty Manual <x-hint text="Jumlah yang dihitung dengan tombol + / −, bukan hasil scan barcode." /></span></th>
                        <th class="h-8 px-4 py-0 font-normal">Alasan</th>
                        <th class="h-8 px-4 py-0 font-normal">Sumber</th>
                        <th class="h-8 px-4 py-0 font-normal">Oleh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2.5 whitespace-nowrap text-slate-600">{{ $row->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-2.5 font-mono">
                                @can('sales.view')
                                    <a href="{{ route('sales.orders.show', $row->order) }}" class="font-medium text-brand-700 hover:underline">{{ $row->order?->number }}</a>
                                @else
                                    {{ $row->order?->number }}
                                @endcan
                                <p class="text-xs text-slate-500">{{ $row->order?->tracking_number ?? '—' }} · {{ $row->order?->warehouse?->code }}</p>
                            </td>
                            <td class="px-4 py-2.5"><p class="font-mono text-slate-700">{{ $row->variant?->sku }}</p><p class="text-xs text-slate-500">{{ $row->variant?->fullName() }}</p></td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-slate-700">{{ $row->qty }}</td>
                            <td class="cell-wrap px-4 py-2.5 text-slate-700">{{ $row->reason }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $row->sourceLabel() }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $row->user?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <x-empty-state colspan="7" icon="heroicon-o-hand-raised" title="Belum ada hitung manual" description="Barang yang dihitung tanpa scan saat QC akan tercatat di sini." />
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($rows->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $rows->links() }}</div>
        @endif
    </div>
</x-layouts.app>
