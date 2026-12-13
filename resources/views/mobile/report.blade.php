<x-layouts.mobile :title="$title" :sub="$warehouse?->name" :back="route('mobile.reports')">
    <div x-data="reportApp({ url: @js(route('mobile.reports.data', $report)), filters: @js($filters) })" class="content stack">
        <p class="muted" style="font-size:12.5px;margin:0 2px">{{ $description }}</p>

        @if (! $warehouse)
            <div class="banner warn"><x-m-icon name="alert" size="s" /><div><b>Belum ada gudang</b>Akun ini belum punya akses ke gudang mana pun.</div></div>
        @else
            <template x-for="f in filters" :key="f.name || f.from">
                <div>
                    <template x-if="f.type === 'search'">
                        <form class="scanfield" @submit.prevent="reload()">
                            <input x-model="params[f.name]" class="input" :placeholder="f.placeholder" autocomplete="off" autocapitalize="off" enterkeyhint="search" @input.debounce.500ms="reload()">
                            <button type="button" class="btn b sq" @click="$scan()" aria-label="Scan"><x-m-icon name="scan" /></button>
                        </form>
                    </template>
                    <template x-if="f.type === 'date'">
                        <label class="row card pad" style="padding:8px 14px">
                            <span class="grow label" x-text="f.label"></span>
                            <input type="date" class="input" style="width:auto;height:36px" x-model="params[f.name]" :max="today" @change="reload()">
                        </label>
                    </template>
                    <template x-if="f.type === 'range'">
                        <div class="row card pad" style="padding:8px 14px;gap:8px">
                            <input type="date" class="input grow" style="height:36px" x-model="params[f.from]" :max="today" @change="reload()" aria-label="Dari tanggal">
                            <span class="muted">–</span>
                            <input type="date" class="input grow" style="height:36px" x-model="params[f.to]" :max="today" @change="reload()" aria-label="Sampai tanggal">
                        </div>
                    </template>
                    <template x-if="f.type === 'chips'">
                        <div class="chips">
                            <template x-for="o in f.options" :key="o.value">
                                <button type="button" class="chip" :class="(params[f.name] ?? '') === o.value && 'on'" @click="params[f.name] = o.value; reload()" x-text="o.label"></button>
                            </template>
                        </div>
                    </template>
                    <template x-if="f.type === 'toggle'">
                        <label class="row card pad" style="padding:10px 14px">
                            <span class="grow" style="font-size:13px" x-text="f.label"></span>
                            <button type="button" class="toggle" :class="params[f.name] === f.on && 'on'" @click="params[f.name] = params[f.name] === f.on ? '' : f.on; reload()" aria-label="Ubah"></button>
                        </label>
                    </template>
                </div>
            </template>

            <div class="muted" style="font-size:12px;margin:0 2px" x-show="note" x-text="note"></div>

            <template x-if="summary && summary.length">
                <div class="card pad stats" :style="`grid-template-columns:repeat(${Math.min(summary.length, 3)}, 1fr)`">
                    <template x-for="s in summary" :key="s.label">
                        <div><b x-text="s.value"></b><span x-text="s.label"></span></div>
                    </template>
                </div>
            </template>

            <div class="card empty" x-show="!loading && loaded && !rows.length">
                <div class="thumb tone-plain"><x-m-icon name="file" size="l" /></div>
                <b>Tidak ada data</b>
                Tidak ada baris yang cocok dengan filter di gudang ini.
            </div>

            <div class="card list" x-show="rows.length">
                <template x-for="(row, i) in rows" :key="i">
                    <div>
                        <button type="button" class="it" @click="row.open = !row.open">
                            <div class="grow" style="min-width:0">
                                <div class="t mono" style="font-size:13px" x-text="row.title"></div>
                                <div class="m truncate" x-show="row.subtitle" x-text="row.subtitle"></div>
                                <span class="chip" :class="row.tone" style="margin-top:5px" x-show="row.badge" x-text="row.badge"></span>
                            </div>
                            <div class="num">
                                <b x-text="row.value"></b>
                                <span class="label" x-text="row.value_label"></span>
                            </div>
                        </button>
                        <div class="meta" x-show="row.open && row.meta.length">
                            <template x-for="pair in row.meta" :key="pair[0]">
                                <div class="kv"><span x-text="pair[0]"></span><span x-text="pair[1]"></span></div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <button type="button" class="btn s" x-show="hasMore" :class="loading && 'is-busy'" @click="more()">Muat lebih banyak</button>
            <div class="center muted" style="font-size:12px" x-show="loading && !rows.length">Menghitung laporan...</div>
        @endif
    </div>
</x-layouts.mobile>
