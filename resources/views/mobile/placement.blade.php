<x-layouts.mobile title="Penataan Fast/Slow" :sub="$warehouse?->name" :back="route('mobile.home')">
    <div x-data="placementApp({ url: @js(route('mobile.placement.data')), store: @js(url('/m/placement')), defaults: @js($defaults), areas: @js($areas) })" class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            @unless ($tagged)
                <div class="banner info"><x-m-icon name="pin" size="s" /><div><b>Zona belum ditandai</b>Tandai zona sebagai Area Fast / Slow / Dead Stock di web (Master Gudang → Zona) supaya aplikasi bisa membaca stok sudah di area yang benar atau belum. Checklist tetap bisa dicentang tanpa itu.</div></div>
            @endunless

            <template x-if="progress">
                <div class="card pad">
                    <div class="row">
                        <div class="grow">
                            <div class="muted" style="font-size:12px">Sudah ditata</div>
                            <div style="font-size:22px;font-weight:700;margin-top:2px"><span x-text="fmt(progress.done)"></span> <span class="muted" style="font-size:14px;font-weight:600">/ <span x-text="fmt(progress.total)"></span> SKU</span></div>
                            <div class="muted" style="font-size:12px;margin-top:2px" x-text="note"></div>
                        </div>
                        <div class="ring" :style="`--p:${progress.percent};--c:var(--ok)`"><div x-text="`${progress.percent}%`"></div></div>
                    </div>
                    <div class="stats" style="grid-template-columns:1fr 1fr 1fr;margin-top:12px">
                        <template x-for="(a, key) in areas" :key="key">
                            <div><b x-text="`${fmt(progress.areas[key].done)} / ${fmt(progress.areas[key].total)}`"></b><span x-text="a.label"></span></div>
                        </template>
                    </div>
                </div>
            </template>

            <form class="scanfield" @submit.prevent="reload()">
                <input x-model="params.search" class="input" placeholder="Cari SKU / produk / kode bin" autocomplete="off" autocapitalize="off" enterkeyhint="search" @input.debounce.500ms="reload()">
                <button type="button" class="btn b sq" @click="$scan()" aria-label="Scan"><x-m-icon name="scan" /></button>
            </form>

            <div class="chips">
                <button type="button" class="chip" :class="params.area === '' && 'on'" @click="set('area', '')">Semua area</button>
                <template x-for="(a, key) in areas" :key="key">
                    <button type="button" class="chip" :class="params.area === key && 'on'" @click="set('area', key)" x-text="a.label"></button>
                </template>
            </div>
            <div class="chips">
                <button type="button" class="chip" :class="params.status === 'open' && 'on'" @click="set('status', 'open')">Belum ditata</button>
                <button type="button" class="chip" :class="params.status === 'done' && 'on'" @click="set('status', 'done')">Sudah ditata</button>
                <button type="button" class="chip" :class="params.status === 'changed' && 'on'" @click="set('status', 'changed')">Kelas berubah</button>
                <button type="button" class="chip" :class="params.status === '' && 'on'" @click="set('status', '')">Semua</button>
                <button type="button" class="chip" :class="showPeriod && 'on'" @click="showPeriod = !showPeriod">Periode</button>
            </div>
            <div class="row card pad" style="padding:8px 14px;gap:8px" x-show="showPeriod" x-cloak>
                <input type="date" class="input grow" style="height:36px" x-model="params.from" :max="today" @change="reload()" aria-label="Dari tanggal">
                <span class="muted">–</span>
                <input type="date" class="input grow" style="height:36px" x-model="params.to" :max="today" @change="reload()" aria-label="Sampai tanggal">
            </div>

            <div class="card empty" x-show="!loading && loaded && !rows.length">
                <div class="thumb tone-ok"><x-m-icon name="check" size="l" /></div>
                <b x-text="params.status === 'open' && !params.search ? 'Semua sudah ditata' : 'Tidak ada SKU'"></b>
                <span x-text="params.status === 'open' && !params.search ? 'Tidak ada SKU yang masih perlu dipindah dengan filter ini.' : 'Tidak ada SKU yang cocok dengan filter di gudang ini.'"></span>
            </div>

            <div class="card list" x-show="rows.length">
                <template x-for="row in rows" :key="row.id">
                    <div>
                        <div class="it" style="align-items:flex-start">
                            <button type="button" class="grow" style="min-width:0;text-align:left" @click="row.open = !row.open">
                                <div class="t mono" style="font-size:13px" x-text="row.sku"></div>
                                <div class="m truncate" x-text="row.name"></div>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                    <span class="chip" :class="row.class_tone" x-text="row.class_label"></span>
                                    <span class="chip" :class="row.target_tone" x-text="`→ ${row.target_label}`"></span>
                                    <span class="chip bad" x-show="row.misplaced" x-text="row.stock_area === 'mixed' ? 'Stok tercampur beberapa area' : 'Stok masih di area lain'"></span>
                                    <span class="chip warn" x-show="row.status === 'changed'" x-text="`Dicentang untuk ${row.placement?.area_label}`"></span>
                                </div>
                                <div class="m" x-text="binLine(row)"></div>
                            </button>
                            <button type="button" class="tick" :class="[row.done && 'on', row.busy && 'busy']" @click="toggle(row)" :aria-label="row.done ? 'Batalkan centang' : 'Tandai sudah ditata'" :disabled="row.busy">
                                <x-m-icon name="check" size="s" />
                            </button>
                        </div>
                        <div class="meta" x-show="row.open" x-cloak>
                            <div class="kv"><span>Terjual (periode)</span><span x-text="`${fmt(row.sold)}${row.unit ? ' ' + row.unit : ''}`"></span></div>
                            <div class="kv"><span>Stok sekarang</span><span x-text="fmt(row.stock)"></span></div>
                            <div class="kv" x-show="row.last_sold"><span>Terakhir terjual</span><span x-text="row.last_sold"></span></div>
                            <template x-for="bin in row.bins" :key="bin.location">
                                <div class="kv"><span>Bin <span class="mono" x-text="bin.location"></span></span><span><span x-text="fmt(bin.qty)"></span><span x-show="bin.area" x-text="` · ${areaShort(bin.area)}`"></span></span></div>
                            </template>
                            <template x-for="(f, i) in row.fixed" :key="'f' + i">
                                <div class="kv"><span x-text="i === 0 ? 'Lokasi tetap' : 'Lokasi tetap cadangan'"></span><span><span class="mono" x-text="f.location"></span><span x-show="f.area" x-text="` · ${areaShort(f.area)}`"></span></span></div>
                            </template>
                            <div class="kv" x-show="row.placement"><span>Dicentang</span><span x-text="row.placement ? `${row.placement.by || '-'} · ${row.placement.at}` : ''"></span></div>
                            <div class="kv" x-show="row.placement?.note"><span>Catatan</span><span x-text="row.placement?.note"></span></div>
                            <div class="row" style="margin-top:8px;gap:8px" x-show="!row.done">
                                <input class="input grow" style="height:40px;font-size:13px" placeholder="Catatan (opsional), cth. bin tujuan" x-model="row.note" maxlength="255">
                                <button type="button" class="btn p sm" @click="toggle(row)" :class="row.busy && 'is-busy'">Sudah ditata</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <button type="button" class="btn s" x-show="hasMore" :class="loading && 'is-busy'" @click="more()">Muat lebih banyak</button>
            <div class="center muted" style="font-size:12px" x-show="loading && !rows.length">Menghitung kelas SKU...</div>
        @endif
    </div>
</x-layouts.mobile>
