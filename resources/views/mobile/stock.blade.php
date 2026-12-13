<x-layouts.mobile title="Cek Stok" :sub="$warehouse?->name" :back="route('mobile.home')">
    <div x-data="stockApp({ filters: @js($filters), open: @js($open) })" class="content stack">
        <form class="scanfield" @submit.prevent="search()">
            <input x-model="q" class="input" placeholder="Cari SKU / barcode / nama produk" autocomplete="off" autocapitalize="off" enterkeyhint="search" @input.debounce.400ms="search()">
            <button type="button" class="btn b sq" @click="$scan()" aria-label="Scan"><x-m-icon name="scan" /></button>
        </form>

        <div class="chips">
            <button type="button" class="chip" :class="status === '' && 'on'" @click="setStatus('')">Semua</button>
            <template x-for="(label, key) in filters" :key="key">
                <button type="button" class="chip" :class="status === key && 'on'" @click="setStatus(key)" x-text="label"></button>
            </template>
        </div>

        <template x-if="totals">
            <div class="card pad stats">
                <div><b x-text="fmt(totals.on_hand)"></b><span>Fisik</span></div>
                <div><b x-text="fmt(totals.reserved)"></b><span>Dipesan</span></div>
                <div><b x-text="fmt(totals.available)"></b><span>Tersedia</span></div>
                <div><b x-text="fmt(totals.skus)"></b><span>SKU</span></div>
            </div>
        </template>

        <div class="card empty" x-show="!loading && loaded && !rows.length">
            <div class="thumb tone-info"><x-m-icon name="package" size="l" /></div>
            <b>Tidak ada stok</b>
            <span x-text="q ? `Tidak ada SKU cocok dengan “${q}” di gudang ini.` : 'Belum ada SKU dengan stok atau pesanan di gudang ini.'"></span>
        </div>

        <div class="card list" x-show="rows.length">
            <template x-for="row in rows" :key="row.id">
                <button type="button" class="it" @click="open(row)">
                    <div class="grow" style="min-width:0">
                        <div class="t mono" style="font-size:13px" x-text="row.sku"></div>
                        <div class="m truncate" x-text="row.variant ? `${row.name} / ${row.variant}` : row.name"></div>
                        <div class="m">
                            <span x-text="`Fisik ${fmt(row.on_hand)}`"></span>
                            <span x-show="row.reserved > 0" x-text="` · dipesan ${fmt(row.reserved)}`"></span>
                            <span x-show="row.location_count > 1" x-text="` · ${row.location_count} bin`"></span>
                        </div>
                    </div>
                    <div class="num">
                        <b x-text="fmt(row.available)" :style="row.available < 0 && 'color:var(--bad)'"></b>
                        <span class="chip" :class="row.tone" x-text="row.status_label"></span>
                    </div>
                </button>
            </template>
        </div>

        <button type="button" class="btn s" x-show="hasMore" :class="loading && 'is-busy'" @click="more()">Muat lebih banyak</button>
        <div class="center muted" style="font-size:12px" x-show="loading && !rows.length">Memuat...</div>

        <template x-if="detail">
            <div>
                <div class="sheet-bg" @click="detail = null"></div>
                <div class="sheet" role="dialog" aria-modal="true">
                    <div class="grab"></div>
                    <template x-if="detail.loading">
                        <div class="center muted" style="padding:30px 0">Memuat rincian...</div>
                    </template>
                    <template x-if="!detail.loading">
                        <div class="stack">
                            <div>
                                <div class="row">
                                    <h3 class="mono grow" x-text="detail.variant.sku"></h3>
                                    <span class="chip" :class="detail.variant.tone" x-text="detail.variant.status_label"></span>
                                </div>
                                <div class="muted" style="font-size:13px" x-text="detail.variant.variant ? `${detail.variant.name} / ${detail.variant.variant}` : detail.variant.name"></div>
                                <div class="muted mono" style="font-size:12px" x-show="detail.variant.barcode" x-text="detail.variant.barcode"></div>
                            </div>

                            <div class="card pad stats">
                                <div><b x-text="fmt(detail.variant.on_hand)"></b><span>Fisik</span></div>
                                <div><b x-text="fmt(detail.variant.reserved)"></b><span>Dipesan</span></div>
                                <div><b x-text="fmt(detail.variant.available)" :style="detail.variant.available < 0 && 'color:var(--bad)'"></b><span>Tersedia</span></div>
                                <div><b x-text="detail.variant.minimum === null ? '–' : fmt(detail.variant.minimum)"></b><span>Minimum</span></div>
                            </div>
                            <div class="banner plain" x-show="detail.variant.held > 0"><x-m-icon name="clock" size="s" /><div><span x-text="fmt(detail.variant.held)"></span> pcs di pesanan draft (belum mencadangkan stok).</div></div>

                            <div class="h2" style="margin-bottom:6px"><span>Lokasi di <span x-text="detail.warehouse?.code"></span></span></div>
                            <div class="card empty" x-show="!detail.bins.length" style="padding:18px"><b>Stok kosong</b>Tidak ada stok fisik di gudang ini.</div>
                            <div class="card list" x-show="detail.bins.length">
                                <template x-for="bin in detail.bins" :key="bin.location">
                                    <div class="it">
                                        <span class="thumb tone-plain"><x-m-icon name="pin" size="s" /></span>
                                        <div class="grow t mono" x-text="bin.location"></div>
                                        <b x-text="fmt(bin.qty)"></b>
                                    </div>
                                </template>
                            </div>

                            <template x-if="detail.others.length">
                                <div>
                                    <div class="h2" style="margin-bottom:6px">Gudang lain</div>
                                    <div class="card list">
                                        <template x-for="w in detail.others" :key="w.code">
                                            <div class="it">
                                                <span class="thumb tone-plain"><x-m-icon name="store" size="s" /></span>
                                                <div class="grow"><div class="t" x-text="w.code"></div><div class="m truncate" x-text="w.name"></div></div>
                                                <b x-text="fmt(w.qty)"></b>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>

                            <div class="h2" style="margin-bottom:6px">Mutasi terakhir</div>
                            <div class="card empty" x-show="!detail.recent.length" style="padding:18px"><b>Belum ada mutasi</b>Kartu stok SKU ini masih kosong di gudang ini.</div>
                            <div class="card list" x-show="detail.recent.length">
                                <template x-for="(m, i) in detail.recent" :key="i">
                                    <div class="it">
                                        <div class="grow" style="min-width:0">
                                            <div class="t" style="font-size:13px" x-text="m.type"></div>
                                            <div class="m truncate" x-text="[m.date, m.number, m.reference, m.location].filter(Boolean).join(' · ')"></div>
                                        </div>
                                        <b :style="m.in > 0 ? 'color:var(--ok)' : 'color:var(--bad)'" x-text="m.in > 0 ? `+${fmt(m.in)}` : `-${fmt(m.out)}`"></b>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>
</x-layouts.mobile>
