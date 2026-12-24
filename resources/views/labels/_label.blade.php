{{-- Satu label. $label null = sel kosong (lewati stiker yang sudah terpakai di lembar A4). --}}
@if (! $label)
    <div class="label"></div>
@elseif ($isProduct)
    @php
        // SKU adalah elemen terbesar & tertebal; nama produk/varian dan barcode/QR lebih kecil.
        $withQr = $label['qr'] !== null;
        $withBars = $symbol !== 'qr';
        $showSku = $flag('show_sku');
        // Baris nilai di bawah barcode hanya bila berbeda dari SKU yang sudah tercetak besar.
        $showValue = $withBars && $label['barcode'] && (! $showSku || $label['value'] !== $label['sku']);
    @endphp
    <div @class(['label product', 'portrait' => $portrait, 'with-bars' => $withBars, 'with-qr' => $withQr])>
        {{-- Kepala berlogo Optima, senada dengan label zona & rak A6. --}}
        <div class="head">
            <x-app-logo variant="horizontal" class="logo" />
            <span class="kind">{{ $label['type'] === 'Paket' ? 'Paket' : 'Produk' }}</span>
        </div>
        @if ($showSku)
            <div class="sku mono" data-fit>{{ $label['sku'] }}</div>
        @endif
        <div class="row fill">
            @if ($withQr)
                <div class="qr">{!! $label['qr'] !!}</div>
            @endif
            <div @class(['text', 'center' => ! $withQr])>
                @if ($flag('show_name'))
                    <div @class(['title clamp', 'long' => ! $withBars])>{{ $label['title'] }}</div>
                @endif
                @if ($flag('show_variant') && $label['subtitle'])
                    <div class="sub clamp">{{ $label['subtitle'] }}</div>
                @endif
                @if (! $withBars && $label['value'] !== $label['sku'])
                    <div class="mono small" data-fit>{{ $label['value'] }}</div>
                @endif
            </div>
        </div>
        @if ($withBars)
            @if ($label['barcode'])
                <div class="bars">{!! $label['barcode'] !!}</div>
                @if ($showValue)
                    <div class="value mono" data-fit>{{ $label['value'] }}</div>
                @endif
            @else
                <div class="invalid">Barcode "{{ $label['value'] }}" tidak bisa dibuat</div>
            @endif
        @endif
    </div>
@elseif ($isCarton)
    @php
        $withQr = $label['qr'] !== null;
        $withBars = $symbol !== 'qr';
    @endphp
    {{-- Label koli: kepala berlogo, kode koli paling besar, QR ke halaman koli, lalu SKU · nama · isi · asal. --}}
    <div @class(['label product carton', 'portrait' => $portrait, 'with-bars' => $withBars, 'with-qr' => $withQr])>
        <div class="head">
            <x-app-logo variant="horizontal" class="logo" />
            <span class="kind">Koli · {{ $label['warehouse'] }}</span>
        </div>
        <div class="sku mono" data-fit>{{ $label['code'] }}</div>
        <div class="row fill">
            @if ($withQr)
                <div class="qr">{!! $label['qr'] !!}</div>
            @endif
            <div @class(['text', 'center' => ! $withQr])>
                <div class="title clamp"><span class="mono">{{ $label['sku'] }}</span> · {{ $label['title'] }}</div>
                <div class="sub" style="font-weight:700;font-size:1.25em">Isi {{ number_format($label['qty'], 0, ',', '.') }} pcs</div>
                <div class="path">{{ $label['detail'] }}</div>
                @if (! $withBars)
                    <div class="path">{{ $label['path'] }}</div>
                @endif
            </div>
        </div>
        @if ($withBars)
            @if ($label['barcode'])
                <div class="bars">{!! $label['barcode'] !!}</div>
            @else
                <div class="invalid">Barcode "{{ $label['value'] }}" tidak bisa dibuat</div>
            @endif
        @endif
    </div>
@else
    @php
        $withQr = $label['qr'] !== null;
        $withBars = $symbol !== 'qr';
    @endphp
    <div @class(['label', 'portrait' => $portrait])>
        <div @class(['row', 'top' => $withQr && $withBars, 'fill' => ! $withBars || ! $withQr])>
            @if ($withQr)
                <div class="qr">{!! $label['qr'] !!}</div>
            @endif
            <div @class(['text', 'center' => ! $withQr])>
                @if ($flag('show_path'))
                    <div class="path">{{ $label['path'] }}</div>
                @endif
                <div class="code mono" data-fit>{{ $label['code'] }}</div>
                @if ($flag('show_path') && $label['detail'])
                    <div class="path">{{ $label['detail'] }}</div>
                @endif
            </div>
        </div>
        @if ($withBars)
            @if ($label['barcode'])
                <div class="bars" @style(['flex: 0 0 34%' => ! $withQr])>{!! $label['barcode'] !!}</div>
            @else
                <div class="invalid">Barcode "{{ $label['value'] }}" tidak bisa dibuat</div>
            @endif
        @endif
    </div>
@endif
