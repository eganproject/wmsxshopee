<x-layouts.mobile :title="$receipt->number" :sub="$receipt->supplier?->name" :back="route('mobile.receipts')" :with-bar="$receipt->isDraft()">
    <div x-data="putawayApp(@js($putaway))" class="content stack">
        <div class="card pad">
            <div class="kv"><span>Status</span><span><span @class(['chip', 'ok' => ! $receipt->isDraft(), 'warn' => $receipt->isDraft()])>{{ $receipt->statusLabel() }}</span></span></div>
            <div class="kv"><span>Tanggal</span><span>{{ $receipt->receipt_date?->translatedFormat('d M Y') }}</span></div>
            @if ($receipt->supplier_reference)
                <div class="kv"><span>No. surat jalan</span><span>{{ $receipt->supplier_reference }}</span></div>
            @endif
            @if ($receipt->attachmentIsImage())
                <div style="margin-top:10px"><img src="{{ Storage::disk('public')->url($receipt->attachment_path) }}" alt="Surat jalan" style="width:100%;border-radius:12px"></div>
            @endif
        </div>

        <div class="h2">Barang</div>
        <div class="card list">
            @foreach ($receipt->items as $item)
                <div class="it">
                    <div class="grow">
                        <div class="t mono" style="font-size:13px">{{ $item->variant->sku }}</div>
                        <div class="m truncate">{{ $item->variant->fullName() }}</div>
                    </div>
                    <div style="text-align:right">
                        <div style="font-weight:700">{{ (int) $item->qty_received }}</div>
                        @if ($item->cartonLabel())<div class="muted" style="font-size:11.5px">{{ $item->cartonLabel() }}</div>@endif
                        @if ($item->qty_damaged > 0)<div style="font-size:11.5px;color:var(--bad)">{{ (int) $item->qty_damaged }} rusak</div>@endif
                    </div>
                    <span class="chip">{{ $item->location?->code ?? 'Tanpa bin' }}</span>
                </div>
            @endforeach
        </div>

        @if (count($cartons))
            <div class="h2"><span>Koli berlabel</span><span class="chip">{{ count($cartons) }} koli</span></div>
            <div class="card list">
                @foreach ($cartons as $c)
                    <a href="{{ route('mobile.cartons', ['code' => $c['code']]) }}" class="it">
                        <span class="thumb tone-info"><x-m-icon name="package" size="s" /></span>
                        <div class="grow" style="min-width:0"><div class="t mono" style="font-size:13px">{{ $c['code'] }}</div><div class="m truncate">{{ $c['sku'] }} · {{ $c['qty'] }} pcs · {{ $c['status'] }}</div></div>
                        <span class="chip">{{ $c['location'] ?? 'Tanpa bin' }}</span>
                    </a>
                @endforeach
            </div>
            @if ($receipt->carton_label === 'print' && auth()->user()->can('cartons.manage'))
                <a href="{{ route('labels.cartons', ['receipt' => $receipt->id]) }}" target="_blank" class="btn s"><x-m-icon name="printer" />Cetak lembar label koli</a>
            @endif
        @endif

        @if (! $receipt->isDraft() && count($putaway))
            <div class="h2"><span>Simpan ke rak</span><span class="chip" x-text="remaining ? `${remaining} lagi` : 'Selesai'"></span></div>
            <div class="card list">
                <template x-for="p in rows" :key="p.sku + p.location">
                    <div class="it">
                        <span class="check" :class="confirmed[p.sku + p.location] ? 'done' : 'todo'"><x-m-icon name="check" size="xs" x-show="confirmed[p.sku + p.location]" /></span>
                        <div class="grow"><div class="t mono" style="font-size:13px" x-text="p.sku"></div><div class="m truncate" x-text="`${p.qty} pcs · ${p.name}`"></div></div>
                        <div class="bigcode" style="font-size:15px" x-text="p.location"></div>
                    </div>
                </template>
            </div>
            <p class="muted" style="font-size:12px;margin:0 2px">Tekan tombol scan, lalu scan label rak tempat barang ditaruh.</p>
        @endif

        @if ($receipt->isDraft() && $receipt->approval_note)
            <div class="banner bad"><x-m-icon name="alert" size="s" /><div><b>Ditolak {{ $receipt->approver?->name }}</b>{{ $receipt->approval_note }}</div></div>
        @endif
        @if ($receipt->awaitsPutaway())
            <a href="{{ route('mobile.putaway.show', $receipt) }}" class="banner warn" style="text-decoration:none"><x-m-icon name="move" size="s" /><div><b>Menunggu putaway</b>Barang masih di Area Terima. Ketuk untuk scan koli / SKU lalu scan rak.</div></a>
        @endif
        @if ($receipt->isDraft())
            <div class="bar">
                @can('receipts.receive')
                    <button type="button" class="btn p" x-data="postAction(@js(route('mobile.receipts.receive', $receipt)), @js($receipt->requiresApproval() ? 'Ajukan penerimaan ini ke kepala gudang? Stok masuk setelah disetujui.' : 'Terima barang ini? Stok akan bertambah.'))" :class="busy && 'is-busy'" @click="go()"><x-m-icon name="check" />{{ $receipt->requiresApproval() ? 'Ajukan terima' : 'Konfirmasi terima' }}</button>
                @else
                    <div class="banner plain grow">Menunggu admin gudang mengonfirmasi penerimaan.</div>
                @endcan
            </div>
        @elseif ($receipt->isPendingApproval())
            @can('receipts.approve')
                <div class="card pad stack" x-data="{ note: '' }">
                    <div class="h2" style="margin:0">Persetujuan</div>
                    <p class="muted" style="font-size:12px;margin:0">Diajukan {{ $receipt->submitter?->name }} · {{ $receipt->submitted_at?->translatedFormat('d M H.i') }}. Setujui agar stok masuk, atau tolak dengan alasan.</p>
                    <input x-model="note" class="input" placeholder="Catatan / alasan penolakan" autocomplete="off">
                    <div class="row" style="gap:8px">
                        <button type="button" class="btn s grow" x-data="postAction(@js(route('mobile.receipts.reject', $receipt)), 'Tolak penerimaan ini? Dokumen kembali jadi draft.')" :class="busy && 'is-busy'" @click="body = { note }; go()"><x-m-icon name="x" />Tolak</button>
                        <button type="button" class="btn p grow" x-data="postAction(@js(route('mobile.receipts.approve', $receipt)), 'Setujui penerimaan ini? Stok akan bertambah.')" :class="busy && 'is-busy'" @click="body = { note }; go()"><x-m-icon name="check" />Setujui</button>
                    </div>
                </div>
            @else
                <div class="banner warn"><x-m-icon name="clock" size="s" /><div><b>Menunggu persetujuan</b>Kepala gudang belum menyetujui; stok belum bertambah.</div></div>
            @endcan
        @endif
    </div>
</x-layouts.mobile>
