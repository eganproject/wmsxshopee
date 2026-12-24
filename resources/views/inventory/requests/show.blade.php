@php($fmt = fn ($n) => number_format((int) $n, 0, ',', '.'))
<x-layouts.app :title="$request->number">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('inventory.requests.index') }}" class="hover:text-slate-700">Permintaan Barang</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $request->number }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="$request->number" description="{{ $request->fromWarehouse->code }} → {{ $request->toWarehouse->code }}" icon="heroicon-o-clipboard-document-list">
        <a href="{{ route('inventory.requests.index') }}" class="btn-secondary"><x-heroicon-o-arrow-left class="size-5" /> Kembali</a>
        @if ($canSend && $request->items->sum(fn ($i) => $i->remaining()) > 0)
            <a href="{{ \App\Support\Inventory\StockRequests::sendUrl([$request->id]) }}" class="btn-primary"><x-heroicon-o-truck class="size-5" /> Kirim Sebagian / Semua</a>
        @endif
        @if ($canManage && $request->isEditable())
            <a href="{{ route('inventory.requests.edit', $request) }}" class="btn-secondary"><x-heroicon-o-pencil-square class="size-5" /> Ubah</a>
        @endif
        @if ($canManage && $request->isOpen())
            <form method="POST" action="{{ route('inventory.requests.close', $request) }}" data-confirm="Tutup {{ $request->number }}? Sisa yang belum dikirim tidak akan dikirim.">
                @csrf
                <button type="submit" class="btn-secondary text-rose-600"><x-heroicon-o-x-circle class="size-5" /> Tutup</button>
            </form>
        @endif
    </x-page-header>

    <div class="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div><p class="text-xs text-slate-500">Status</p><div class="mt-1"><x-inventory.request-status :request="$request" /></div></div>
        <div><p class="text-xs text-slate-500">Tanggal Permintaan</p><p class="mt-1 text-sm font-medium text-slate-900">{{ $request->request_date->translatedFormat('d F Y') }}</p></div>
        <div><p class="text-xs text-slate-500">Dibutuhkan</p><p class="mt-1 text-sm font-medium text-slate-900">{{ $request->needed_by?->translatedFormat('d F Y') ?? '—' }}</p></div>
        <div><p class="text-xs text-slate-500">Referensi</p><p class="mt-1 text-sm text-slate-700">{{ $request->reference ?? '—' }}</p></div>
        <div><p class="text-xs text-slate-500">Gudang Pemasok</p><p class="mt-1 text-sm font-medium text-slate-900">{{ $request->fromWarehouse->code }} <span class="font-normal text-slate-500">{{ $request->fromWarehouse->name }}</span></p></div>
        <div><p class="text-xs text-slate-500">Gudang Peminta</p><p class="mt-1 text-sm font-medium text-slate-900">{{ $request->toWarehouse->code }} <span class="font-normal text-slate-500">{{ $request->toWarehouse->name }}</span></p></div>
        <div><p class="text-xs text-slate-500">Dibuat oleh</p><p class="mt-1 text-sm text-slate-700">{{ $request->creator?->name ?? '—' }} · {{ $request->created_at->format('d/m/Y H:i') }}</p></div>
        @if ($request->closed_at)
            <div><p class="text-xs text-slate-500">Ditutup</p><p class="mt-1 text-sm text-rose-600">{{ $request->closed_at->format('d/m/Y H:i') }}{{ $request->close_reason ? ' · '.$request->close_reason : '' }}</p></div>
        @endif
        @if ($request->notes)
            <div class="sm:col-span-2 lg:col-span-4"><p class="text-xs text-slate-500">Catatan</p><p class="mt-1 text-sm whitespace-pre-line text-slate-700">{{ $request->notes }}</p></div>
        @endif
    </div>

    <div class="card mb-6">
        <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-base font-semibold text-slate-900">Barang Diminta</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="px-5 py-3">SKU</th>
                        <th class="px-5 py-3">Produk / Varian</th>
                        <th class="px-5 py-3 text-right">Diminta</th>
                        <th class="px-5 py-3 text-right">Dikirim</th>
                        <th class="px-5 py-3 text-right">Diterima</th>
                        <th class="px-5 py-3 text-right">Sisa</th>
                        <th class="px-5 py-3">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($request->items as $item)
                        <tr>
                            <td class="px-5 py-3 font-mono font-medium text-slate-900">{{ $item->variant->sku }}</td>
                            <td class="cell-wrap px-5 py-3"><p class="font-medium text-slate-900">{{ $item->variant->product->name }}</p><p class="text-xs text-slate-500">{{ $item->variant->name }}</p></td>
                            <td class="px-5 py-3 text-right tabular-nums text-slate-900">{{ $fmt($item->qty_requested) }} <span class="text-xs text-slate-500">{{ $item->variant->product->unit?->code }}</span></td>
                            <td class="px-5 py-3 text-right tabular-nums text-slate-700">{{ $fmt($item->qty_sent) }}</td>
                            <td class="px-5 py-3 text-right tabular-nums text-slate-700">{{ $fmt($item->qty_received) }}</td>
                            <td class="px-5 py-3 text-right tabular-nums font-medium {{ $item->remaining() ? 'text-amber-700' : 'text-emerald-700' }}">{{ $fmt($item->remaining()) }}</td>
                            <td class="cell-wrap px-5 py-3 text-slate-600">{{ $item->notes ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-base font-semibold text-slate-900">Pengiriman</h2><p class="mt-0.5 text-sm text-slate-500">Transfer Antar Gudang yang memenuhi permintaan ini, dengan surat jalannya.</p></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="px-5 py-3">No. Transfer</th>
                        <th class="px-5 py-3">Tanggal Kirim</th>
                        <th class="px-5 py-3 text-right">Dikirim</th>
                        <th class="px-5 py-3 text-right">Diterima</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Surat Jalan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($shipments as $transfer)
                        <tr>
                            <td class="px-5 py-3 font-mono font-medium text-slate-900"><a href="{{ \App\Support\Frontend::url('inventory.transfers.show', $transfer) }}" class="hover:text-brand-600">{{ $transfer->number }}</a></td>
                            <td class="px-5 py-3 text-slate-600">{{ $transfer->transfer_date->format('d/m/Y') }}</td>
                            <td class="px-5 py-3 text-right tabular-nums text-slate-700">{{ $fmt($transfer->items->sum('qty')) }}</td>
                            <td class="px-5 py-3 text-right tabular-nums text-slate-700">{{ $transfer->status === 'received' ? $fmt($transfer->items->sum('received_qty')) : '—' }}</td>
                            <td class="px-5 py-3"><x-inventory.transfer-status :transfer="$transfer" /></td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('inventory.transfers.delivery-note', $transfer) }}" target="_blank" class="btn-icon" title="Cetak surat jalan"><x-heroicon-o-printer class="size-5" /></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-6 text-center text-sm text-slate-500">Belum ada pengiriman untuk permintaan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-activity.history :subject="$request" />
</x-layouts.app>
