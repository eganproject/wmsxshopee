@php
    $money = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $qty = fn ($value) => number_format((int) $value, 0, ',', '.');
    $title = $orders->count() === 1 ? ($orders->first()->isOutbound() ? 'Surat Jalan '.$orders->first()->number : 'Nota '.$orders->first()->number) : 'Nota Penjualan ('.$orders->count().' pesanan)';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; font: 12px/1.4 system-ui, -apple-system, "Segoe UI", sans-serif; color: #1f1f1f; background: #f1f1f1; }
        .toolbar { max-width: 148mm; margin: 0 auto 16px; display: flex; justify-content: flex-end; gap: 8px; align-items: center; }
        .toolbar .note { margin-right: auto; font-size: 12px; color: #92400e; }
        .toolbar button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #ccc; background: #fff; cursor: pointer; }
        .toolbar button.primary { background: #ee4d2d; border-color: #ee4d2d; color: #fff; }
        .sheet { width: 148mm; min-height: 200mm; margin: 0 auto 16px; padding: 10mm 10mm 8mm; background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.12); page-break-after: always; display: flex; flex-direction: column; }
        .sheet:last-child { page-break-after: auto; }
        header { display: flex; justify-content: space-between; gap: 12px; border-bottom: 2px solid #1f1f1f; padding-bottom: 8px; }
        h1 { margin: 0; font-size: 18px; letter-spacing: .02em; }
        .muted { color: #666; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .small { font-size: 11px; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 16px; margin: 10px 0; }
        .label { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: #666; }
        .value { font-weight: 600; }
        .pre { white-space: pre-line; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th, td { border-bottom: 1px solid #ddd; padding: 5px 4px; text-align: left; vertical-align: top; }
        th { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #666; border-bottom: 1.5px solid #1f1f1f; }
        .right { text-align: right; }
        .num { font-variant-numeric: tabular-nums; }
        .component td { color: #555; font-size: 11px; border-bottom-color: #eee; }
        tfoot td { border-bottom: 0; padding: 3px 4px; }
        tfoot .total td { border-top: 1.5px solid #1f1f1f; font-weight: 700; font-size: 13px; }
        .notes { margin-top: 8px; padding: 6px 8px; background: #f8f8f8; border-radius: 4px; }
        .sign { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: auto; padding-top: 28px; }
        .sign div { border-top: 1px solid #1f1f1f; padding-top: 4px; text-align: center; font-size: 11px; }
        footer { margin-top: 8px; font-size: 10px; color: #888; display: flex; justify-content: space-between; }
        @page { size: A5 portrait; margin: 0; }
        @media print {
            body { padding: 0; background: #fff; }
            .toolbar { display: none; }
            .sheet { box-shadow: none; margin: 0; min-height: 210mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        @if ($skipped->isNotEmpty())
            <span class="note">Dilewati (pesanan marketplace / batal): {{ $skipped->pluck('number')->join(', ') }}</span>
        @endif
        <button type="button" onclick="window.close()">Tutup</button>
        <button type="button" class="primary" onclick="window.print()">Cetak</button>
    </div>

    @foreach ($orders as $order)
        @php
            $outbound = $order->isOutbound();
            $subtotal = $order->subtotal();
            $totalQty = $order->items->sum('qty');
        @endphp
        <section class="sheet">
            <header>
                <div>
                    <h1>{{ $outbound ? 'SURAT JALAN' : 'NOTA PENJUALAN' }}</h1>
                    <div class="muted">{{ config('app.name') }} · {{ $order->warehouse->name }}</div>
                    @if ($order->warehouse->address || $order->warehouse->city)
                        <div class="muted small pre">{{ trim(collect([$order->warehouse->address, trim(collect([$order->warehouse->city, $order->warehouse->province, $order->warehouse->postal_code])->filter()->join(' '))])->filter()->join("\n")) }}</div>
                    @endif
                    @if ($order->warehouse->phone)
                        <div class="muted small">Telp. {{ $order->warehouse->phone }}</div>
                    @endif
                </div>
                <div class="right">
                    <div class="label">Nomor</div>
                    <div class="value mono" style="font-size:15px">{{ $order->number }}</div>
                    <div class="small muted">Tanggal: {{ ($order->ordered_at ?? $order->created_at)?->format('d/m/Y') }}</div>
                    <div class="small muted">Status: {{ $order->statusLabel() }}</div>
                    @if ($outbound)
                        <div class="small muted">Tujuan: {{ $order->outboundPurposeLabel() }}</div>
                    @endif
                </div>
            </header>

            <div class="meta">
                <div>
                    <div class="label">{{ $outbound ? 'Penerima' : 'Pembeli' }}</div>
                    <div class="value">{{ $order->customer_name }}</div>
                    @if ($order->customer_phone)
                        <div class="small">{{ $order->customer_phone }}</div>
                    @endif
                    @if ($order->shipping_address)
                        <div class="small pre">{{ $order->shipping_address }}</div>
                    @endif
                </div>
                <div>
                    <div class="label">Pengiriman</div>
                    <div class="value">{{ $order->isSelfPickup() ? 'Diambil sendiri di gudang' : ($order->courier?->name ?? 'Kurir belum diatur') }}{{ $order->courier_service ? ' · '.$order->courier_service : '' }}</div>
                    @if ($order->tracking_number)
                        <div class="small">Resi: <span class="mono">{{ $order->tracking_number }}</span></div>
                    @endif
                    @if (! $outbound)
                        <div class="small">Pembayaran: {{ $order->paymentMethodLabel() ?? '—' }}{{ $order->paymentStatusLabel() ? ' · '.$order->paymentStatusLabel() : '' }}</div>
                    @endif
                    @if ($order->channel_name)
                        <div class="small muted">Saluran: {{ $order->channel_name }}</div>
                    @endif
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th style="width:24px">No</th>
                        <th>Barang</th>
                        <th class="right" style="width:52px">Qty</th>
                        @unless ($outbound)
                            <th class="right" style="width:78px">Harga</th>
                            <th class="right" style="width:86px">Jumlah</th>
                        @endunless
                    </tr>
                </thead>
                <tbody>
                    @php($line = 0)
                    @foreach ($order->looseItems as $item)
                        <tr>
                            <td class="muted">{{ ++$line }}</td>
                            <td>
                                <div>{{ $item->variant->product->name }}{{ $item->variant->name ? ' · '.$item->variant->name : '' }}</div>
                                <div class="mono small muted">{{ $item->variant->sku }}</div>
                            </td>
                            <td class="right num">{{ $qty($item->qty) }} <span class="small muted">{{ $item->variant->product->unit?->code }}</span></td>
                            @unless ($outbound)
                                <td class="right num">{{ $money($item->price) }}</td>
                                <td class="right num">{{ $money($item->qty * $item->price) }}</td>
                            @endunless
                        </tr>
                    @endforeach
                    @foreach ($order->bundles as $bundleLine)
                        <tr>
                            <td class="muted">{{ ++$line }}</td>
                            <td>
                                <div>{{ $bundleLine->bundle->name }} <span class="small muted">(paket)</span></div>
                                <div class="mono small muted">{{ $bundleLine->bundle->sku }}</div>
                            </td>
                            <td class="right num">{{ $qty($bundleLine->qty) }} <span class="small muted">pkt</span></td>
                            @unless ($outbound)
                                <td class="right num">{{ $money($bundleLine->price) }}</td>
                                <td class="right num">{{ $money($bundleLine->qty * $bundleLine->price) }}</td>
                            @endunless
                        </tr>
                        @foreach ($order->items->where('sales_order_bundle_id', $bundleLine->id) as $item)
                            <tr class="component">
                                <td></td>
                                <td>└ {{ $item->variant->product->name }}{{ $item->variant->name ? ' · '.$item->variant->name : '' }} <span class="mono">{{ $item->variant->sku }}</span></td>
                                <td class="right num">{{ $qty($item->qty) }}</td>
                                @unless ($outbound)
                                    <td colspan="2"></td>
                                @endunless
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" class="right muted">Total barang</td>
                        <td class="right num">{{ $qty($totalQty) }}</td>
                        @unless ($outbound)
                            <td class="right muted">Subtotal</td>
                            <td class="right num">{{ $money($subtotal) }}</td>
                        @endunless
                    </tr>
                    @unless ($outbound)
                        @if ((float) $order->discount > 0)
                            <tr>
                                <td colspan="4" class="right muted">Diskon</td>
                                <td class="right num">-{{ $money($order->discount) }}</td>
                            </tr>
                        @endif
                        @if ((float) $order->shipping_fee > 0)
                            <tr>
                                <td colspan="4" class="right muted">Ongkos kirim</td>
                                <td class="right num">{{ $money($order->shipping_fee) }}</td>
                            </tr>
                        @endif
                        <tr class="total">
                            <td colspan="4" class="right">TOTAL</td>
                            <td class="right num">{{ $money($order->grandTotal()) }}</td>
                        </tr>
                    @endunless
                </tfoot>
            </table>

            @if ($order->notes)
                <div class="notes small"><span class="label">Catatan</span><div class="pre">{{ $order->notes }}</div></div>
            @endif

            <div class="sign">
                <div>Dibuat oleh<br><span class="muted">{{ $order->creator?->name ?? '—' }}</span></div>
                <div>Pengirim / Gudang<br><span class="muted">&nbsp;</span></div>
                <div>{{ $outbound ? 'Penerima' : 'Pembeli' }}<br><span class="muted">{{ $order->customer_name }}</span></div>
            </div>
            <footer>
                <span>Dicetak {{ now()->format('d/m/Y H:i') }}{{ $printedBy ? ' oleh '.$printedBy : '' }}</span>
                <span>{{ $loop->iteration }}/{{ $orders->count() }}</span>
            </footer>
        </section>
    @endforeach
</body>
</html>
