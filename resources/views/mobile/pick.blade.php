<x-layouts.mobile title="Ambil Barang" with-bar :sub="$warehouse?->name" :back="route('mobile.home')">
    <div x-data="pickApp({ queue: @js(route('mobile.pick.queue')), lines: @js(route('mobile.pick.lines')), maxWave: @js($maxWave) })" class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            {{-- ===== Langkah 1: pilih pesanan ===== --}}
            <template x-if="step === 'queue'">
                <div class="stack">
                    <div class="row" style="gap:8px">
                        <span class="chip warn"><span class="d"></span>1. Pilih pesanan</span>
                        <span class="chip">2. Ambil urut rak</span>
                        <span class="chip">3. Selesai</span>
                    </div>

                    <form class="scanfield" @submit.prevent="findOrder(code)">
                        <input x-model="code" class="input" placeholder="Scan / ketik resi atau no. pesanan" autocomplete="off" autocapitalize="off" enterkeyhint="search">
                        <button type="button" class="btn b sq" @click="$scan()" aria-label="Scan"><x-m-icon name="scan" /></button>
                    </form>

                    <template x-if="alert">
                        <div class="banner" :class="alert.kind"><x-m-icon name="alert" size="s" /><div><b x-text="alert.title"></b><span x-text="alert.text"></span></div></div>
                    </template>

                    <div class="h2">
                        <span>Siap diambil <span class="muted" x-text="`(${queue.length})`"></span></span>
                        <span style="display:flex;gap:12px">
                            <button type="button" @click="selectAll()" x-show="queue.some((o) => !o.blocked)" x-text="selected.length ? 'Batal pilih' : `Pilih ${Math.min(maxWave, queue.filter((o) => !o.blocked).length)} teratas`"></button>
                            <button type="button" @click="refreshQueue()" :class="loadingQueue && 'is-busy'"><span x-text="loadingQueue ? 'Memuat…' : 'Muat ulang'"></span></button>
                        </span>
                    </div>
                    <div class="card list" x-show="queue.length">
                        <template x-for="o in queue" :key="o.id">
                            <button type="button" class="it" style="align-items:flex-start" :style="o.blocked && 'opacity:.55'" @click="toggle(o)">
                                <span class="check" :class="isSelected(o.id) ? 'done' : 'todo'"><x-m-icon name="check" size="xs" x-show="isSelected(o.id)" /></span>
                                <div class="grow" style="min-width:0">
                                    <div class="t mono truncate" x-text="o.number"></div>
                                    <div class="m truncate" x-text="[o.channel, o.customer || '-', o.courier || 'Tanpa kurir'].filter(Boolean).join(' · ')"></div>
                                    <div class="m truncate" x-show="o.tracking" x-text="o.tracking"></div>
                                    <div class="m" style="color:var(--bad)" x-show="o.blocked" x-text="o.blocked"></div>
                                </div>
                                <div class="num"><b x-text="o.qty"></b><div class="muted" style="font-size:11px" x-text="`${o.lines} SKU`"></div></div>
                            </button>
                        </template>
                    </div>
                    <div class="card empty" x-show="!queue.length && !loadingQueue">
                        <div class="thumb tone-ok"><x-m-icon name="check" size="l" /></div>
                        <b>Tidak ada pesanan menunggu</b>Semua pesanan Dikonfirmasi sudah diambil.
                    </div>

                    <div class="bar">
                        <button type="button" class="btn p" style="flex:1" :disabled="!selected.length" :class="loadingLines && 'is-busy'" @click="start()">
                            <x-m-icon name="bag" x-show="!loadingLines" /><span x-text="selected.length ? `Mulai ambil (${selected.length} pesanan)` : 'Pilih pesanan dulu'"></span>
                        </button>
                    </div>
                </div>
            </template>

            {{-- ===== Langkah 2: ambil urut jalur ===== --}}
            <template x-if="step === 'lines'">
                <div class="stack">
                    <div class="card pad">
                        <div class="row">
                            <div class="grow" style="min-width:0">
                                <div class="label" x-text="orders.length === 1 ? (orders[0].channel || 'Pesanan') : `Gelombang · ${orders.length} pesanan`"></div>
                                <div class="bigcode truncate" style="font-size:19px;margin-top:3px" x-text="orders.length === 1 ? orders[0].number : `${lines.length} baris ambil`"></div>
                                <div class="muted truncate" style="font-size:12.5px;margin-top:2px" x-text="orders.length === 1 ? (orders[0].customer || '-') : orders.map((o) => o.number).join(', ')"></div>
                            </div>
                            <div class="ring" :style="`--p:${percent};--c:${complete ? 'var(--ok)' : 'var(--amber, var(--warn))'};--sz:58px`"><div style="font-size:13px" x-text="`${doneCount}/${lines.length}`"></div></div>
                        </div>
                    </div>

                    <template x-if="alert">
                        <div class="banner" :class="alert.kind"><x-m-icon name="alert" size="s" /><div><b x-text="alert.title"></b><span x-text="alert.text"></span></div></div>
                    </template>
                    <template x-if="!alert && currentBin">
                        <div class="banner info"><x-m-icon name="layers" size="s" /><div class="grow"><b>Di bin <span class="mono" x-text="currentBin.code"></span></b><span x-text="binHint()"></span></div><button type="button" class="btn s sm" @click="currentBin = null">Lepas</button></div>
                    </template>

                    <form class="scanfield" @submit.prevent="onScan(code)">
                        <input x-model="code" class="input" placeholder="Scan bin, lalu scan barang" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                        <button type="button" class="btn sq" :class="camera ? 's' : 'b'" @click="openCamera()" :aria-label="camera ? 'Tutup kamera' : 'Buka kamera'"><x-m-icon name="scan" x-show="!camera" /><x-m-icon name="x" x-show="camera" /></button>
                    </form>
                    <p class="muted" style="font-size:11.5px;margin:0 2px">Scan opsional: ketuk baris untuk menandai sudah diambil dari bin usulan. Scan bin lain yang berstok akan mengganti bin baris itu.</p>

                    <template x-for="g in groups" :key="g.key">
                        <div>
                            <div class="h2" style="margin-top:10px"><span><span x-text="g.title"></span> <span class="muted" style="font-weight:500;font-size:12px" x-show="g.sub" x-text="g.sub"></span></span><span class="muted" style="font-size:12px;font-weight:500" x-text="`${g.lines.filter((l) => isDone(l)).length}/${g.lines.length}`"></span></div>
                            <div class="card list">
                                <template x-for="l in g.lines" :key="l.key">
                                    <button type="button" class="it" style="align-items:flex-start" :style="isNext(l) && 'outline:2px solid var(--primary);outline-offset:-2px;border-radius:12px'" @click="toggleLine(l)">
                                        <span class="check" :class="isDone(l) ? 'done' : 'todo'"><x-m-icon name="check" size="xs" x-show="isDone(l)" /></span>
                                        <div class="grow" style="min-width:0">
                                            <div class="row" style="gap:8px;align-items:baseline">
                                                <span class="bigcode" style="font-size:16px" x-text="l.code || 'Tanpa bin'"></span>
                                                <span class="chip warn" x-show="l.changed" style="height:18px;padding:0 6px;font-size:10.5px">bin diganti</span>
                                                <span class="chip bad" x-show="l.code && !l.active" style="height:18px;padding:0 6px;font-size:10.5px">nonaktif</span>
                                            </div>
                                            <div class="t mono" style="font-size:13px;margin-top:2px" x-text="l.sku"></div>
                                            <div class="m" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden" x-text="l.name"></div>
                                            <div class="m" x-show="orders.length > 1" x-text="l.order_number"></div>
                                            <div class="m" x-show="l.bundle" x-text="`Isi paket ${l.bundle}`"></div>
                                        </div>
                                        <div class="num"><b x-text="`${picked[l.key] || 0}/${l.qty}`"></b><div class="muted" style="font-size:11px" x-text="l.unit"></div></div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div class="bar">
                        <button type="button" class="btn s sq" @click="cancel()" aria-label="Batal"><x-m-icon name="x" /></button>
                        <button type="button" class="btn p" style="flex:1" :class="busy && 'is-busy'" :disabled="busy" @click="finish()">
                            <x-m-icon name="check" x-show="!busy" /><span x-text="complete ? 'Selesai ambil' : `Selesai (${lines.length - doneCount} belum ditandai)`"></span>
                        </button>
                    </div>
                </div>
            </template>

            {{-- ===== Langkah 3: hasil ===== --}}
            <template x-if="step === 'done'">
                <div class="stack">
                    <div class="card pad center" style="padding:22px 16px">
                        <div class="thumb" :class="results.every((r) => r.ok) ? 'tone-ok' : 'tone-warn'" style="margin:0 auto 12px;width:60px;height:60px;border-radius:18px"><x-m-icon :name="'check'" size="l" /></div>
                        <div style="font-size:16px;font-weight:650" x-text="`${results.filter((r) => r.ok).length} dari ${results.length} pesanan selesai diambil`"></div>
                        <div class="muted" style="font-size:12.5px;margin-top:4px">Pesanan yang selesai sekarang Sedang Diambil dan masuk antrean QC Kemas.</div>
                    </div>
                    <div class="card list">
                        <template x-for="r in results" :key="r.order.id">
                            <div class="it" style="align-items:flex-start">
                                <span class="thumb" :class="r.ok ? 'tone-ok' : 'tone-bad'"><x-m-icon name="check" size="s" x-show="r.ok" /><x-m-icon name="alert" size="s" x-show="!r.ok" /></span>
                                <div class="grow" style="min-width:0"><div class="t mono" x-text="r.order.number"></div><div class="m" x-text="r.message"></div></div>
                            </div>
                        </template>
                    </div>
                    <div class="bar">
                        <button type="button" class="btn s" style="flex:1" x-show="results.some((r) => !r.ok)" @click="retryFailed()">Ulangi yang gagal</button>
                        <button type="button" class="btn p" style="flex:1" @click="reset()">Kembali ke antrean</button>
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-layouts.mobile>
