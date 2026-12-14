<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Picking List Gabungan ({{ $orders->count() }} pesanan) · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; font: 13px/1.45 system-ui, -apple-system, "Segoe UI", sans-serif; color: #1f1f1f; background: #fff; }
        .sheet { max-width: 860px; margin: 0 auto; }
        header { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #1f1f1f; padding-bottom: 12px; }
        h1 { margin: 0; font-size: 20px; }
        h2 { margin: 22px 0 6px; font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: #333; display: flex; align-items: baseline; gap: 10px; border-bottom: 1px solid #1f1f1f; padding-bottom: 4px; page-break-after: avoid; }
        h2 small { font-weight: 400; text-transform: none; letter-spacing: 0; color: #666; }
        .muted { color: #666; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 16px 0; }
        .label { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #666; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ddd; padding: 7px 6px; text-align: left; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #666; }
        tr { page-break-inside: avoid; }
        .right { text-align: right; }
        .bin { font-size: 15px; font-weight: 700; white-space: nowrap; }
        .qty { font-size: 16px; font-weight: 700; }
        .check { width: 22px; height: 22px; border: 1.5px solid #1f1f1f; border-radius: 4px; display: inline-block; }
        .orders { font-size: 11.5px; color: #444; }
        .orders span { display: inline-block; margin: 1px 6px 1px 0; white-space: nowrap; }
        .tag { display: inline-block; padding: 1px 6px; border-radius: 4px; background: #fde68a; color: #78350f; font-size: 10.5px; font-weight: 600; }
        .list { columns: 2; column-gap: 24px; font-size: 12px; }
        .list div { break-inside: avoid; padding: 3px 0; border-bottom: 1px dotted #ddd; display: flex; justify-content: space-between; gap: 8px; }
        .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; margin-top: 40px; }
        .sign div { border-top: 1px solid #1f1f1f; padding-top: 4px; text-align: center; }
        .toolbar { max-width: 860px; margin: 0 auto 16px; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #ccc; background: #fff; cursor: pointer; }
        .toolbar button.primary { background: #ee4d2d; border-color: #ee4d2d; color: #fff; }
        .note { margin: 12px 0 0; padding: 8px 10px; border-radius: 6px; background: #fef3c7; color: #78350f; font-size: 12px; }
        @media print { body { padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.close()">Tutup</button>
        <button type="button" class="primary" onclick="window.print()">Cetak</button>
    </div>

    <div class="sheet">
        <header>
            <div>
                <h1>Picking List Gabungan</h1>
                <div class="muted">{{ config('app.name') }} · Gudang {{ $warehouses->map(fn ($w) => $w->code.' · '.$w->name)->join(', ') }}</div>
            </div>
            <div class="right">
                <div style="font-size: 18px; font-weight: 700;">{{ $orders->count() }} pesanan · {{ $totalQty }} pcs</div>
                <div class="muted">Dicetak {{ now()->format('d/m/Y H:i') }}</div>
                <div class="muted">Urut jalur: zona → rak → level → posisi</div>
            </div>
        </header>

        @if ($orders->contains(fn ($o) => $o->hasStatus('confirmed')))
            <p class="note">Bin pesanan Dikonfirmasi adalah usulan otomatis (lokasi tetap dulu, stok satu bin tidak dibagi dua kali). Setelah barang diambil, tandai pesanan Sedang Diambil atau selesaikan lewat menu Ambil Barang di aplikasi Android.</p>
        @endif
        @if ($skipped->isNotEmpty())
            <p class="note">Dilewati karena belum / sudah lewat tahap ambil barang: {{ $skipped->pluck('number')->join(', ') }}.</p>
        @endif

        @foreach ($groups as $group)
            <h2>
                @if ($group['rack_code'])
                    <span>{{ $group['zone_code'] ? 'Zona '.$group['zone_code'].' · ' : '' }}Rak {{ $group['rack_code'] }}</span>
                    <small>{{ $group['rack_name'] ?: $group['zone_name'] }} · {{ $group['lines']->count() }} baris · {{ $group['lines']->sum('qty') }} pcs</small>
                @else
                    <span>Tanpa bin</span>
                    <small>stok belum ditaruh di bin · {{ $group['lines']->sum('qty') }} pcs</small>
                @endif
            </h2>
            <table>
                <thead>
                    <tr>
                        <th style="width: 120px;">Bin</th>
                        <th>SKU / Barang</th>
                        <th class="right" style="width: 70px;">Qty</th>
                        <th style="width: 30%;">Pesanan</th>
                        <th class="right" style="width: 50px;">Ambil</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['lines'] as $line)
                        <tr>
                            <td class="bin mono">
                                {{ $line['code'] ?? '—' }}
                                @unless ($line['active'])
                                    <div><span class="tag">bin nonaktif</span></div>
                                @endunless
                            </td>
                            <td>
                                <div class="mono" style="font-weight: 600;">{{ $line['sku'] }}</div>
                                <div>{{ $line['name'] }}</div>
                                @if ($line['barcode'])
                                    <div class="muted mono">{{ $line['barcode'] }}</div>
                                @endif
                            </td>
                            <td class="right"><span class="qty">{{ $line['qty'] }}</span> <span class="muted">{{ $line['unit'] }}</span></td>
                            <td class="orders">
                                @foreach ($line['orders'] as $o)
                                    <span class="mono">{{ $o['number'] }}{{ $line['orders']->count() > 1 || $o['qty'] !== $line['qty'] ? ' ×'.$o['qty'] : '' }}</span>
                                @endforeach
                            </td>
                            <td class="right"><span class="check"></span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <h2><span>Pesanan dalam gelombang ini</span><small>{{ $orders->count() }} pesanan</small></h2>
        <div class="list">
            @foreach ($orders as $order)
                <div>
                    <span><span class="mono" style="font-weight: 600;">{{ $order->number }}</span> <span class="muted">{{ $order->statusLabel() }}</span></span>
                    <span class="muted">{{ $order->customer_name }}{{ $order->courier ? ' · '.$order->courier->name : '' }}{{ $order->tracking_number ? ' · '.$order->tracking_number : '' }}</span>
                </div>
            @endforeach
        </div>

        <div class="sign">
            <div>Picker</div>
            <div>Packer</div>
        </div>
    </div>
</body>
</html>
