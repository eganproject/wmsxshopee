@php($fmt = fn ($n) => number_format((int) $n, 0, ',', '.'))
<x-layouts.app title="Permintaan Barang">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span>Inventori</span>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Permintaan Barang</span>
    </x-slot:breadcrumb>

    <x-page-header title="Permintaan Barang" description="Gudang peminta mencatat barang yang dibutuhkan dari gudang pemasok. Pengiriman (boleh sebagian) memakai Transfer Antar Gudang beserta surat jalannya." icon="heroicon-o-clipboard-document-list">
        @can('requests.create')
            <a href="{{ route('inventory.requests.create') }}" class="btn-primary"><x-heroicon-o-plus class="size-5" /> Buat Permintaan</a>
        @endcan
    </x-page-header>

    <div class="card">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center">
            <div class="relative flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400" />
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari no. permintaan, referensi, atau SKU..." class="form-input pl-11">
            </div>
            <select name="status" class="form-input lg:w-48" onchange="this.form.submit()">
                <option value="">Semua status</option>
                <option value="open" @selected(request('status') === 'open')>Masih terbuka</option>
                @foreach ($statuses as $value => $meta)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $meta['label'] }}</option>
                @endforeach
            </select>
            <select name="warehouse" class="form-input lg:w-48" onchange="this.form.submit()">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected(request('warehouse') == $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button type="submit" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> Filter</button>
                @if (request()->hasAny(['search', 'status', 'warehouse']))
                    <a href="{{ route('inventory.requests.index') }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="px-5 py-3">No. Permintaan</th>
                        <th class="px-5 py-3">Tanggal</th>
                        <th class="px-5 py-3">Pemasok</th>
                        <th class="px-5 py-3">Peminta</th>
                        <th class="px-5 py-3 text-right">Diminta</th>
                        <th class="px-5 py-3 text-right">Dikirim</th>
                        <th class="px-5 py-3 text-right">Diterima</th>
                        <th class="px-5 py-3 text-right">Sisa</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($requests as $request)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3.5 font-mono font-medium text-slate-900"><a href="{{ route('inventory.requests.show', $request) }}" class="hover:text-brand-600">{{ $request->number }}</a></td>
                            <td class="px-5 py-3.5 whitespace-nowrap text-slate-600">{{ $request->request_date->format('d/m/Y') }}</td>
                            <td class="px-5 py-3.5 text-slate-600">{{ $request->fromWarehouse?->code }}</td>
                            <td class="px-5 py-3.5 text-slate-600">{{ $request->toWarehouse?->code }}</td>
                            <td class="px-5 py-3.5 text-right tabular-nums text-slate-700">{{ $fmt($request->items_sum_qty_requested) }}</td>
                            <td class="px-5 py-3.5 text-right tabular-nums text-slate-700">{{ $fmt($request->items_sum_qty_sent) }}</td>
                            <td class="px-5 py-3.5 text-right tabular-nums text-slate-700">{{ $fmt($request->items_sum_qty_received) }}</td>
                            <td class="px-5 py-3.5 text-right tabular-nums font-medium text-slate-900">{{ $fmt(max(0, $request->items_sum_qty_requested - $request->items_sum_qty_sent)) }}</td>
                            <td class="px-5 py-3.5"><x-inventory.request-status :request="$request" /></td>
                        </tr>
                    @empty
                        <x-empty-state colspan="9" icon="heroicon-o-clipboard-document-list" title="Belum ada permintaan barang" description="Buat permintaan dari gudang peminta; gudang pemasok mengirimnya lewat Transfer Antar Gudang." />
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($requests->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $requests->links() }}</div>
        @endif
    </div>
</x-layouts.app>
