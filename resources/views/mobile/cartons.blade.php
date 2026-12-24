<x-layouts.mobile title="Koli" :sub="$warehouse?->name" :back="route('mobile.home')">
    <div x-data="cartonsApp({ find: @js(route('mobile.cartons.find')), base: @js(url('/m/cartons')), open: @js(request('code')), canManage: @js(auth()->user()->can('cartons.manage')) })" class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            <template x-if="!detail">
                <div class="stack">
                    <div class="card pad center" style="padding:22px 16px">
                        <div class="thumb tone-info" style="margin:0 auto 12px;width:60px;height:60px;border-radius:18px"><x-m-icon name="package" size="l" /></div>
                        <div style="font-size:16px;font-weight:650">Scan QR koli</div>
                        <div class="muted" style="font-size:12.5px;margin:4px 0 16px">Lihat isi & rak koli, ambil sebagian isinya, atau pindahkan ke rak lain dengan scan label rak.</div>
                        <button type="button" class="btn b" style="width:100%" @click="$scan()" :class="loading && 'is-busy'"><x-m-icon name="scan" />Scan koli</button>
                        <form class="scanfield" style="margin-top:10px" @submit.prevent="scan()">
                            <input x-model="code" class="input" placeholder="atau ketik kode koli" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                            <button class="btn s sq" aria-label="Buka"><x-m-icon name="arrow" /></button>
                        </form>
                    </div>

                    @if ($summary)
                        <div class="card pad stats">
                            <div><b>{{ number_format($summary['stored'], 0, ',', '.') }}</b><span>Utuh di rak</span></div>
                            <div><b>{{ number_format($summary['opened'], 0, ',', '.') }}</b><span>Dibuka</span></div>
                            <div><b>{{ number_format($summary['pcs'], 0, ',', '.') }}</b><span>pcs berisi</span></div>
                            <div><b>{{ number_format($summary['no_bin'], 0, ',', '.') }}</b><span>Tanpa rak</span></div>
                        </div>
                    @endif

                    @if ($recent->isNotEmpty())
                        <div class="h2">Koli terbaru</div>
                        <div class="card list">
                            @foreach ($recent as $r)
                                <button type="button" class="it" @click="scan(@js($r['code']))">
                                    <span class="thumb tone-info"><x-m-icon name="package" size="s" /></span>
                                    <div class="grow" style="min-width:0">
                                        <div class="t mono" style="font-size:13px">{{ $r['code'] }}</div>
                                        <div class="m truncate">{{ $r['sku'] }} · {{ $r['name'] }}</div>
                                    </div>
                                    <div class="num"><b>{{ $r['qty_current'] }}</b><span class="chip">{{ $r['location']['code'] ?? 'Tanpa bin' }}</span></div>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <div class="card empty"><b>Belum ada koli berisi</b>Koli tercatat saat penerimaan di gudang koli berlabel diterima, atau lewat impor koli lama.</div>
                    @endif
                </div>
            </template>

            <template x-if="detail">
                <div class="stack">
                    <div class="card pad">
                        <div class="row" style="align-items:flex-start">
                            <div class="grow" style="min-width:0">
                                <div class="mono" style="font-size:17px;font-weight:700" x-text="detail.carton.code"></div>
                                <div style="font-size:13px;font-weight:600;margin-top:4px"><span class="mono" x-text="detail.carton.sku"></span></div>
                                <div class="muted" style="font-size:12.5px" x-text="detail.carton.name"></div>
                            </div>
                            <span class="chip" :class="{ ok: detail.carton.status.key === 'stored', warn: detail.carton.status.key === 'opened' }" x-text="detail.carton.status.label"></span>
                        </div>
                        <div class="big-title" style="margin-top:12px"><span x-text="detail.carton.qty_current"></span> <span class="muted" style="font-size:14px;font-weight:600">/ <span x-text="detail.carton.qty_initial"></span> pcs isi koli</span></div>
                        <div class="kv" style="margin-top:10px"><span>Rak</span><span class="mono" x-text="detail.carton.location?.code || 'Tanpa bin'"></span></div>
                        <div class="kv"><span>Gudang</span><span x-text="detail.carton.warehouse.code"></span></div>
                        <div class="kv" x-show="detail.carton.receipt"><span>Penerimaan</span><span class="mono" x-text="detail.carton.receipt?.number"></span></div>
                        <div class="kv"><span>Diterima</span><span x-text="detail.carton.received_at || '-'"></span></div>
                        <div class="banner warn" x-show="detail.other_warehouse" style="margin-top:10px"><x-m-icon name="alert" size="s" /><div>Koli ini tercatat di gudang lain (<span x-text="detail.carton.warehouse.code"></span>), bukan gudang aktif.</div></div>
                    </div>

                    <template x-if="detail.can.take || detail.can.move">
                        <div class="row" style="gap:8px">
                            <button type="button" class="btn s grow" x-show="detail.can.take" @click="mode = 'take'; takeQty = ''"><x-m-icon name="minus" />Ambil sebagian</button>
                            <button type="button" class="btn s grow" x-show="detail.can.move" @click="mode = 'move'"><x-m-icon name="move" />Pindah rak</button>
                        </div>
                    </template>

                    <template x-if="mode === 'take'">
                        <form class="card pad stack" @submit.prevent="take()">
                            <div class="h2" style="margin:0">Ambil sebagian isi</div>
                            <p class="muted" style="font-size:12px;margin:0">Hanya mengurangi isi koli; stok pcs tetap di rak yang sama.</p>
                            <div class="row" style="gap:8px">
                                <div class="step grow"><button type="button" @click="takeQty = Math.max(1, (parseInt(takeQty) || 1) - 1)"><x-m-icon name="minus" size="s" /></button><input type="number" inputmode="numeric" x-model.number="takeQty" placeholder="pcs" min="1" :max="detail.carton.qty_current"><button type="button" @click="takeQty = Math.min(detail.carton.qty_current, (parseInt(takeQty) || 0) + 1)"><x-m-icon name="plus" size="s" /></button></div>
                                <button type="button" class="btn s" @click="takeQty = detail.carton.qty_current">Semua</button>
                            </div>
                            <input x-model="notes" class="input" placeholder="Catatan (opsional)" autocomplete="off">
                            <div class="row" style="gap:8px">
                                <button type="button" class="btn s grow" @click="mode = null">Batal</button>
                                <button class="btn p grow" :class="busy && 'is-busy'"><x-m-icon name="check" />Ambil</button>
                            </div>
                        </form>
                    </template>

                    <template x-if="mode === 'move'">
                        <div class="card pad stack">
                            <div class="h2" style="margin:0">Pindah rak</div>
                            <p class="muted" style="font-size:12px;margin:0">Scan label rak tujuan. Isi koli ikut pindah sebagai Transfer Lokasi.</p>
                            <button type="button" class="btn b" style="width:100%" @click="$scan()"><x-m-icon name="scan" />Scan rak tujuan</button>
                            <form class="scanfield" @submit.prevent="scan()">
                                <input x-model="code" class="input" placeholder="atau ketik kode rak" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                                <button class="btn s sq" aria-label="Pindah"><x-m-icon name="arrow" /></button>
                            </form>
                            <button type="button" class="btn s" @click="mode = null">Batal</button>
                        </div>
                    </template>

                    <div class="h2">Riwayat koli</div>
                    <div class="card list">
                        <template x-for="e in detail.events" :key="e.id">
                            <div class="it">
                                <div class="grow" style="min-width:0">
                                    <div class="t" style="font-size:13px" x-text="e.type.label"></div>
                                    <div class="m truncate" x-text="[e.at, e.from && e.to && e.from !== e.to ? `${e.from} → ${e.to}` : (e.to || e.from), e.reference, e.user, e.notes].filter(Boolean).join(' · ')"></div>
                                </div>
                                <b :style="e.qty_delta > 0 ? 'color:var(--ok)' : (e.qty_delta < 0 ? 'color:var(--bad)' : '')" x-text="e.qty_delta ? (e.qty_delta > 0 ? `+${e.qty_delta}` : e.qty_delta) : `${e.qty_after}`"></b>
                            </div>
                        </template>
                    </div>

                    <div class="bar">
                        <button type="button" class="btn s grow" @click="close()"><x-m-icon name="left" />Koli lain</button>
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-layouts.mobile>
