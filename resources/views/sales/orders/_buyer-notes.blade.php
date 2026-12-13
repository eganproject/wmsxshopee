{{-- Isi modal "Catatan Pembeli" di daftar pesanan (dimuat lewat fetch): hanya pesanan yang punya catatan. --}}
@if ($orders->isEmpty())
    <p class="flex items-center gap-2 py-6 text-center text-sm text-slate-500" data-testid="buyer-notes-empty">
        <x-heroicon-o-chat-bubble-left-ellipsis class="size-5 shrink-0 text-slate-400" /> Tidak ada pesanan dengan catatan pembeli pada tab dan filter yang sedang dipakai.
    </p>
@else
    <p class="mb-3 text-xs text-slate-500">
        {{ number_format($total, 0, ',', '.') }} pesanan punya catatan.
        @if ($total > $orders->count())
            Ditampilkan {{ $orders->count() }} pertama, persempit filter untuk melihat sisanya.
        @endif
        Pesanan tanpa catatan tidak ditampilkan.
    </p>
    <table class="min-w-full text-sm" data-testid="buyer-notes-table">
        <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
                <th class="h-8 px-3 py-0 font-normal whitespace-nowrap">No. Resi</th>
                <th class="h-8 px-3 py-0 font-normal">Catatan Pembeli</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($orders as $order)
                <tr class="align-top">
                    <td class="px-3 py-2 whitespace-nowrap">
                        @if ($order->tracking_number)
                            <span class="font-mono font-medium text-slate-900 select-all">{{ $order->tracking_number }}</span>
                        @else
                            <span class="text-slate-400 italic" title="Resi belum ada, pengiriman belum diatur">Belum ada resi</span>
                        @endif
                        <p class="mt-0.5 text-xs text-slate-500">
                            <a href="{{ route('sales.orders.show', $order) }}" class="font-mono hover:text-brand-600 hover:underline">{{ $order->number }}</a>
                            @if ($order->external_number) · {{ $order->external_number }} @endif
                        </p>
                        <p class="text-xs text-slate-500">
                            @if ($order->isShopee() || $order->isTiktok())
                                <x-marketplace-logo :platform="$order->isShopee() ? 'shopee' : 'tiktok'" class="inline size-3 align-[-1px]" />
                            @endif
                            {{ $order->channel_name ?? 'Manual' }}@if ($order->courier) · {{ $order->courier->name }}@endif
                        </p>
                    </td>
                    <td class="px-3 py-2 whitespace-pre-line break-words text-slate-800">{{ $order->buyerNote() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
