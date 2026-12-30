<x-layouts.mobile :title="$transfer->number" :sub="'dari '.$transfer->fromWarehouse->code.' · '.$transfer->deliveryNoteNumber()" :back="route('mobile.transfers')" :nav="false" :with-bar="$receiving">
    <div x-data="transferReceiveApp(@js($config))" class="content stack">
        @if ($wrongWarehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Kiriman untuk gudang {{ $wrongWarehouse }}</b>Ganti gudang aktif di Beranda ke {{ $wrongWarehouse }} untuk menerimanya.</div></div>
        @elseif (! $transfer->isSent() && ! $transfer->isReceived())
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>{{ $transfer->statusLabel() }}</b>Transfer ini tidak bisa diterima.</div></div>
        @endif

        <template x-if="!result">
            <div class="stack">
                <div class="card pad">
                    <div class="kv"><span>Status</span><span><span @class(['chip', 'warn' => $transfer->isSent(), 'ok' => $transfer->status === 'completed', 'info' => $transfer->awaitsPutaway()])>{{ $transfer->statusLabel() }}</span></span></div>
                    <div class="kv"><span>Dikirim</span><span>{{ $transfer->transfer_date->translatedFormat('d M Y') }} · {{ $transfer->creator?->name ?? '-' }}</span></div>
                    @if ($transfer->reference)
                        <div class="kv"><span>Referensi</span><span>{{ $transfer->reference }}</span></div>
                    @endif
                    @if ($transfer->received_at)
                        <div class="kv"><span>Diterima</span><span>{{ $transfer->received_at->translatedFormat('d M Y H.i') }} · {{ $transfer->receiver?->name ?? '-' }}</span></div>
                    @endif
                    @if ($transfer->notes)
                        <div class="muted" style="font-size:12.5px;margin-top:8px;white-space:pre-line">{{ $transfer->notes }}</div>
                    @endif
                </div>

                @if ($putawayUrl)
                    <a href="{{ $putawayUrl }}" class="banner plain" style="text-decoration:none"><x-m-icon name="move" size="s" /><div><b>Menunggu putaway</b>Barang ada di Area Terima. Ketuk untuk menaikkan ke rak.</div></div>
                @endif

                @if ($receiving)
                    <div class="h2"><span>Cocokkan barang <span class="muted" x-text="`(${totalReceived} / ${totalSent} pcs)`"></span></span><button type="button" class="chip" @click="allMatch()" title="Isi semua jumlah diterima = dikirim">Semua sesuai</button></div>
                    <p class="muted" style="font-size:12px;margin:-6px 2px 0" x-text="hint"></p>
                    <form class="scanfield" @submit.prevent="scan()">
                        <input x-model="code" class="input" :placeholder="destination.stages_putaway ? 'Scan barang / ketik SKU' : 'Scan barang, lalu kode rak'" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                        <button type="button" class="btn b sq" @click="$scan()" aria-label="Kamera"><x-m-icon name="scan" /></button>
                    </form>
                    <template x-if="!destination.stages_putaway && locations.length && lines.length > 1">
                        <select class="select" @change="applyBinToAll($event.target.value); $event.target.value = ''" aria-label="Samakan rak semua baris">
                            <option value="">Samakan rak untuk semua baris…</option>
                            <template x-for="l in locations" :key="l.id"><option :value="l.id" x-text="l.code"></option></template>
                        </select>
                    </template>
                @else
                    <div class="h2">Barang</div>
                @endif

                <template x-for="(line, i) in lines" :key="line.id">
                    <div class="card pad" :style="active === i && receiving ? 'border-color:var(--text)' : ''" @click="receiving && (active = i)">
                        <div class="row" style="align-items:flex-start">
                            <div class="grow" style="min-width:0">
                                <div class="t mono" style="font-size:13px;font-weight:650" x-text="line.sku"></div>
                                <div class="m muted truncate" style="font-size:12px" x-text="line.name"></div>
                                <div class="muted" style="font-size:11.5px" x-show="line.carton || line.request" x-text="[line.carton ? `Koli ${line.carton}` : '', line.request ? `PB ${line.request}` : ''].filter(Boolean).join(' · ')"></div>
                            </div>
                            <div style="text-align:right">
                                <div style="font-weight:700" x-text="line.qty"></div>
                                <div class="muted" style="font-size:11px">dikirim</div>
                            </div>
                            <template x-if="receiving && destination.labels_cartons && !line.carton">
                                <button type="button" class="chip" :class="line.koli ? 'ok' : ''" @click.stop="toggleKoli(line)" :title="line.koli ? 'Kembali isi pcs saja' : 'Barang datang dalam koli'" x-text="line.koli ? 'Koli ✓' : 'Koli'"></button>
                            </template>
                        </div>

                        <template x-if="receiving">
                            <div class="row" style="margin-top:10px;gap:8px;flex-wrap:wrap">
                                <template x-if="!line.koli">
                                    <div>
                                        <div class="label" style="margin-bottom:4px">Diterima</div>
                                        <div class="step"><button type="button" @click.stop="line.received = Math.max(0, line.received - 1)"><x-m-icon name="minus" size="s" /></button><input type="number" inputmode="numeric" x-model.number="line.received" :max="line.qty" @click.stop><button type="button" @click.stop="line.received = Math.min(line.qty, line.received + 1)"><x-m-icon name="plus" size="s" /></button></div>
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
                                    <div class="label" style="margin-bottom:4px" x-text="destination.stages_putaway ? 'Saran rak' : (destination.bin_required ? 'Rak (wajib)' : 'Rak')"></div>
                                    <select class="select" style="height:42px;font-size:13.5px;border-radius:12px" x-model="line.location_id" @click.stop>
                                        <option value="" x-text="destination.stages_putaway ? 'Tanpa saran' : (destination.bin_required ? 'Pilih rak…' : 'Tanpa bin')"></option>
                                        <template x-for="l in locations" :key="l.id"><option :value="l.id" x-text="l.code" :selected="String(l.id) === String(line.location_id)"></option></template>
                                    </select>
                                </div>
                            </div>
                        </template>
                        <template x-if="receiving && line.koli">
                            <div style="margin-top:8px">
                                <div class="row" style="justify-content:space-between;align-items:center">
                                    <span style="font-size:12.5px" :class="lineTotal(line) > line.qty ? '' : 'muted'" :style="lineTotal(line) > line.qty ? 'color:var(--bad)' : ''">Total <b x-text="lineTotal(line)"></b> pcs<span x-show="lineTotal(line) > line.qty" x-text="` (dikirim ${line.qty})`"></span></span>
                                    <button type="button" class="muted" style="font-size:12.5px;text-decoration:underline" x-show="line.cartons.length" @click.stop="line.open = !line.open" x-text="line.open ? 'Tutup isi tiap koli' : (destination.scans_cartons && line.codes.some((c) => !c) ? `Isi tiap koli (${line.codes.filter((c) => !c).length} belum discan)` : 'Isi tiap koli')"></button>
                                </div>
                                <div x-show="line.open || (destination.scans_cartons && line.codes.some((c) => !c))" class="stack" style="margin-top:8px;gap:6px">
                                    <template x-for="(q, j) in line.cartons" :key="j">
                                        <div class="row" style="gap:6px;font-size:12px">
                                            <span class="muted" style="width:28px" x-text="`K${j + 1}`"></span>
                                            <template x-if="destination.scans_cartons">
                                                <input type="text" class="input mono grow" style="height:36px;border-radius:10px;padding:0 8px;font-size:12px" :value="line.codes[j]" :placeholder="j === 0 ? 'scan QR koli' : 'QR koli'" @change.stop="line.codes[j] = $event.target.value.trim()" @click.stop autocapitalize="off" autocomplete="off" :aria-label="`Kode koli ${j + 1}`">
                                            </template>
                                            <template x-if="!destination.scans_cartons"><span class="grow"></span></template>
                                            <input type="number" inputmode="numeric" class="input" style="width:72px;height:36px;border-radius:10px;padding:0 8px" :value="q" @change.stop="line.cartons[j] = Math.max(0, parseInt($event.target.value) || 0)" @click.stop :aria-label="`Isi koli ${j + 1}`">
                                            <span class="muted">pcs</span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <template x-if="!receiving && line.received_qty !== null">
                            <div class="row" style="margin-top:8px;justify-content:space-between;font-size:12.5px">
                                <span class="muted">Diterima <b :style="line.received_qty < line.qty ? 'color:var(--bad)' : ''" x-text="line.received_qty"></b><span x-show="line.received_qty < line.qty" style="color:var(--bad)" x-text="` · kurang ${line.qty - line.received_qty}`"></span></span>
                                <span class="chip" x-text="locationCode(line.location_id) || (destination.stages_putaway ? destination.area : 'Tanpa bin')"></span>
                            </div>
                        </template>
                    </div>
                </template>

                @if ($receiving)
                    <div class="bar">
                        <button type="button" class="btn p" :class="busy && 'is-busy'" @click="submit()"><x-m-icon name="check" />Terima di {{ $transfer->toWarehouse->code }}</button>
                    </div>
                @endif
            </div>
        </template>

        {{-- Setelah diterima --}}
        <template x-if="result">
            <div class="stack">
                <div class="banner ok"><x-m-icon name="check" size="s" /><div><b x-text="result.number"></b><span x-text="result.message"></span></div></div>
                <template x-if="result.putaway_url">
                    <a :href="result.putaway_url" class="btn p" style="width:100%"><x-m-icon name="move" />Lanjut Putaway (naikkan ke rak)</a>
                </template>
                <div class="bar">
                    <a href="{{ route('mobile.transfers') }}" class="btn s grow"><x-m-icon name="left" />Transfer Masuk</a>
                    <a href="{{ route('mobile.home') }}" class="btn p grow">Selesai</a>
                </div>
            </div>
        </template>
    </div>
</x-layouts.mobile>
