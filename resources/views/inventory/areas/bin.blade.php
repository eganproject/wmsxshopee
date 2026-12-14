@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $title = "Bin {$bin->code}";
    $rack = $bin->rack;
    $path = collect([
        'Gudang '.$bin->warehouse->code,
        $zone ? 'Zona '.$zone->code : null,
        $rack ? 'Rak '.$rack->code : null,
    ])->filter()->join(' · ');
    $detail = collect([
        $bin->level ? "Level {$bin->level}" : null,
        $bin->position ? "Posisi {$bin->position}" : null,
        $bin->typeLabel(),
        $bin->max_qty ? 'Kapasitas '.$fmt($bin->max_qty) : null,
    ])->filter()->join(' · ');
@endphp
<x-layouts.app :title="$title">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        @if ($zone)
            <x-heroicon-o-chevron-right class="size-3.5" />
            <a href="{{ route('areas.zone', $zone) }}" class="hover:text-slate-700">Zona {{ $zone->code }}</a>
        @endif
        @if ($rack)
            <x-heroicon-o-chevron-right class="size-3.5" />
            <a href="{{ route('areas.rack', $rack) }}" class="hover:text-slate-700">Rak {{ $rack->code }}</a>
        @endif
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $bin->code }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$title" :description="$path.' · '.$detail" icon="heroicon-o-map-pin">
        @if ($rack)
            <a href="{{ route('areas.rack', $rack) }}" class="btn-secondary"><x-heroicon-o-view-columns class="size-5" /> Isi Rak</a>
        @endif
        @can('warehouses.view')
            <a href="{{ route('labels.locations', ['locations' => [$bin->id]]) }}" class="btn-secondary"><x-heroicon-o-qr-code class="size-5" /> Cetak Label</a>
        @endcan
        @can('warehouses.edit')
            <a href="{{ route('master.locations.edit', $bin) }}" class="btn-secondary"><x-heroicon-o-pencil-square class="size-5" /> Edit Bin</a>
        @endcan
    </x-page-header>

    @unless ($bin->is_active)
        <div class="mb-4 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
            <x-heroicon-o-exclamation-triangle class="size-5" /> Bin ini nonaktif; tidak bisa dipilih di transaksi baru.
        </div>
    @endunless

    <div class="mb-5 grid gap-3 grid-cols-2 lg:grid-cols-4">
        <div class="card p-4">
            <p class="text-xs text-slate-500">Stok di bin ini</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $fmt($summary['qty']) }} <span class="text-sm font-normal text-slate-500">pcs</span></p>
            <p class="mt-1 text-xs text-slate-500">{{ $fmt($summary['skus']) }} SKU{{ $bin->max_qty ? ' · '.$fmt(max(0, $bin->max_qty - $summary['qty'])).' sisa kapasitas' : '' }}</p>
        </div>
        <div class="card p-4">
            <p class="flex items-center gap-1 text-xs text-slate-500">Mutasi 30 hari <x-hint text="Jumlah baris mutasi yang menyentuh bin ini 30 hari terakhir: masuk (penerimaan, transfer masuk) dan keluar (pesanan, transfer keluar)." /></p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $fmt($recent['moves']) }}</p>
            <p class="mt-1 text-xs"><span class="text-emerald-600">+{{ $fmt($recent['in']) }} masuk</span> · <span class="text-rose-600">−{{ $fmt($recent['out']) }} keluar</span></p>
        </div>
        <div class="card p-4">
            <p class="text-xs text-slate-500">Mutasi terakhir</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $recent['last_at'] ? \Carbon\Carbon::parse($recent['last_at'])->translatedFormat('d M') : '—' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $recent['last_at'] ? \Carbon\Carbon::parse($recent['last_at'])->diffForHumans() : 'Belum pernah ada mutasi' }}</p>
        </div>
        <div class="card p-4">
            <p class="flex items-center gap-1 text-xs text-slate-500">Perlu restock <x-hint text="SKU di bin ini yang saran belinya > 0 menurut laporan Saran Pembelian." /></p>
            <p class="mt-1 text-2xl font-semibold tabular-nums {{ $summary['restock'] ? 'text-rose-600' : 'text-emerald-600' }}">{{ $fmt($summary['restock']) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $summary['missing'] ? $fmt($summary['missing']).' SKU seharusnya di sini tapi kosong' : ($summary['area'] ? 'Ditandai '.(\App\Models\WarehouseZone::MOVING_AREAS[$summary['area']] ?? $summary['area']) : 'Semua lokasi tetap terisi') }}</p>
        </div>
    </div>

    @include('inventory.areas._skus')

    <div class="card mt-5">
        <div class="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900"><x-heroicon-o-clock class="size-5 text-slate-400" /> Riwayat mutasi bin</h2>
            <p class="text-xs text-slate-500">Terbaru di atas. Transfer menampilkan bin asal / tujuan.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">Tanggal</th>
                        <th class="h-8 px-4 py-0 font-normal">Jenis</th>
                        <th class="h-8 px-4 py-0 font-normal">SKU / Barang</th>
                        <th class="h-8 px-4 py-0 font-normal text-right">Masuk</th>
                        <th class="h-8 px-4 py-0 font-normal text-right">Keluar</th>
                        <th class="h-8 px-4 py-0 font-normal">Dokumen / Referensi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($ledger as $row)
                        @php
                            $item = $row->stock_movement_item_id ? $items->get($row->stock_movement_item_id) : null;
                            $other = null;
                            if ($item && $row->type === 'transfer') {
                                $other = $row->qty_out > 0 ? ($item->toLocation ? 'ke '.$item->toLocation->code : null) : ($item->fromLocation ? 'dari '.$item->fromLocation->code : null);
                            }
                        @endphp
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2.5 whitespace-nowrap text-slate-600">{{ $row->movement_date->format('d/m/Y') }}</td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <x-inventory.type-badge :type="$row->type" />
                                @if ($other)<p class="mt-0.5 font-mono text-[11px] text-slate-500">{{ $other }}</p>@endif
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <p class="font-mono font-medium text-slate-900">{{ $row->variant?->sku ?? '—' }}</p>
                                <p class="text-xs text-slate-500">{{ $row->variant?->product?->name }}{{ $row->variant?->name ? ' / '.$row->variant->name : '' }}</p>
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-emerald-600">{{ $row->qty_in ? '+'.$fmt($row->qty_in) : '' }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums text-rose-600">{{ $row->qty_out ? '−'.$fmt($row->qty_out) : '' }}</td>
                            <td class="px-4 py-2.5 whitespace-nowrap text-slate-600">
                                @can('inventory.view')
                                    <a href="{{ route('inventory.movements.show', $row->stock_movement_id) }}" class="font-mono text-brand-600 hover:underline">{{ $row->movement?->number }}</a>
                                @else
                                    <span class="font-mono">{{ $row->movement?->number }}</span>
                                @endcan
                                @if ($row->movement?->reference)<span class="text-xs text-slate-500"> · {{ $row->movement->reference }}</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-10 text-center text-sm text-slate-500">Belum ada mutasi yang menyentuh bin ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($ledger->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $ledger->links() }}</div>
        @endif
    </div>
</x-layouts.app>
