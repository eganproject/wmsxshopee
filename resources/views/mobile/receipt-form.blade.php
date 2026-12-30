<x-layouts.mobile title="Terima Barang" :sub="$warehouse?->name" :back="route('mobile.receipts')" :nav="false" with-bar>
    <div x-data="receiptApp(@js(['indexUrl' => route('mobile.receipts'), 'cartonLabel' => $warehouse?->carton_label ?? 'none', 'binRequired' => (bool) $warehouse?->receiving_bin_required]))" class="content stack">
        <template x-if="!result">
            <div class="stack">
                <label class="field-label" style="margin-top:0" for="supplier">Supplier</label>
                <select id="supplier" x-model="supplier" class="select">
                    <option value="">Pilih supplier…</option>
                    <template x-for="s in suppliers" :key="s.id"><option :value="s.id" x-text="s.name"></option></template>
                </select>
                <input x-model="reference" class="input" placeholder="No. surat jalan / invoice (opsional)" autocomplete="off">

                <div class="field-label">Foto surat jalan <span style="font-weight:500">(opsional)</span></div>
                <div class="photos">
                    <template x-if="photoUrl">
                        <div class="photo"><img :src="photoUrl" alt="Surat jalan"><button type="button" class="x" @click="photo = null; photoUrl = null" aria-label="Hapus foto"><x-m-icon name="x" size="xs" /></button></div>
                    </template>
                    <label class="addph" x-show="!photoUrl"><x-m-icon name="camera" />Foto<input type="file" accept="image/*" capture="environment" @change="pickPhoto($event)"></label>
                </div>

                <div class="h2"><span>Barang diterima <span class="muted" x-text="totalCartons ? `(${totalCartons} koli · ${totalReceived} pcs)` : `(${totalReceived} pcs)`"></span></span></div>
                <p class="muted" style="font-size:12px;margin:-6px 2px 0" x-text="cartonLabel === 'scan' ? 'Scan barcode barang. Barang yang datang dalam koli: ketuk Koli di barisnya, lalu scan QR tiap kolinya.' : 'Scan barcode barang, lalu kode rak. Barang yang datang dalam koli: ketuk Koli di barisnya dan isi jumlah koli × isi.'"></p>
                <form class="scanfield" @submit.prevent="scan()">
                    <input x-model="code" class="input" placeholder="Scan / ketik SKU, lalu kode rak" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                    <button type="button" class="btn b sq" @click="$scan()" aria-label="Kamera"><x-m-icon name="scan" /></button>
                </form>

                <div class="card empty" x-show="!lines.length" style="padding:24px">
                    <b>Belum ada barang</b><span>Scan barcode barang (barang dengan Isi per Koli di master langsung dihitung per koli). Scan kode rak setelahnya untuk menaruh ke rak itu.</span>
                </div>

                <template x-for="(line, i) in lines" :key="line.variant_id">
                    <div class="card pad" :style="active === i ? 'border-color:var(--text)' : ''" @click="active = i">
                        <div class="row" style="align-items:flex-start">
                            <div class="grow">
                                <div class="t mono" style="font-size:13px;font-weight:650" x-text="line.sku"></div>
                                <div class="m muted" style="font-size:12px" x-text="line.name"></div>
                            </div>
                            <button type="button" class="chip" :class="line.koli ? 'ok' : ''" @click.stop="toggleKoli(line)" :title="line.koli ? 'Kembali isi pcs saja' : 'Barang datang dalam koli'" x-text="line.koli ? 'Koli ✓' : 'Koli'"></button>
                            <button type="button" class="muted" @click.stop="remove(i)" aria-label="Hapus"><x-m-icon name="trash" size="s" /></button>
                        </div>
                        <div class="row" style="margin-top:10px;gap:8px;flex-wrap:wrap">
                            <template x-if="!line.koli">
                                <div>
                                    <div class="label" style="margin-bottom:4px">Baik</div>
                                    <div class="step"><button type="button" @click.stop="line.received = Math.max(0, line.received - 1)"><x-m-icon name="minus" size="s" /></button><input type="number" inputmode="numeric" x-model.number="line.received" @click.stop><button type="button" @click.stop="line.received++"><x-m-icon name="plus" size="s" /></button></div>
                                </div>
                            </template>
                            <template x-if="line.koli">
                                <div>
                                    <div class="label" style="margin-bottom:4px">Koli</div>
                                    <div class="step"><button type="button" @click.stop="setCartons(line, line.cartons.length - 1)"><x-m-icon name="minus" size="s" /></button><input type="number" inputmode="numeric" :value="line.cartons.length" @change.stop="setCartons(line, $event.target.value)" @click.stop><button type="button" @click.stop="setCartons(line, line.cartons.length + 1)"><x-m-icon name="plus" size="s" /></button></div>
                                </div>
                            </template>
                            <template x-if="line.koli">
                                <div>
                                    <div class="label" style="margin-bottom:4px">Isi/koli</div>
                                    <input type="number" inputmode="numeric" class="input" style="width:84px;height:42px;border-radius:12px" x-model.number="line.per" @change.stop="fillCartons(line)" @click.stop aria-label="Isi per koli">
                                </div>
                            </template>
                            <template x-if="line.koli">
                                <div>
                                    <div class="label" style="margin-bottom:4px">Pcs lepas</div>
                                    <div class="step"><button type="button" @click.stop="line.loose = Math.max(0, line.loose - 1)"><x-m-icon name="minus" size="s" /></button><input type="number" inputmode="numeric" x-model.number="line.loose" @click.stop><button type="button" @click.stop="line.loose++"><x-m-icon name="plus" size="s" /></button></div>
                                </div>
                            </template>
                            <div class="grow" style="min-width:120px">
                                <div class="label" style="margin-bottom:4px" x-text="binRequired ? 'Rak (wajib)' : 'Rak (opsional)'"></div>
                                <select class="select" style="height:42px;font-size:13.5px;border-radius:12px" x-model="line.location_id" @click.stop>
                                    <option value="">Tanpa bin</option>
                                    <template x-for="l in locations" :key="l.id"><option :value="l.id" x-text="l.code" :selected="String(l.id) === String(line.location_id)"></option></template>
                                </select>
                            </div>
                        </div>
                        <template x-if="line.koli">
                            <div style="margin-top:10px">
                                <div class="row" style="justify-content:space-between;align-items:center">
                                    <span class="muted" style="font-size:12.5px">Total <b x-text="lineTotal(line)"></b> pcs</span>
                                    <button type="button" class="muted" style="font-size:12.5px;text-decoration:underline" x-show="line.cartons.length" @click.stop="line.open = !line.open" x-text="line.open ? 'Tutup isi tiap koli' : (cartonLabel === 'scan' && line.codes.some((c) => !c) ? `Isi tiap koli (${line.codes.filter((c) => !c).length} belum discan)` : 'Isi tiap koli')"></button>
                                </div>
                                <div x-show="line.open || (cartonLabel === 'scan' && line.codes.some((c) => !c))" class="stack" style="margin-top:8px;gap:6px">
                                    <template x-for="(q, j) in line.cartons" :key="j">
                                        <div class="row" style="gap:6px;font-size:12px">
                                            <span class="muted" style="width:28px" x-text="`K${j + 1}`"></span>
                                            <template x-if="cartonLabel === 'scan'">
                                                <input type="text" class="input mono grow" style="height:36px;border-radius:10px;padding:0 8px;font-size:12px" :value="line.codes[j]" :placeholder="j === 0 ? 'scan QR koli' : 'QR koli'" @change.stop="line.codes[j] = $event.target.value.trim()" @click.stop autocapitalize="off" autocomplete="off" :aria-label="`Kode koli ${j + 1}`">
                                            </template>
                                            <template x-if="cartonLabel !== 'scan'"><span class="grow"></span></template>
                                            <input type="number" inputmode="numeric" class="input" style="width:72px;height:36px;border-radius:10px;padding:0 8px" :value="q" @change.stop="line.cartons[j] = Math.max(0, parseInt($event.target.value) || 0)" @click.stop :aria-label="`Isi koli ${j + 1}`">
                                            <span class="muted">pcs</span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <textarea x-model="notes" class="textarea" placeholder="Catatan (opsional)"></textarea>

                <div class="bar">
                    <button type="button" class="btn s" :class="busy && 'is-busy'" @click="submit('save')">Simpan draft</button>
                    @can('receipts.receive')
                        <button type="button" class="btn p" :class="busy && 'is-busy'" @click="submit('receive')"><x-m-icon name="check" />Terima</button>
                    @endcan
                </div>
            </div>
        </template>

        {{-- Setelah diterima: panduan simpan ke rak --}}
        <template x-if="result">
            <div class="stack">
                <div class="banner" :class="result.submitted ? 'warn' : 'ok'"><x-m-icon name="clock" size="s" x-show="result.submitted" /><x-m-icon name="check" size="s" x-show="!result.submitted" /><div><b x-text="result.number"></b><span x-text="result.message"></span></div></div>
                <template x-if="result.received && result.staged">
                    <div class="banner plain"><x-m-icon name="move" size="s" /><div>Barang menunggu di <b>Area Terima</b>. Naikkan ke rak lewat menu <a href="{{ route('mobile.putaway') }}" style="text-decoration:underline">Putaway</a>.</div></div>
                </template>
                <template x-if="result.putaway?.length">
                    <div>
                        <div class="h2">Simpan ke rak <span class="muted" style="font-size:12px">scan label rak untuk konfirmasi</span></div>
                        <div class="card list">
                            <template x-for="p in result.putaway" :key="p.sku + p.location">
                                <div class="it">
                                    <span class="check" :class="confirmed[p.sku + p.location] ? 'done' : 'todo'"><x-m-icon name="check" size="xs" x-show="confirmed[p.sku + p.location]" /></span>
                                    <div class="grow"><div class="t mono" style="font-size:13px" x-text="p.sku"></div><div class="m truncate" x-text="p.name"></div></div>
                                    <div class="center"><div class="bigcode" style="font-size:15px" x-text="p.location"></div><div class="muted" style="font-size:11.5px" x-text="`${p.qty} pcs`"></div></div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
                <template x-if="result.cartons?.length">
                    <div>
                        <div class="h2">Koli tercatat <span class="muted" style="font-size:12px" x-text="`${result.cartons.length} koli`"></span></div>
                        <div class="card list">
                            <template x-for="c in result.cartons" :key="c.id">
                                <div class="it">
                                    <span class="thumb tone-info"><x-m-icon name="package" size="s" /></span>
                                    <div class="grow" style="min-width:0"><div class="t mono" style="font-size:13px" x-text="c.code"></div><div class="m truncate" x-text="`${c.sku} · ${c.qty} pcs`"></div></div>
                                    <span class="chip" x-text="c.location || 'Tanpa bin'"></span>
                                </div>
                            </template>
                        </div>
                        <template x-if="result.labels_url">
                            <div class="row" style="gap:8px;margin-top:8px">
                                <button type="button" class="btn s grow" :class="busy && 'is-busy'" @click="printCartons()"><x-m-icon name="printer" />Cetak via Bluetooth</button>
                                <a :href="result.labels_url" target="_blank" class="btn s grow"><x-m-icon name="printer" />Cetak lembar label</a>
                            </div>
                        </template>
                    </div>
                </template>
                <div class="bar">
                    <a href="{{ route('mobile.receipts') }}" class="btn p">Selesai</a>
                </div>
            </div>
        </template>
    </div>
</x-layouts.mobile>
