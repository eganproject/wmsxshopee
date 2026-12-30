@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $sameDay = $from && $to && $from->isSameDay($to);
    $period = $from && $to
        ? ($sameDay ? $from->translatedFormat('l, d F Y') : $from->translatedFormat('d F Y').' – '.$to->translatedFormat('d F Y'))
        : ($from ? 'sejak '.$from->translatedFormat('d F Y') : ($to ? 'sampai '.$to->translatedFormat('d F Y') : 'semua tanggal'));
    $totals = [
        'good' => $returns->sum(fn ($r) => $r->items->sum('qty_good')),
        'damaged' => $returns->sum(fn ($r) => $r->items->sum('qty_damaged') + $r->items->sum('qty_packaging_damaged')),
        'missing' => $returns->sum(fn ($r) => $r->items->sum('qty_missing')),
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar Retur {{ $period }} · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; font: 12px/1.4 system-ui, -apple-system, "Segoe UI", sans-serif; color: #1f1f1f; background: #fff; }
        .sheet { max-width: 1000px; margin: 0 auto; }
        header { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #1f1f1f; padding-bottom: 10px; margin-bottom: 12px; }
        h1 { margin: 0; font-size: 20px; letter-spacing: .02em; }
        .muted { color: #666; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .label { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #666; }
        .meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bbb; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #555; background: #f3f3f3; }
        .right { text-align: right; }
        .center { text-align: center; }
        .box { display: inline-block; width: 12px; height: 12px; border: 1.5px solid #333; vertical-align: middle; }
        .doc td { background: #f7f7f7; font-weight: 600; }
        .item td { font-size: 11.5px; }
        .item td.sku { white-space: nowrap; }
        .note { width: 150px; }
        .check { width: 46px; }
        .num { width: 44px; }
        .draft { color: #b45309; font-weight: 700; }
        .received { color: #047857; font-weight: 700; }
        tfoot td { font-weight: 700; background: #fafafa; }
        .sign { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 28px; text-align: center; }
        .sign .space { height: 56px; }
        .sign .line { border-top: 1px solid #1f1f1f; padding-top: 4px; }
        .foot { margin-top: 16px; font-size: 10px; color: #888; }
        .toolbar { max-width: 1000px; margin: 0 auto 16px; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #ccc; background: #fff; cursor: pointer; }
        .toolbar button.primary { background: #ee4d2d; border-color: #ee4d2d; color: #fff; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        @page { size: A4 landscape; margin: 10mm; }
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
                <h1>DAFTAR RETUR PENJUALAN</h1>
                <div class="muted">Dokumen pengecekan barang retur · {{ config('app.name') }}</div>
            </div>
            <div class="right" style="text-align: right;">
                <div style="font-size: 15px; font-weight: 700;">{{ $period }}</div>
                <div class="muted">{{ $returns->count() }} retur · dicetak {{ now()->format('d/m/Y H:i') }}@if ($printedBy) oleh {{ $printedBy }}@endif</div>
            </div>
        </header>

        <div class="meta">
            <div><div class="label">Gudang</div><div>{{ $warehouse ? $warehouse->code.' · '.$warehouse->name : 'Semua gudang' }}</div></div>
            <div><div class="label">Status</div><div>{{ $status ?? 'Semua status' }}</div></div>
            <div><div class="label">Total Layak Jual / Rusak / Hilang</div><div>{{ $fmt($totals['good']) }} / {{ $fmt($totals['damaged']) }} / {{ $fmt($totals['missing']) }} pcs</div></div>
            <div><div class="label">Keterangan</div><div>Centang kolom Cek setelah barang dicocokkan fisik. Retur <span class="draft">Draft</span> belum masuk stok.</div></div>
        </div>

        <table>
            <thead>
                <tr>
                    <th class="center num">No</th>
                    <th>Retur / Pesanan</th>
                    <th>Pengirim · Resi Retur</th>
                    <th>SKU</th>
                    <th>Nama Barang</th>
                    <th class="right num">Jual</th>
                    <th class="right num">Rusak</th>
                    <th class="right num">Hilang</th>
                    <th>Bin</th>
                    <th>Alasan</th>
                    <th class="center check">Cek</th>
                    <th class="note">Catatan Pengecekan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($returns as $i => $r)
                    <tr class="doc">
                        <td class="center">{{ $i + 1 }}</td>
                        <td>
                            <span class="mono">{{ $r->number }}</span>
                            <span class="{{ $r->isFinal() ? 'received' : 'draft' }}"> · {{ $r->statusLabel() }}</span><br>
                            <span class="muted">{{ $r->return_date->format('d/m/Y') }} · {{ $r->warehouse?->code }}@if ($r->order) · SO <span class="mono">{{ $r->order->number }}</span>@endif @if ($r->external_number) · {{ $r->channel_name }} #{{ $r->external_number }}@endif</span>
                        </td>
                        <td>{{ $r->sender_name ?? '—' }}@if ($r->tracking_number) <br><span class="mono">{{ $r->tracking_number }}</span>@endif</td>
                        <td colspan="2">{{ $r->items->count() }} barang @if ($r->notes) · <span class="muted">{{ $r->notes }}</span>@endif</td>
                        <td class="right">{{ $fmt($r->items->sum('qty_good')) }}</td>
                        <td class="right">{{ $fmt($r->items->sum('qty_damaged') + $r->items->sum('qty_packaging_damaged')) }}</td>
                        <td class="right">{{ $fmt($r->items->sum('qty_missing')) }}</td>
                        <td colspan="2"></td>
                        <td class="center"><span class="box"></span></td>
                        <td></td>
                    </tr>
                    @foreach ($r->items as $item)
                        <tr class="item">
                            <td></td>
                            <td colspan="2"></td>
                            <td class="sku mono">{{ $item->variant?->sku ?? '—' }}</td>
                            <td>{{ $item->variant?->displayName() ?? '—' }}@if ($item->notes) <br><span class="muted">{{ $item->notes }}</span>@endif</td>
                            <td class="right">{{ $fmt($item->qty_good) }}</td>
                            <td class="right">{{ $fmt($item->qty_damaged) }}</td>
                            <td class="right">{{ $fmt($item->qty_missing) }}</td>
                            <td class="mono">{{ $item->location?->code ?? '—' }}</td>
                            <td>{{ $item->reasonLabel() }}</td>
                            <td class="center"><span class="box"></span></td>
                            <td></td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="12" class="center muted" style="padding: 24px;">Tidak ada retur pada periode ini.</td></tr>
                @endforelse
            </tbody>
            @if ($returns->isNotEmpty())
                <tfoot>
                    <tr>
                        <td colspan="5" class="right">Total</td>
                        <td class="right">{{ $fmt($totals['good']) }}</td>
                        <td class="right">{{ $fmt($totals['damaged']) }}</td>
                        <td class="right">{{ $fmt($totals['missing']) }}</td>
                        <td colspan="4"></td>
                    </tr>
                </tfoot>
            @endif
        </table>

        <div class="sign">
            <div><div class="label">Dicek oleh</div><div class="space"></div><div class="line">Nama &amp; tanda tangan</div></div>
            <div><div class="label">Diketahui</div><div class="space"></div><div class="line">Nama &amp; tanda tangan</div></div>
            <div><div class="label">Tanggal pengecekan</div><div class="space"></div><div class="line">&nbsp;</div></div>
        </div>
        <div class="foot">Maksimal 500 retur per cetakan. Retur Draft: barang masih di meja retur, stok belum bertambah sampai ditandai Diterima di sistem.</div>
    </div>
</body>
</html>
