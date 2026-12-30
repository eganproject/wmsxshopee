<x-layouts.mobile title="Putaway" :sub="$warehouse?->name" :back="route('mobile.home')">
    <div class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            <div class="banner plain"><x-m-icon name="move" size="s" /><div>Barang yang sudah diterima (dari supplier maupun transfer antar gudang) menunggu di <b>Area Terima</b>. Buka dokumennya, scan koli atau SKU, lalu scan rak tujuan.</div></div>

            <div class="h2">Menunggu putaway</div>
            @if ($queue->isEmpty())
                <div class="card empty">
                    <div class="thumb tone-ok"><x-m-icon name="check" size="l" /></div>
                    <b>Semua sudah di rak</b>Tidak ada penerimaan yang menunggu putaway di gudang ini.
                </div>
            @else
                <div class="card list">
                    @foreach ($queue as $row)
                        <a href="{{ $row['receipt']['mobile_url'] }}" class="it">
                            <span class="thumb {{ $row['receipt']['type'] === 'transfer' ? 'tone-info' : 'tone-amber' }}"><x-m-icon name="{{ $row['receipt']['type'] === 'transfer' ? 'truck' : 'move' }}" /></span>
                            <div class="grow" style="min-width:0">
                                <div class="t mono" style="font-size:13px">{{ $row['receipt']['number'] }}</div>
                                <div class="m truncate">{{ $row['receipt']['subtitle'] ?? '-' }} · {{ $row['receipt']['received_at'] }}</div>
                            </div>
                            <div class="num"><b>{{ $row['remaining'] }}</b><span class="chip warn">{{ count($row['cartons']) ? count($row['cartons']).' koli' : 'pcs sisa' }}</span></div>
                        </a>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</x-layouts.mobile>
