<x-layouts.mobile title="Laporan" :sub="$warehouse?->name" :back="route('mobile.home')">
    <div class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            <div class="banner plain"><x-m-icon name="store" size="s" /><div>Semua laporan dihitung untuk gudang <b style="display:inline">{{ $warehouse->code }} · {{ $warehouse->name }}</b>. Ganti gudang di Beranda.</div></div>
            @foreach ($groups as $group)
                <div class="h2" style="margin-bottom:6px">{{ $group['heading'] }}</div>
                <div class="card list">
                    @foreach ($group['items'] as $item)
                        <a href="{{ route('mobile.reports.show', $item['key']) }}" class="it">
                            <span class="thumb tone-plain"><x-m-icon :name="$item['icon']" size="s" /></span>
                            <div class="grow" style="min-width:0">
                                <div class="t">{{ $item['label'] }}</div>
                                <div class="m">{{ $item['description'] }}</div>
                            </div>
                            <x-m-icon name="right" size="s" class="muted" />
                        </a>
                    @endforeach
                </div>
            @endforeach
        @endif
    </div>
</x-layouts.mobile>
