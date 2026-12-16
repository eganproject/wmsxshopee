<x-layouts.mobile title="QC Kemas" with-bar :sub="$warehouse?->name" :back="route('mobile.home')">
    <div x-data="qcApp({ canManual: @js($canManual), canSubstitute: @js($canSubstitute) })" class="content stack">
        {{-- Langkah 1: scan resi / pesanan --}}
        <template x-if="step === 'find'">
            <div class="stack">
                <div class="row" style="gap:8px">
                    <span class="chip vio"><span class="d"></span>1. Scan resi</span>
                    <span class="chip">2. Scan barang</span>
                    <span class="chip">3. Foto & selesai</span>
                </div>

                <div class="card pad center" style="padding:22px 16px">
                    <div class="thumb tone-vio" style="margin:0 auto 12px;width:60px;height:60px;border-radius:18px"><x-m-icon name="barcode" size="l" /></div>
                    <div style="font-size:16px;font-weight:650">Scan resi atau no. pesanan</div>
                    <div class="muted" style="font-size:12.5px;margin:4px 0 16px">Barang baru bisa discan setelah pesanannya ketemu.</div>
                    <button type="button" class="btn b" style="width:100%" @click="openCamera()"><x-m-icon name="scan" />Buka kamera</button>
                    <form class="scanfield" style="margin-top:10px" @submit.prevent="find()">
                        <input x-model="code" class="input" placeholder="atau ketik resi / no. SO" autocomplete="off" autocapitalize="off" enterkeyhint="search">
                        <button class="btn s sq" aria-label="Cari"><x-m-icon name="search" /></button>
                    </form>
                </div>

                <template x-if="alert">
                    <div class="banner" :class="alert.kind"><x-m-icon name="alert" size="s" /><div><b x-text="alert.title"></b><span x-text="alert.text"></span></div></div>
                </template>

                <div class="h2">
                    <span>Antrean QC <span class="muted" x-text="`(${queue.length})`"></span></span>
                    <button type="button" @click="refreshQueue()" :class="loadingQueue && 'is-busy'"><span x-text="loadingQueue ? 'Memuat…' : 'Muat ulang'"></span></button>
                </div>
                <div class="card list" x-show="queue.length">
                    <template x-for="o in queue.slice(0, 50)" :key="o.id">
                        <button type="button" class="it" @click="find(o.number)">
                            <span class="thumb tone-vio"><x-m-icon name="package" /></span>
                            <div class="grow">
                                <div class="t mono truncate" x-text="o.tracking || o.number"></div>
                                <div class="m truncate" x-text="`${o.number} · ${o.customer || '-'} · ${o.courier || 'Tanpa kurir'}`"></div>
                            </div>
                            <span class="chip" x-text="`${o.lines.reduce((s, l) => s + l.qty, 0)} pcs`"></span>
                        </button>
                    </template>
                </div>
                <div class="card empty" x-show="!queue.length && !loadingQueue">
                    <div class="thumb tone-ok"><x-m-icon name="check" size="l" /></div>
                    <b>Antrean kosong</b>Belum ada pesanan yang sedang diambil.
                </div>
            </div>
        </template>

        {{-- Langkah 2: scan barang satu per satu --}}
        <template x-if="step === 'items' && order">
            <div class="stack">
                <div class="card pad">
                    <div class="row">
                        <div class="grow">
                            <div class="label" x-text="`${order.channel || 'Pesanan'} · ${order.courier || 'Tanpa kurir'}`"></div>
                            <div class="bigcode truncate" style="font-size:19px;margin-top:3px" x-text="order.tracking || order.number"></div>
                            <div class="muted truncate" style="font-size:12.5px;margin-top:2px" x-text="`${order.number} · ${order.customer || '-'}`"></div>
                        </div>
                        <div class="ring" :style="`--p:${percent};--c:${complete ? 'var(--ok)' : 'var(--vio)'};--sz:58px`"><div style="font-size:13px" x-text="`${done}/${total}`"></div></div>
                    </div>
                </div>

                <template x-if="held">
                    <div class="banner warn">
                        <x-m-icon name="alert" size="s" />
                        <div class="grow"><b x-text="`QC ditahan: ${order.hold.reason}`"></b><span x-text="`${order.hold.by || '-'} · ${order.hold.at}`"></span></div>
                        <button type="button" class="btn s" :class="busy && 'is-busy'" @click="release()">Lepas</button>
                    </div>
                </template>

                <template x-if="alert">
                    <div class="banner flash-bad" :class="alert.kind"><x-m-icon name="alert" size="s" /><div><b x-text="alert.title"></b><span x-text="alert.text"></span></div></div>
                </template>
                <template x-if="!alert && last">
                    <div class="banner ok" :key="last.code + done"><x-m-icon name="check" size="s" /><div class="grow truncate"><b class="mono" x-text="last.code"></b><span x-text="last.text"></span></div></div>
                </template>

                <form class="scanfield" @submit.prevent="scanItem()">
                    <input x-model="code" class="input" placeholder="Scan / ketik SKU barang" autocomplete="off" autocapitalize="off" enterkeyhint="go">
                    <button type="button" class="btn sq" :class="camera ? 's' : 'b'" @click="openCamera()" :aria-label="camera ? 'Tutup kamera' : 'Buka kamera'"><x-m-icon name="scan" x-show="!camera" /><x-m-icon name="x" x-show="camera" /></button>
                </form>

                <div class="card list">
                    <template x-for="line in order.lines" :key="line.variant_id">
                        <div class="it">
                            <span class="check" :class="(scanned[line.variant_id] || 0) >= line.qty ? 'done' : 'todo'">
                                <x-m-icon name="check" size="xs" x-show="(scanned[line.variant_id] || 0) >= line.qty" />
                            </span>
                            <div class="grow">
                                <div class="t mono" style="font-size:13px" x-text="line.sku"></div>
                                <div class="m" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden" x-text="line.name"></div>
                                <div class="m" x-show="line.exempt" style="font-weight:600">Tanpa scan QC</div>
                                <div class="m" x-show="manual[line.variant_id] > 0" style="font-weight:600;color:var(--warn)" x-text="`${manual[line.variant_id] || 0} dihitung manual (tanpa scan)`"></div>
                                <button type="button" class="btn s" style="margin-top:6px;padding:4px 10px;font-size:12px" x-show="canSubstitute && !held && !line.exempt" @click="openSubstitute(line)"><x-m-icon name="undo" size="xs" />Ganti SKU</button>
                            </div>
                            {{-- Hitung manual (tanpa scan) hanya untuk pemilik izin sales.qc_manual_count; server mengecek lagi dan mencatatnya. --}}
                            <template x-if="canManual && !line.exempt">
                                <div class="step">
                                    <button type="button" @click="adjust(line, -1)" aria-label="Kurangi"><x-m-icon name="minus" size="s" /></button>
                                    <input type="text" readonly :value="`${scanned[line.variant_id] || 0}/${line.qty}`" style="width:56px;font-size:13.5px">
                                    <button type="button" @click="adjust(line, 1)" aria-label="Tambah"><x-m-icon name="plus" size="s" /></button>
                                </div>
                            </template>
                            <template x-if="!canManual || line.exempt">
                                <span class="chip" :class="(scanned[line.variant_id] || 0) >= line.qty && 'ok'" x-text="`${scanned[line.variant_id] || 0}/${line.qty}`"></span>
                            </template>
                        </div>
                    </template>
                </div>
                <p class="muted" style="font-size:11.5px;margin:0 2px" x-show="canManual">Tombol + − hanya untuk barang yang barcodenya rusak. Hitungan manual wajib diberi alasan dan tercatat atas nama Anda.</p>
                <p class="muted" style="font-size:11.5px;margin:0 2px" x-show="!canManual">Tiap barang harus discan. Barcode rusak? Ketik SKU-nya di kolom scan, atau Tahan QC.</p>

                <template x-if="manualTotal > 0">
                    <div class="card pad" style="border-color:var(--warn)">
                        <div class="field-label" style="margin-top:0">Alasan hitung manual <span style="color:var(--bad)">*</span></div>
                        <input x-model="manualReason" class="input" maxlength="255" placeholder="cth. barcode rusak / tidak terbaca" autocomplete="off">
                        <div class="muted" style="font-size:11.5px;margin-top:6px" x-text="`${manualTotal} pcs dihitung tanpa scan. Tercatat di log QC.`"></div>
                    </div>
                </template>

                <div class="field-label">Foto paket <span style="font-weight:500">(opsional)</span></div>
                <div class="photos">
                    <template x-if="photoUrl">
                        <div class="photo"><img :src="photoUrl" alt="Foto paket"><button type="button" class="x" @click="removePhoto()" aria-label="Hapus foto"><x-m-icon name="x" size="xs" /></button></div>
                    </template>
                    <label class="addph" x-show="!photoUrl" @click="closeCamera()">
                        <x-m-icon name="camera" />Foto paket
                        <input type="file" accept="image/*" capture="environment" @change="pickPhoto($event)">
                    </label>
                </div>

                <button type="button" class="btn s" style="width:100%" x-show="!held" :class="busy && 'is-busy'" @click="hold()"><x-m-icon name="alert" />Tahan QC (barang bermasalah)</button>

                <div class="bar">
                    <button type="button" class="btn s sq" @click="reset()" aria-label="Batal"><x-m-icon name="x" /></button>
                    <button type="button" class="btn p" :disabled="!canFinish" :class="busy && 'is-busy'" @click="finish()">
                        <x-m-icon name="check" x-show="!busy" /><span x-text="!complete ? `Scan ${total - done} barang lagi` : (manualTotal > 0 && !manualReason.trim() ? 'Isi alasan hitung manual' : 'Selesai QC')"></span>
                    </button>
                </div>
            </div>
        </template>

        {{-- Ganti SKU (substitusi): barang pesanan diganti varian lain dengan alasan; izin sales.qc_substitute --}}
        <template x-if="sub">
            <div>
                <div class="sheet-bg" @click="closeSubstitute()"></div>
                <div class="sheet" role="dialog" aria-modal="true">
                    <div class="grab"></div>
                    <div class="row">
                        <div class="grow">
                            <h3 style="margin:0">Ganti SKU</h3>
                            <div class="muted" style="font-size:12.5px" x-text="`${sub.line.sku} · ${sub.line.name}`"></div>
                        </div>
                        <button type="button" class="btn s sq" @click="closeSubstitute()" aria-label="Tutup"><x-m-icon name="x" /></button>
                    </div>
                    <p class="muted" style="font-size:12.5px;margin:0">Stok pengganti diambil dari bin dengan stok bebas. Penggantian dicatat beserta alasannya.</p>

                    <div class="field-label">SKU / barcode pengganti <span style="color:var(--bad)">*</span></div>
                    <form class="scanfield" style="margin:0" @submit.prevent="$refs.subQty?.focus()">
                        <input x-model="sub.toCode" class="input mono" placeholder="Scan / ketik SKU pengganti" autocomplete="off" autocapitalize="off" maxlength="100">
                        <button type="button" class="btn b sq" @click="$scan({ mode: 'full', continuous: false, hint: 'Scan barang pengganti' })" aria-label="Scan"><x-m-icon name="scan" /></button>
                    </form>

                    <div class="field-label">Jumlah yang diganti <span style="color:var(--bad)">*</span></div>
                    <div class="step" style="align-self:flex-start">
                        <button type="button" @click="sub.qty = Math.max(1, sub.qty - 1)" aria-label="Kurangi"><x-m-icon name="minus" size="s" /></button>
                        <input x-ref="subQty" type="number" inputmode="numeric" min="1" :max="sub.line.qty" x-model.number="sub.qty" style="width:64px;font-size:13.5px">
                        <button type="button" @click="sub.qty = Math.min(sub.line.qty, sub.qty + 1)" aria-label="Tambah"><x-m-icon name="plus" size="s" /></button>
                        <span class="muted" style="font-size:12px;margin-left:8px" x-text="`dari ${sub.line.qty}`"></span>
                    </div>

                    <div class="field-label">Alasan <span style="color:var(--bad)">*</span></div>
                    <input x-model="sub.reason" class="input" maxlength="255" placeholder="cth. warna merah habis, pembeli setuju diganti biru" autocomplete="off">

                    <template x-if="sub.error">
                        <div class="banner bad"><x-m-icon name="alert" size="s" /><div><b>Gagal mengganti</b><span x-text="sub.error"></span></div></div>
                    </template>

                    <button type="button" class="btn p" style="width:100%;margin-top:14px" :disabled="!sub.toCode.trim() || !sub.reason.trim() || sub.qty < 1 || busy" :class="busy && 'is-busy'" @click="substitute()"><x-m-icon name="check" x-show="!busy" />Ganti barang</button>
                </div>
            </div>
        </template>
    </div>

</x-layouts.mobile>
