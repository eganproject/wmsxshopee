<x-layouts.mobile title="Transfer Masuk" :sub="$warehouse?->name" :back="route('mobile.home')">
    <div class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            <div class="banner plain"><x-m-icon name="truck" size="s" /><div>Kiriman dari gudang lain yang sedang dalam perjalanan ke <strong>{{ $warehouse->code }}</strong>. Scan QR di surat jalan (tombol Scan di bawah) atau pilih dari daftar, cocokkan jumlah, lalu Terima.</div></div>

            <div class="h2"><span>Perlu diterima</span>@if ($incoming->isNotEmpty())<span class="chip warn">{{ $incoming->count() }}</span>@endif</div>
            @if ($incoming->isEmpty())
                <div class="card empty">
                    <div class="thumb tone-ok"><x-m-icon name="check" size="l" /></div>
                    <b>Tidak ada kiriman dalam perjalanan</b>Semua transfer ke gudang ini sudah diterima.
                </div>
            @else
                <div class="card list">
                    @foreach ($incoming as $t)
                        <a href="{{ route('mobile.transfers.show', $t) }}" class="it">
                            <span class="thumb tone-amber"><x-m-icon name="truck" /></span>
                            <div class="grow" style="min-width:0">
                                <div class="t mono" style="font-size:13px">{{ $t->number }}</div>
                                <div class="m truncate">dari {{ $t->fromWarehouse?->code ?? '-' }} · {{ $t->transfer_date->translatedFormat('d M') }} · SJ {{ $t->deliveryNoteNumber() }}</div>
                            </div>
                            <div class="num"><b>{{ number_format((int) $t->items_sum_qty, 0, ',', '.') }}</b><span class="chip warn">pcs</span></div>
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($recent->isNotEmpty())
                <div class="h2">Sudah diterima</div>
                <div class="card list">
                    @foreach ($recent as $t)
                        <a href="{{ route('mobile.transfers.show', $t) }}" class="it">
                            <span class="thumb {{ $t->awaitsPutaway() ? 'tone-info' : 'tone-ok' }}"><x-m-icon name="{{ $t->awaitsPutaway() ? 'move' : 'check' }}" /></span>
                            <div class="grow" style="min-width:0">
                                <div class="t mono" style="font-size:13px">{{ $t->number }}</div>
                                <div class="m truncate">dari {{ $t->fromWarehouse?->code ?? '-' }} · {{ number_format((int) $t->items_sum_qty, 0, ',', '.') }} pcs · {{ $t->received_at?->translatedFormat('d M H.i') }}</div>
                            </div>
                            <span @class(['chip', 'ok' => $t->status === 'completed', 'warn' => $t->awaitsPutaway()])>{{ $t->statusLabel() }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</x-layouts.mobile>
