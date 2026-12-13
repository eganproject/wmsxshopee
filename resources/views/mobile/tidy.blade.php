<x-layouts.mobile title="Rapikan Gudang" :sub="$warehouse?->name" :back="route('mobile.home')">
    <div x-data="tidyApp({ tasks: @js(route('mobile.tidy.tasks')), suggestions: @js(route('mobile.tidy.suggestions')), find: @js(route('mobile.tidy.find')), move: @js(route('mobile.tidy.move')), fix: @js(route('mobile.tidy.fix')), defaults: @js($defaults), reasons: @js($reasons), areas: @js($areas) })" class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            @unless ($tagged)
                <div class="banner info"><x-m-icon name="pin" size="s" /><div><b>Zona belum ditandai</b>Tandai zona sebagai Area Fast / Slow / Dead Stock di menu @can('warehouses.edit')<a href="{{ route('mobile.locations.index') }}" style="text-decoration:underline">Kelola Lokasi</a>@else<span>Kelola Lokasi</span>@endcan atau di web Master Gudang → Zona, supaya barang yang salah area jadi tugas pindah dan bin kosong di area itu disarankan sebagai tujuan. Tugas lokasi tetap dan pindah bebas tetap jalan.</div></div>
            @endunless

            <div class="seg" style="font-size:13px">
                <button type="button" :class="tab === 'tasks' && 'on'" @click="go('tasks')">Tugas<span class="chip bad" style="height:18px;padding:0 6px;font-size:10.5px" x-show="summary && summary.total" x-text="summary?.total"></span></button>
                <button type="button" :class="tab === 'slots' && 'on'" @click="go('slots')">Lokasi Tetap<span class="chip warn" style="height:18px;padding:0 6px;font-size:10.5px" x-show="summary && summary.unslotted" x-text="summary?.unslotted"></span></button>
                <button type="button" :class="tab === 'scan' && 'on'" @click="go('scan')"><x-m-icon name="scan" size="s" />Scan</button>
            </div>

            {{-- ===== Tab Tugas ===== --}}
            <template x-if="tab === 'tasks'">
                <div class="stack">
                    <template x-if="summary">
                        <div class="card pad">
                            <div class="row">
                                <div class="grow">
                                    <div class="muted" style="font-size:12px">Tugas pindah barang</div>
                                    <div style="font-size:22px;font-weight:700;margin-top:2px"><span x-text="fmt(summary.total)"></span> <span class="muted" style="font-size:14px;font-weight:600">di <span x-text="fmt(summary.skus)"></span> SKU</span></div>
                                    <div class="muted" style="font-size:12px;margin-top:2px" x-text="`Dipindah hari ini: ${fmt(summary.moved_today)} · kelas dari penjualan ${period}`"></div>
                                </div>
                                <div class="ring" :style="`--p:${percent};--c:var(--ok)`"><div x-text="`${percent}%`"></div></div>
                            </div>
                            <div class="stats" style="margin-top:12px">
                                <template x-for="(r, key) in reasons" :key="key">
                                    <button type="button" @click="set('reason', params.reason === key ? '' : key)" :style="params.reason === key && 'outline:2px solid var(--text);border-radius:10px'"><b x-text="fmt(summary.reasons[key])"></b><span x-text="r.label"></span></button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <form class="scanfield" @submit.prevent="reload()">
                        <input x-model="params.search" class="input" placeholder="Cari SKU / produk / kode bin" autocomplete="off" autocapitalize="off" enterkeyhint="search" @input.debounce.500ms="reload()">
                        <button type="button" class="btn b sq" @click="$scan()" aria-label="Scan"><x-m-icon name="scan" /></button>
                    </form>
                    <div class="chips">
                        <button type="button" class="chip" :class="params.reason === '' && 'on'" @click="set('reason', '')">Semua alasan</button>
                        <template x-for="(r, key) in reasons" :key="key">
                            <button type="button" class="chip" :class="params.reason === key && 'on'" @click="set('reason', key)" x-text="r.label"></button>
                        </template>
                        <button type="button" class="chip" :class="showPeriod && 'on'" @click="showPeriod = !showPeriod">Periode</button>
                    </div>
                    <div class="row card pad" style="padding:8px 14px;gap:8px" x-show="showPeriod" x-cloak>
                        <input type="date" class="input grow" style="height:36px" x-model="params.from" :max="today" @change="reload()" aria-label="Dari tanggal">
                        <span class="muted">–</span>
                        <input type="date" class="input grow" style="height:36px" x-model="params.to" :max="today" @change="reload()" aria-label="Sampai tanggal">
                    </div>

                    <div class="card empty" x-show="!loading && loaded && !rows.length">
                        <div class="thumb tone-ok"><x-m-icon name="check" size="l" /></div>
                        <b x-text="params.search || params.reason ? 'Tidak ada tugas' : 'Gudang sudah rapi'"></b>
                        <span x-text="params.search || params.reason ? 'Tidak ada tugas pindah yang cocok dengan filter ini.' : 'Semua stok berada di rumahnya. Scan rak untuk Cek Rak, atau scan SKU untuk pindah bebas.'"></span>
                    </div>

                    <div class="card list" x-show="rows.length">
                        <template x-for="t in rows" :key="t.key">
                            <button type="button" class="it" style="align-items:flex-start" @click="openTask(t)">
                                <span class="thumb" :class="'tone-' + toneOf(t.reason_tone)"><x-m-icon name="move" size="s" /></span>
                                <div class="grow" style="min-width:0">
                                    <div class="t mono" style="font-size:13px" x-text="t.variant.sku"></div>
                                    <div class="m truncate" x-text="t.variant.name"></div>
                                    <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                        <span class="chip" :class="t.reason_tone" x-text="t.reason_label"></span>
                                        <span class="chip" :class="t.variant.class_tone" x-show="t.variant.class_label" x-text="t.variant.class_label"></span>
                                    </div>
                                    <div class="m" style="margin-top:6px;font-size:12.5px;color:var(--text)">
                                        <span class="mono" x-text="t.from.code"></span><span class="muted" x-show="t.from.area_label" x-text="` (${t.from.area_label})`"></span>
                                        <span class="muted"> → </span>
                                        <template x-if="t.to"><span><span class="mono" x-text="t.to.code"></span><span class="muted" x-text="toNote(t.to)"></span></span></template>
                                        <template x-if="!t.to"><span class="muted">scan rak tujuan</span></template>
                                    </div>
                                </div>
                                <div class="num" style="text-align:right;flex:none"><b x-text="fmt(t.qty)"></b><div class="muted" style="font-size:11px" x-text="t.variant.unit || 'pcs'"></div></div>
                            </button>
                        </template>
                    </div>
                    <button type="button" class="btn s" x-show="hasMore" :class="loading && 'is-busy'" @click="more()">Muat lebih banyak</button>
                    <div class="center muted" style="font-size:12px" x-show="loading && !rows.length">Menghitung posisi stok...</div>
                </div>
            </template>

            {{-- ===== Tab Lokasi Tetap (saran slotting) ===== --}}
            <template x-if="tab === 'slots'">
                <div class="stack">
                    <div class="banner plain"><x-m-icon name="pin" size="s" /><div><b>SKU berstok tanpa lokasi tetap</b>Tetapkan bin yang disarankan dengan satu ketukan (stok tidak dipindah), atau scan rak lain. SKU dengan lokasi tetap bisa diatur di menu Set Lokasi SKU.</div></div>
                    <form class="scanfield" @submit.prevent="reloadSlots()">
                        <input x-model="slotSearch" class="input" placeholder="Cari SKU / produk" autocomplete="off" autocapitalize="off" enterkeyhint="search" @input.debounce.500ms="reloadSlots()">
                        <button type="button" class="btn b sq" @click="$scan()" aria-label="Scan"><x-m-icon name="scan" /></button>
                    </form>
                    <div class="card empty" x-show="!slotsLoading && slotsLoaded && !slots.length">
                        <div class="thumb tone-ok"><x-m-icon name="check" size="l" /></div>
                        <b>Semua SKU punya lokasi tetap</b><span>Tidak ada SKU berstok yang belum punya rak langganan di gudang ini.</span>
                    </div>
                    <div class="card list" x-show="slots.length">
                        <template x-for="s in slots" :key="s.variant.id">
                            <div class="it" style="align-items:flex-start">
                                <div class="grow" style="min-width:0">
                                    <div class="t mono" style="font-size:13px" x-text="s.variant.sku"></div>
                                    <div class="m truncate" x-text="s.variant.name"></div>
                                    <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                        <span class="chip" :class="s.variant.class_tone" x-show="s.variant.class_label" x-text="s.variant.class_label"></span>
                                        <span class="chip" x-text="`stok ${fmt(s.variant.on_hand)} di ${s.bins.length} bin`"></span>
                                    </div>
                                    <div class="m" style="margin-top:6px;font-size:12.5px">
                                        <template x-if="s.suggested"><span>Saran: <b class="mono" style="color:var(--text)" x-text="s.suggested.code"></b> <span x-text="`· ${s.suggested.reason}`"></span></span></template>
                                        <template x-if="!s.suggested"><span>Belum ada saran bin. Scan rak untuk menetapkan.</span></template>
                                    </div>
                                    <div class="row" style="gap:6px;margin-top:8px;flex-wrap:wrap">
                                        <button type="button" class="btn p sm" x-show="s.suggested" :class="s.busy && 'is-busy'" @click="fixSlot(s, s.suggested)">Tetapkan</button>
                                        <button type="button" class="btn s sm" @click="pickSlotBin(s)"><x-m-icon name="scan" size="s" />Rak lain</button>
                                        <button type="button" class="btn s sm" @click="openCode(s.variant.sku)">Rincian</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <button type="button" class="btn s" x-show="slotsMore" :class="slotsLoading && 'is-busy'" @click="moreSlots()">Muat lebih banyak</button>
                    <div class="center muted" style="font-size:12px" x-show="slotsLoading && !slots.length">Memuat...</div>
                </div>
            </template>

            {{-- ===== Tab Scan: SKU atau rak ===== --}}
            <template x-if="tab === 'scan' && !view">
                <div class="stack">
                    <div class="card pad center" style="padding:22px 16px">
                        <div class="thumb tone-vio" style="margin:0 auto 12px;width:60px;height:60px;border-radius:18px"><x-m-icon name="scan" size="l" /></div>
                        <div style="font-size:16px;font-weight:650">Scan SKU atau label rak</div>
                        <div class="muted" style="font-size:12.5px;margin:4px 0 16px">SKU: lihat posisi stok & pindahkan bebas antar bin. Rak: Cek Rak, apa yang ada dan apa yang seharusnya di sini.</div>
                        <button type="button" class="btn b" style="width:100%" @click="$scan()" :class="finding && 'is-busy'"><x-m-icon name="scan" />Scan</button>
                        <form class="scanfield" style="margin-top:10px" @submit.prevent="openCode(code)">
                            <input x-model="code" class="input" placeholder="atau ketik SKU / kode rak" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                            <button class="btn s sq" aria-label="Buka"><x-m-icon name="arrow" /></button>
                        </form>
                    </div>
                    <template x-if="recent.length">
                        <div>
                            <div class="h2" style="margin-bottom:6px"><span>Baru dibuka</span><button type="button" @click="recent = []">Bersihkan</button></div>
                            <div class="card list">
                                <template x-for="r in recent" :key="r.code">
                                    <button type="button" class="it" @click="openCode(r.code)">
                                        <span class="thumb" :class="r.type === 'location' ? 'tone-amber' : 'tone-info'"><x-m-icon name="layers" size="s" x-show="r.type === 'location'" /><x-m-icon name="package" size="s" x-show="r.type !== 'location'" /></span>
                                        <div class="grow" style="min-width:0"><div class="t mono" style="font-size:13px" x-text="r.code"></div><div class="m truncate" x-text="r.name"></div></div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            {{-- Hasil scan SKU --}}
            <template x-if="tab === 'scan' && view && view.type === 'variant'">
                <div class="stack">
                    <div class="card pad">
                        <div class="row" style="align-items:flex-start">
                            <button type="button" class="iconbtn" @click="view = null" aria-label="Tutup"><x-m-icon name="left" /></button>
                            <div class="grow" style="min-width:0">
                                <div class="bigcode" style="font-size:20px" x-text="view.variant.sku"></div>
                                <div class="muted truncate" style="font-size:13px" x-text="view.variant.name"></div>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                    <span class="chip" :class="view.variant.class_tone" x-show="view.variant.class_label" x-text="view.variant.class_label"></span>
                                    <span class="chip" x-show="view.variant.target_label" x-text="`→ ${view.variant.target_label}`"></span>
                                    <span class="chip bad" x-show="view.tasks.length" x-text="`${view.tasks.length} tugas pindah`"></span>
                                </div>
                            </div>
                            <div class="num" style="text-align:right;flex:none"><b style="font-size:18px" x-text="fmt(view.variant.on_hand)"></b><div class="muted" style="font-size:11px">stok fisik</div></div>
                        </div>
                    </div>

                    <template x-if="view.home">
                        <div class="banner" :class="view.home.set_fixed ? 'info' : 'ok'"><x-m-icon name="pin" size="s" /><div><b x-text="view.home.set_fixed ? `Saran rumah: ${view.home.code}` : `Rumah: ${view.home.code}`"></b><span x-text="view.home.set_fixed ? (view.home.area_label ? `Bin kosong di area ${view.home.area_label}. Pindahkan ke sini dan jadikan lokasi tetap.` : 'Bin yang disarankan. Pindahkan ke sini dan jadikan lokasi tetap.') : 'Lokasi tetap SKU ini. Stok di bin lain sebaiknya digabung ke sini.'"></span></div></div>
                    </template>
                    <template x-if="!view.home && !view.fixed.length">
                        <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada lokasi tetap</b>Scan rak tujuan saat memindahkan, lalu nyalakan "Jadikan lokasi tetap".</div></div>
                    </template>

                    <div class="h2" style="margin-bottom:6px"><span>Stok ada di</span><span class="muted" style="font-size:12px;font-weight:500" x-text="`${view.bins.length} bin`"></span></div>
                    <div class="card empty" x-show="!view.bins.length" style="padding:18px"><b>Tidak ada stok</b>SKU ini tidak punya stok di gudang ini.</div>
                    <div class="card list" x-show="view.bins.length">
                        <template x-for="b in view.bins" :key="b.id ?? 0">
                            <div class="it" style="align-items:flex-start">
                                <span class="thumb" :class="taskFor(b) ? 'tone-' + toneOf(taskFor(b).reason_tone) : (b.fixed || b.id === view.home?.id ? 'tone-ok' : 'tone-plain')"><x-m-icon name="move" size="s" x-show="taskFor(b)" /><x-m-icon name="package" size="s" x-show="!taskFor(b)" /></span>
                                <div class="grow" style="min-width:0">
                                    <div class="t mono" x-text="b.code"></div>
                                    <div class="m">
                                        <span x-text="`${fmt(b.qty)} ${view.variant.unit || 'pcs'}`"></span>
                                        <span x-show="b.movable < b.qty" x-text="` · ${fmt(b.movable)} bisa dipindah`"></span>
                                        <span x-show="b.area_label" x-text="` · ${b.area_label}`"></span>
                                        <span x-show="b.fixed" style="color:var(--ok)"> · lokasi tetap</span>
                                    </div>
                                    <div class="m" x-show="taskFor(b)" style="color:var(--bad)" x-text="taskFor(b)?.detail"></div>
                                </div>
                                <button type="button" class="btn sm" :class="taskFor(b) ? 'p' : 's'" x-show="b.movable > 0" @click="openMove(view.variant, b, taskFor(b)?.to || (b.id !== view.home?.id ? view.home : null), taskFor(b))">Pindah</button>
                            </div>
                        </template>
                    </div>

                    <template x-if="view.fixed.length">
                        <div>
                            <div class="h2" style="margin-bottom:6px">Lokasi tetap</div>
                            <div class="card list">
                                <template x-for="(f, i) in view.fixed" :key="'f' + f.id">
                                    <div class="it">
                                        <span class="thumb" :class="i === 0 ? 'tone-ok' : 'tone-plain'"><x-m-icon name="pin" size="s" /></span>
                                        <div class="grow"><div class="t mono" x-text="f.code"></div><div class="m"><span x-text="i === 0 ? 'Utama' : `Cadangan ${i}`"></span><span x-show="f.area_label" x-text="` · ${f.area_label}`"></span><span x-show="f.capacity" x-text="` · kapasitas ${fmt(f.capacity)}`"></span><span x-show="!f.active" style="color:var(--bad)"> · nonaktif</span></div></div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            {{-- Hasil scan rak: Cek Rak --}}
            <template x-if="tab === 'scan' && view && view.type === 'location'">
                <div class="stack">
                    <div class="card pad">
                        <div class="row" style="align-items:flex-start">
                            <button type="button" class="iconbtn" @click="view = null" aria-label="Tutup"><x-m-icon name="left" /></button>
                            <div class="grow" style="min-width:0">
                                <div class="label">Rak</div>
                                <div class="bigcode" style="font-size:20px" x-text="view.location.code"></div>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                    <span class="chip" x-show="view.location.zone" x-text="`Zona ${view.location.zone}`"></span>
                                    <span class="chip" :class="areaTone(view.location.area)" x-show="view.location.area_label" x-text="`Area ${view.location.area_label}`"></span>
                                    <span class="chip bad" x-show="view.issues" x-text="`${view.issues} perlu dipindah`"></span>
                                    <span class="chip ok" x-show="!view.issues && view.items.length">Semua sesuai</span>
                                    <span class="chip bad" x-show="!view.location.active">Rak nonaktif</span>
                                </div>
                            </div>
                            <div class="num" style="text-align:right;flex:none"><b style="font-size:18px" x-text="fmt(view.location.total_qty)"></b><div class="muted" style="font-size:11px" x-text="`${view.location.skus} SKU${view.location.max_qty ? ' / maks ' + fmt(view.location.max_qty) : ''}`"></div></div>
                        </div>
                    </div>

                    <div class="h2" style="margin-bottom:6px"><span>Isi rak menurut sistem</span><a :href="`/m/stock-check`" class="muted" style="font-size:12px">Hitung ulang →</a></div>
                    <div class="card empty" x-show="!view.items.length" style="padding:18px"><b>Rak kosong</b>Tidak ada stok tercatat di rak ini.</div>
                    <div class="card list" x-show="view.items.length">
                        <template x-for="it in view.items" :key="it.variant.id">
                            <div class="it" style="align-items:flex-start">
                                <span class="thumb" :class="it.task ? 'tone-' + toneOf(it.task.reason_tone) : 'tone-ok'"><x-m-icon name="move" size="s" x-show="it.task" /><x-m-icon name="check" size="s" x-show="!it.task" /></span>
                                <div class="grow" style="min-width:0">
                                    <div class="t mono" style="font-size:13px" x-text="it.variant.sku"></div>
                                    <div class="m truncate" x-text="it.variant.name"></div>
                                    <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                        <span class="chip" :class="it.variant.class_tone" x-show="it.variant.class_label" x-text="it.variant.class_label"></span>
                                        <span class="chip ok" x-show="it.fixed">lokasi tetap di sini</span>
                                        <span class="chip" :class="it.task.reason_tone" x-show="it.task" x-text="it.task?.reason_label"></span>
                                    </div>
                                    <div class="m" x-show="it.task" style="margin-top:4px;font-size:12.5px"><span x-text="it.task?.detail"></span> <template x-if="it.task?.to"><span>Tujuan <b class="mono" style="color:var(--text)" x-text="it.task.to.code"></b>.</span></template></div>
                                    <div class="row" style="gap:6px;margin-top:8px;flex-wrap:wrap">
                                        <button type="button" class="btn sm" :class="it.task ? 'p' : 's'" x-show="it.movable > 0" @click="openMove(it.variant, { ...view.location, qty: it.qty, movable: it.movable }, it.task?.to || null, it.task)">Pindahkan</button>
                                        <button type="button" class="btn s sm" x-show="!it.has_fixed && !it.task" :class="it.busy && 'is-busy'" @click="fixHere(it)">Jadikan lokasi tetap</button>
                                    </div>
                                </div>
                                <div class="num" style="text-align:right;flex:none"><b x-text="fmt(it.qty)"></b></div>
                            </div>
                        </template>
                    </div>

                    <template x-if="view.expected.length">
                        <div>
                            <div class="h2" style="margin-bottom:6px">Seharusnya di sini, tapi kosong</div>
                            <div class="card list">
                                <template x-for="e in view.expected" :key="'e' + e.variant.id">
                                    <div class="it" style="align-items:flex-start">
                                        <span class="thumb tone-warn"><x-m-icon name="pin" size="s" /></span>
                                        <div class="grow" style="min-width:0">
                                            <div class="t mono" style="font-size:13px" x-text="e.variant.sku"></div>
                                            <div class="m truncate" x-text="e.variant.name"></div>
                                            <div class="m" style="margin-top:4px" x-text="e.bins.length ? 'Stok ada di ' + e.bins.map((b) => `${b.code} (${fmt(b.qty)})`).join(', ') : 'Tidak ada stok di gudang ini'"></div>
                                            <button type="button" class="btn p sm" style="margin-top:8px" x-show="e.bins.some((b) => b.movable > 0)" @click="pullHere(e)">Tarik ke sini</button>
                                        </div>
                                        <div class="num" style="text-align:right;flex:none"><b x-text="fmt(e.on_hand)"></b></div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            {{-- ===== Sheet pindah barang ===== --}}
            <template x-if="move">
                <div>
                    <div class="sheet-bg" @click="move = null"></div>
                    <div class="sheet" role="dialog" aria-modal="true">
                        <div class="grab"></div>
                        <div class="stack">
                            <div>
                                <h3>Pindahkan <span class="mono" x-text="move.variant.sku"></span></h3>
                                <div class="muted truncate" style="font-size:13px" x-text="move.variant.name"></div>
                                <div class="muted" style="font-size:12.5px;margin-top:4px" x-show="move.task" x-text="move.task?.detail"></div>
                            </div>

                            <div class="card pad" style="padding:12px 14px">
                                <div class="label">Dari</div>
                                <template x-if="move.fromOptions.length <= 1">
                                    <div class="row" style="margin-top:4px"><b class="mono" style="font-size:16px" x-text="move.from.code"></b><span class="chip" x-show="move.from.area_label" x-text="move.from.area_label"></span><span class="muted" style="font-size:12px" x-text="`${fmt(move.from.movable)} bisa dipindah`"></span></div>
                                </template>
                                <template x-if="move.fromOptions.length > 1">
                                    <div class="chips" style="margin-top:6px">
                                        <template x-for="o in move.fromOptions" :key="o.id ?? 0">
                                            <button type="button" class="chip" :class="(move.from.id ?? 0) === (o.id ?? 0) && 'on'" @click="pickFrom(o)" x-text="`${o.code} · ${fmt(o.movable)}`"></button>
                                        </template>
                                    </div>
                                </template>
                            </div>

                            <div class="card pad" style="padding:12px 14px" :style="!move.to && 'border-color:var(--brand)'">
                                <div class="row">
                                    <div class="grow">
                                        <div class="label">Ke</div>
                                        <template x-if="move.to">
                                            <div class="row" style="margin-top:4px;flex-wrap:wrap;gap:6px"><b class="mono" style="font-size:16px" x-text="move.to.code"></b><span class="chip" :class="areaTone(move.to.area)" x-show="move.to.area_label" x-text="move.to.area_label"></span><span class="chip ok" x-show="move.to.empty">kosong</span><span class="chip" x-show="move.to.room !== null && move.to.room !== undefined" x-text="`muat ${fmt(move.to.room)}`"></span></div>
                                        </template>
                                        <template x-if="!move.to">
                                            <div style="margin-top:4px;font-weight:600" x-text="move.toHint || 'Scan label rak tujuan'"></div>
                                        </template>
                                    </div>
                                    <button type="button" class="btn sm" :class="move.to ? 's' : 'b'" @click="$scan({ hint: 'Scan rak tujuan' })"><x-m-icon name="scan" size="s" /><span x-text="move.to ? 'Rak lain' : 'Scan rak'"></span></button>
                                </div>
                                <form class="scanfield" style="margin-top:8px" @submit.prevent="setTo(move.toCode)">
                                    <input x-model="move.toCode" class="input" style="height:40px;font-size:13px" placeholder="atau ketik kode rak tujuan" autocomplete="off" autocapitalize="characters" enterkeyhint="go">
                                    <button class="btn s sq" style="height:40px;width:40px" aria-label="Pakai"><x-m-icon name="arrow" size="s" /></button>
                                </form>
                                <div class="muted" style="font-size:12px;margin-top:6px;color:var(--bad)" x-show="move.to && move.from && (move.to.id === move.from.id)">Rak tujuan sama dengan rak asal.</div>
                            </div>

                            <div>
                                <div class="label" style="margin-bottom:6px">Jumlah <span class="muted" x-text="`(maks ${fmt(move.from.movable)})`"></span></div>
                                <div class="row">
                                    <div class="step lg grow">
                                        <button type="button" @click="move.qty = Math.max(1, move.qty - 1)"><x-m-icon name="minus" /></button>
                                        <input type="number" inputmode="numeric" min="1" :value="move.qty" @change="move.qty = Math.min(move.from.movable, Math.max(1, +$event.target.value || 1))">
                                        <button type="button" @click="move.qty = Math.min(move.from.movable, move.qty + 1)"><x-m-icon name="plus" /></button>
                                    </div>
                                    <button type="button" class="btn s sm" @click="move.qty = move.from.movable">Semua</button>
                                </div>
                            </div>

                            <button type="button" class="row" style="width:100%;text-align:left" @click="move.setFixed = !move.setFixed">
                                <div class="grow"><div style="font-size:14px;font-weight:600">Jadikan lokasi tetap</div><div class="muted" style="font-size:12px" x-text="move.to && move.to.fixed ? 'Rak tujuan sudah lokasi tetap SKU ini.' : 'Rak tujuan jadi bin utama SKU ini; bin utama lama diganti, bin cadangan lain tetap.'"></div></div>
                                <span class="toggle" :class="move.setFixed && 'on'"></span>
                            </button>

                            <input class="input" style="height:44px;font-size:13px" placeholder="Catatan (opsional)" x-model="move.note" maxlength="255">

                            <button type="button" class="btn p" style="width:100%" :class="busy && 'is-busy'" :disabled="!move.to || !move.qty || (move.to && move.to.id === move.from.id)" @click="submitMove()">
                                <x-m-icon name="check" /><span x-text="move.to ? `Pindahkan ${fmt(move.qty)} ke ${move.to.code}` : 'Scan rak tujuan dulu'"></span>
                            </button>
                            <button type="button" class="btn s" style="width:100%;border:0" @click="move = null">Batal</button>
                        </div>
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-layouts.mobile>
