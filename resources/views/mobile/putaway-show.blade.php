<x-layouts.mobile :title="'Putaway '.$doc->number" :sub="$data['receipt']['subtitle']" :back="route('mobile.putaway')">
    <div x-data="putawayStageApp({ find: @js($urls['find']), store: @js($urls['store']), data: @js($data), racks: @js($racks) })" class="content stack">
        <div class="card pad">
            <div class="row" style="align-items:center">
                <div class="grow">
                    <div style="font-size:13px;font-weight:600"><span x-text="data.done"></span> / <span x-text="data.total"></span> pcs di rak</div>
                    <div class="muted" style="font-size:12px">Sisa <b x-text="data.remaining"></b> pcs di <span class="mono" x-text="data.receipt.area"></span></div>
                </div>
                <span class="chip" :class="data.remaining === 0 ? 'ok' : 'warn'" x-text="data.remaining === 0 ? 'Selesai' : data.receipt.status_label"></span>
            </div>
            <div style="margin-top:10px;height:6px;border-radius:6px;background:var(--border);overflow:hidden"><div style="height:100%;background:var(--ok);transition:width .3s" :style="`width:${data.total ? Math.round(data.done / data.total * 100) : 0}%`"></div></div>
        </div>

        <template x-if="data.remaining > 0 && !target && data.suggest_all">
            <button type="button" class="btn s" style="width:100%" @click="putAll()" :class="busy && 'is-busy'" title="Semua koli & pcs yang punya saran rak ditaruh sekaligus tanpa scan"><x-m-icon name="check" size="s" />Taruh semua ke rak saran</button>
        </template>

        <template x-if="data.remaining > 0 && !target">
            <div class="card pad center" style="padding:20px 16px">
                <div style="font-size:15px;font-weight:650">Scan koli atau barang</div>
                <div class="muted" style="font-size:12.5px;margin:4px 0 14px">Koli utuh: scan QR kolinya. Pcs lepas: scan barcode barangnya lalu isi jumlah.</div>
                <button type="button" class="btn b" style="width:100%" @click="$scan()"><x-m-icon name="scan" />Scan</button>
                <form class="scanfield" style="margin-top:10px" @submit.prevent="scan()">
                    <input x-model="code" class="input" placeholder="atau ketik kode" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                    <button class="btn s sq" aria-label="Cari"><x-m-icon name="arrow" /></button>
                </form>
            </div>
        </template>

        <template x-if="target">
            <div class="card pad stack">
                <div class="row" style="align-items:flex-start">
                    <span class="thumb" :class="target.type === 'carton' ? 'tone-info' : 'tone-ok'"><x-m-icon name="package" size="s" /></span>
                    <div class="grow" style="min-width:0">
                        <div class="t mono" style="font-size:14px" x-text="target.type === 'carton' ? target.carton.code : target.item.sku"></div>
                        <div class="m truncate" x-text="target.type === 'carton' ? `${target.carton.sku} · ${target.carton.qty} pcs · koli utuh` : `${target.item.name} · sisa ${target.item.loose_remaining} pcs`"></div>
                        <div class="muted" style="font-size:12px" x-show="suggested()">Saran rak: <b class="mono" x-text="suggested()"></b></div>
                    </div>
                    <button type="button" class="btn s sq" @click="target = null" aria-label="Batal"><x-m-icon name="x" size="s" /></button>
                </div>
                <template x-if="target.type === 'item'">
                    <div>
                        <div class="label" style="margin-bottom:4px">Jumlah pcs yang ditaruh</div>
                        <div class="step"><button type="button" @click="qty = Math.max(1, qty - 1)"><x-m-icon name="minus" size="s" /></button><input type="number" inputmode="numeric" x-model.number="qty" min="1" :max="target.item.loose_remaining"><button type="button" @click="qty = Math.min(target.item.loose_remaining, qty + 1)"><x-m-icon name="plus" size="s" /></button></div>
                    </div>
                </template>
                <div class="h2" style="margin:0">Rak tujuan</div>
                <button type="button" class="btn b" style="width:100%" @click="$scan()" :class="busy && 'is-busy'"><x-m-icon name="scan" />Scan label rak</button>
                <template x-if="data.receipt.rack_scan !== 'required'">
                    <select class="select" x-model="rackId" @change="rackId && put({ to_location_id: rackId })">
                        <option value="">atau pilih rak dari daftar…</option>
                        <template x-for="r in racks" :key="r.id"><option :value="r.id" x-text="r.code"></option></template>
                    </select>
                </template>
                <template x-if="data.receipt.rack_scan === 'optional'">
                    <button type="button" class="btn s" @click="put({})" :class="busy && 'is-busy'">Lewati rak (stok Tanpa bin)</button>
                </template>
                <p class="muted" style="font-size:12px;margin:0" x-show="data.receipt.rack_scan === 'required'">Gudang ini mewajibkan scan label rak.</p>
            </div>
        </template>

        <template x-if="data.cartons.length">
            <div>
                <div class="h2"><span>Koli menunggu</span><span class="chip warn" x-text="`${data.cartons.length} koli`"></span></div>
                <div class="card list">
                    <template x-for="c in data.cartons" :key="c.id">
                        <button type="button" class="it" @click="pick({ type: 'carton', carton: c })">
                            <span class="thumb tone-info"><x-m-icon name="package" size="s" /></span>
                            <div class="grow" style="min-width:0"><div class="t mono" style="font-size:13px" x-text="c.code"></div><div class="m truncate" x-text="`${c.sku} · ${c.qty} pcs`"></div></div>
                            <span class="chip" x-show="c.suggested" x-text="c.suggested"></span>
                        </button>
                    </template>
                </div>
            </div>
        </template>

        <template x-if="data.items.some((i) => i.loose_remaining > 0)">
            <div>
                <div class="h2">Pcs menunggu</div>
                <div class="card list">
                    <template x-for="i in data.items.filter((i) => i.loose_remaining > 0)" :key="i.id">
                        <button type="button" class="it" @click="pick({ type: 'item', item: i })">
                            <span class="thumb tone-ok"><x-m-icon name="package" size="s" /></span>
                            <div class="grow" style="min-width:0"><div class="t mono" style="font-size:13px" x-text="i.sku"></div><div class="m truncate" x-text="i.name"></div></div>
                            <div class="num"><b x-text="i.loose_remaining"></b><span class="chip" x-show="i.suggested" x-text="i.suggested?.code"></span></div>
                        </button>
                    </template>
                </div>
            </div>
        </template>

        <template x-if="data.remaining === 0">
            <div class="banner ok"><x-m-icon name="check" size="s" /><div><b>Putaway selesai</b>Semua barang dokumen ini sudah di rak.</div></div>
        </template>

        <div class="bar">
            <a href="{{ route('mobile.putaway') }}" class="btn s grow"><x-m-icon name="left" />Antrean</a>
            @if ($urls['document'])
                <a href="{{ $urls['document'] }}" class="btn s grow">Dokumen</a>
            @endif
        </div>
    </div>
</x-layouts.mobile>
