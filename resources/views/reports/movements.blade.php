@php
    $fmt = fn ($value) => number_format((int) $value, 0, ',', '.');
    $signed = fn ($value) => ((int) $value > 0 ? '+' : '').number_format((int) $value, 0, ',', '.');
    $money = fn ($value) => 'Rp '.number_format(round((float) $value), 0, ',', '.');
@endphp

<x-layouts.app title="Pergerakan Barang">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('reports.index') }}" class="hover:text-slate-700">Laporan</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Pergerakan Barang</span>
    </x-slot:breadcrumb>

    <x-page-header title="Pergerakan Barang" :description="'Saldo awal, masuk, keluar dan penyesuaian per barang, '.$from->translatedFormat('d M Y').' sampai '.$to->translatedFormat('d M Y').'.'" icon="heroicon-o-presentation-chart-line">
        <x-reports.export-button />
    </x-page-header>

    <x-reports.tabs />

    <div @class(['mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3', 'lg:grid-cols-7' => $income, 'lg:grid-cols-6' => ! $income])>
        @foreach (['opening' => 'Saldo Awal', 'qty_in' => 'Masuk', 'qty_out' => 'Keluar', 'adjusted' => 'Penyesuaian', 'closing' => 'Saldo Akhir'] as $key => $label)
            <div class="card p-4">
                <p class="text-xs text-slate-500">{{ $label }}</p>
                <p @class([
                    'mt-1 text-xl font-semibold tabular-nums',
                    'text-emerald-600' => $key === 'qty_in',
                    'text-rose-600' => $key === 'qty_out',
                    'text-amber-600' => $key === 'adjusted' && $totals->adjusted != 0,
                    'text-slate-900' => in_array($key, ['opening', 'closing']) || ($key === 'adjusted' && $totals->adjusted == 0),
                ])>{{ $key === 'adjusted' ? $signed($totals->adjusted) : $fmt($totals->{$key}) }}</p>
            </div>
        @endforeach
        <div class="card p-4">
            <p class="text-xs text-slate-500">Omset</p>
            <p class="mt-1 text-xl font-semibold tabular-nums text-slate-900">{{ $money($totals->revenue) }}</p>
        </div>
        @if ($income)
            <div class="card p-4">
                <p class="text-xs text-slate-500">Dana Diterima <span class="text-slate-400">(Shopee)</span></p>
                <p class="mt-1 text-xl font-semibold tabular-nums text-emerald-600">{{ $money($totals->received) }}</p>
                @if ((float) $totals->unsettled > 0)
                    <p class="mt-1 text-[11px] text-slate-400">Omset {{ $money($totals->unsettled) }} belum ada data dana diterima.</p>
                @endif
            </div>
        @endif
    </div>

    <div class="card">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center">
            <div class="relative flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari SKU atau nama produk..." class="form-input pl-8">
            </div>
            <select name="warehouse" class="form-input lg:w-48" onchange="this.form.submit()">
                <option value="">Semua gudang</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected(request('warehouse') == $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-input lg:w-40" title="Dari tanggal">
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-input lg:w-40" title="Sampai tanggal">
            <label class="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600">
                <input type="checkbox" name="all" value="1" class="form-checkbox" @checked(request()->boolean('all')) onchange="this.form.submit()"> Termasuk yang tidak bergerak
            </label>
            <div class="flex gap-2">
                <button type="submit" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> Filter</button>
                @if (request()->hasAny(['search', 'warehouse', 'from', 'to', 'all']))
                    <a href="{{ route('reports.movements') }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">SKU</th>
                        <th class="h-8 px-4 py-0 font-normal">Produk / Varian</th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Saldo <span class="whitespace-nowrap">Awal <x-hint text="Stok di awal rentang tanggal yang dipilih." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Masuk <x-hint text="Barang Masuk (penerimaan, retur penjualan, stok awal), hasil perbaikan dan hasil rakitan." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Keluar <x-hint text="Pesanan dikirim, barang pindah ke rusak, dan bahan yang dipakai untuk rakitan." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Penyesuaian <x-hint text="Koreksi stok dari penyesuaian manual dan hasil stock opname (bisa plus atau minus)." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Saldo <span class="whitespace-nowrap">Akhir <x-hint text="Stok di akhir rentang tanggal. Selain kolom di kiri, ikut menghitung transfer antar gudang yang masuk / keluar." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Omset <x-hint text="Harga jual × jumlah dari pesanan yang dikirim pada periode ini (Shopee: harga setelah diskon produk, TikTok: harga jual, manual: harga di pesanan). Belum dipotong ongkir, voucher dan biaya marketplace. Barang Keluar Manual tidak dihitung. Harga paket dibagi ke isi paket sebanding jumlah unitnya." /></span></th>
                        @if ($income)
                            <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Dana Diterima <x-hint text="Dana diterima penjual (escrow) dari Shopee, dibagi ke tiap SKU sebanding porsi omsetnya di pesanan. Pesanan TikTok dan manual belum punya angka ini, jadi tidak ikut dihitung." /></span></th>
                        @endif
                        <th class="h-8 px-4 py-0 text-right font-normal">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2.5 font-mono font-medium text-slate-900">{{ $row->sku }}</td>
                            <td class="px-4 py-2.5">
                                <p class="text-slate-900">{{ $row->product_name }}</p>
                                @if ($row->variant_name)
                                    <p class="text-xs text-slate-500">{{ $row->variant_name }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-slate-600">{{ $fmt($row->opening) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums {{ $row->qty_in ? 'text-emerald-600' : 'text-slate-400' }}">{{ $fmt($row->qty_in) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums {{ $row->qty_out ? 'text-rose-600' : 'text-slate-400' }}">{{ $fmt($row->qty_out) }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums {{ $row->adjusted ? 'text-amber-600' : 'text-slate-400' }}">{{ $signed($row->adjusted) }}</td>
                            <td class="px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">{{ $fmt($row->closing) }} <span class="text-xs font-normal text-slate-500">{{ $row->unit_code }}</span></td>
                            <td class="px-4 py-2.5 text-right tabular-nums {{ (float) $row->revenue > 0 ? 'text-slate-900' : 'text-slate-400' }}">{{ $money($row->revenue) }}</td>
                            @if ($income)
                                <td class="px-4 py-2.5 text-right tabular-nums {{ (float) $row->received > 0 ? 'text-emerald-600' : 'text-slate-400' }}">{{ $money($row->received) }}</td>
                            @endif
                            <td class="px-4 py-2.5">
                                <div class="flex justify-end">
                                    @can('inventory.view')
                                        <a href="{{ route('inventory.stock-card.index', array_filter(['variant' => $row->product_variant_id, 'warehouse' => request('warehouse'), 'from' => $from->toDateString(), 'to' => $to->toDateString()])) }}" class="btn-icon" title="Kartu stok">
                                            <x-heroicon-o-document-chart-bar class="size-5" />
                                        </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state :colspan="$income ? 10 : 9" icon="heroicon-o-presentation-chart-line" title="Tidak ada pergerakan" description="Tidak ada mutasi stok pada rentang tanggal ini." />
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($rows->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $rows->links() }}</div>
        @endif
    </div>

    <p class="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
        <x-heroicon-o-information-circle class="size-4" /> Transfer antar lokasi di gudang yang sama tidak mengubah saldo, jadi tidak dihitung sebagai masuk atau keluar.
        Omset dihitung dari pesanan penjualan yang stoknya keluar pada periode ini; retur tidak dikurangkan.
    </p>
</x-layouts.app>
