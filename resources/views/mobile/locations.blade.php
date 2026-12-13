<x-layouts.mobile title="Kelola Lokasi" :sub="$warehouse?->name" :back="route('mobile.home')" :with-bar="$can['create']">
    <div x-data="locationsApp({ urls: { zones: @js(route('mobile.locations.zones')), racks: @js(route('mobile.locations.racks')), bins: @js(route('mobile.locations.bins')), find: @js(route('mobile.locations.find')), base: @js(url('/m/locations')) }, zoneTypes: @js($zoneTypes), areas: @js($areas), binTypes: @js($binTypes), can: @js($can) })" class="content stack">
        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            {{-- Jejak: Zona › Rak › Bin --}}
            <div class="chips" style="font-size:13px">
                <button type="button" class="chip" :class="level === 'zones' && 'on'" @click="goZones()"><x-m-icon name="grid" size="s" />Zona</button>
                <template x-if="zone"><button type="button" class="chip" :class="level === 'racks' && 'on'" @click="goRacks(zone)"><x-m-icon name="right" size="s" /><span class="mono" x-text="zone.code"></span></button></template>
                <template x-if="rack"><button type="button" class="chip" :class="level === 'bins' && 'on'"><x-m-icon name="right" size="s" /><span class="mono" x-text="rack.code"></span></button></template>
            </div>

            <form class="scanfield" @submit.prevent="scan()">
                <input x-model="search" class="input" :placeholder="searchHint" autocomplete="off" autocapitalize="characters" enterkeyhint="search">
                <button type="button" class="btn b sq" @click="$scan({ hint: 'Scan label rak / bin' })" aria-label="Scan"><x-m-icon name="scan" /></button>
            </form>

            {{-- ===== Zona ===== --}}
            <template x-if="level === 'zones'">
                <div class="stack">
                    <div class="banner plain" x-show="loaded && !zones.length"><x-m-icon name="grid" size="s" /><div><b>Belum ada zona</b>Zona adalah area besar gudang (penyimpanan, penerimaan, dst). Buat zona dulu, lalu rak di dalamnya, lalu bin.</div></div>
                    <div class="card list" x-show="filteredZones.length">
                        <template x-for="z in filteredZones" :key="z.id">
                            <div class="it" style="align-items:flex-start">
                                <button type="button" class="row grow" style="min-width:0;text-align:left;gap:12px" @click="goRacks(z)">
                                    <span class="thumb" :class="'tone-' + (areaTone(z.moving_area) || 'plain')" :style="!z.is_active && 'opacity:.5'"><span class="mono" x-text="z.code.slice(0, 3)"></span></span>
                                    <div class="grow" style="min-width:0">
                                        <div class="t truncate" x-text="z.name"></div>
                                        <div class="m"><span x-text="z.type_label"></span> · <span x-text="`${fmt(z.racks)} rak`"></span><span x-show="z.bins !== null" x-text="` · ${fmt(z.bins)} bin`"></span></div>
                                        <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:5px">
                                            <span class="chip" :class="areaTone(z.moving_area)" x-show="z.area_label" x-text="`Area ${z.area_label}`"></span>
                                            <span class="chip bad" x-show="!z.is_active">nonaktif</span>
                                        </div>
                                    </div>
                                </button>
                                <button type="button" class="iconbtn" x-show="can.edit" @click="editZone(z)" aria-label="Ubah zona"><x-m-icon name="pen" size="s" /></button>
                            </div>
                        </template>
                    </div>
                    <div class="card empty" x-show="loaded && zones.length && !filteredZones.length" style="padding:18px"><b>Tidak ketemu</b>Tidak ada zona yang cocok dengan pencarian.</div>
                </div>
            </template>

            {{-- ===== Rak dalam zona ===== --}}
            <template x-if="level === 'racks' && zone">
                <div class="stack">
                    <div class="card pad">
                        <div class="row" style="align-items:flex-start">
                            <span class="thumb" :class="'tone-' + (areaTone(zone.moving_area) || 'plain')"><span class="mono" x-text="zone.code.slice(0, 3)"></span></span>
                            <div class="grow" style="min-width:0">
                                <div style="font-size:16px;font-weight:650" x-text="zone.name"></div>
                                <div class="muted" style="font-size:12.5px"><span class="mono" x-text="zone.code"></span> · <span x-text="zone.type_label"></span></div>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                    <span class="chip" :class="areaTone(zone.moving_area)" x-text="zone.area_label ? `Area ${zone.area_label}` : 'Area belum ditandai'"></span>
                                    <span class="chip bad" x-show="!zone.is_active">nonaktif</span>
                                </div>
                                <div class="muted" style="font-size:12px;margin-top:6px" x-show="zone.description" x-text="zone.description"></div>
                            </div>
                            <button type="button" class="btn s sm" x-show="can.edit" @click="editZone(zone)"><x-m-icon name="pen" size="s" />Ubah</button>
                        </div>
                    </div>
                    <div class="banner plain" x-show="loaded && !racks.length"><x-m-icon name="layers" size="s" /><div><b>Belum ada rak</b>Rak punya beberapa level; bin di dalamnya diberi kode otomatis <span class="mono">RAK-LEVEL-POSISI</span>, cth. <span class="mono">A01-02-03</span>.</div></div>
                    <div class="card list" x-show="filteredRacks.length">
                        <template x-for="r in filteredRacks" :key="r.id">
                            <div class="it">
                                <button type="button" class="row grow" style="min-width:0;text-align:left;gap:12px" @click="goBins(r)">
                                    <span class="thumb tone-plain" :style="!r.is_active && 'opacity:.5'"><x-m-icon name="layers" size="s" /></span>
                                    <div class="grow" style="min-width:0">
                                        <div class="t mono" x-text="r.code"></div>
                                        <div class="m"><span x-show="r.name" x-text="r.name + ' · '"></span><span x-text="`${r.levels} level · ${fmt(r.bins)} bin`"></span><span style="color:var(--bad)" x-show="!r.is_active"> · nonaktif</span></div>
                                    </div>
                                </button>
                                <button type="button" class="iconbtn" x-show="can.edit" @click="editRack(r)" aria-label="Ubah rak"><x-m-icon name="pen" size="s" /></button>
                            </div>
                        </template>
                    </div>
                    <div class="card empty" x-show="loaded && racks.length && !filteredRacks.length" style="padding:18px"><b>Tidak ketemu</b>Tidak ada rak yang cocok dengan pencarian.</div>
                </div>
            </template>

            {{-- ===== Bin dalam rak ===== --}}
            <template x-if="level === 'bins' && rack">
                <div class="stack">
                    <div class="card pad">
                        <div class="row" style="align-items:flex-start">
                            <span class="thumb tone-plain"><x-m-icon name="layers" size="s" /></span>
                            <div class="grow" style="min-width:0">
                                <div class="bigcode" style="font-size:20px" x-text="rack.code"></div>
                                <div class="muted" style="font-size:12.5px"><span x-show="rack.name" x-text="rack.name + ' · '"></span><span x-text="`${rack.levels} level · ${fmt(rack.bins)} bin`"></span> · zona <span class="mono" x-text="zone?.code"></span></div>
                                <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                                    <span class="chip" :class="areaTone(zone?.moving_area)" x-show="zone?.area_label" x-text="`Area ${zone.area_label}`"></span>
                                    <span class="chip bad" x-show="!rack.is_active">rak nonaktif</span>
                                </div>
                            </div>
                            <button type="button" class="btn s sm" x-show="can.edit" @click="editRack(rack)"><x-m-icon name="pen" size="s" />Ubah</button>
                        </div>
                        <div class="row" style="gap:8px;margin-top:12px" x-show="can.create">
                            <button type="button" class="btn s sm grow" style="flex:1" @click="openGenerate()"><x-m-icon name="zap" size="s" />Buat bin otomatis</button>
                            <button type="button" class="btn s sm grow" style="flex:1" @click="newBin()"><x-m-icon name="plus" size="s" />Bin manual</button>
                        </div>
                    </div>
                    <div class="banner plain" x-show="loaded && !bins.length"><x-m-icon name="package" size="s" /><div><b>Belum ada bin</b>Bin adalah tempat barang yang discan. Pakai <b style="display:inline">Buat bin otomatis</b> untuk mengisi semua level × posisi sekaligus.</div></div>
                    <template x-for="lvl in levelsOf(filteredBins)" :key="lvl.key">
                        <div>
                            <div class="h2" style="margin:10px 2px 6px"><span x-text="lvl.label"></span><span class="muted" style="font-size:12px;font-weight:600" x-text="`${lvl.bins.length} bin`"></span></div>
                            <div class="card list">
                                <template x-for="b in lvl.bins" :key="b.id">
                                    <button type="button" class="it" :style="!b.is_active && 'opacity:.6'" @click="can.edit ? editBin(b) : null">
                                        <span class="thumb tone-plain" style="width:38px;height:38px;font-size:12px"><span class="mono" x-text="b.position ?? '–'"></span></span>
                                        <div class="grow" style="min-width:0">
                                            <div class="t mono" x-text="b.code"></div>
                                            <div class="m"><span x-text="b.type_label"></span><span x-show="b.max_qty !== null" x-text="` · maks ${fmt(b.max_qty)}`"></span><span x-show="b.max_weight_kg !== null" x-text="` · ${b.max_weight_kg} kg`"></span><span style="color:var(--bad)" x-show="!b.is_active"> · nonaktif</span></div>
                                        </div>
                                        <div class="num" style="text-align:right;flex:none">
                                            <b x-text="fmt(b.qty)"></b>
                                            <div class="muted" style="font-size:11px" x-text="b.skus ? `${b.skus} SKU` : 'kosong'"></div>
                                        </div>
                                        <x-m-icon name="right" size="s" x-show="can.edit" />
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                    <div class="card empty" x-show="loaded && bins.length && !filteredBins.length" style="padding:18px"><b>Tidak ketemu</b>Tidak ada bin yang cocok dengan pencarian.</div>
                </div>
            </template>

            <div class="center muted" style="font-size:12px" x-show="loading">Memuat...</div>

            @if ($can['create'])
                <div class="bar">
                    <button type="button" class="btn p" @click="add()" :class="busy && 'is-busy'">
                        <x-m-icon name="plus" />
                        <span x-text="level === 'zones' ? 'Tambah zona' : level === 'racks' ? 'Tambah rak' : 'Tambah bin'"></span>
                    </button>
                </div>
            @endif

            {{-- ===== Form zona ===== --}}
            <template x-if="sheet === 'zone'">
                <div>
                    <div class="sheet-bg" @click="close()"></div>
                    <form class="sheet" role="dialog" aria-modal="true" @submit.prevent="saveZone()">
                        <div class="grab"></div>
                        <h3 x-text="form.id ? 'Ubah zona' : 'Zona baru'"></h3>
                        <div class="muted" style="font-size:12.5px">Zona adalah area besar gudang. Tanda area Fast / Slow / Dead dipakai menu Rapikan Gudang.</div>

                        <label class="field-label" for="zone-code">Kode zona</label>
                        <input id="zone-code" x-model="form.code" class="input mono" placeholder="cth. A" maxlength="20" autocapitalize="characters" autocomplete="off" required>
                        <label class="field-label" for="zone-name">Nama zona</label>
                        <input id="zone-name" x-model="form.name" class="input" placeholder="cth. Penyimpanan A" maxlength="255" required>
                        <label class="field-label" for="zone-type">Jenis zona</label>
                        <select id="zone-type" x-model="form.type" class="select">
                            <template x-for="(label, key) in zoneTypes" :key="key"><option :value="key" x-text="label"></option></template>
                        </select>

                        <div class="field-label">Area pergerakan barang</div>
                        <div class="seg" style="font-size:12.5px">
                            <button type="button" :class="!form.moving_area && 'on'" @click="form.moving_area = ''">Tidak ditandai</button>
                            <template x-for="(a, key) in areas" :key="key">
                                <button type="button" :class="form.moving_area === key && 'on'" :style="form.moving_area === key && `color:var(--${a.tone === 'plain' ? 'text' : a.tone})`" @click="form.moving_area = key" x-text="a.short"></button>
                            </template>
                        </div>
                        <div class="muted" style="font-size:12px;margin-top:6px" x-text="form.moving_area ? `${areas[form.moving_area].label}: barang kelas ini dirumahkan di sini; stok yang salah area jadi tugas pindah di Rapikan Gudang.` : 'Zona netral: tidak ikut aturan area fast/slow/dead.'"></div>

                        <label class="row" style="margin-top:14px;justify-content:space-between"><span>Zona aktif</span><span class="toggle" :class="form.is_active && 'on'" @click.prevent="form.is_active = !form.is_active"></span></label>
                        <label class="field-label" for="zone-desc">Keterangan (opsional)</label>
                        <textarea id="zone-desc" x-model="form.description" class="textarea" maxlength="1000"></textarea>

                        <div class="row" style="gap:8px;margin-top:16px">
                            <button type="button" class="btn danger sq" x-show="form.id && can.delete" :class="busy && 'is-busy'" @click="removeZone()" aria-label="Hapus zona"><x-m-icon name="trash" /></button>
                            <button class="btn p" :class="busy && 'is-busy'">Simpan</button>
                        </div>
                    </form>
                </div>
            </template>

            {{-- ===== Form rak ===== --}}
            <template x-if="sheet === 'rack'">
                <div>
                    <div class="sheet-bg" @click="close()"></div>
                    <form class="sheet" role="dialog" aria-modal="true" @submit.prevent="saveRack()">
                        <div class="grab"></div>
                        <h3 x-text="form.id ? 'Ubah rak' : 'Rak baru'"></h3>
                        <div class="muted" style="font-size:12.5px">Zona <span class="mono" x-text="zone?.code"></span> · <span x-text="zone?.name"></span>. Kode rak jadi awalan kode bin, jadi harus unik di gudang ini.</div>

                        <label class="field-label" for="rack-code">Kode rak</label>
                        <input id="rack-code" x-model="form.code" class="input mono" placeholder="cth. A01" maxlength="20" autocapitalize="characters" autocomplete="off" required>
                        <label class="field-label" for="rack-name">Nama rak (opsional)</label>
                        <input id="rack-name" x-model="form.name" class="input" placeholder="cth. Rak kabel" maxlength="255">
                        <label class="field-label" for="rack-levels">Jumlah level (tingkat)</label>
                        <div class="row" style="gap:8px">
                            <button type="button" class="btn s sq" @click="form.levels = Math.max(1, Number(form.levels) - 1)" aria-label="Kurangi"><x-m-icon name="minus" /></button>
                            <input id="rack-levels" type="number" inputmode="numeric" min="1" max="50" x-model="form.levels" class="input" style="text-align:center" required>
                            <button type="button" class="btn s sq" @click="form.levels = Math.min(50, Number(form.levels) + 1)" aria-label="Tambah"><x-m-icon name="plus" /></button>
                        </div>

                        <template x-if="!form.id">
                            <div>
                                <label class="row" style="margin-top:14px;justify-content:space-between"><span>Buat bin otomatis</span><span class="toggle" :class="form.generate && 'on'" @click.prevent="form.generate = !form.generate"></span></label>
                                <div x-show="form.generate">
                                    <label class="field-label" for="rack-positions">Jumlah bin per level</label>
                                    <input id="rack-positions" type="number" inputmode="numeric" min="1" max="100" x-model="form.positions" class="input">
                                    <div class="muted" style="font-size:12px;margin-top:6px" x-html="generatePreview"></div>
                                </div>
                            </div>
                        </template>

                        <label class="row" style="margin-top:14px;justify-content:space-between"><span>Rak aktif</span><span class="toggle" :class="form.is_active && 'on'" @click.prevent="form.is_active = !form.is_active"></span></label>
                        <label class="field-label" for="rack-desc">Keterangan (opsional)</label>
                        <textarea id="rack-desc" x-model="form.description" class="textarea" maxlength="1000"></textarea>

                        <div class="row" style="gap:8px;margin-top:16px">
                            <button type="button" class="btn danger sq" x-show="form.id && can.delete" :class="busy && 'is-busy'" @click="removeRack()" aria-label="Hapus rak"><x-m-icon name="trash" /></button>
                            <button class="btn p" :class="busy && 'is-busy'">Simpan</button>
                        </div>
                    </form>
                </div>
            </template>

            {{-- ===== Buat bin otomatis untuk rak yang sudah ada ===== --}}
            <template x-if="sheet === 'generate'">
                <div>
                    <div class="sheet-bg" @click="close()"></div>
                    <form class="sheet" role="dialog" aria-modal="true" @submit.prevent="generate()">
                        <div class="grab"></div>
                        <h3>Buat bin otomatis</h3>
                        <div class="muted" style="font-size:12.5px">Rak <span class="mono" x-text="rack?.code"></span> punya <span x-text="rack?.levels"></span> level. Bin yang sudah ada dilewati, tidak dibuat dua kali.</div>
                        <label class="field-label" for="gen-positions">Jumlah bin per level</label>
                        <input id="gen-positions" type="number" inputmode="numeric" min="1" max="100" x-model="form.positions" class="input" required>
                        <div class="muted" style="font-size:12px;margin-top:6px" x-html="generatePreview"></div>
                        <button class="btn p" style="width:100%;margin-top:16px" :class="busy && 'is-busy'">Buat bin</button>
                    </form>
                </div>
            </template>

            {{-- ===== Form bin ===== --}}
            <template x-if="sheet === 'bin'">
                <div>
                    <div class="sheet-bg" @click="close()"></div>
                    <form class="sheet" role="dialog" aria-modal="true" @submit.prevent="saveBin()">
                        <div class="grab"></div>
                        <h3 x-text="form.id ? 'Ubah bin' : 'Bin baru'"></h3>
                        <div class="muted" style="font-size:12.5px">Rak <span class="mono" x-text="rack?.code"></span>. Kode bin tercetak di label dan discan saat kerja.</div>

                        <div class="row" style="gap:8px">
                            <div class="grow">
                                <label class="field-label" for="bin-level">Level</label>
                                <input id="bin-level" type="number" inputmode="numeric" min="1" :max="rack?.levels" x-model="form.level" class="input" @input="suggestBinCode()">
                            </div>
                            <div class="grow">
                                <label class="field-label" for="bin-position">Posisi</label>
                                <input id="bin-position" type="number" inputmode="numeric" min="1" max="999" x-model="form.position" class="input" @input="suggestBinCode()">
                            </div>
                        </div>
                        <label class="field-label" for="bin-code">Kode bin</label>
                        <input id="bin-code" x-model="form.code" class="input mono" placeholder="cth. A01-01-01" maxlength="50" autocapitalize="characters" autocomplete="off" required @input="form.codeTouched = true">
                        <label class="field-label" for="bin-type">Jenis lokasi</label>
                        <select id="bin-type" x-model="form.type" class="select">
                            <template x-for="(label, key) in binTypes" :key="key"><option :value="key" x-text="label"></option></template>
                        </select>
                        <div class="row" style="gap:8px">
                            <div class="grow">
                                <label class="field-label" for="bin-max">Maks. qty (opsional)</label>
                                <input id="bin-max" type="number" inputmode="numeric" min="0" x-model="form.max_qty" class="input" placeholder="Tanpa batas">
                            </div>
                            <div class="grow">
                                <label class="field-label" for="bin-kg">Maks. berat kg (opsional)</label>
                                <input id="bin-kg" type="number" inputmode="decimal" min="0" step="0.01" x-model="form.max_weight_kg" class="input" placeholder="Tanpa batas">
                            </div>
                        </div>
                        <label class="row" style="margin-top:14px;justify-content:space-between"><span>Bin aktif</span><span class="toggle" :class="form.is_active && 'on'" @click.prevent="form.is_active = !form.is_active"></span></label>
                        <div class="muted" style="font-size:12px;margin-top:8px" x-show="form.id && form.qty" x-text="`Ada stok ${fmt(form.qty)} di bin ini (${form.skus} SKU). Bin berstok tidak bisa dihapus, hanya dinonaktifkan.`"></div>

                        <div class="row" style="gap:8px;margin-top:16px">
                            <button type="button" class="btn danger sq" x-show="form.id && can.delete && !form.qty" :class="busy && 'is-busy'" @click="removeBin()" aria-label="Hapus bin"><x-m-icon name="trash" /></button>
                            <button class="btn p" :class="busy && 'is-busy'">Simpan</button>
                        </div>
                    </form>
                </div>
            </template>
        @endif
    </div>
</x-layouts.mobile>
