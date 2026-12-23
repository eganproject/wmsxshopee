@php
    use App\Models\ShopeeProductCopy;

    $money = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $shopLabel = fn ($shop) => $shop->displayName().($shop->environment === 'test' ? ' (test)' : '').(filled($shop->region) ? ' · '.$shop->region : '');
    $pageIds = $listings ? collect($listings->items())->pluck('item_id')->map(fn ($id) => (int) $id)->values()->all() : [];
@endphp

<x-layouts.app title="Salin Produk Antar Toko Shopee">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span>Marketplace</span>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Salin Produk</span>
    </x-slot:breadcrumb>

    <x-page-header title="Salin Produk Antar Toko Shopee"
                   description="Buat produk yang sudah ada di satu toko Shopee ke toko Shopee lain: nama, deskripsi, kategori, atribut, merek, gambar, berat dan variasinya ikut disalin. Daftar produk diambil dari tarik produk terakhir (Produk Channel)."
                   icon="heroicon-o-document-duplicate">
        <x-marketplace.sync-products-button />
    </x-page-header>

    @if ($shops->count() < 2)
        <div class="card">
            <x-empty-state icon="heroicon-o-building-storefront" title="Butuh minimal dua toko Shopee"
                           description="Salin produk bekerja antar toko Shopee yang terhubung di Optima. Hubungkan toko lain dulu di halaman Toko Marketplace."
                           :filtered="false">
                @can('shopee.connect')
                    <a href="{{ route('marketplace.shops', ['platform' => 'shopee']) }}" class="btn-primary">Ke Toko Marketplace</a>
                @endcan
            </x-empty-state>
        </div>
    @else
        <div class="card mb-6">
            <form method="GET" class="grid gap-4 p-4 md:grid-cols-2 lg:grid-cols-[1fr_auto_1fr]">
                <x-select name="source" label="Toko sumber" tip="Toko Shopee yang produknya akan disalin. Produk yang tampil adalah hasil tarik produk terakhir dari toko ini." onchange="this.form.submit()">
                    <option value="">Pilih toko sumber...</option>
                    @foreach ($shops as $shop)
                        <option value="{{ $shop->id }}" @selected($source?->id === $shop->id)>{{ $shopLabel($shop) }}</option>
                    @endforeach
                </x-select>
                <div class="hidden items-end justify-center pb-2 text-slate-400 lg:flex"><x-heroicon-o-arrow-long-right class="size-6" /></div>
                <x-select name="target" label="Toko tujuan" tip="Toko Shopee tempat produk baru dibuat. Harus satu negara & satu lingkungan (live/test) dengan toko sumber." onchange="this.form.submit()">
                    <option value="">Pilih toko tujuan...</option>
                    @foreach ($targets as $shop)
                        <option value="{{ $shop->id }}" @selected($target?->id === $shop->id)>{{ $shopLabel($shop) }}</option>
                    @endforeach
                </x-select>
            </form>
        </div>

        @if ($source && $target && filled($source->region) && filled($target->region) && $source->region !== $target->region)
            <div class="mb-4 flex gap-3 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0" />
                <p>Toko sumber ({{ $source->region }}) dan toko tujuan ({{ $target->region }}) berbeda negara. Kategori, atribut dan merek Shopee berbeda per negara, jadi produk tidak bisa disalin langsung.</p>
            </div>
        @elseif ($source && $target && ! $target->isConnected())
            <div class="mb-4 flex gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
                <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0" />
                <p>Toko tujuan {{ $target->displayName() }} belum terhubung ({{ \App\Models\ShopeeShop::STATUSES[$target->status] ?? $target->status }}). Otorisasi ulang dulu di halaman Toko Marketplace.</p>
            </div>
        @endif

        @if ($source)
            <form method="POST" action="{{ route('marketplace.copy-products.store') }}" id="copy-form"
                  x-data="{ selected: [], pageIds: @js($pageIds), toggleAll(on) { this.selected = on ? [...this.pageIds] : []; } }"
                  data-confirm-title="Salin produk ke {{ $target?->displayName() ?? 'toko tujuan' }}?"
                  data-confirm="Produk yang dicentang akan dibuat sebagai produk BARU di toko tujuan lewat Shopee Open Platform. Produk di toko sumber tidak diubah. Produk yang sudah ada di toko tujuan tidak dideteksi oleh Shopee, jadi bisa dobel bila disalin dua kali."
                  data-confirm-text="Ya, salin">
                @csrf
                <input type="hidden" name="source" value="{{ $source->id }}">
                <input type="hidden" name="target" value="{{ $target?->id }}">

                <div class="card mb-6">
                    <div class="grid gap-4 border-b border-slate-100 p-4 md:grid-cols-2">
                        <fieldset>
                            <legend class="form-label">Status tayang produk baru <x-hint title="Status tayang" text="Produk yang disembunyikan (UNLIST) bisa diperiksa dulu di Seller Centre lalu ditayangkan. Pilihan aman bila harga atau deskripsi perlu disesuaikan untuk toko tujuan." /></legend>
                            <div class="mt-1 space-y-1.5 text-sm text-slate-700">
                                @foreach (ShopeeProductCopy::ITEM_STATUSES as $value => $label)
                                    <label class="flex items-start gap-2"><input type="radio" name="item_status" value="{{ $value }}" class="mt-0.5" @checked(old('item_status', 'source') === $value)> <span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                        <fieldset>
                            <legend class="form-label">Stok awal di toko tujuan <x-hint title="Stok awal" text="Bila SKU produk baru sama dengan SKU Optima, ia otomatis terpetakan dan stoknya ditimpa oleh Optima saat kirim stok berikutnya (bila kirim stok toko tujuan menyala)." /></legend>
                            <div class="mt-1 space-y-1.5 text-sm text-slate-700">
                                @foreach (ShopeeProductCopy::STOCK_MODES as $value => $label)
                                    <label class="flex items-start gap-2"><input type="radio" name="stock_mode" value="{{ $value }}" class="mt-0.5" @checked(old('stock_mode', 'source') === $value)> <span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>

                    <div class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center">
                        <div class="relative flex-1">
                            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                            <input type="search" name="search" value="{{ request('search') }}" form="filter-form" placeholder="Cari nama produk, variasi, SKU atau ID produk..." class="form-input pl-8">
                        </div>
                        <select name="listing" form="filter-form" class="form-input lg:w-44" onchange="document.getElementById('filter-form').requestSubmit()">
                            <option value="">Semua status toko</option>
                            <option value="live" @selected(request('listing') === 'live')>Tayang</option>
                            <option value="hidden" @selected(request('listing') === 'hidden')>Tidak tayang</option>
                        </select>
                        <button type="submit" form="filter-form" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> Filter</button>
                        @if (request()->hasAny(['search', 'listing']))
                            <a href="{{ route('marketplace.copy-products.index', ['source' => $source->id, 'target' => $target?->id]) }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
                        @endif
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                                <tr>
                                    <th class="h-8 w-10 py-0 pl-4">
                                        <input type="checkbox" aria-label="Pilih semua di halaman ini" :checked="pageIds.length && selected.length === pageIds.length" @change="toggleAll($event.target.checked)">
                                    </th>
                                    <th class="h-8 px-4 py-0 font-normal">Produk di {{ $source->displayName() }}</th>
                                    <th class="h-8 px-4 py-0 font-normal">SKU / variasi</th>
                                    <th class="h-8 px-4 py-0 text-right font-normal">Harga</th>
                                    <th class="h-8 px-4 py-0 text-right font-normal">Stok di toko</th>
                                    <th class="h-8 px-4 py-0 font-normal">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($listings as $listing)
                                    @php
                                        $names = $variants[$listing->item_id] ?? collect();
                                        $exists = $existing[$listing->item_id] ?? 0;
                                    @endphp
                                    <tr class="border-t border-slate-100 hover:bg-slate-50/60" data-testid="copy-listing">
                                        <td class="py-2 pl-4"><input type="checkbox" name="items[]" value="{{ $listing->item_id }}" x-model.number="selected" aria-label="Pilih {{ $listing->item_name }}"></td>
                                        <td class="px-4 py-2">
                                            <div class="flex items-center gap-3">
                                                <span class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white text-slate-300">
                                                    @if ($listing->image_url)
                                                        <img src="{{ $listing->image_url }}" alt="" loading="lazy" class="size-full object-cover">
                                                    @else
                                                        <x-marketplace-logo platform="shopee" class="size-5 opacity-60" />
                                                    @endif
                                                </span>
                                                <div class="min-w-0">
                                                    <a href="{{ \App\Support\MarketplaceStorefront::shopee($source, (int) $listing->item_id) }}" target="_blank" rel="noopener" class="font-medium text-slate-900 hover:underline">{{ $listing->item_name ?: 'Produk #'.$listing->item_id }}</a>
                                                    <p class="text-xs text-slate-500">ID {{ $listing->item_id }}
                                                        @if ($exists)
                                                            · <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-amber-700" data-hint="{{ $exists }} SKU produk ini sudah ada di toko tujuan. Menyalin lagi akan membuat produk dobel di Shopee.">SKU sudah ada di toko tujuan</span>
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-2 text-slate-600">
                                            @if ($listing->max_model_id > 0)
                                                <span class="font-medium text-slate-800">{{ $num($listing->sku_count) }} variasi</span>
                                                <p class="max-w-xs truncate text-xs text-slate-500" title="{{ $names->implode(', ') }}">{{ $names->take(4)->implode(', ') }}{{ $names->count() > 4 ? ', ...' : '' }}</p>
                                            @else
                                                <span class="font-mono text-xs">{{ $listing->first_sku ?: '-' }}</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-right tabular-nums text-slate-700">
                                            @if ($listing->min_price !== null)
                                                {{ $money($listing->min_price) }}@if ($listing->max_price > $listing->min_price) - {{ $money($listing->max_price) }}@endif
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-right tabular-nums text-slate-700">{{ $listing->total_stock !== null ? $num($listing->total_stock) : '-' }}</td>
                                        <td class="px-4 py-2">
                                            @if ($listing->channel_status === 'NORMAL')
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">Tayang</span>
                                            @elseif ($listing->channel_status)
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">Tidak tayang</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <x-empty-state colspan="6" icon="heroicon-o-squares-2x2" title="Belum ada produk dari toko ini"
                                                   description="Tarik produk toko sumber dulu lewat tombol Sinkron Produk, lalu kembali ke halaman ini."
                                                   :ignore="['source', 'target']"
                                                   :reset-url="route('marketplace.copy-products.index', ['source' => $source->id, 'target' => $target?->id])" />
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($listings && $listings->hasPages())
                        <div class="border-t border-slate-100 px-4 py-3">{{ $listings->links() }}</div>
                    @endif
                </div>

                <div class="sticky bottom-4 z-10 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-lg sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-slate-600">
                        <span class="font-semibold text-slate-900" x-text="selected.length">0</span> produk dipilih
                        @if ($target)
                            · akan disalin ke <span class="font-medium text-slate-900">{{ $target->displayName() }}</span>
                        @else
                            · pilih toko tujuan dulu
                        @endif
                    </p>
                    <button type="submit" class="btn-primary" :disabled="! selected.length || ! @js((bool) ($target && $target->isConnected() && (blank($source->region) || blank($target->region) || $source->region === $target->region)))">
                        <x-heroicon-o-document-duplicate class="size-5" /> Salin <span x-text="selected.length ? selected.length + ' produk' : 'produk'">produk</span>
                    </button>
                </div>
            </form>

            {{-- Form filter terpisah supaya pencarian tidak mengirim form salin. --}}
            <form method="GET" id="filter-form">
                <input type="hidden" name="source" value="{{ $source->id }}">
                <input type="hidden" name="target" value="{{ $target?->id }}">
            </form>
        @endif

        @if ($history->isNotEmpty())
            <div class="card mt-6">
                <div class="border-b border-slate-100 px-4 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Riwayat salin produk</h2>
                    <p class="text-xs text-slate-500">10 batch terakhir. Klik untuk melihat hasil tiap produk.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                            <tr>
                                <th class="h-8 px-4 py-0 font-normal">Waktu</th>
                                <th class="h-8 px-4 py-0 font-normal">Dari → ke</th>
                                <th class="h-8 px-4 py-0 text-right font-normal">Produk</th>
                                <th class="h-8 px-4 py-0 text-right font-normal">Berhasil</th>
                                <th class="h-8 px-4 py-0 text-right font-normal">Gagal</th>
                                <th class="h-8 px-4 py-0 font-normal">Status</th>
                                <th class="h-8 px-4 py-0 font-normal">Oleh</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($history as $batch)
                                <tr class="border-t border-slate-100 hover:bg-slate-50/60">
                                    <td class="px-4 py-2 whitespace-nowrap text-slate-600"><a href="{{ \App\Support\Frontend::url('marketplace.copy-products.show', ['copy' => $batch]) }}" class="font-medium text-slate-900 hover:underline">{{ $batch->created_at->translatedFormat('d M Y H:i') }}</a></td>
                                    <td class="px-4 py-2 text-slate-700">{{ $batch->sourceShop?->displayName() ?? '-' }} → {{ $batch->targetShop?->displayName() ?? '-' }}</td>
                                    <td class="px-4 py-2 text-right tabular-nums">{{ $num($batch->total) }}</td>
                                    <td class="px-4 py-2 text-right tabular-nums text-emerald-700">{{ $num($batch->succeeded) }}</td>
                                    <td @class(['px-4 py-2 text-right tabular-nums', 'text-rose-600' => $batch->failed, 'text-slate-500' => ! $batch->failed])>{{ $num($batch->failed) }}</td>
                                    <td class="px-4 py-2">
                                        <span @class(['inline-flex items-center rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-700' => $batch->isDone() && ! $batch->failed, 'bg-rose-50 text-rose-700' => $batch->isDone() && $batch->failed, 'bg-sky-50 text-sky-700' => ! $batch->isDone()])>{{ $batch->statusLabel() }}</span>
                                    </td>
                                    <td class="px-4 py-2 text-slate-600">{{ $batch->user?->name ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</x-layouts.app>
