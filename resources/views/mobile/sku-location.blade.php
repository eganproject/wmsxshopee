<x-layouts.mobile title="Set Lokasi SKU" :sub="$warehouse?->name" :back="route('mobile.home')" with-bar>
    <div x-data="skuLocationApp({ find: @js(route('mobile.sku-location.find')), update: @js(url('/m/sku-location')), maxBins: @js($maxBins) })" class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            {{-- Langkah 1: scan SKU --}}
            <template x-if="!detail">
                <div class="stack">
                    <div class="card pad center" style="padding:22px 16px">
                        <div class="thumb tone-ok" style="margin:0 auto 12px;width:60px;height:60px;border-radius:18px"><x-m-icon name="pin" size="l" /></div>
                        <div style="font-size:16px;font-weight:650">1. Scan SKU barang</div>
                        <div class="muted" style="font-size:12.5px;margin:4px 0 16px">Lalu scan label rak: rak itu jadi lokasi tetap SKU di gudang ini. Stok tidak dipindah.</div>
                        <button type="button" class="btn b" style="width:100%" @click="$scan()" :class="loading && 'is-busy'"><x-m-icon name="scan" />Scan SKU</button>
                        <form class="scanfield" style="margin-top:10px" @submit.prevent="scan()">
                            <input x-model="code" class="input" placeholder="atau ketik SKU / barcode" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                            <button class="btn s sq" aria-label="Buka"><x-m-icon name="arrow" /></button>
                        </form>
                    </div>

                    <template x-if="recent.length">
                        <div>
                            <div class="h2" style="margin-bottom:6px"><span>Baru diset</span><button type="button" @click="recent = []">Bersihkan</button></div>
                            <div class="card list">
                                <template x-for="r in recent" :key="r.id">
                                    <button type="button" class="it" @click="openSku(r.sku)">
                                        <span class="thumb tone-ok"><x-m-icon name="check" size="s" /></span>
                                        <div class="grow" style="min-width:0">
                                            <div class="t mono" style="font-size:13px" x-text="r.sku"></div>
                                            <div class="m truncate" x-text="r.name"></div>
                                        </div>
                                        <div class="num"><b class="mono" style="font-size:13px" x-text="r.codes[0] || '–'"></b><span class="muted" style="font-size:11px" x-show="r.codes.length > 1" x-text="`+${r.codes.length - 1} cadangan`"></span></div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            {{-- Langkah 2: SKU terbuka, scan rak --}}
            <template x-if="detail">
                <div class="stack">
                    <div class="card pad">
                        <div class="row" style="align-items:flex-start">
                            <button type="button" class="iconbtn" @click="reset()" aria-label="Ganti SKU"><x-m-icon name="left" /></button>
                            <div class="grow" style="min-width:0">
                                <div class="bigcode" style="font-size:20px" x-text="detail.variant.sku"></div>
                                <div class="muted truncate" style="font-size:13px" x-text="detail.variant.name"></div>
                                <div class="muted mono" style="font-size:12px" x-show="detail.variant.barcode" x-text="detail.variant.barcode"></div>
                            </div>
                            <div class="num" style="text-align:right;flex:none">
                                <b style="font-size:18px" x-text="fmt(detail.variant.on_hand)"></b>
                                <div class="muted" style="font-size:11px">stok fisik</div>
                            </div>
                        </div>
                    </div>

                    <div class="card pad center" style="padding:16px" :style="!detail.fixed.length && 'border-color:var(--ok)'">
                        <div style="font-size:15px;font-weight:650" x-text="detail.fixed.length ? 'Scan rak lain' : '2. Scan label rak'"></div>
                        <div class="muted" style="font-size:12.5px;margin:4px 0 12px" x-text="detail.fixed.length ? 'Untuk mengganti lokasi utama atau menambah bin cadangan.' : 'Rak yang discan jadi lokasi tetap SKU ini.'"></div>
                        <button type="button" class="btn b" style="width:100%" @click="$scan({ hint: 'Scan label rak' })" :class="busy && 'is-busy'"><x-m-icon name="scan" />Scan rak</button>
                        <form class="scanfield" style="margin-top:10px" @submit.prevent="scan()">
                            <input x-model="code" class="input" placeholder="atau ketik kode rak, cth. A01-01-01" autocomplete="off" autocapitalize="characters" enterkeyhint="go">
                            <button class="btn s sq" aria-label="Set"><x-m-icon name="arrow" /></button>
                        </form>
                    </div>

                    <div class="h2" style="margin-bottom:6px"><span>Lokasi tetap</span><button type="button" x-show="detail.fixed.length" @click="clearAll()">Hapus semua</button></div>
                    <div class="card empty" x-show="!detail.fixed.length" style="padding:18px"><b>Belum ada lokasi tetap</b>SKU ini belum punya rak langganan di gudang ini.</div>
                    <div class="card list" x-show="detail.fixed.length">
                        <template x-for="(bin, i) in detail.fixed" :key="bin.id">
                            <div class="it" style="align-items:flex-start">
                                <span class="thumb" :class="i === 0 ? 'tone-ok' : 'tone-plain'"><x-m-icon name="pin" size="s" /></span>
                                <div class="grow" style="min-width:0">
                                    <div class="t mono" x-text="bin.code"></div>
                                    <div class="m" x-show="bin.zone"><span x-text="`Zona ${bin.zone}`"></span><span class="chip" :class="areaTone(bin.area)" style="height:18px;padding:0 6px;font-size:10.5px;margin-left:6px" x-show="bin.area_label" x-text="bin.area_label"></span></div>
                                    <div class="m">
                                        <span x-text="i === 0 ? 'Utama' : `Cadangan ${i}`"></span>
                                        <span x-text="` · stok di rak ini ${fmt(bin.qty)}`"></span>
                                        <span x-show="bin.capacity" x-text="` · kapasitas ${fmt(bin.capacity)}`"></span>
                                        <span x-show="!bin.active" style="color:var(--bad)"> · rak nonaktif</span>
                                    </div>
                                    <div class="row" style="gap:6px;margin-top:8px;flex-wrap:wrap">
                                        <button type="button" class="chip" x-show="i > 0" @click="post('primary', { location_id: bin.id })">Jadikan utama</button>
                                        <button type="button" class="chip" @click="editCapacity(bin)">Kapasitas</button>
                                        <button type="button" class="chip bad" @click="post('remove', { location_id: bin.id })">Hapus</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <template x-if="detail.stock.length">
                        <div>
                            <div class="h2" style="margin-bottom:6px">Stok sekarang ada di</div>
                            <div class="card list">
                                <template x-for="s in detail.stock" :key="s.code">
                                    <div class="it">
                                        <span class="thumb tone-plain"><x-m-icon name="package" size="s" /></span>
                                        <div class="grow" style="min-width:0"><div class="t mono" x-text="s.code"></div><div class="m" x-show="s.zone" x-text="`Zona ${s.zone}${s.area_label ? ' · ' + s.area_label : ''}`"></div></div>
                                        <span class="chip warn" x-show="!s.fixed && detail.fixed.length">bukan lokasi tetap</span>
                                        <b x-text="fmt(s.qty)"></b>
                                    </div>
                                </template>
                            </div>
                            <div class="muted" style="font-size:12px;margin-top:6px" x-show="misplaced">Lokasi tetap hanya penugasan rak. Pindahkan barangnya lewat Transfer Lokasi bila perlu.</div>
                        </div>
                    </template>

                    <div class="bar">
                        <button type="button" class="btn p" @click="reset()"><x-m-icon name="check" />Selesai, SKU berikutnya</button>
                    </div>
                </div>
            </template>

            {{-- Pilihan saat rak discan tapi SKU sudah punya lokasi tetap --}}
            <template x-if="choice">
                <div>
                    <div class="sheet-bg" @click="choice = null"></div>
                    <div class="sheet" role="dialog" aria-modal="true">
                        <div class="grab"></div>
                        <div class="stack">
                            <div>
                                <h3>Rak <span class="mono" x-text="choice.code"></span></h3>
                                <div class="muted" style="font-size:12.5px;margin-bottom:4px" x-show="choice.zone" x-text="`Zona ${choice.zone}${choice.area_label ? ' · ' + choice.area_label : ''}`"></div>
                                <div class="muted" style="font-size:13px"><span class="mono" x-text="detail?.variant.sku"></span> sudah punya lokasi tetap <span class="mono" x-text="detail?.fixed[0]?.code"></span>. Mau diapakan?</div>
                            </div>
                            <button type="button" class="btn p" style="width:100%" :class="busy && 'is-busy'" @click="post('replace', { location_id: choice.id }); choice = null">
                                <span x-text="`Ganti lokasi utama → ${choice.code}`"></span>
                            </button>
                            <button type="button" class="btn s" style="width:100%" :class="busy && 'is-busy'" @click="post('add', { location_id: choice.id }); choice = null" x-show="detail && detail.fixed.length < maxBins">Tambah sebagai cadangan</button>
                            <button type="button" class="btn s" style="width:100%;border:0" @click="choice = null">Batal</button>
                        </div>
                    </div>
                </div>
            </template>

            {{-- Kapasitas bin (opsional) --}}
            <template x-if="capacityBin">
                <div>
                    <div class="sheet-bg" @click="capacityBin = null"></div>
                    <div class="sheet" role="dialog" aria-modal="true">
                        <div class="grab"></div>
                        <form class="stack" @submit.prevent="saveCapacity()">
                            <div>
                                <h3>Kapasitas rak <span class="mono" x-text="capacityBin.code"></span></h3>
                                <div class="muted" style="font-size:13px">Maksimal pcs di rak ini. Kosongkan bila tanpa batas. Dipakai untuk membagi saran isi ke bin cadangan.</div>
                            </div>
                            <input type="number" inputmode="numeric" min="1" max="1000000" class="input" placeholder="Tanpa batas" x-model="capacityValue">
                            <button class="btn p" style="width:100%" :class="busy && 'is-busy'">Simpan</button>
                        </form>
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-layouts.mobile>
