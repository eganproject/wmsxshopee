@php
    $c = $data['carton'];
    $badge = fn (string $color) => match ($color) {
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-amber-50 text-amber-700',
        'sky' => 'bg-sky-50 text-sky-700',
        'violet' => 'bg-violet-50 text-violet-700',
        default => 'bg-slate-100 text-slate-600',
    };
@endphp

<x-layouts.app :title="'Koli '.$c['code']">
    <x-slot:breadcrumb>
        <x-heroicon-o-home class="size-4" />
        <x-heroicon-o-chevron-right class="size-3.5" />
        <a href="{{ $data['urls']['list'] }}" class="hover:text-slate-700">Koli</a>
        <x-heroicon-o-chevron-right class="size-3.5" />
        <span class="font-medium text-slate-700">{{ $c['code'] }}</span>
    </x-slot:breadcrumb>

    <x-page-header :title="'Koli '.$c['code']" :description="$c['sku'].' · '.$c['name']" icon="heroicon-o-archive-box">
        <a href="{{ $data['urls']['list'] }}" class="btn-secondary"><x-heroicon-o-arrow-left class="size-5" /> Kembali</a>
        @if ($data['urls']['labels'])
            <a href="{{ $data['urls']['labels'] }}" target="_blank" class="btn-secondary"><x-heroicon-o-qr-code class="size-5" /> Cetak Label</a>
        @endif
    </x-page-header>

    <div class="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div><p class="text-xs text-slate-500">Status</p><p class="mt-1"><span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge($c['status']['color']) }}">{{ $c['status']['label'] }}</span></p><p class="mt-1 text-xs text-slate-500">{{ $c['status']['hint'] }}</p></div>
        <div><p class="text-xs text-slate-500">Isi sekarang</p><p class="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">{{ number_format($c['qty_current'], 0, ',', '.') }} <span class="text-sm font-normal text-slate-500">/ {{ number_format($c['qty_initial'], 0, ',', '.') }} pcs</span></p></div>
        <div><p class="text-xs text-slate-500">Gudang · Rak</p><p class="mt-1 text-sm font-medium text-slate-900">{{ $c['warehouse']['code'] }} · {{ $c['location']['code'] ?? 'Tanpa bin' }}</p>@if ($data['urls']['bin'])<a href="{{ $data['urls']['bin'] }}" class="text-xs text-brand-600 hover:underline">Lihat isi bin</a>@endif</div>
        <div><p class="text-xs text-slate-500">Asal</p><p class="mt-1 text-sm text-slate-700">{{ $c['source'] }}@if ($c['receipt']) · <a href="{{ $c['receipt']['url'] ?? '#' }}" class="font-mono text-brand-600 hover:underline">{{ $c['receipt']['number'] }}</a>@endif</p><p class="text-xs text-slate-500">{{ $c['received_at'] }} · {{ $c['creator'] ?? '—' }}</p></div>
        @if ($c['notes'])<div class="sm:col-span-2 lg:col-span-4"><p class="text-xs text-slate-500">Catatan</p><p class="mt-1 text-sm text-slate-700">{{ $c['notes'] }}</p></div>@endif
    </div>

    @if ($data['can']['take'] || $data['can']['move'])
        <div class="mb-6 grid gap-5 lg:grid-cols-2">
            @if ($data['can']['take'])
                <form method="POST" action="{{ route('inventory.cartons.take', $c['id']) }}" class="card p-5">
                    @csrf
                    <h2 class="font-semibold text-slate-900">Ambil sebagian isi</h2>
                    <p class="mt-0.5 text-sm text-slate-500">Mengurangi isi koli ini. Stok pcs tidak berubah karena barang masih di bin yang sama.</p>
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <x-input name="qty" type="number" label="Jumlah (pcs)" min="1" :max="$c['qty_current']" class="w-32" required />
                        <x-input name="notes" label="Catatan" class="flex-1" />
                        <button class="btn-primary">Ambil</button>
                    </div>
                </form>
            @endif
            @if ($data['can']['move'])
                <form method="POST" action="{{ route('inventory.cartons.move', $c['id']) }}" class="card p-5">
                    @csrf
                    <h2 class="font-semibold text-slate-900">Pindah rak</h2>
                    <p class="mt-0.5 text-sm text-slate-500">Isi koli ikut pindah sebagai Transfer Lokasi.</p>
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <x-select name="to_location_id" label="Rak tujuan" class="w-48" required>
                            <option value="">Pilih rak…</option>
                            @foreach ($data['locations'] as $location)
                                <option value="{{ $location['id'] }}">{{ $location['code'] }}</option>
                            @endforeach
                        </x-select>
                        <x-input name="notes" label="Catatan" class="flex-1" />
                        <button class="btn-primary">Pindahkan</button>
                    </div>
                </form>
            @endif
        </div>
    @endif

    <div class="card">
        <div class="border-b border-slate-100 px-5 py-3"><h2 class="text-base font-semibold text-slate-900">Riwayat koli</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr><th class="h-8 px-4 py-0 font-normal">Waktu</th><th class="h-8 px-4 py-0 font-normal">Kejadian</th><th class="h-8 px-4 py-0 text-right font-normal">Perubahan</th><th class="h-8 px-4 py-0 text-right font-normal">Isi setelah</th><th class="h-8 px-4 py-0 font-normal">Rak</th><th class="h-8 px-4 py-0 font-normal">Referensi</th><th class="h-8 px-4 py-0 font-normal">Petugas</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($data['events'] as $e)
                        <tr>
                            <td class="px-4 py-2 whitespace-nowrap text-slate-600">{{ $e['at'] }}</td>
                            <td class="px-4 py-2"><span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge($e['type']['color']) }}">{{ $e['type']['label'] }}</span>@if ($e['notes'])<span class="ml-2 text-xs text-slate-500">{{ $e['notes'] }}</span>@endif</td>
                            <td class="px-4 py-2 text-right tabular-nums {{ $e['qty_delta'] > 0 ? 'text-emerald-600' : ($e['qty_delta'] < 0 ? 'text-rose-600' : 'text-slate-400') }}">{{ $e['qty_delta'] > 0 ? '+' : '' }}{{ $e['qty_delta'] ?: '—' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-slate-700">{{ $e['qty_after'] }}</td>
                            <td class="px-4 py-2 font-mono text-slate-600">{{ $e['from'] && $e['to'] && $e['from'] !== $e['to'] ? $e['from'].' → '.$e['to'] : ($e['to'] ?? $e['from'] ?? '—') }}</td>
                            <td class="px-4 py-2 font-mono text-slate-600">{{ $e['reference'] ?? '—' }}</td>
                            <td class="px-4 py-2 text-slate-600">{{ $e['user'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">Belum ada riwayat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
