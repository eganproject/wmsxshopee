@php
    $flag = fn (string $key, bool $default = true) => (bool) ($options[$key] ?? $default);
    $host = fn (string $url) => preg_replace('#^https?://(www\.)?#', '', $url);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label Zona & Rak A6 · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        @page { size: 105mm 148mm; margin: 0; }

        * { box-sizing: border-box; }
        html, body { margin: 0; }
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #111; background: #e7e7e7; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }

        .toolbar { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 10px 20px; background: #fff; border-bottom: 1px solid #ddd; font-size: 13px; color: #1f1f1f; }
        .toolbar strong { font-size: 14px; }
        .toolbar .muted { color: #666; }
        .toolbar .spacer { flex: 1; }
        .toolbar button { font: inherit; height: 32px; padding: 0 14px; border-radius: 8px; border: 0; background: #f0f0f0; color: #1f1f1f; cursor: pointer; }
        .toolbar button.primary { background: #171717; color: #fff; }

        .pages { display: flex; flex-wrap: wrap; justify-content: center; gap: 16px; padding: 20px; }

        /* Satu label = satu lembar A6 tegak. */
        .label { position: relative; width: 105mm; height: 148mm; display: flex; flex-direction: column; overflow: hidden; background: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, .15); }
        .head { flex: 0 0 15mm; display: flex; align-items: center; justify-content: space-between; gap: 4mm; padding: 0 7mm; background: #111; color: #fff; }
        .head svg { height: 6.5mm; width: auto; color: #fff; }
        .head .wh { text-align: right; line-height: 1.15; }
        .head .wh b { display: block; font-size: 9pt; letter-spacing: .08em; }
        .head .wh span { display: block; font-size: 7pt; color: #cfcfcf; max-width: 50mm; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .body { flex: 1 1 auto; display: flex; flex-direction: column; min-height: 0; padding: 5mm 7mm 3mm; }
        .kind { font-size: 9pt; font-weight: 600; letter-spacing: .25em; text-transform: uppercase; color: #666; }
        .code { font-weight: 800; font-size: 56pt; line-height: 1; letter-spacing: -.01em; white-space: nowrap; margin-top: 1mm; }
        .name { margin-top: 1.5mm; font-size: 13pt; font-weight: 600; line-height: 1.2; overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
        .chips { display: flex; flex-wrap: wrap; gap: 1.5mm; margin-top: 2mm; min-height: 0; }
        .chip { font-size: 7.5pt; padding: .6mm 2.2mm; border: .3mm solid #333; border-radius: 10mm; white-space: nowrap; }
        .chip.dark { background: #111; color: #fff; border-color: #111; }

        .scan { flex: 1 1 auto; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; margin-top: 2mm; }
        .qr { height: 100%; max-height: 54mm; aspect-ratio: 1; padding: 2mm; border: .3mm solid #ddd; border-radius: 2mm; }
        .qr svg { display: block; width: 100%; height: 100%; }
        .hint { margin-top: 2mm; font-size: 9pt; font-weight: 600; text-align: center; }
        .url { margin-top: .5mm; font-size: 7pt; color: #555; text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }

        .children { flex: 0 0 auto; margin-top: 2.5mm; padding-top: 2mm; border-top: .3mm dashed #ccc; font-size: 7.5pt; line-height: 1.35; color: #333; overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; }
        .children b { color: #111; }
        .children .mono { letter-spacing: .02em; }

        .foot { flex: 0 0 7mm; display: flex; align-items: center; justify-content: space-between; gap: 3mm; padding: 0 7mm; border-top: .3mm solid #e5e5e5; font-size: 6.5pt; color: #777; white-space: nowrap; }
        .foot span { overflow: hidden; text-overflow: ellipsis; }

        @if ($preview)
            body { background: transparent; display: flex; align-items: center; justify-content: center; height: 100vh; overflow: hidden; }
            .pages { padding: 0; }
            .preview { transform-origin: center; }
        @endif

        @media print {
            body { background: none; }
            .toolbar { display: none; }
            .pages { display: block; padding: 0; }
            .label { box-shadow: none; break-after: page; page-break-after: always; }
            .label:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>
</head>
<body>
    @unless ($preview)
        <div class="toolbar">
            <div>
                <strong>Label Zona & Rak</strong>
                <span class="muted">· {{ number_format($labels->count(), 0, ',', '.') }} lembar A6</span>
            </div>
            <div class="muted">Kertas A6 (105 × 148 mm) tegak, margin <em>None</em>, skala 100%. Untuk kertas A4 pilih 4 halaman per lembar di dialog cetak.</div>
            <span class="spacer"></span>
            <button type="button" onclick="window.close()">Tutup</button>
            <button type="button" class="primary" onclick="window.print()">Cetak</button>
        </div>
    @endunless

    <div class="pages{{ $preview ? ' preview' : '' }}" id="pages">
        @foreach ($labels as $label)
            <div class="label">
                <div class="head">
                    <x-app-logo variant="horizontal" />
                    <div class="wh">
                        <b>GUDANG {{ $label['warehouse'] }}</b>
                        <span>{{ $label['warehouse_name'] }}</span>
                    </div>
                </div>

                <div class="body">
                    <div class="kind">{{ $label['type'] }}{{ $label['kind'] === 'rack' ? ' · Zona '.str($label['path'])->after('Zona ') : '' }}</div>
                    <div class="code mono" data-fit>{{ $label['code'] }}</div>
                    @if ($label['name'])
                        <div class="name">{{ $label['name'] }}</div>
                    @endif
                    @if ($flag('show_type') && ($label['detail'] || $label['area']))
                        <div class="chips">
                            @if ($label['detail'])<span class="chip">{{ $label['detail'] }}</span>@endif
                            @if ($label['area'])<span class="chip dark">{{ $label['area'] }}</span>@endif
                        </div>
                    @endif

                    <div class="scan">
                        <div class="qr">{!! $label['qr'] !!}</div>
                        <div class="hint">Scan untuk melihat isi {{ strtolower($label['type']) }} ini</div>
                        @if ($flag('show_url'))
                            <div class="url mono">{{ $host($label['url']) }}</div>
                        @endif
                    </div>

                    @if ($flag('show_children') && $label['children'])
                        <div class="children">
                            <b>{{ count($label['children']) }} {{ strtolower($label['children_label']) }}:</b>
                            <span class="mono">{{ implode(' · ', $label['children']) }}</span>
                        </div>
                    @endif
                </div>

                <div class="foot">
                    <span>{{ config('app.name') }} · {{ $label['path'] }}</span>
                    <span>Dicetak {{ $printedAt->translatedFormat('d M Y') }}</span>
                </div>
            </div>
        @endforeach
    </div>

    <script>
        // Kecilkan kode yang lebih lebar dari labelnya.
        document.querySelectorAll('[data-fit]').forEach((el) => {
            let size = parseFloat(getComputedStyle(el).fontSize);
            while (el.scrollWidth > el.clientWidth && size > 12) {
                size -= 2;
                el.style.fontSize = `${size}px`;
            }
        });

        @if ($preview)
            // Perbesar label agar memenuhi bingkai pratinjau.
            const fit = () => {
                const el = document.getElementById('pages');
                el.style.transform = 'none';
                const scale = Math.min((innerWidth - 8) / el.offsetWidth, (innerHeight - 8) / el.offsetHeight);
                el.style.transform = `scale(${scale})`;
            };
            addEventListener('resize', fit);
            document.fonts.ready.then(fit);
            fit();
        @endif
    </script>
</body>
</html>
