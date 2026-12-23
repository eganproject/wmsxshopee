@php
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $pending = $items->whereIn('status', ['pending', 'running'])->count();
    $tones = [
        'pending' => 'bg-slate-100 text-slate-600',
        'running' => 'bg-sky-50 text-sky-700',
        'success' => 'bg-emerald-50 text-emerald-700',
        'failed' => 'bg-rose-50 text-rose-700',
    ];
@endphp

<x-layouts.app title="Hasil Salin Produk">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span>Marketplace</span>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ route('marketplace.copy-products.index', ['source' => $copy->source_shop_id, 'target' => $copy->target_shop_id]) }}" class="hover:text-slate-700">Salin Produk</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Batch #{{ $copy->id }}</span>
    </x-slot:breadcrumb>

    <x-page-header title="Salin Produk: {{ $copy->sourceShop->displayName() }} → {{ $copy->targetShop->displayName() }}"
                   description="Dimulai {{ $copy->created_at->translatedFormat('d M Y H:i') }}{{ $copy->user ? ' oleh '.$copy->user->name : '' }}. Status tayang: {{ \App\Models\ShopeeProductCopy::ITEM_STATUSES[$copy->item_status] ?? $copy->item_status }}. Stok awal: {{ \App\Models\ShopeeProductCopy::STOCK_MODES[$copy->stock_mode] ?? $copy->stock_mode }}."
                   icon="heroicon-o-document-duplicate">
        @if ($copy->isDone() && $copy->failed)
            <form method="POST" action="{{ route('marketplace.copy-products.retry', $copy) }}">
                @csrf
                <button type="submit" class="btn-secondary"><x-heroicon-o-arrow-path class="size-5" /> Salin Ulang yang Gagal</button>
            </form>
        @endif
        <a href="{{ route('marketplace.copy-products.index', ['source' => $copy->source_shop_id, 'target' => $copy->target_shop_id]) }}" class="btn-secondary"><x-heroicon-o-plus class="size-5" /> Salin Produk Lain</a>
    </x-page-header>

    @unless ($copy->isDone())
        {{-- Muat ulang sendiri selama batch belum selesai supaya hasil per produk terlihat bertambah. --}}
        <div class="mb-4 flex gap-3 rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800" role="status" x-data x-init="setTimeout(() => window.location.reload(), 5000)" data-auto-refresh>
            <x-heroicon-o-arrow-path class="mt-0.5 size-5 shrink-0 animate-spin" />
            <p>Produk sedang disalin di latar belakang ({{ $copy->statusLabel() }}). Halaman ini memuat ulang sendiri tiap 5 detik. Butuh worker antrean yang berjalan; bila tidak bergerak lebih dari 20 menit, cek Riwayat Sinkron › Job antrean.</p>
        </div>
    @endunless

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card px-4 py-3"><p class="text-xs text-slate-500">Produk disalin</p><p class="text-xl font-semibold tabular-nums text-slate-900">{{ $num($copy->total) }}</p></div>
        <div class="card px-4 py-3"><p class="text-xs text-slate-500">Berhasil</p><p class="text-xl font-semibold tabular-nums text-emerald-700">{{ $num($items->where('status', 'success')->count()) }}</p></div>
        <div class="card px-4 py-3"><p class="text-xs text-slate-500">Gagal</p><p @class(['text-xl font-semibold tabular-nums', 'text-rose-600' => $items->where('status', 'failed')->count(), 'text-slate-900' => ! $items->where('status', 'failed')->count()])>{{ $num($items->where('status', 'failed')->count()) }}</p></div>
        <div class="card px-4 py-3"><p class="text-xs text-slate-500">Menunggu / menyalin</p><p class="text-xl font-semibold tabular-nums text-slate-900">{{ $num($pending) }}</p></div>
    </div>

    <div class="card">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">Produk sumber</th>
                        <th class="h-8 px-4 py-0 font-normal">Status</th>
                        <th class="h-8 px-4 py-0 font-normal">Produk baru di {{ $copy->targetShop->displayName() }}</th>
                        <th class="h-8 px-4 py-0 font-normal">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr class="border-t border-slate-100" data-testid="copy-item">
                            <td class="px-4 py-2">
                                <a href="{{ $item->sourceUrl() }}" target="_blank" rel="noopener" class="font-medium text-slate-900 hover:underline">{{ $item->item_name ?: 'Produk #'.$item->item_id }}</a>
                                <p class="text-xs text-slate-500">ID {{ $item->item_id }}{{ $item->item_sku ? ' · SKU '.$item->item_sku : '' }}</p>
                            </td>
                            <td class="px-4 py-2"><span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs {{ $tones[$item->status] ?? 'bg-slate-100 text-slate-600' }}">{{ $item->statusLabel() }}</span></td>
                            <td class="px-4 py-2">
                                @if ($item->target_item_id)
                                    <a href="{{ $item->targetUrl() }}" target="_blank" rel="noopener" class="text-slate-900 hover:underline">ID {{ $item->target_item_id }}</a>
                                    @if ($item->models_count)
                                        <span class="text-xs text-slate-500">· {{ $num($item->models_count) }} variasi</span>
                                    @endif
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="max-w-md px-4 py-2 text-xs text-slate-600">{{ $item->message ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($copy->isDone() && $copy->succeeded)
        <p class="mt-4 text-sm text-slate-500">Produk baru sudah masuk daftar <a href="{{ \App\Support\Frontend::url('marketplace.channel-products', ['platform' => 'shopee', 'shop' => 'shopee-'.$copy->target_shop_id]) }}" class="font-medium text-slate-900 underline underline-offset-2">Produk Channel</a> toko tujuan; SKU yang sama dengan SKU Optima sudah terpetakan otomatis. Periksa harga, deskripsi dan jasa kirim di Seller Centre bila perlu.</p>
    @endif
</x-layouts.app>
