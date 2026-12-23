<x-layouts.app title="Performa Halaman">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ \App\Support\Frontend::url('settings') }}" class="hover:text-slate-700">Pengaturan</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">Performa Halaman</span>
    </x-slot:breadcrumb>

    <x-page-header title="Performa Halaman" description="Berapa lama tiap halaman diproses server, berapa query yang dijalankan, dan request mana yang lambat. Dicatat otomatis dari pemakaian sehari-hari." icon="heroicon-o-bolt" />

    @unless ($summary['enabled'])
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Pencatatan sedang dimatikan (<code>PERF_TIMING=false</code> di <code>.env</code>). Angka di bawah adalah data lama.
        </div>
    @endunless

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
        <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5" role="group" aria-label="Rentang hari">
            @foreach ($periods as $period)
                <a href="{{ request()->fullUrlWithQuery(['days' => $period, 'slow_page' => null]) }}" class="rounded-md px-3 py-1.5 text-sm {{ $days === $period ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-50' }}">{{ $period }} hari</a>
            @endforeach
        </div>
        <input type="hidden" name="days" value="{{ $days }}">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <div class="relative">
            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
            <input type="search" name="route" value="{{ $route }}" placeholder="Cari nama route, mis. sales.orders" class="form-input w-64 pl-8">
        </div>
        <button type="submit" class="btn-secondary"><x-heroicon-o-funnel class="size-5" /> Filter</button>
        @if ($route !== '')
            <a href="{{ route('admin.performance.index', ['days' => $days]) }}" class="btn-icon" title="Reset filter"><x-heroicon-o-x-mark class="size-5" /></a>
        @endif
    </form>

    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        <div class="card p-4">
            <p class="text-xs text-slate-500 uppercase">Request dicatat</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($summary['hits'], 0, ',', '.') }}</p>
            <p class="text-xs text-slate-500">{{ $days }} hari terakhir, setelah login</p>
        </div>
        <div class="card p-4">
            <p class="text-xs text-slate-500 uppercase">Rata-rata waktu server</p>
            <p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($summary['avg_ms'], 0, ',', '.') }} <span class="text-sm font-normal text-slate-500">ms</span></p>
            <p class="text-xs text-slate-500">belum termasuk waktu jaringan & render di browser</p>
        </div>
        <div class="card p-4">
            <p class="text-xs text-slate-500 uppercase">Request lambat</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums {{ $summary['slow_hits'] ? 'text-amber-600' : 'text-slate-900' }}">{{ number_format($summary['slow_hits'], 0, ',', '.') }}</p>
            <p class="text-xs text-slate-500">lebih dari {{ number_format($summary['slow_ms'], 0, ',', '.') }} ms (<code>PERF_SLOW_MS</code>)</p>
        </div>
    </div>

    <div class="card mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
            <h2 class="text-sm font-medium text-slate-900">Per halaman</h2>
            <div class="flex flex-wrap items-center gap-1 text-xs text-slate-500">
                Urutkan:
                @foreach (['total' => 'Total waktu', 'avg' => 'Rata-rata', 'max' => 'Terlama', 'hits' => 'Jumlah', 'slow' => 'Lambat'] as $key => $label)
                    <a href="{{ request()->fullUrlWithQuery(['sort' => $key, 'slow_page' => null]) }}" class="rounded px-2 py-0.5 {{ $sort === $key ? 'bg-slate-900 text-white' : 'hover:bg-slate-100' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">Halaman (route)</th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Jumlah</th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Rata-rata <x-hint text="Rata-rata waktu server memproses request ini, dalam milidetik." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Terlama</th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Total <x-hint text="Jumlah × rata-rata: halaman dengan total terbesar paling banyak memakan waktu server, walau per request tidak lambat." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal"><span class="whitespace-nowrap">Query <x-hint text="Rata-rata jumlah query database per request dan rata-rata waktu yang dihabiskan di database." /></span></th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Lambat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($stats as $row)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2">
                                <a href="{{ route('admin.performance.index', ['days' => $days, 'route' => $row['route']]) }}" class="font-mono text-xs text-slate-900 hover:text-brand-600 hover:underline">{{ $row['route'] }}</a>
                                @if ($row['uri'])
                                    <p class="text-xs text-slate-400">/{{ $row['uri'] }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($row['hits'], 0, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right tabular-nums {{ $row['avg_ms'] >= $summary['slow_ms'] ? 'font-medium text-amber-600' : '' }}">{{ number_format($row['avg_ms'], 0, ',', '.') }} ms</td>
                            <td class="px-4 py-2 text-right tabular-nums text-slate-600">{{ number_format($row['max_ms'], 0, ',', '.') }} ms</td>
                            <td class="px-4 py-2 text-right tabular-nums text-slate-600">{{ number_format($row['total_ms'] / 1000, 1, ',', '.') }} dtk</td>
                            <td class="px-4 py-2 text-right tabular-nums text-slate-600 whitespace-nowrap">{{ $row['avg_queries'] }} <span class="text-xs text-slate-400">({{ $row['avg_db_ms'] }} ms)</span></td>
                            <td class="px-4 py-2 text-right tabular-nums {{ $row['slow_hits'] ? 'text-amber-600' : 'text-slate-400' }}">{{ $row['slow_hits'] }}</td>
                        </tr>
                    @empty
                        <x-empty-state colspan="7" icon="heroicon-o-bolt" title="Belum ada data" description="Angka muncul setelah halaman dibuka beberapa kali. Pencatatan berjalan otomatis untuk semua pengguna yang login." />
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="border-b border-slate-100 px-4 py-3">
            <h2 class="text-sm font-medium text-slate-900">Request lambat terakhir</h2>
            <p class="text-xs text-slate-500">Lengkap dengan URL-nya, supaya filter atau halaman yang bermasalah bisa dicoba ulang.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                        <th class="h-8 px-4 py-0 font-normal">Waktu</th>
                        <th class="h-8 px-4 py-0 font-normal">Request</th>
                        <th class="h-8 px-4 py-0 font-normal">User</th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Lama</th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Query</th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Memori</th>
                        <th class="h-8 px-4 py-0 text-right font-normal">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($slow as $item)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-4 py-2 whitespace-nowrap">
                                <p class="text-slate-900">{{ $item->created_at->format('d/m/Y') }}</p>
                                <p class="text-xs text-slate-500 tabular-nums">{{ $item->created_at->format('H:i:s') }}</p>
                            </td>
                            <td class="cell-wrap px-4 py-2">
                                <p class="font-mono text-xs text-slate-900">{{ $item->method }} {{ $item->route }}</p>
                                <a href="{{ $item->url }}" class="block max-w-xl truncate text-xs text-slate-500 hover:text-brand-600 hover:underline" title="{{ $item->url }}">{{ $item->url }}</a>
                            </td>
                            <td class="px-4 py-2 whitespace-nowrap text-slate-700">{{ $item->user?->name ?? '—' }}</td>
                            <td class="px-4 py-2 text-right font-medium text-amber-600 tabular-nums whitespace-nowrap">{{ number_format($item->duration_ms, 0, ',', '.') }} ms</td>
                            <td class="px-4 py-2 text-right tabular-nums text-slate-600 whitespace-nowrap">{{ $item->query_count }} <span class="text-xs text-slate-400">({{ $item->db_ms }} ms)</span></td>
                            <td class="px-4 py-2 text-right tabular-nums text-slate-600">{{ $item->memory_mb }} MB</td>
                            <td class="px-4 py-2 text-right tabular-nums text-slate-600">{{ $item->status_code }}</td>
                        </tr>
                    @empty
                        <x-empty-state colspan="7" icon="heroicon-o-check-circle" title="Tidak ada request lambat" description="Belum ada request yang melewati {{ number_format($summary['slow_ms'], 0, ',', '.') }} ms dalam {{ $days }} hari terakhir." />
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($slow->hasPages())
            <div class="border-t border-slate-100 px-5 py-4">{{ $slow->links() }}</div>
        @endif
    </div>
</x-layouts.app>
