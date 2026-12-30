/*
 * Halaman mobile Optima (/m) yang dimuat aplikasi Android. Tiap halaman fitur adalah
 * komponen Alpine di bawah. Scan datang dari kamera aplikasi, scanner fisik, atau
 * kolom ketik, semuanya lewat satu jalur: bridge.on('scan').
 */
import Alpine from 'alpinejs';
import { normalizeScanCode } from './scan-code';
import { ApiError, getJson, postJson, refreshSession, request } from './mobile/api';
import * as bridge from './mobile/bridge';
import { catalog, resolveCode, variantLabel } from './mobile/catalog';
import { kvGet, kvSet } from './mobile/db';
import * as outbox from './mobile/outbox';
import * as printer from './mobile/printer';

window.Alpine = Alpine;

/* ---------- Utilitas ---------- */

const norm = (v) => String(v ?? '').trim().toLowerCase();
const warehouseId = () => document.querySelector('meta[name="warehouse-id"]')?.content || '';

function toast(message, kind = 'info', ms = 3200) {
    Alpine.store('ui').toast(message, kind, ms);
}

/** Perkecil foto kamera (maks. 1600 px, JPEG) supaya cepat terkirim & hemat antrean offline. */
async function shrinkPhoto(file, max = 1600) {
    if (!file || !file.type?.startsWith('image/')) return file;
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, max / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82));
        return blob ? new File([blob], 'foto.jpg', { type: 'image/jpeg' }) : file;
    } catch (e) {
        return file;
    }
}

/*
 * Penerima scan: halaman fitur mendaftarkan handler-nya; tanpa handler (beranda, dsb.)
 * scan membuka halaman hasil scan universal.
 */
const scanHandlers = [];
let scanOptions = {};

export function useScan(handler, options = {}) {
    scanHandlers.push(handler);
    scanOptions = options;
}

bridge.on('scan', ({ code }) => {
    // QR label bin berisi tautan halaman bin; kembalikan jadi kode bin dulu.
    code = normalizeScanCode(code);
    if (!code) return;
    const handler = scanHandlers[scanHandlers.length - 1];
    if (handler) {
        handler(code);
    } else {
        window.location.href = `/m/scan?code=${encodeURIComponent(code)}`;
    }
});

function openScanner(options = {}) {
    bridge.openScanner({ ...scanOptions, ...options });
}

/** $scan() di template: buka kamera scan dengan petunjuk halaman aktif. */
Alpine.magic('scan', () => (options = {}) => openScanner(options));

/* ---------- Store global ---------- */

Alpine.store('ui', {
    toasts: [],
    toast(message, kind = 'info', ms = 3200) {
        const id = Math.random();
        this.toasts.push({ id, message, kind });
        setTimeout(() => (this.toasts = this.toasts.filter((t) => t.id !== id)), ms);
    },
});

Alpine.store('net', {
    online: navigator.onLine,
    queued: 0,
    failed: 0,
});

window.addEventListener('online', () => (Alpine.store('net').online = true));
window.addEventListener('offline', () => (Alpine.store('net').online = false));
bridge.on('outbox', ({ count, failed }) => {
    Alpine.store('net').queued = count;
    Alpine.store('net').failed = failed;
});
bridge.on('outbox-sent', ({ item }) => toast(`Terkirim: ${item.label}`, 'ok', 2200));

/*
 * Update aplikasi: cek versi terbaru ke server setiap halaman dibuka (online).
 * Versi biasa ditawarkan sekali per sesi (bisa "Nanti"); versi wajib menutup
 * layar sampai update dipasang. Info terakhir disimpan supaya tetap berlaku offline.
 */
const UPDATE_KEY = 'optima-update';

Alpine.store('update', {
    latest: null,
    open: false,
    status: 'idle', // idle | downloading | installing | error
    received: 0,
    total: 0,
    error: '',
    get installed() {
        return Number(bridge.appInfo()?.versionCode || 0);
    },
    get installedName() {
        return bridge.appInfo()?.versionName || '';
    },
    get available() {
        return !!this.latest && this.installed > 0 && Number(this.latest.versionCode) > this.installed;
    },
    get mandatory() {
        return this.available && !!this.latest.mandatory;
    },
    get percent() {
        return this.total > 0 ? Math.min(100, Math.round((this.received / this.total) * 100)) : 0;
    },
    get sizeLabel() {
        const size = Number(this.latest?.size || 0);
        return size ? `${(size / 1048576).toFixed(1)} MB` : '';
    },
    async check() {
        if (!bridge.isApp) return;
        try {
            this.apply(JSON.parse(localStorage.getItem(UPDATE_KEY) || 'null'));
        } catch (e) {
            // abaikan data rusak
        }
        if (!navigator.onLine) return;
        try {
            const latest = await getJson('/m/app-version');
            localStorage.setItem(UPDATE_KEY, JSON.stringify(latest));
            this.apply(latest);
        } catch (e) {
            // server tidak terjangkau: pakai info terakhir
        }
    },
    apply(latest) {
        if (!latest || this.status === 'downloading') return;
        this.latest = latest;
        if (!this.available) {
            this.open = false;
            return;
        }
        const dismissed = sessionStorage.getItem(`${UPDATE_KEY}-later`) === String(latest.versionCode);
        if (this.mandatory || !dismissed) this.open = true;
    },
    later() {
        if (this.mandatory || this.status === 'downloading') return;
        sessionStorage.setItem(`${UPDATE_KEY}-later`, String(this.latest.versionCode));
        this.open = false;
    },
    async start() {
        if (!this.latest || this.status === 'downloading') return;
        if (!bridge.canSelfUpdate) {
            // Aplikasi versi lama: unduh lewat browser HP lalu buka file APK-nya.
            bridge.openExternal(this.latest.url);
            return;
        }
        this.status = 'downloading';
        this.error = '';
        this.received = 0;
        this.total = Number(this.latest.size || 0);
        try {
            await bridge.installUpdate({
                url: this.latest.url,
                versionCode: Number(this.latest.versionCode),
                versionName: this.latest.versionName,
                sha256: this.latest.sha256 || '',
                size: Number(this.latest.size || 0),
            });
            this.status = 'installing';
        } catch (e) {
            this.status = 'error';
            this.error = e.message || 'Gagal mengunduh update.';
        }
    },
});

bridge.on('update-progress', ({ received, total }) => {
    const store = Alpine.store('update');
    store.received = Number(received || 0);
    if (Number(total) > 0) store.total = Number(total);
});

// Kembali dari layar pasang Android tanpa memasang: tombol bisa ditekan lagi.
document.addEventListener('visibilitychange', () => {
    const store = Alpine.store('update');
    if (document.visibilityState === 'visible' && store.status === 'installing') store.status = 'idle';
});

/* ---------- Kerangka: menu bawah, tombol scan, kolom scan cadangan ---------- */

Alpine.data('mobileShell', () => ({
    fallbackOpen: false,
    fallbackHint: '',
    fallbackCode: '',
    init() {
        outbox.refreshCount();
        outbox.flush();
        Alpine.store('update').check();
        bridge.on('scanner-fallback', (options) => {
            this.fallbackHint = options.hint || 'Ketik atau tempel kode';
            this.fallbackCode = '';
            this.fallbackOpen = true;
            this.$nextTick(() => this.$refs.fallbackInput?.focus());
        });
        // Warna status bar aplikasi mengikuti tema halaman.
        const syncBars = () => {
            const dark = document.documentElement.classList.contains('dark');
            bridge.setSystemBars(dark ? '#121212' : '#f5f5f5', !dark);
        };
        syncBars();
        bridge.on('theme', () => {
            window.optimaTheme?.apply();
            syncBars();
        });
        new MutationObserver(syncBars).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        this.watchKeyboard();
    },
    // Keyboard HP aktif: sembunyikan menu & tombol bawah yang menempel, lalu geser kolom yang
    // sedang diketik ke tengah layar supaya tidak tertutup keyboard.
    watchKeyboard() {
        const editable = (el) => el && (el.isContentEditable || el.tagName === 'TEXTAREA'
            || (el.tagName === 'INPUT' && !el.readOnly && !['button', 'submit', 'checkbox', 'radio', 'file', 'range', 'color', 'hidden'].includes(el.type)));
        const height = () => window.visualViewport?.height || window.innerHeight;
        let base = height();
        const sync = () => {
            const focused = editable(document.activeElement);
            // Patokan tinggi layar tanpa keyboard (ikut berubah saat kamera atas dibuka/ditutup).
            if (!focused || height() > base) base = height();
            const open = focused && height() < base - 120;
            const was = document.body.classList.contains('kb-open');
            document.body.classList.toggle('kb-open', open);
            if (open) {
                const el = document.activeElement;
                requestAnimationFrame(() => el.scrollIntoView({ block: 'center', behavior: was ? 'smooth' : 'auto' }));
            }
        };
        (window.visualViewport || window).addEventListener('resize', sync);
        document.addEventListener('focusin', () => setTimeout(sync, 60));
        document.addEventListener('focusout', () => setTimeout(sync, 60));
    },
    scan() {
        openScanner();
    },
    submitFallback() {
        const code = this.fallbackCode.trim();
        if (!code) return;
        this.fallbackOpen = false;
        bridge.emit('scan', { code, format: 'manual' });
    },
}));

/* ---------- Beranda ---------- */

Alpine.data('mobileHome', () => ({
    init() {
        // Siapkan data barang & antrean QC di HP selagi online.
        catalog().catch(() => null);
    },
}));

/* ---------- Cek Stok: cari / scan SKU, lihat angka & rincian ---------- */

const fmtNum = (n) => (n === null || n === undefined ? '–' : Number(n).toLocaleString('id-ID'));

Alpine.data('stockApp', (config) => ({
    filters: config.filters || {},
    q: '',
    status: '',
    rows: [],
    totals: null,
    page: 1,
    hasMore: false,
    loading: false,
    loaded: false,
    detail: null,
    seq: 0,
    fmt: fmtNum,

    init() {
        useScan((code) => this.scanned(code), { hint: 'Scan SKU / barcode' });
        if (config.open) {
            this.q = config.open.sku;
            this.open(config.open);
        }
        this.search();
    },

    async scanned(raw) {
        const code = String(raw || '').trim();
        if (!code) return;
        // Kode yang dikenal langsung dibuka rinciannya; selain itu dipakai sebagai kata kunci.
        const hit = await resolveCode(code).catch(() => null);
        if (hit?.type === 'variant') {
            bridge.feedback('ok');
            this.q = hit.item.sku;
            await this.search();
            return this.open({ id: hit.item.id, sku: hit.item.sku });
        }
        if (hit?.type === 'location') {
            bridge.feedback('warn');
            return toast('Ini kode rak. Pakai menu Cek Stok Rak untuk melihat isi rak.', 'warn');
        }
        this.q = code;
        this.search();
    },

    setStatus(key) {
        this.status = key;
        this.search();
    },

    url(page) {
        const p = new URLSearchParams({ page });
        if (this.q.trim()) p.set('q', this.q.trim());
        if (this.status) p.set('status', this.status);
        return `/m/stock/search?${p}`;
    },

    async search() {
        const seq = ++this.seq;
        this.loading = true;
        try {
            const data = await getJson(this.url(1));
            if (seq !== this.seq) return;
            this.rows = data.rows;
            this.totals = data.totals;
            this.page = 1;
            this.hasMore = data.has_more;
            this.loaded = true;
        } catch (e) {
            if (seq === this.seq) toast(e.message, 'bad');
        } finally {
            if (seq === this.seq) this.loading = false;
        }
    },

    async more() {
        if (this.loading) return;
        this.loading = true;
        try {
            const data = await getJson(this.url(this.page + 1));
            this.rows.push(...data.rows);
            this.page += 1;
            this.hasMore = data.has_more;
        } catch (e) {
            toast(e.message, 'bad');
        } finally {
            this.loading = false;
        }
    },

    async open(row) {
        this.detail = { loading: true, variant: row };
        try {
            const data = await getJson(`/m/stock/${row.id}`);
            if (this.detail) this.detail = { loading: false, ...data };
        } catch (e) {
            this.detail = null;
            toast(e.message, 'bad');
        }
    },
}));

/* ---------- Laporan: filter + daftar kartu per halaman ---------- */

Alpine.data('reportApp', (config) => ({
    filters: config.filters || [],
    params: {},
    rows: [],
    summary: null,
    note: null,
    page: 1,
    hasMore: false,
    loading: false,
    loaded: false,
    seq: 0,
    today: new Date().toISOString().slice(0, 10),

    init() {
        this.filters.forEach((f) => {
            if (f.type === 'range') {
                this.params[f.from] = f.default_from;
                this.params[f.to] = f.default_to;
            } else if (f.default !== undefined) {
                this.params[f.name] = f.default;
            } else {
                this.params[f.name] = '';
            }
        });
        const search = this.filters.find((f) => f.type === 'search');
        if (search) {
            useScan(async (code) => {
                const hit = await resolveCode(code).catch(() => null);
                this.params[search.name] = hit?.type === 'variant' ? hit.item.sku : String(code).trim();
                this.reload();
            }, { hint: 'Scan SKU untuk mencari' });
        }
        this.reload();
    },

    url(page) {
        const p = new URLSearchParams({ page });
        Object.entries(this.params).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined) p.set(k, v);
        });
        return `${config.url}?${p}`;
    },

    async reload() {
        const seq = ++this.seq;
        this.loading = true;
        try {
            const data = await getJson(this.url(1));
            if (seq !== this.seq) return;
            this.rows = data.rows.map((r) => ({ ...r, open: false }));
            this.summary = data.summary;
            this.note = data.note;
            this.page = 1;
            this.hasMore = data.has_more;
            this.loaded = true;
        } catch (e) {
            if (seq === this.seq) toast(e.message, 'bad');
        } finally {
            if (seq === this.seq) this.loading = false;
        }
    },

    async more() {
        if (this.loading) return;
        this.loading = true;
        try {
            const data = await getJson(this.url(this.page + 1));
            this.rows.push(...data.rows.map((r) => ({ ...r, open: false })));
            this.page += 1;
            this.hasMore = data.has_more;
        } catch (e) {
            toast(e.message, 'bad');
        } finally {
            this.loading = false;
        }
    },
}));

/* ---------- Rapikan Gudang: tugas pindah dari posisi stok nyata, pindah lokasi scan, saran lokasi tetap, Cek Rak ---------- */

Alpine.data('tidyApp', (config) => ({
    reasons: config.reasons || {},
    areas: config.areas || {},
    tab: 'tasks',
    params: { search: '', reason: '', from: config.defaults.from, to: config.defaults.to },
    rows: [],
    summary: null,
    page: 1,
    hasMore: false,
    loading: false,
    loaded: false,
    showPeriod: false,
    seq: 0,
    slots: [],
    slotSearch: '',
    slotsPage: 1,
    slotsMore: false,
    slotsLoading: false,
    slotsLoaded: false,
    code: '',
    view: null,
    finding: false,
    recent: [],
    move: null,
    busy: false,
    pendingSlot: null,
    today: new Date().toISOString().slice(0, 10),
    fmt: fmtNum,

    init() {
        useScan((code) => this.onScan(code), { hint: 'Scan SKU atau kode rak' });
        catalog().catch(() => null);
        this.reload();
    },

    get period() {
        const d = (v) => (v ? v.split('-').reverse().join('/') : '');
        return `${d(this.params.from)} – ${d(this.params.to)}`;
    },

    /** Kemajuan hari ini: pindahan yang sudah tercatat dibanding semua yang masih harus dipindah. */
    get percent() {
        if (!this.summary) return 0;
        const done = this.summary.moved_today;
        const total = done + this.summary.total;
        return total ? Math.round((done / total) * 100) : 100;
    },

    toneOf(tone) {
        return { ok: 'ok', warn: 'warn', bad: 'bad', info: 'info', plain: 'plain', vio: 'vio' }[tone] || 'plain';
    },

    areaTone(area) {
        return this.areas[area]?.tone || 'plain';
    },

    toNote(to) {
        const parts = [];
        if (to.area_label) parts.push(to.area_label);
        if (to.empty) parts.push('kosong');
        return parts.length ? ` (${parts.join(', ')})` : '';
    },

    go(tab) {
        this.tab = tab;
        if (tab === 'slots' && !this.slotsLoaded) this.reloadSlots();
    },

    set(key, value) {
        this.params[key] = value;
        this.reload();
    },

    /* ---- Tugas ---- */

    url(page) {
        const p = new URLSearchParams({ page });
        Object.entries(this.params).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined) p.set(k, v);
        });
        return `${config.tasks}?${p}`;
    },

    async reload() {
        const seq = ++this.seq;
        this.loading = true;
        try {
            const data = await getJson(this.url(1));
            if (seq !== this.seq) return;
            this.rows = data.rows;
            this.summary = data.summary;
            this.page = 1;
            this.hasMore = data.has_more;
            this.loaded = true;
        } catch (e) {
            if (seq === this.seq) toast(e.message, 'bad');
        } finally {
            if (seq === this.seq) this.loading = false;
        }
    },

    async more() {
        if (this.loading) return;
        this.loading = true;
        try {
            const data = await getJson(this.url(this.page + 1));
            this.rows.push(...data.rows);
            this.page += 1;
            this.hasMore = data.has_more;
        } catch (e) {
            toast(e.message, 'bad');
        } finally {
            this.loading = false;
        }
    },

    openTask(t) {
        this.openMove(t.variant, t.from, t.to, t);
    },

    /* ---- Saran lokasi tetap ---- */

    slotsUrl(page) {
        const p = new URLSearchParams({ page, from: this.params.from, to: this.params.to });
        if (this.slotSearch) p.set('search', this.slotSearch);
        return `${config.suggestions}?${p}`;
    },

    async reloadSlots() {
        this.slotsLoading = true;
        try {
            const data = await getJson(this.slotsUrl(1));
            this.slots = data.rows.map((r) => ({ ...r, busy: false }));
            this.slotsPage = 1;
            this.slotsMore = data.has_more;
            this.slotsLoaded = true;
        } catch (e) {
            toast(e.message, 'bad');
        } finally {
            this.slotsLoading = false;
        }
    },

    async moreSlots() {
        if (this.slotsLoading) return;
        this.slotsLoading = true;
        try {
            const data = await getJson(this.slotsUrl(this.slotsPage + 1));
            this.slots.push(...data.rows.map((r) => ({ ...r, busy: false })));
            this.slotsPage += 1;
            this.slotsMore = data.has_more;
        } catch (e) {
            toast(e.message, 'bad');
        } finally {
            this.slotsLoading = false;
        }
    },

    /** Tetapkan bin jadi lokasi tetap utama SKU (stok tidak dipindah). */
    async fixSlot(s, bin) {
        if (s.busy || !bin) return;
        s.busy = true;
        try {
            const data = await postJson(config.fix, { product_variant_id: s.variant.id, location_id: bin.id });
            bridge.feedback('ok');
            toast(data.message, 'ok', 2600);
            this.slots = this.slots.filter((x) => x.variant.id !== s.variant.id);
            if (data.summary) this.summary = data.summary;
        } catch (e) {
            s.busy = false;
            bridge.feedback('error');
            toast(e.message, 'bad', 4500);
        }
    },

    /** Scan rak lain untuk SKU di daftar saran: scan berikutnya yang berupa rak jadi lokasi tetapnya. */
    pickSlotBin(s) {
        this.pendingSlot = s;
        toast(`Scan rak untuk lokasi tetap ${s.variant.sku}.`, 'info', 2600);
        openScanner({ hint: `Scan rak untuk ${s.variant.sku}` });
    },

    /** Dari Cek Rak: rak ini jadi lokasi tetap SKU yang ada di dalamnya. */
    async fixHere(it) {
        if (it.busy || !this.view || this.view.type !== 'location') return;
        it.busy = true;
        try {
            const data = await postJson(config.fix, { product_variant_id: it.variant.id, location_id: this.view.location.id });
            bridge.feedback('ok');
            toast(data.message, 'ok', 2600);
            if (data.summary) this.summary = data.summary;
            await this.openCode(this.view.location.code, { silent: true });
        } catch (e) {
            it.busy = false;
            bridge.feedback('error');
            toast(e.message, 'bad', 4500);
        }
    },

    /* ---- Scan ---- */

    async onScan(code) {
        code = String(code || '').trim();
        if (!code) return;
        // Sheet pindah terbuka: scan berikutnya adalah rak tujuan.
        if (this.move) return this.setTo(code);
        if (this.pendingSlot) {
            const s = this.pendingSlot;
            this.pendingSlot = null;
            const hit = await this.lookupBin(code);
            if (!hit) return;
            return this.fixSlot(s, hit);
        }
        return this.openCode(code);
    },

    /** Rak gudang aktif dari kode (server, atau data di HP saat offline). */
    async lookupBin(code) {
        try {
            const data = await getJson(`${config.find}?code=${encodeURIComponent(code)}`);
            if (data.type !== 'location') {
                bridge.feedback('warn');
                toast(`${code} adalah SKU, bukan rak.`, 'warn');
                return null;
            }
            return data.location;
        } catch (e) {
            if (e instanceof ApiError) {
                bridge.feedback('error');
                toast(e.message, 'bad');
                return null;
            }
            const local = await resolveCode(code).catch(() => null);
            if (local?.type === 'location') return { id: local.item.id, code: local.item.code, area: null, area_label: null, active: true, empty: null, room: null };
            bridge.feedback('error');
            toast(`Rak "${code}" tidak dikenal (offline).`, 'bad');
            return null;
        }
    },

    async openCode(raw, { silent = false } = {}) {
        const code = String(raw || '').trim();
        this.code = '';
        if (!code) return;
        this.finding = true;
        try {
            const data = await getJson(`${config.find}?code=${encodeURIComponent(code)}`);
            this.show(data, code);
            if (!silent) bridge.feedback('ok');
        } catch (e) {
            if (e instanceof ApiError) {
                bridge.feedback('error');
                toast(e.message, 'bad');
            } else {
                await this.openOffline(code);
            }
        } finally {
            this.finding = false;
        }
    },

    /** Offline: tampilkan posisi stok dari data yang tersimpan di HP (tanpa kelas & saran). */
    async openOffline(code) {
        const hit = await resolveCode(code).catch(() => null);
        if (!hit || hit.type === 'bundle') {
            bridge.feedback('error');
            return toast(`Kode "${code}" tidak dikenal (offline).`, 'bad');
        }
        const data = await catalog();
        const bin = (id) => {
            const l = id === null ? null : data.locationById.get(id);
            return { id, code: l ? l.code : 'Tanpa bin', zone: null, area: null, area_label: null, active: true };
        };
        if (hit.type === 'variant') {
            const v = hit.item;
            const bins = data.stock.filter(([vid]) => vid === v.id).map(([, loc, qty]) => ({ ...bin(loc), qty, movable: qty, fixed: (v.bins || []).includes(loc) }));
            const fixed = (v.bins || []).map((id, i) => ({ ...bin(id), priority: i + 1, capacity: null, room: null }));
            this.show({
                type: 'variant',
                variant: { id: v.id, sku: v.sku, name: variantLabel(v), unit: v.unit, class: null, class_label: null, class_tone: 'plain', target: null, target_label: null, on_hand: bins.reduce((a, b) => a + b.qty, 0) },
                bins, fixed,
                home: fixed.length ? { ...fixed[0], set_fixed: false } : null,
                tasks: [],
            }, code);
        } else {
            const l = hit.item;
            const items = data.stock.filter(([, loc]) => loc === l.id).map(([vid, , qty]) => {
                const v = data.variants.get(vid);
                return { variant: { id: vid, sku: v?.sku || `#${vid}`, name: v ? variantLabel(v) : '', unit: v?.unit, class_label: null, class_tone: 'plain' }, qty, movable: qty, fixed: (v?.bins || []).includes(l.id), has_fixed: (v?.bins || []).length > 0, task: null };
            });
            this.show({ type: 'location', location: { ...bin(l.id), total_qty: items.reduce((a, b) => a + b.qty, 0), skus: items.length, max_qty: null }, items, expected: [], issues: 0 }, code);
        }
        toast('Offline: posisi stok dari data tersimpan di HP, tanpa kelas & saran.', 'warn', 3600);
        bridge.feedback('ok');
    },

    show(data, code) {
        this.view = data;
        this.tab = 'scan';
        const entry = data.type === 'location'
            ? { code: data.location.code, type: 'location', name: `${data.location.skus} SKU · ${fmtNum(data.location.total_qty)} pcs` }
            : { code: data.variant.sku, type: 'variant', name: data.variant.name };
        this.recent = [entry, ...this.recent.filter((r) => r.code !== entry.code)].slice(0, 12);
    },

    taskFor(bin) {
        return this.view?.tasks?.find((t) => (t.from.id ?? null) === (bin.id ?? null)) || null;
    },

    /* ---- Pindah ---- */

    /**
     * Buka sheet pindah. from/to: baris bin {id, code, ...}; to boleh null (scan rak tujuan).
     * fromOptions: bin asal lain yang bisa dipilih (dipakai "Tarik ke sini").
     */
    openMove(variant, from, to, task = null, fromOptions = []) {
        const movable = Number(from.movable ?? from.qty ?? 0);
        if (movable <= 0) return toast('Stok di bin ini sedang dialokasikan untuk pesanan, tidak bisa dipindah.', 'warn');
        const qty = task?.qty && task.qty <= movable ? task.qty : movable;
        this.move = {
            variant,
            from: { ...from, movable },
            fromOptions,
            to: to ? { ...to } : null,
            toHint: task?.to_hint || null,
            toCode: '',
            qty,
            setFixed: to ? !!(task?.set_fixed ?? (!to.fixed && !!to.area)) : false,
            reason: task?.reason || null,
            task,
            note: '',
        };
    },

    pickFrom(o) {
        this.move.from = { ...o, movable: Number(o.movable ?? o.qty ?? 0) };
        this.move.qty = Math.min(this.move.qty, this.move.from.movable) || this.move.from.movable;
    },

    /** Cek Rak: tarik stok SKU yang seharusnya di rak ini dari bin lain. */
    pullHere(e) {
        const options = e.bins.filter((b) => b.movable > 0).sort((a, b) => b.movable - a.movable);
        if (!options.length || !this.view) return;
        const to = { ...this.view.location, fixed: true };
        this.openMove(e.variant, options[0], to, null, options);
        this.move.setFixed = false;
    },

    async setTo(raw) {
        const code = String(raw || '').trim();
        if (!this.move || !code) return;
        this.move.toCode = '';
        const bin = await this.lookupBin(code);
        if (!bin) return;
        if ((bin.id ?? null) === (this.move.from.id ?? null)) {
            bridge.feedback('warn');
            return toast('Rak tujuan sama dengan rak asal.', 'warn');
        }
        this.move.to = bin;
        if (!bin.fixed && this.move.setFixed === false && !this.move.task) this.move.setFixed = !!bin.area;
        bridge.feedback('ok');
    },

    async submitMove() {
        const m = this.move;
        if (!m || !m.to || this.busy) return;
        this.busy = true;
        const body = {
            product_variant_id: m.variant.id,
            from_location_id: m.from.id ?? null,
            to_location_id: m.to.id,
            qty: m.qty,
            set_fixed: !!m.setFixed,
            reason: m.reason,
            note: m.note || null,
            from: this.params.from,
            to: this.params.to,
        };
        try {
            const result = await outbox.send({ url: config.move, body, label: `Pindah ${m.qty} ${m.variant.sku} → ${m.to.code}`, kind: 'tidy' });
            bridge.feedback('ok');
            this.move = null;
            this.rows = this.rows.filter((t) => !(t.variant.id === m.variant.id && (t.from.id ?? null) === (m.from.id ?? null)));
            if (result.queued) {
                toast('Disimpan di HP, dipindahkan di sistem saat online.', 'warn', 4000);
                if (this.view) this.view = null;
                return;
            }
            toast(result.data.message, 'ok', 3200);
            if (result.data.summary) this.summary = result.data.summary;
            if (this.view?.type === 'variant' && this.view.variant.id === m.variant.id) {
                this.view = { type: 'variant', variant: result.data.variant, bins: result.data.bins, fixed: result.data.fixed, home: result.data.home, tasks: result.data.tasks };
            } else if (this.view?.type === 'location') {
                await this.openCode(this.view.location.code, { silent: true });
            }
            this.slots = this.slots.filter((s) => s.variant.id !== m.variant.id);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 6000);
        } finally {
            this.busy = false;
        }
    },
}));

/* ---------- Set Lokasi SKU: scan SKU, scan rak, rak jadi lokasi tetap ---------- */

Alpine.data('skuLocationApp', (config) => ({
    maxBins: config.maxBins || 10,
    code: '',
    detail: null,
    choice: null,
    capacityBin: null,
    capacityValue: '',
    recent: [],
    loading: false,
    busy: false,
    fmt: fmtNum,

    init() {
        useScan((code) => this.scan(code), { hint: 'Scan SKU barang' });
    },

    areaTone(area) {
        return { fast: 'ok', slow: 'warn', dead: '' }[area] ?? '';
    },

    /** Stok ada di bin yang bukan lokasi tetap (hanya info, stok tidak dipindah dari sini). */
    get misplaced() {
        return !!this.detail && this.detail.fixed.length > 0 && this.detail.stock.some((s) => !s.fixed);
    },

    /** Server yang menebak: SKU -> buka barang, rak -> set lokasi (bila SKU sudah terbuka). */
    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code || this.busy) return;
        this.loading = true;
        try {
            const data = await getJson(`${config.find}?code=${encodeURIComponent(code)}`);
            if (data.type === 'location') {
                if (!this.detail) {
                    bridge.feedback('warn');
                    return toast(`${data.location.code} adalah rak. Scan SKU barangnya dulu.`, 'warn');
                }
                return this.pickBin(data.location);
            }
            this.show(data);
            bridge.feedback('ok');
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad');
        } finally {
            this.loading = false;
        }
    },

    openSku(sku) {
        return this.scan(sku);
    },

    show(data) {
        this.detail = { variant: data.variant, fixed: data.fixed, stock: data.stock };
    },

    /** Rak discan: SKU tanpa lokasi tetap langsung diset; selain itu pilih ganti utama / tambah cadangan. */
    async pickBin(location) {
        if (!location.active) {
            bridge.feedback('error');
            return toast(`Rak ${location.code} nonaktif.`, 'bad');
        }
        const fixed = this.detail.fixed;
        if (!fixed.length) return this.post('add', { location_id: location.id });
        if (fixed[0].id === location.id) {
            bridge.feedback('ok');
            return toast(`${location.code} sudah jadi lokasi utama ${this.detail.variant.sku}.`, 'ok');
        }
        this.choice = location;
    },

    async post(action, body = {}) {
        if (this.busy || !this.detail) return;
        this.busy = true;
        try {
            const data = await postJson(`${config.update}/${this.detail.variant.id}`, { action, ...body });
            this.show(data);
            this.remember(data);
            bridge.feedback('ok');
            toast(data.message, 'ok', 2600);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 4500);
        } finally {
            this.busy = false;
        }
    },

    async clearAll() {
        if (!this.detail?.fixed.length) return;
        if (!window.confirm(`Hapus semua lokasi tetap ${this.detail.variant.sku} di gudang ini?`)) return;
        await this.post('clear');
    },

    editCapacity(bin) {
        this.capacityBin = bin;
        this.capacityValue = bin.capacity ?? '';
    },

    async saveCapacity() {
        const bin = this.capacityBin;
        this.capacityBin = null;
        const value = String(this.capacityValue).trim();
        await this.post('capacity', { location_id: bin.id, capacity: value === '' ? null : Math.max(1, parseInt(value, 10) || 1) });
    },

    remember(data) {
        this.recent = [
            { id: data.variant.id, sku: data.variant.sku, name: data.variant.name, codes: data.fixed.map((b) => b.code) },
            ...this.recent.filter((r) => r.id !== data.variant.id),
        ].slice(0, 20);
    },

    reset() {
        this.detail = null;
        this.choice = null;
        this.capacityBin = null;
        this.code = '';
    },
}));

/* ---------- Kelola Lokasi: zona -> rak -> bin gudang aktif ---------- */

Alpine.data('locationsApp', (config) => ({
    zoneTypes: config.zoneTypes,
    areas: config.areas,
    binTypes: config.binTypes,
    can: config.can,
    level: 'zones',
    zones: [],
    racks: [],
    bins: [],
    zone: null,
    rack: null,
    search: '',
    sheet: null,
    form: {},
    loading: false,
    loaded: false,
    busy: false,
    fmt: fmtNum,

    init() {
        useScan((code) => this.scan(code), { hint: 'Scan label rak / bin' });
        this.goZones();
    },

    get searchHint() {
        return { zones: 'Cari zona, atau scan / ketik kode bin', racks: 'Cari rak di zona ini', bins: 'Cari bin di rak ini' }[this.level];
    },

    match(text) {
        const q = this.search.trim().toLowerCase();
        return !q || String(text || '').toLowerCase().includes(q);
    },

    get filteredZones() {
        return this.zones.filter((z) => this.match(`${z.code} ${z.name} ${z.type_label} ${z.area_label || ''}`));
    },

    get filteredRacks() {
        return this.racks.filter((r) => this.match(`${r.code} ${r.name || ''}`));
    },

    get filteredBins() {
        return this.bins.filter((b) => this.match(b.code));
    },

    /** Bin dikelompokkan per level supaya rak bertingkat mudah dibaca. */
    levelsOf(bins) {
        const groups = new Map();
        for (const b of bins) {
            const key = b.level ?? 0;
            if (!groups.has(key)) groups.set(key, { key, label: b.level ? `Level ${b.level}` : 'Tanpa level', bins: [] });
            groups.get(key).bins.push(b);
        }
        return [...groups.values()];
    },

    areaTone(area) {
        return { fast: 'ok', slow: 'warn', dead: '' }[area] ?? '';
    },

    /** Pratinjau kode bin yang akan dibuat: RAK-LEVEL-POSISI. */
    get generatePreview() {
        const code = String(this.form.code || this.rack?.code || 'RAK').toUpperCase();
        const levels = Math.max(1, parseInt(this.form.levels ?? this.rack?.levels, 10) || 1);
        const positions = Math.max(1, parseInt(this.form.positions, 10) || 1);
        const pad = (n) => String(n).padStart(2, '0');
        const first = `${code}-${pad(1)}-${pad(1)}`;
        const last = `${code}-${pad(levels)}-${pad(positions)}`;
        return `${levels * positions} bin: <span class="mono">${first}</span> … <span class="mono">${last}</span>`;
    },

    /* ----- navigasi ----- */

    async load(url, apply) {
        this.loading = true;
        this.loaded = false;
        try {
            apply(await getJson(url));
            this.loaded = true;
        } catch (e) {
            toast(e.message, 'bad');
        } finally {
            this.loading = false;
        }
    },

    goZones() {
        this.level = 'zones';
        this.zone = null;
        this.rack = null;
        this.search = '';
        return this.load(config.urls.zones, (d) => (this.zones = d.zones));
    },

    goRacks(zone, keepSearch = false) {
        this.level = 'racks';
        this.zone = zone;
        this.rack = null;
        if (!keepSearch) this.search = '';
        return this.load(`${config.urls.racks}?zone=${zone.id}`, (d) => {
            this.zone = d.zone;
            this.racks = d.racks;
        });
    },

    goBins(rack, keepSearch = false) {
        this.level = 'bins';
        this.rack = rack;
        if (!keepSearch) this.search = '';
        return this.load(`${config.urls.bins}?rack=${rack.id}`, (d) => {
            this.zone = d.zone;
            this.rack = d.rack;
            this.bins = d.bins;
        });
    },

    /** Scan / ketik kode: lompat ke rak dan sorot bin-nya. Kalau bukan kode lokasi, jadi kata kunci cari. */
    async scan(raw) {
        const code = String(raw || this.search).trim();
        if (!code) return;
        try {
            const d = await getJson(`${config.urls.find}?code=${encodeURIComponent(code)}`);
            bridge.feedback('ok');
            if (d.type === 'zone') return this.goRacks({ id: d.zone_id, code });
            if (d.type === 'rack') return this.goBins({ id: d.rack_id, code });
            this.search = code.toUpperCase();
            await this.goBins({ id: d.rack_id, code: '' }, true);
            const bin = this.bins.find((b) => b.id === d.bin_id);
            if (bin && this.can.edit) this.editBin(bin);
        } catch (e) {
            if (e.status !== 404) return toast(e.message, 'bad');
            if (raw) {
                bridge.feedback('warn');
                toast(e.message, 'warn');
            }
        }
    },

    /* ----- form ----- */

    add() {
        if (this.level === 'zones') return this.newZone();
        if (this.level === 'racks') return this.newRack();
        return this.newBin();
    },

    close() {
        this.sheet = null;
        this.form = {};
    },

    newZone() {
        this.form = { id: null, code: '', name: '', type: 'storage', moving_area: '', is_active: true, description: '' };
        this.sheet = 'zone';
    },

    editZone(z) {
        this.form = { id: z.id, code: z.code, name: z.name, type: z.type, moving_area: z.moving_area || '', is_active: z.is_active, description: z.description || '' };
        this.sheet = 'zone';
    },

    newRack() {
        const n = this.racks.length + 1;
        const suggested = `${this.zone?.code || ''}${String(n).padStart(2, '0')}`;
        this.form = { id: null, code: suggested, name: '', levels: 4, is_active: true, description: '', generate: true, positions: 4 };
        this.sheet = 'rack';
    },

    editRack(r) {
        this.form = { id: r.id, code: r.code, name: r.name || '', levels: r.levels, is_active: r.is_active, description: r.description || '' };
        this.sheet = 'rack';
    },

    openGenerate() {
        this.form = { positions: 4 };
        this.sheet = 'generate';
    },

    newBin() {
        const last = this.bins[this.bins.length - 1];
        const level = last?.level || 1;
        const position = (last?.level ? this.bins.filter((b) => b.level === level).length : 0) + 1;
        this.form = { id: null, level, position, code: '', type: 'bin', max_qty: '', max_weight_kg: '', is_active: true, codeTouched: false };
        this.suggestBinCode();
        this.sheet = 'bin';
    },

    editBin(b) {
        this.form = { id: b.id, level: b.level ?? '', position: b.position ?? '', code: b.code, type: b.type, max_qty: b.max_qty ?? '', max_weight_kg: b.max_weight_kg ?? '', is_active: b.is_active, qty: b.qty, skus: b.skus, codeTouched: true };
        this.sheet = 'bin';
    },

    suggestBinCode() {
        if (this.form.codeTouched || !this.rack) return;
        const pad = (n) => String(n).padStart(2, '0');
        const level = parseInt(this.form.level, 10);
        const position = parseInt(this.form.position, 10);
        this.form.code = level && position ? `${this.rack.code}-${pad(level)}-${pad(position)}` : '';
    },

    /* ----- simpan ----- */

    async send(url, body, after) {
        if (this.busy) return;
        this.busy = true;
        try {
            const d = await postJson(url, body);
            bridge.feedback('ok');
            toast(d.message, 'ok', 2600);
            this.close();
            await after(d);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 4500);
        } finally {
            this.busy = false;
        }
    },

    numOrNull(v) {
        return v === '' || v === null || v === undefined ? null : Number(v);
    },

    saveZone() {
        const f = this.form;
        const body = { code: f.code, name: f.name, type: f.type, moving_area: f.moving_area || null, is_active: !!f.is_active, description: f.description || null };
        const url = f.id ? `${config.urls.base}/zones/${f.id}` : `${config.urls.base}/zones`;
        return this.send(url, body, () => (this.level === 'zones' ? this.goZones() : this.goRacks(this.zone)));
    },

    removeZone() {
        const f = this.form;
        if (!window.confirm(`Hapus zona ${f.code} · ${f.name}?`)) return;
        return this.send(`${config.urls.base}/zones/${f.id}/delete`, {}, () => this.goZones());
    },

    saveRack() {
        const f = this.form;
        const body = { zone_id: this.zone.id, code: f.code, name: f.name || null, levels: Number(f.levels), is_active: !!f.is_active, description: f.description || null };
        if (!f.id && f.generate) body.positions = Number(f.positions) || 1;
        const url = f.id ? `${config.urls.base}/racks/${f.id}` : `${config.urls.base}/racks`;
        return this.send(url, body, (d) => (this.level === 'bins' ? this.goBins(d.rack) : this.goRacks(this.zone)));
    },

    removeRack() {
        const f = this.form;
        if (!window.confirm(`Hapus rak ${f.code}?`)) return;
        return this.send(`${config.urls.base}/racks/${f.id}/delete`, {}, () => this.goRacks(this.zone));
    },

    generate() {
        return this.send(`${config.urls.base}/racks/${this.rack.id}/generate`, { positions: Number(this.form.positions) || 1 }, () => this.goBins(this.rack));
    },

    saveBin() {
        const f = this.form;
        const body = {
            rack_id: this.rack.id, code: f.code, level: this.numOrNull(f.level), position: this.numOrNull(f.position), type: f.type,
            max_qty: this.numOrNull(f.max_qty), max_weight_kg: this.numOrNull(f.max_weight_kg), is_active: !!f.is_active,
        };
        const url = f.id ? `${config.urls.base}/bins/${f.id}` : `${config.urls.base}/bins`;
        return this.send(url, body, () => this.goBins(this.rack, true));
    },

    removeBin() {
        const f = this.form;
        if (!window.confirm(`Hapus bin ${f.code}?`)) return;
        return this.send(`${config.urls.base}/bins/${f.id}/delete`, {}, () => this.goBins(this.rack, true));
    },
}));

/* ---------- QC Kemas: resi dulu, lalu SKU ---------- */

/*
 * Ambil Barang: pilih pesanan Dikonfirmasi (satu atau gelombang), baris ambil urut
 * jalur gudang (zona → rak → level → posisi). Scan bin lalu scan barang opsional;
 * scan bin lain yang berstok mengganti bin baris itu, supaya stok per bin tetap benar.
 */
Alpine.data('pickApp', (config) => ({
    step: 'queue',
    code: '',
    queue: [],
    selected: [],
    orders: [],
    lines: [],
    bins: {},
    picked: {},
    currentBin: null,
    alert: null,
    results: [],
    loadingQueue: false,
    loadingLines: false,
    busy: false,
    camera: false,
    maxWave: config.maxWave || 30,

    async init() {
        useScan((code) => (this.step === 'queue' ? this.findOrder(code) : this.onScan(code)), { hint: 'Scan resi atau no. pesanan' });
        bridge.on('scanner', ({ open }) => (this.camera = open));
        window.addEventListener('pagehide', () => this.closeCamera());
        this.refreshQueue();
    },

    async refreshQueue() {
        if (!navigator.onLine) {
            this.alert = { kind: 'warn', title: 'Sedang offline', text: 'Ambil Barang butuh koneksi untuk mengecek stok bin.' };
            return;
        }
        this.loadingQueue = true;
        try {
            const data = await getJson(config.queue);
            this.queue = data.orders;
            this.selected = this.selected.filter((id) => this.queue.some((o) => o.id === id && !o.blocked));
            this.alert = null;
        } catch (e) {
            this.alert = { kind: 'bad', title: 'Antrean tidak bisa dimuat', text: e.message };
        } finally {
            this.loadingQueue = false;
        }
    },

    isSelected(id) {
        return this.selected.includes(id);
    },

    toggle(order) {
        if (order.blocked) {
            bridge.feedback('warn');
            this.alert = { kind: 'warn', title: order.number, text: order.blocked + '.' };
            return;
        }
        if (this.isSelected(order.id)) {
            this.selected = this.selected.filter((id) => id !== order.id);
        } else if (this.selected.length >= this.maxWave) {
            toast(`Maksimal ${this.maxWave} pesanan dalam satu gelombang.`, 'warn');
        } else {
            this.selected.push(order.id);
        }
    },

    selectAll() {
        this.selected = this.selected.length ? [] : this.queue.filter((o) => !o.blocked).slice(0, this.maxWave).map((o) => o.id);
    },

    /** Scan resi / no. pesanan di langkah 1: pilih pesanan itu (dan langsung mulai bila belum ada pilihan lain). */
    findOrder(raw) {
        const code = String(raw || this.code).trim();
        if (!code) return;
        this.code = '';
        const key = norm(code);
        const order = this.queue.find((o) => [o.tracking, o.number, o.external].some((v) => v && norm(v) === key));
        if (!order) {
            bridge.feedback('error');
            this.alert = { kind: 'bad', title: 'Tidak ada di antrean', text: `"${code}" bukan pesanan Dikonfirmasi di gudang ini. Muat ulang bila pesanannya baru.` };
            return;
        }
        if (order.blocked) return this.toggle(order);
        bridge.feedback('ok');
        this.alert = null;
        if (!this.selected.length) {
            this.selected = [order.id];
            this.start();
        } else if (!this.isSelected(order.id)) {
            this.toggle(order);
        }
    },

    async start() {
        if (!this.selected.length || this.loadingLines) return;
        this.loadingLines = true;
        try {
            const query = this.selected.map((id) => `orders[]=${id}`).join('&');
            const data = await getJson(`${config.lines}?${query}`);
            this.orders = data.orders;
            this.bins = data.bins || {};
            this.lines = data.lines.map((l) => ({ ...l, changed: false }));
            this.picked = {};
            this.currentBin = null;
            this.alert = null;
            this.results = [];
            this.step = 'lines';
            scanOptions = { mode: 'top', continuous: true, hint: 'Scan bin, lalu scan barang' };
        } catch (e) {
            bridge.feedback('error');
            this.alert = { kind: 'bad', title: 'Belum bisa diambil', text: e.message };
        } finally {
            this.loadingLines = false;
        }
    },

    /* ---------- Langkah 2 ---------- */

    get groups() {
        const groups = [];
        this.lines.forEach((l) => {
            const key = l.rack_code ? `${l.zone_code || ''}|${l.rack_code}` : '~';
            let group = groups.find((g) => g.key === key);
            if (!group) {
                group = {
                    key,
                    title: l.rack_code ? `${l.zone_code ? 'Zona ' + l.zone_code + ' · ' : ''}Rak ${l.rack_code}` : 'Tanpa bin',
                    sub: l.rack_code ? (l.rack_name || l.zone_name || '') : 'stok belum ditaruh di bin',
                    lines: [],
                };
                groups.push(group);
            }
            group.lines.push(l);
        });
        return groups;
    },

    isDone(line) {
        return (this.picked[line.key] || 0) >= line.qty;
    },

    get doneCount() {
        return this.lines.filter((l) => this.isDone(l)).length;
    },

    get complete() {
        return this.lines.length > 0 && this.doneCount === this.lines.length;
    },

    get percent() {
        return this.lines.length ? Math.round((this.doneCount / this.lines.length) * 100) : 0;
    },

    get nextLine() {
        return this.lines.find((l) => !this.isDone(l)) || null;
    },

    isNext(line) {
        return this.nextLine?.key === line.key;
    },

    toggleLine(line) {
        this.picked[line.key] = this.isDone(line) ? 0 : line.qty;
        bridge.feedback(this.isDone(line) ? 'ok' : 'warn');
        this.alert = null;
    },

    openCamera() {
        if (this.camera) return this.closeCamera();
        openScanner({ mode: 'top', continuous: true, hint: 'Scan bin, lalu scan barang' });
        if (bridge.isApp) this.camera = true;
    },

    closeCamera() {
        if (this.camera) bridge.closeScanner();
        this.camera = false;
    },

    binHint() {
        const pending = this.lines.filter((l) => !this.isDone(l) && l.location_id === this.currentBin?.id);
        return pending.length ? `${pending.length} baris diambil dari bin ini. Scan barangnya.` : 'Tidak ada baris usulan di bin ini. Scan barang untuk mengganti bin barisnya.';
    },

    /** Kode bin dikenal dari baris ambil atau bin lain yang berstok. */
    binFor(key) {
        const line = this.lines.find((l) => l.code && norm(l.code) === key);
        if (line) return { id: line.location_id, code: line.code };
        for (const list of Object.values(this.bins)) {
            const bin = list.find((b) => norm(b.code) === key);
            if (bin) return { id: bin.id, code: bin.code };
        }
        return null;
    },

    linesFor(key) {
        return this.lines.filter((l) => norm(l.sku) === key || (l.barcode && norm(l.barcode) === key) || (l.aliases || []).some((a) => norm(a) === key));
    },

    /** Qty baris lain (varian sama) yang sudah ditetapkan ke bin ini dalam gelombang ini. */
    assigned(variantId, binId, except) {
        return this.lines.filter((l) => l.variant_id === variantId && l.location_id === binId && l.key !== except).reduce((s, l) => s + l.qty, 0);
    },

    onScan(raw) {
        const code = String(raw || this.code).trim();
        if (!code) return;
        this.code = '';
        const key = norm(code);

        const bin = this.binFor(key);
        if (bin) {
            this.currentBin = bin;
            this.alert = null;
            bridge.feedback('ok');
            return;
        }

        const matches = this.linesFor(key);
        if (!matches.length) {
            return this.reject('Kode tidak dikenal', code, 'Bukan bin dan bukan barang di daftar ambil ini.');
        }
        const pending = matches.filter((l) => !this.isDone(l));
        if (!pending.length) {
            return this.reject('Sudah lengkap', code, `Semua ${matches[0].sku} di daftar ini sudah ditandai diambil.`);
        }

        let line = this.currentBin ? pending.find((l) => l.location_id === this.currentBin.id) : pending[0];

        if (!line && this.currentBin) {
            // Barang discan dari bin yang bukan usulan: ganti bin baris itu bila stoknya ada di sana.
            line = pending[0];
            const option = (this.bins[line.variant_id] || []).find((b) => b.id === this.currentBin.id);
            if (!option) {
                return this.reject('Stok tidak tercatat di bin ini', code, `${line.sku} tidak punya stok di ${this.currentBin.code}. Ambil dari ${line.code || 'bin usulan'} atau cek stoknya dulu.`);
            }
            if (this.assigned(line.variant_id, option.id, line.key) + line.qty > option.free) {
                return this.reject('Stok bin tidak cukup', code, `${this.currentBin.code} hanya punya ${option.free} ${line.sku} yang bebas.`);
            }
            line.location_id = option.id;
            line.code = option.code;
            line.active = option.active;
            line.changed = true;
            toast(`Bin ${line.sku} diganti ke ${option.code}.`, 'info');
        }

        this.picked[line.key] = Math.min(line.qty, (this.picked[line.key] || 0) + 1);
        this.alert = null;
        bridge.feedback('ok');
    },

    reject(title, code, text) {
        bridge.feedback('error');
        this.alert = { kind: 'bad', title, text: `${code}: ${text}` };
    },

    /* ---------- Selesai ---------- */

    picksFor(order) {
        const rows = {};
        this.lines.filter((l) => l.order_id === order.id).forEach((l) => {
            const k = `${l.item_id}:${l.location_id || 0}`;
            rows[k] ||= { item_id: l.item_id, warehouse_location_id: l.location_id, qty: 0 };
            rows[k].qty += l.qty;
        });
        return Object.values(rows);
    },

    async finish() {
        if (this.busy || !this.lines.length) return;
        if (!this.complete && !window.confirm(`${this.lines.length - this.doneCount} baris belum ditandai. Anggap sudah diambil dari bin usulan dan selesaikan?`)) return;
        this.busy = true;
        this.closeCamera();
        const results = [];
        for (const order of this.orders) {
            try {
                const data = await postJson(order.store_url, { picks: this.picksFor(order), scanned_bins: this.lines.filter((l) => l.changed).length });
                results.push({ order, ok: true, message: data.message });
            } catch (e) {
                results.push({ order, ok: false, message: e.message });
            }
        }
        this.busy = false;
        this.results = results;
        this.step = 'done';
        bridge.feedback(results.every((r) => r.ok) ? 'ok' : 'warn');
    },

    retryFailed() {
        const failed = this.results.filter((r) => !r.ok).map((r) => r.order.id);
        this.orders = this.orders.filter((o) => failed.includes(o.id));
        this.lines = this.lines.filter((l) => failed.includes(l.order_id));
        this.step = 'lines';
    },

    cancel() {
        if (this.doneCount && !window.confirm('Batalkan? Tanda ambil di layar ini hilang, stok tidak berubah.')) return;
        this.closeCamera();
        this.reset();
    },

    reset() {
        this.step = 'queue';
        this.orders = [];
        this.lines = [];
        this.picked = {};
        this.currentBin = null;
        this.alert = null;
        this.selected = [];
        scanOptions = { hint: 'Scan resi atau no. pesanan' };
        this.refreshQueue();
    },
}));

Alpine.data('qcApp', ({ canManual = false, canSubstitute = false } = {}) => ({
    step: 'find',
    code: '',
    queue: [],
    order: null,
    scanned: {},
    // Bagian hitungan yang berasal dari tombol + / − (tanpa scan): dikirim terpisah & dicatat server.
    manual: {},
    manualReason: '',
    canManual,
    canSubstitute,
    sub: null,
    alert: null,
    last: null,
    photo: null,
    photoUrl: null,
    busy: false,
    loadingQueue: false,
    camera: false,
    resiByCamera: false,

    async init() {
        useScan((code) => {
            if (this.sub) return this.subScanned(code);
            return this.step === 'find' ? this.find(code) : this.scanItem(code);
        }, { hint: 'Scan resi atau no. pesanan' });
        bridge.on('scanner', ({ open }) => (this.camera = open));
        // Pindah halaman saat kamera barang masih terbuka: tutup dulu.
        window.addEventListener('pagehide', () => this.closeCamera());
        this.queue = (await kvGet(`qc-queue-${warehouseId()}`).catch(() => null))?.orders || [];
        this.refreshQueue();
    },

    async refreshQueue() {
        if (!navigator.onLine) return;
        this.loadingQueue = true;
        try {
            const data = await getJson('/m/qc/queue');
            this.queue = data.orders;
            await kvSet(`qc-queue-${warehouseId()}`, data);
        } catch (e) {
            // tetap pakai antrean tersimpan
        } finally {
            this.loadingQueue = false;
        }
    },

    // Resi: sekali scan, kamera penuh. Barang: kamera tetap terbuka di atas sampai semua cocok.
    openCamera() {
        if (this.step === 'find') {
            this.resiByCamera = true;
            openScanner({ mode: 'full', continuous: false, hint: 'Scan resi atau no. pesanan' });
            return;
        }
        if (this.camera) {
            this.closeCamera();
            return;
        }
        this.openItemCamera();
    },

    openItemCamera() {
        if (this.complete) return;
        openScanner({ mode: 'top', continuous: true, hint: 'Scan SKU / barcode barang' });
        if (bridge.isApp) this.camera = true;
    },

    closeCamera() {
        if (this.camera) bridge.closeScanner();
        this.camera = false;
    },

    async find(raw) {
        const viaCamera = this.resiByCamera && !!raw;
        this.resiByCamera = false;
        const code = String(raw || this.code).trim();
        if (!code) return;
        this.code = '';
        const key = norm(code);
        let order = this.queue.find((o) => [o.tracking, o.number, o.external].some((v) => norm(v) === key));

        if (!order) {
            const local = await resolveCode(code).catch(() => null);
            if (local && local.type !== 'location') {
                bridge.feedback('error');
                this.alert = { kind: 'bad', title: 'Scan resi dulu', text: 'Ini barcode barang. Mulai QC dengan scan resi atau no. pesanan, baru scan barangnya.' };
                return;
            }
            if (navigator.onLine) {
                try {
                    order = (await getJson(`/m/qc/find?code=${encodeURIComponent(code)}`)).order;
                } catch (e) {
                    bridge.feedback('error');
                    this.alert = { kind: 'bad', title: 'Pesanan tidak bisa di-QC', text: e.message };
                    return;
                }
            } else {
                bridge.feedback('error');
                this.alert = { kind: 'bad', title: 'Tidak ada di antrean offline', text: `"${code}" belum tersimpan di HP. Coba lagi saat online.` };
                return;
            }
        }

        bridge.feedback('ok');
        this.order = order;
        // SKU tanpa scan QC (hadiah, kemasan) langsung dianggap cocok.
        this.scanned = Object.fromEntries(order.lines.map((l) => [l.variant_id, l.exempt ? l.qty : 0]));
        this.manual = {};
        this.manualReason = '';
        this.sub = null;
        this.alert = null;
        this.last = null;
        this.photo = null;
        this.photoUrl = null;
        this.step = 'items';
        scanOptions = { mode: 'top', continuous: true, hint: 'Scan SKU / barcode barang' };
        // Resi discan pakai kamera: langsung lanjut kamera barang tanpa tekan tombol lagi.
        if (viaCamera) this.$nextTick(() => this.openItemCamera());
    },

    lineFor(code) {
        const key = norm(code);
        return this.order.lines.find((l) => norm(l.sku) === key || (l.barcode && norm(l.barcode) === key) || (l.aliases || []).some((a) => norm(a) === key));
    },

    get held() {
        return !!this.order?.hold;
    },

    async hold() {
        if (!this.order || this.busy) return;
        const reason = window.prompt('Alasan tahan QC (cth. barang rusak, stok kurang):');
        if (!reason || !reason.trim()) return;
        this.busy = true;
        try {
            const result = await postJson(this.order.hold_url, { reason: reason.trim() });
            this.closeCamera();
            this.queue = this.queue.map((o) => (o.id === result.order.id ? result.order : o));
            toast(result.message, 'ok');
            this.reset();
        } catch (e) {
            bridge.feedback('error');
            this.alert = { kind: 'bad', title: 'Gagal menahan QC', text: e.message };
        } finally {
            this.busy = false;
        }
    },

    async release() {
        if (!this.order || this.busy) return;
        this.busy = true;
        try {
            const result = await postJson(this.order.release_url, {});
            this.order = result.order;
            this.queue = this.queue.map((o) => (o.id === result.order.id ? result.order : o));
            this.alert = null;
            toast(result.message, 'ok');
        } catch (e) {
            bridge.feedback('error');
            this.alert = { kind: 'bad', title: 'Gagal melepas tahanan', text: e.message };
        } finally {
            this.busy = false;
        }
    },

    scanItem(raw) {
        const code = String(raw || this.code).trim();
        if (!code) return;
        this.code = '';
        const key = norm(code);

        if ([this.order.tracking, this.order.number, this.order.external].some((v) => norm(v) === key)) {
            bridge.feedback('warn');
            this.alert = { kind: 'warn', title: 'Resi sudah discan', text: 'Sekarang scan barang satu per satu.' };
            return;
        }

        if (this.held) return this.reject('QC ditahan', code, 'Lepas tahan dulu sebelum scan barang.');

        const bundle = this.order.bundles?.[key];
        if (bundle) {
            const lineOf = (id) => this.order.lines.find((l) => String(l.variant_id) === String(id));
            const contents = Object.entries(bundle).filter(([id]) => !lineOf(id)?.exempt);
            const over = contents.some(([id, qty]) => (this.scanned[id] || 0) + qty > (lineOf(id)?.qty || 0));
            if (over) return this.reject('Paket ini sudah lengkap discan', code);
            contents.forEach(([id, qty]) => (this.scanned[id] = (this.scanned[id] || 0) + qty));
            return this.accept(code, 'Isi paket ditambahkan');
        }

        const line = this.lineFor(code);
        if (!line) {
            // Kode yang tidak dikenali sama sekali dicatat di "Barcode Tidak Dikenali" (server mengecek ulang).
            resolveCode(code).then((local) => {
                if (!local && navigator.onLine) postJson('/scan-misses', { code, context: 'qc', sales_order_id: this.order?.id, warehouse_id: this.order?.warehouse_id }).catch(() => null);
            }).catch(() => null);
            return this.reject(`Barang salah: ${code}`, code, 'Tidak ada di pesanan ini. Keluarkan dari paket.');
        }
        if (line.exempt) return this.accept(code, `${line.sku} tanpa scan QC, sudah terhitung`);
        if ((this.scanned[line.variant_id] || 0) >= line.qty) return this.reject(`${line.sku} sudah cukup`, code, `Pesanan hanya ${line.qty}. Jangan masukkan lagi.`);

        this.scanned[line.variant_id] = (this.scanned[line.variant_id] || 0) + 1;
        this.accept(code, line.name);
    },

    accept(code, text) {
        this.alert = null;
        this.last = { code, text };
        bridge.feedback(this.complete ? 'ok' : 'scan');
        if (this.complete) {
            this.closeCamera();
            toast('Semua barang cocok. Foto paket lalu selesaikan.', 'ok');
        }
    },

    reject(title, code, text = '') {
        bridge.feedback('error');
        this.alert = { kind: 'bad', title, text };
    },

    // Tombol + / −: hanya pemilik izin hitung manual. Tiap + dihitung sebagai "tanpa scan";
    // − mengurangi bagian manual dulu supaya hasil scan asli tidak ikut terhapus.
    adjust(line, delta) {
        if (!this.canManual || line.exempt) return;
        const current = this.scanned[line.variant_id] || 0;
        const next = Math.max(0, Math.min(line.qty, current + delta));
        if (next === current) return;
        const manual = this.manual[line.variant_id] || 0;
        this.manual[line.variant_id] = delta > 0 ? manual + 1 : Math.max(0, Math.min(manual - 1, next));
        this.scanned[line.variant_id] = next;
        if (this.complete) this.closeCamera();
    },

    get manualTotal() {
        return Object.values(this.manual).reduce((sum, qty) => sum + (qty || 0), 0);
    },

    get canFinish() {
        return this.complete && !this.held && !this.busy && (this.manualTotal === 0 || this.manualReason.trim() !== '');
    },

    /* ----- Ganti SKU (substitusi) ----- */
    openSubstitute(line) {
        if (!this.canSubstitute || this.held) return;
        this.closeCamera();
        this.sub = { line, toCode: '', qty: line.qty, reason: '', error: null };
    },

    closeSubstitute() {
        this.sub = null;
    },

    subScanned(code) {
        if (!this.sub) return;
        this.sub.toCode = String(code || '').trim();
        bridge.feedback('scan');
    },

    async substitute() {
        if (!this.sub || this.busy) return;
        if (!navigator.onLine) {
            this.sub.error = 'Ganti SKU butuh koneksi internet.';
            return;
        }
        const { line, toCode, qty, reason } = this.sub;
        this.busy = true;
        this.sub.error = null;
        try {
            const result = await postJson(this.order.substitute_url, { from_variant_id: line.variant_id, to_code: toCode.trim(), qty, reason: reason.trim() });
            const before = { ...this.scanned };
            const manualBefore = { ...this.manual };
            this.order = result.order;
            this.queue = this.queue.map((o) => (o.id === result.order.id ? result.order : o));
            // Hasil scan barang lain dipertahankan; barang asal dipotong ke jumlah barunya, pengganti mulai dari 0.
            this.scanned = Object.fromEntries(result.order.lines.map((l) => [l.variant_id, l.exempt ? l.qty : Math.min(l.qty, before[l.variant_id] || 0)]));
            this.manual = Object.fromEntries(result.order.lines.filter((l) => manualBefore[l.variant_id]).map((l) => [l.variant_id, Math.min(this.scanned[l.variant_id], manualBefore[l.variant_id])]));
            this.sub = null;
            this.alert = null;
            bridge.feedback('ok');
            toast(result.message, 'ok', 4000);
        } catch (e) {
            bridge.feedback('error');
            this.sub.error = e.message;
        } finally {
            this.busy = false;
        }
    },

    get done() {
        return this.order ? this.order.lines.reduce((sum, l) => sum + Math.min(this.scanned[l.variant_id] || 0, l.qty), 0) : 0;
    },
    get total() {
        return this.order ? this.order.lines.reduce((sum, l) => sum + l.qty, 0) : 0;
    },
    get complete() {
        return this.order && this.order.lines.every((l) => (this.scanned[l.variant_id] || 0) === l.qty);
    },
    get percent() {
        return this.total ? Math.round((this.done / this.total) * 100) : 0;
    },

    async pickPhoto(event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;
        this.photo = await shrinkPhoto(file);
        this.photoUrl = URL.createObjectURL(this.photo);
    },

    removePhoto() {
        this.photo = null;
        this.photoUrl = null;
    },

    async finish() {
        if (!this.canFinish) return;
        this.busy = true;
        const order = this.order;
        const body = new FormData();
        Object.entries(this.scanned).forEach(([id, qty]) => body.append(`scanned[${id}]`, qty));
        Object.entries(this.manual).filter(([, qty]) => qty > 0).forEach(([id, qty]) => body.append(`manual[${id}]`, qty));
        if (this.manualTotal > 0) body.append('manual_reason', this.manualReason.trim());
        if (this.photo) body.append('photo', this.photo, 'paket.jpg');

        try {
            const result = await outbox.send({ url: order.store_url, body, label: `QC ${order.number}`, kind: 'qc' });
            this.queue = this.queue.filter((o) => o.id !== order.id);
            kvSet(`qc-queue-${warehouseId()}`, { orders: this.queue }).catch(() => null);

            if (result.queued) {
                toast(`QC ${order.number} disimpan di HP, dikirim saat online.`, 'warn', 4000);
            } else {
                toast(result.data.message, 'ok');
                if (result.data.label_url && printer.settings().autoQc && printer.settings().address) {
                    printer.printUrl(result.data.label_url).then(() => toast('Resi dicetak.', 'ok')).catch((e) => toast(e.message, 'bad', 5000));
                }
            }
            this.reset();
        } catch (e) {
            bridge.feedback('error');
            this.alert = { kind: 'bad', title: 'QC belum tersimpan', text: e.message };
        } finally {
            this.busy = false;
        }
    },

    reset() {
        this.closeCamera();
        this.resiByCamera = false;
        this.step = 'find';
        this.order = null;
        this.manual = {};
        this.manualReason = '';
        this.sub = null;
        this.alert = null;
        this.last = null;
        this.photo = null;
        this.photoUrl = null;
        scanOptions = { hint: 'Scan resi atau no. pesanan' };
    },
}));

/* ---------- Serah terima kurir: scan beruntun ---------- */

Alpine.data('handoverApp', () => ({
    code: '',
    results: [],
    camera: false,
    sent: 0,
    // Suara nama ekspedisi ("Shopee", "J N T Instan") setelah scan berhasil; pilihan disimpan di HP.
    canSpeak: bridge.canSpeak,
    voice: localStorage.getItem('handover-voice') !== 'off',

    toggleVoice() {
        this.voice = !this.voice;
        localStorage.setItem('handover-voice', this.voice ? 'on' : 'off');
        if (this.voice) bridge.speak('Suara nyala');
    },

    init() {
        useScan((code) => this.scan(code), { mode: 'top', continuous: true, hint: 'Scan resi paket' });
        bridge.on('scanner', ({ open }) => (this.camera = open));
    },

    toggleCamera() {
        this.camera ? bridge.closeScanner() : openScanner();
        if (!bridge.isApp) return;
        this.camera = !this.camera;
    },

    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        if (this.results.some((r) => norm(r.code) === norm(code) && r.status !== 'bad')) {
            bridge.feedback('warn');
            this.results.unshift({ id: Math.random(), code, status: 'warn', text: 'Sudah discan barusan', at: new Date() });
            return;
        }

        const row = { id: Math.random(), code, status: 'sending', text: 'Mengirim…', at: new Date() };
        this.results.unshift(row);
        try {
            const result = await outbox.send({ url: '/m/handover/scan', body: { code }, label: `Serah terima ${code}`, kind: 'handover' });
            const item = this.results.find((r) => r.id === row.id);
            if (result.queued) {
                Object.assign(item, { status: 'queued', text: 'Tersimpan di HP, dikirim saat online' });
                bridge.feedback('scan');
            } else {
                const o = result.data.order;
                Object.assign(item, { status: 'ok', text: `${o.customer} · ${o.courier}`, number: o.number });
                this.sent += 1;
                bridge.feedback('ok');
                if (this.voice) bridge.speak(result.data.speech);
            }
        } catch (e) {
            const item = this.results.find((r) => r.id === row.id);
            Object.assign(item, { status: 'bad', text: e.message });
            bridge.feedback('error');
        }
    },

    time(date) {
        const s = Math.round((Date.now() - date.getTime()) / 1000);
        return s < 5 ? 'baru saja' : s < 60 ? `${s} dtk` : `${Math.round(s / 60)} mnt`;
    },
}));

/* ---------- Tanda tangan kurir ---------- */

Alpine.data('signApp', (config) => ({
    name: config.receiver || '',
    drawn: false,
    busy: false,
    signed: !!config.signed,
    manifest: null,
    ctx: null,

    init() {
        const canvas = this.$refs.pad;
        const ratio = window.devicePixelRatio || 1;
        const resize = () => {
            canvas.width = canvas.offsetWidth * ratio;
            canvas.height = canvas.offsetHeight * ratio;
            this.ctx = canvas.getContext('2d');
            this.ctx.scale(ratio, ratio);
            this.ctx.lineWidth = 2.6;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#111';
        };
        resize();
        let drawing = false;
        const point = (e) => {
            const rect = canvas.getBoundingClientRect();
            return [e.clientX - rect.left, e.clientY - rect.top];
        };
        canvas.addEventListener('pointerdown', (e) => {
            drawing = true;
            canvas.setPointerCapture(e.pointerId);
            this.ctx.beginPath();
            this.ctx.moveTo(...point(e));
        });
        canvas.addEventListener('pointermove', (e) => {
            if (!drawing) return;
            this.ctx.lineTo(...point(e));
            this.ctx.stroke();
            this.drawn = true;
        });
        ['pointerup', 'pointercancel'].forEach((ev) => canvas.addEventListener(ev, () => (drawing = false)));
    },

    clear() {
        const canvas = this.$refs.pad;
        this.ctx.clearRect(0, 0, canvas.width, canvas.height);
        this.drawn = false;
    },

    /** Tanda tangan diekspor hitam di atas putih (aman untuk tema gelap & printer). */
    signatureData() {
        const src = this.$refs.pad;
        const out = document.createElement('canvas');
        out.width = src.width;
        out.height = src.height;
        const ctx = out.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, out.width, out.height);
        ctx.drawImage(src, 0, 0);
        return out;
    },

    async save() {
        if (!this.name.trim()) return toast('Isi nama kurir dulu.', 'warn');
        if (!this.drawn) return toast('Minta kurir tanda tangan dulu.', 'warn');
        this.busy = true;
        try {
            const sig = this.signatureData();
            const data = await request(config.signUrl, { method: 'POST', body: { receiver_name: this.name.trim(), signature: sig.toDataURL('image/png') } });
            this.manifest = data.manifest;
            this.signed = true;
            this.sigCanvas = sig;
            toast(data.message, 'ok');
            if (printer.settings().address) this.printManifest();
        } catch (e) {
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },

    async printManifest() {
        try {
            if (!this.manifest) this.manifest = (await getJson(config.manifestUrl)).manifest;
            let sig = this.sigCanvas || null;
            if (!sig && this.manifest.signature_url) {
                sig = await new Promise((resolve) => {
                    const img = new Image();
                    img.onload = () => resolve(img);
                    img.onerror = () => resolve(null);
                    img.src = this.manifest.signature_url;
                });
            }
            await printer.printCanvas(printer.manifestReceipt(this.manifest, sig));
            toast('Manifest dicetak.', 'ok');
        } catch (e) {
            toast(e.message, 'bad', 5000);
        }
    },
}));

/* ---------- Penerimaan barang (bin opsional) ---------- */

Alpine.data('receiptApp', (config) => ({
    data: null,
    // Label koli (berlaku untuk baris yang diubah jadi koli lewat tombol Koli): 'scan' = tiap koli punya QR dari supplier/sistem lama yang harus discan;
    // 'print' = Optima memberi kode & label setelah diterima; 'none' = koli hanya alat hitung.
    cartonLabel: config.cartonLabel || 'none',
    binRequired: !!config.binRequired,
    supplier: '',
    reference: '',
    notes: '',
    photo: null,
    photoUrl: null,
    lines: [],
    active: null,
    code: '',
    busy: false,
    result: null,
    confirmed: {},

    async init() {
        useScan((code) => this.scan(code), { hint: 'Scan barang atau kode rak' });
        try {
            this.data = await catalog();
        } catch (e) {
            toast(e.message, 'bad', 5000);
        }
    },

    get suppliers() {
        return this.data?.suppliers || [];
    },
    get locations() {
        return this.data ? Array.from(this.data.locationById.values()) : [];
    },

    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        if (this.result) return this.confirmPutaway(code);
        const hit = await resolveCode(code).catch(() => null);
        if (!hit) {
            // Gudang scan QR koli: kode yang bukan barang/rak dianggap label koli untuk baris aktif (baris jadi koli).
            if (this.cartonLabel === 'scan' && this.active !== null) return this.addCartonCode(code);
            bridge.feedback('error');
            return toast(this.cartonLabel === 'scan' ? `Kode "${code}" tidak dikenal. Scan barangnya dulu, lalu QR tiap kolinya.` : `Kode "${code}" tidak dikenal.`, 'bad', 4000);
        }
        if (hit.type === 'location') {
            if (this.active === null) {
                bridge.feedback('warn');
                return toast('Pilih barangnya dulu, lalu scan rak tujuannya.', 'warn');
            }
            this.lines[this.active].location_id = hit.item.id;
            bridge.feedback('ok');
            return toast(`${this.lines[this.active].sku} → ${hit.item.code}`, 'ok', 1800);
        }
        if (hit.type === 'bundle') {
            // Paket discan: isinya masuk sebagai pcs (lepas bila gudang bermode koli).
            hit.item.items.forEach((i) => this.add(this.data.variants.get(i.variant_id), i.qty, true));
        } else {
            this.add(hit.item, 1);
        }
        bridge.feedback('scan');
    },

    /** Tambah barang: baris pcs menambah pcs; baris yang sudah diubah jadi koli menambah 1 koli (atau pcs lepas bila loose). */
    add(variant, qty, loose = false) {
        if (!variant) return;
        const index = this.lines.findIndex((l) => l.variant_id === variant.id);
        if (index >= 0) {
            const line = this.lines[index];
            if (!line.koli) line.received += qty;
            else if (loose) line.loose += qty;
            else this.setCartons(line, line.cartons.length + qty);
            this.active = index;
            return;
        }
        const per = Number(variant.per) || 0;
        // Barang yang punya "Isi per Koli" di master langsung jadi baris koli (scan = 1 koli, isi per koli terisi);
        // barang tanpa isi per koli masuk sebagai pcs (chip Koli untuk mengubahnya).
        const koli = per > 0;
        const cartons = koli && !loose ? Array.from({ length: qty }, () => per) : [];
        this.lines.unshift({
            variant_id: variant.id,
            sku: variant.sku,
            name: variantLabel(variant),
            received: koli ? 0 : qty,
            damaged: 0,
            koli,
            per,
            cartons,
            // Mode scan: kode QR tiap koli, sejajar dengan cartons[j].
            codes: cartons.map(() => ''),
            loose: koli && loose ? qty : 0,
            open: false,
            // Lokasi tetap SKU jadi saran awal; boleh dikosongkan (stok masuk tanpa bin).
            location_id: variant.bins?.[0] ?? '',
        });
        this.active = 0;
    },

    /** Baris pcs ↔ koli. Ke koli: pcs dipecah jadi koli utuh (isi per koli) + pcs lepas; ke pcs: total koli jadi jumlah pcs. */
    toggleKoli(line) {
        if (line.koli) {
            line.received = this.lineTotal(line);
            line.koli = false;
            line.cartons = [];
            line.codes = [];
            line.loose = 0;
            line.open = false;
            return;
        }
        const per = Number(line.per) || 0;
        const pcs = Number(line.received) || 0;
        const n = per > 0 ? Math.floor(pcs / per) : 0;
        line.koli = true;
        line.cartons = Array.from({ length: n }, () => per);
        line.codes = Array.from({ length: n }, () => '');
        line.loose = pcs - n * per;
        line.received = 0;
    },

    /** Ubah jumlah koli: koli lama tetap isinya, koli baru memakai isi per koli. */
    setCartons(line, count) {
        const n = Math.max(0, Math.min(500, parseInt(count) || 0));
        const fill = Number(line.per) || line.cartons[line.cartons.length - 1] || 0;
        line.cartons = n <= line.cartons.length ? line.cartons.slice(0, n) : [...line.cartons, ...Array.from({ length: n - line.cartons.length }, () => fill)];
        line.codes = n <= line.codes.length ? line.codes.slice(0, n) : [...line.codes, ...Array.from({ length: n - line.codes.length }, () => '')];
    },

    /** Mode scan QR koli: isi kode pada koli pertama yang belum berkode, atau tambah koli baru. */
    addCartonCode(code) {
        const line = this.lines[this.active];
        if (!line.koli) this.toggleKoli(line);
        if (this.lines.some((l) => l.codes.includes(code))) {
            bridge.feedback('warn');
            return toast(`QR ${code} sudah discan.`, 'warn');
        }
        let j = line.codes.findIndex((c) => !c);
        if (j < 0) {
            this.setCartons(line, line.cartons.length + 1);
            j = line.cartons.length - 1;
        }
        line.codes[j] = code;
        bridge.feedback('ok');
        toast(`Koli ${j + 1} ${line.sku}: ${code}`, 'ok', 1800);
    },

    get missingCodes() {
        return this.cartonLabel !== 'scan' ? 0 : this.lines.reduce((s, l) => s + l.codes.filter((c) => !c).length, 0);
    },

    /** Isi per koli diubah: samakan semua koli yang belum diubah satu per satu (semua koli bernilai sama). */
    fillCartons(line) {
        const per = Math.max(0, Number(line.per) || 0);
        const uniform = line.cartons.every((q) => q === line.cartons[0]);
        if (uniform) line.cartons = line.cartons.map(() => per);
    },

    lineTotal(line) {
        if (!line.koli) return Number(line.received || 0);
        return line.cartons.reduce((s, q) => s + Number(q || 0), 0) + Number(line.loose || 0);
    },

    get totalCartons() {
        return this.lines.reduce((s, l) => s + (l.cartons?.length || 0), 0);
    },

    remove(index) {
        this.lines.splice(index, 1);
        this.active = null;
    },

    locationCode(id) {
        return id ? this.data?.locationById.get(Number(id))?.code : null;
    },

    get totalReceived() {
        return this.lines.reduce((s, l) => s + this.lineTotal(l), 0);
    },

    async pickPhoto(event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;
        this.photo = await shrinkPhoto(file);
        this.photoUrl = URL.createObjectURL(this.photo);
    },

    async submit(action) {
        if (!this.supplier) return toast('Pilih supplier dulu.', 'warn');
        if (!this.lines.length) return toast('Scan barang yang diterima dulu.', 'warn');
        if (this.binRequired && this.lines.some((l) => !l.location_id)) {
            bridge.feedback('warn');
            return toast('Gudang ini mewajibkan rak: scan kode rak untuk tiap barang.', 'warn', 4000);
        }
        if (this.missingCodes > 0) {
            bridge.feedback('warn');
            return toast(`${this.missingCodes} koli belum discan QR-nya. Pilih barangnya lalu scan QR tiap koli.`, 'warn', 4500);
        }
        this.busy = true;
        const body = new FormData();
        body.append('supplier_id', this.supplier);
        body.append('warehouse_id', warehouseId());
        body.append('supplier_reference', this.reference);
        body.append('notes', this.notes);
        body.append('action', action);
        if (this.photo) body.append('attachment', this.photo, 'surat-jalan.jpg');
        this.lines.forEach((l, i) => {
            body.append(`items[${i}][product_variant_id]`, l.variant_id);
            body.append(`items[${i}][qty_received]`, this.lineTotal(l));
            body.append(`items[${i}][qty_damaged]`, l.damaged || 0);
            body.append(`items[${i}][warehouse_location_id]`, l.location_id || '');
            if (l.koli) {
                // Rincian koli: server menghitung ulang total pcs dari isi tiap koli + pcs lepas.
                l.cartons.forEach((q, j) => body.append(`items[${i}][carton_qtys][${j}]`, Number(q) || 0));
                if (this.cartonLabel === 'scan') l.codes.forEach((c, j) => body.append(`items[${i}][carton_codes][${j}]`, c));
                body.append(`items[${i}][loose_qty]`, Number(l.loose) || 0);
            }
        });
        try {
            const result = await outbox.send({ url: '/m/receipts', body, label: `Penerimaan ${this.lines.length} barang`, kind: 'receipt' });
            if (result.queued) {
                toast('Penerimaan disimpan di HP, dikirim saat online.', 'warn', 4000);
                setTimeout(() => (window.location.href = config.indexUrl), 900);
                return;
            }
            toast(result.data.message, 'ok', 4000);
            this.result = result.data;
            scanOptions = { hint: 'Scan label rak untuk konfirmasi' };
            if (!result.data.putaway?.length && !result.data.cartons?.length) setTimeout(() => (window.location.href = config.indexUrl), 1800);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 6000);
        } finally {
            this.busy = false;
        }
    },

    /** Cetak label koli hasil penerimaan ke printer Bluetooth (satu label per koli). */
    async printCartons() {
        const list = this.result?.cartons || [];
        if (!list.length) return;
        if (!printer.settings().address) return toast('Pilih printer Bluetooth dulu di menu Cetak Label.', 'warn', 4000);
        this.busy = true;
        try {
            for (const c of list) await printer.printCanvas(printer.cartonLabel(c));
            toast(`${list.length} label koli dikirim ke printer.`, 'ok');
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },

    confirmPutaway(code) {
        const row = (this.result.putaway || []).find((p) => norm(p.location) === norm(code) && !this.confirmed[p.sku + p.location]);
        if (!row) {
            bridge.feedback('error');
            return toast(`Rak ${code} bukan tujuan barang mana pun di sini.`, 'bad');
        }
        this.confirmed[row.sku + row.location] = true;
        bridge.feedback('ok');
        toast(`${row.sku} disimpan di ${row.location}`, 'ok', 1800);
    },
}));

/* Halaman detail penerimaan: panduan putaway dengan scan rak. */
Alpine.data('putawayApp', (rows) => ({
    rows,
    confirmed: {},
    init() {
        useScan((code) => {
            const row = this.rows.find((p) => norm(p.location) === norm(code) && !this.confirmed[p.sku + p.location]);
            if (!row) {
                bridge.feedback('error');
                return toast(`Rak ${code} bukan tujuan barang di penerimaan ini.`, 'bad');
            }
            this.confirmed[row.sku + row.location] = true;
            bridge.feedback('ok');
        }, { hint: 'Scan label rak tujuan' });
    },
    get remaining() {
        return this.rows.filter((r) => !this.confirmed[r.sku + r.location]).length;
    },
}));

/* ---------- Putaway terpisah: scan koli / SKU lalu scan rak ---------- */
Alpine.data('putawayStageApp', (config) => ({
    data: config.data,
    racks: config.racks || [],
    code: '',
    target: null,
    qty: 1,
    rackId: '',
    busy: false,

    init() {
        useScan((code) => this.scan(code), { hint: 'Scan koli / barang, lalu rak' });
    },

    suggested() {
        if (!this.target) return null;
        return this.target.type === 'carton' ? this.target.carton.suggested : this.target.item.suggested?.code;
    },

    pick(target) {
        this.target = target;
        this.qty = target.type === 'item' ? target.item.loose_remaining : 1;
        this.rackId = '';
        scanOptions = { hint: 'Scan label rak tujuan' };
    },

    /** Belum ada target: cari koli / SKU. Sudah ada target: kode dianggap rak tujuan. */
    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        if (this.target) return this.put({ to_code: code });
        try {
            const hit = await getJson(`${config.find}?code=${encodeURIComponent(code)}`);
            if (hit.type === 'location') {
                bridge.feedback('warn');
                return toast(`${hit.location.code} adalah rak. Scan koli atau barangnya dulu.`, 'warn', 3500);
            }
            bridge.feedback('scan');
            this.pick(hit);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 4500);
        }
    },

    async put(dest) {
        if (!this.target || this.busy) return;
        const body = { ...dest, scanned: !!dest.to_code };
        if (this.target.type === 'carton') body.carton_id = this.target.carton.id;
        else {
            body.item_id = this.target.item.id;
            body.qty = Math.max(1, parseInt(this.qty) || 1);
        }
        await this.send(body);
    },

    /** Semua koli & pcs yang punya saran rak (bin tujuan / lokasi tetap SKU) ditaruh sekaligus tanpa scan. */
    async putAll() {
        if (this.busy) return;
        await this.send({ all: true });
    },

    async send(body) {
        this.busy = true;
        try {
            const { message, completed, ...data } = await postJson(config.store, body);
            this.data = data;
            this.target = null;
            this.rackId = '';
            bridge.feedback('ok');
            toast(message, 'ok', 3000);
            scanOptions = { hint: 'Scan koli / barang, lalu rak' };
            if (completed) setTimeout(() => (window.location.href = '/m/putaway'), 1500);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },
}));

/* ---------- Transfer Masuk: terima kiriman antar gudang dari HP ---------- */
Alpine.data('transferReceiveApp', (config) => ({
    receiving: config.locations.length > 0 || !!config.urls?.store,
    destination: config.destination,
    locations: config.locations,
    lines: config.items.map((item) => {
        // Gudang berlabel koli + SKU punya isi per koli: baris pcs langsung dirinci koli × isi + pcs lepas (seperti di web).
        const koli = config.destination.labels_cartons && !item.carton && item.per > 0;
        const n = koli ? Math.floor(item.qty / item.per) : 0;
        return {
            ...item,
            received: item.qty,
            koli,
            cartons: koli ? Array.from({ length: n }, () => item.per) : [],
            codes: koli ? Array.from({ length: n }, () => '') : [],
            loose: koli ? item.qty - n * item.per : 0,
            open: false,
            location_id: item.to_location_id ? String(item.to_location_id) : '',
        };
    }),
    active: null,
    code: '',
    busy: false,
    result: null,
    catalogData: null,

    async init() {
        if (!this.receiving) return;
        useScan((code) => this.scan(code), { hint: this.destination.stages_putaway ? 'Scan barang' : 'Scan barang, lalu rak' });
        try {
            this.catalogData = await catalog();
        } catch (e) {
            /* tanpa katalog: scan rak masih dicocokkan ke daftar rak transfer ini */
        }
    },

    get hint() {
        if (this.destination.stages_putaway) return `Cocokkan jumlah yang sampai. Stok masuk ke ${this.destination.area} dulu, lalu dinaikkan ke rak lewat Putaway.`;
        return this.destination.bin_required ? 'Cocokkan jumlah yang sampai. Gudang ini mewajibkan rak: ketuk baris lalu scan label rak.' : 'Cocokkan jumlah yang sampai; ketuk baris lalu scan label rak untuk menaruhnya.';
    },

    /** Scan: kode rak → rak baris aktif (atau semua baris tanpa rak); SKU/barcode → pilih barisnya; mode scan koli → QR koli baris aktif. */
    scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        const location = this.locations.find((l) => norm(l.code) === norm(code));
        if (location) {
            if (this.active !== null) {
                this.lines[this.active].location_id = String(location.id);
                bridge.feedback('ok');
                return toast(`${this.lines[this.active].sku} → ${location.code}`, 'ok', 1800);
            }
            const empty = this.lines.filter((l) => !l.location_id);
            if (!empty.length) {
                bridge.feedback('warn');
                return toast('Ketuk baris barangnya dulu, lalu scan rak.', 'warn');
            }
            empty.forEach((l) => (l.location_id = String(location.id)));
            bridge.feedback('ok');
            return toast(`${empty.length} baris tanpa rak → ${location.code}`, 'ok', 2200);
        }
        const hit = this.catalogData?.byCode.get(code.toLowerCase());
        const variantId = hit?.type === 'variant' ? hit.item.id : null;
        const index = this.lines.findIndex((l) => (variantId && l.variant_id === variantId) || norm(l.sku) === norm(code) || (l.carton && norm(l.carton) === norm(code)));
        if (index >= 0) {
            this.active = index;
            bridge.feedback('scan');
            return toast(`${this.lines[index].sku} dipilih. Scan rak tujuannya.`, 'ok', 1800);
        }
        if (this.destination.scans_cartons && this.active !== null) return this.addCartonCode(code);
        bridge.feedback('error');
        toast(`Kode "${code}" bukan barang di transfer ini maupun rak di gudang ini.`, 'bad', 4000);
    },

    allMatch() {
        this.lines.forEach((l) => {
            if (l.koli) {
                const n = l.per > 0 ? Math.floor(l.qty / l.per) : 0;
                l.cartons = Array.from({ length: n }, () => l.per);
                l.codes = Array.from({ length: n }, (_, j) => l.codes[j] ?? '');
                l.loose = l.qty - n * (l.per || 0);
            } else l.received = l.qty;
        });
        toast('Semua jumlah diterima disamakan dengan yang dikirim.', 'ok', 2000);
    },

    applyBinToAll(id) {
        if (!id) return;
        this.lines.forEach((l) => (l.location_id = String(id)));
        toast(`Semua baris → ${this.locationCode(id)}`, 'ok', 1800);
    },

    toggleKoli(line) {
        if (line.koli) {
            line.received = Math.min(line.qty, this.lineTotal(line));
            line.koli = false;
            line.cartons = [];
            line.codes = [];
            line.loose = 0;
            line.open = false;
            return;
        }
        const per = Number(line.per) || 0;
        const pcs = Number(line.received) || 0;
        const n = per > 0 ? Math.floor(pcs / per) : (pcs > 0 ? 1 : 0);
        line.koli = true;
        line.per = per > 0 ? per : pcs;
        line.cartons = Array.from({ length: n }, () => line.per);
        line.codes = Array.from({ length: n }, () => '');
        line.loose = per > 0 ? pcs - n * per : 0;
    },

    setCartons(line, count) {
        const n = Math.max(0, Math.min(200, parseInt(count) || 0));
        const fill = Number(line.per) || line.cartons[line.cartons.length - 1] || 0;
        line.cartons = n <= line.cartons.length ? line.cartons.slice(0, n) : [...line.cartons, ...Array.from({ length: n - line.cartons.length }, () => fill)];
        line.codes = n <= line.codes.length ? line.codes.slice(0, n) : [...line.codes, ...Array.from({ length: n - line.codes.length }, () => '')];
    },

    addCartonCode(code) {
        const line = this.lines[this.active];
        if (!line.koli) this.toggleKoli(line);
        if (this.lines.some((l) => l.codes.includes(code))) {
            bridge.feedback('warn');
            return toast(`QR ${code} sudah discan.`, 'warn');
        }
        let j = line.codes.findIndex((c) => !c);
        if (j < 0) {
            this.setCartons(line, line.cartons.length + 1);
            j = line.cartons.length - 1;
        }
        line.codes[j] = code;
        bridge.feedback('ok');
        toast(`Koli ${j + 1} ${line.sku}: ${code}`, 'ok', 1800);
    },

    fillCartons(line) {
        const per = Math.max(0, Number(line.per) || 0);
        if (line.cartons.every((q) => q === line.cartons[0])) line.cartons = line.cartons.map(() => per);
    },

    lineTotal(line) {
        if (!line.koli) return Number(line.received || 0);
        return line.cartons.reduce((s, q) => s + Number(q || 0), 0) + Number(line.loose || 0);
    },

    locationCode(id) {
        return id ? this.locations.find((l) => String(l.id) === String(id))?.code || this.catalogData?.locationById.get(Number(id))?.code : null;
    },

    get totalSent() {
        return this.lines.reduce((s, l) => s + Number(l.qty || 0), 0);
    },
    get totalReceived() {
        return this.lines.reduce((s, l) => s + this.lineTotal(l), 0);
    },

    async submit() {
        if (this.busy) return;
        const over = this.lines.find((l) => this.lineTotal(l) > l.qty);
        if (over) {
            bridge.feedback('warn');
            return toast(`${over.sku}: diterima ${this.lineTotal(over)} melebihi yang dikirim (${over.qty}).`, 'warn', 4000);
        }
        if (this.destination.bin_required && this.lines.some((l) => this.lineTotal(l) > 0 && !l.location_id)) {
            bridge.feedback('warn');
            return toast('Gudang ini mewajibkan rak: ketuk baris lalu scan / pilih rak untuk tiap barang.', 'warn', 4000);
        }
        this.busy = true;
        const items = {};
        this.lines.forEach((l) => {
            items[l.id] = l.koli
                ? { received_qty: this.lineTotal(l), to_location_id: l.location_id || null, carton_qtys: l.cartons.map((q) => Number(q) || 0), loose_qty: Number(l.loose) || 0, ...(this.destination.scans_cartons ? { carton_codes: l.codes } : {}) }
                : { received_qty: Number(l.received) || 0, to_location_id: l.location_id || null };
        });
        try {
            this.result = await postJson(config.urls.store, { items });
            bridge.feedback('ok');
            toast(this.result.message, 'ok', 4000);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 6000);
        } finally {
            this.busy = false;
        }
    },
}));

/* ---------- Koli berlabel QR ---------- */
Alpine.data('cartonsApp', (config) => ({
    code: '',
    detail: null,
    mode: null,
    takeQty: '',
    notes: '',
    loading: false,
    busy: false,

    init() {
        useScan((code) => this.scan(code), { hint: 'Scan QR koli' });
        // Dibuka dari halaman scan umum (/m/scan) dengan kode koli: langsung tampilkan.
        if (config.open) this.scan(config.open);
    },

    /** Scan: kode koli → buka detail; kode rak saat mode pindah → pindahkan koli ke rak itu. */
    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        if (this.detail && this.mode === 'move') return this.move(code);
        this.loading = true;
        try {
            const hit = await getJson(`${config.find}?code=${encodeURIComponent(code)}`);
            if (hit.type === 'location') {
                bridge.feedback('warn');
                return toast(`${hit.location.code} adalah rak. Scan QR koli dulu, lalu pilih Pindah rak.`, 'warn', 4000);
            }
            this.detail = hit;
            this.mode = null;
            bridge.feedback(hit.other_warehouse ? 'warn' : 'ok');
            scanOptions = { hint: 'Scan QR koli lain, atau rak saat memindah' };
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 4500);
        } finally {
            this.loading = false;
        }
    },

    async take() {
        const qty = parseInt(this.takeQty) || 0;
        if (qty < 1) return toast('Isi jumlah pcs yang diambil.', 'warn');
        if (qty > this.detail.carton.qty_current) return toast(`Isi koli hanya ${this.detail.carton.qty_current} pcs.`, 'warn');
        this.busy = true;
        try {
            const data = await postJson(`${config.base}/${this.detail.carton.id}/take`, { qty, notes: this.notes });
            this.apply(data);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },

    async move(code) {
        if (this.busy) return;
        this.busy = true;
        try {
            const data = await postJson(`${config.base}/${this.detail.carton.id}/move`, { to_code: code, notes: this.notes });
            this.apply(data);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },

    apply(data) {
        const { message, ...detail } = data;
        this.detail = { ...this.detail, ...detail };
        this.mode = null;
        this.notes = '';
        this.takeQty = '';
        bridge.feedback('ok');
        toast(message, 'ok', 3500);
    },

    close() {
        this.detail = null;
        this.mode = null;
        scanOptions = { hint: 'Scan QR koli' };
        if (config.open) history.replaceState(null, '', location.pathname);
    },
}));

/* ---------- Stock opname per rak ---------- */

Alpine.data('opnameApp', (config) => ({
    lines: [],
    scope: null,
    bin: null,
    blind: true,
    touched: {},
    busy: false,
    code: '',
    loaded: false,
    last: null,
    showAll: false,
    camera: false,

    async init() {
        useScan((code) => this.scan(code), { hint: 'Scan rak lalu barangnya' });
        bridge.on('scanner', ({ open }) => (this.camera = open));
        window.addEventListener('pagehide', () => this.closeCamera());
        bridge.on('outbox-sent', ({ item }) => item.url === config.saveUrl && this.sent(item));
        bridge.on('outbox', () => this.syncQueued());
        const stored = await kvGet(`opname-${config.id}`).catch(() => null);
        if (stored) {
            this.lines = stored.lines;
            this.scope = stored.scope || null;
            this.touched = stored.touched || {};
        }
        await this.syncQueued();
        if (navigator.onLine) await this.load();
        this.loaded = true;
        catalog().catch(() => null);
    },

    // Kiriman dari antrean offline sudah sampai: baris itu tidak lagi "di antrean".
    async sent(item) {
        const keys = new Set((item.json?.lines || []).map((l) => `${l.product_variant_id}:${l.warehouse_location_id ?? 'none'}`));
        this.lines.forEach((l) => keys.has(l.key) && (l.queued = false));
        this.persist();
        if (navigator.onLine) await this.load();
    },

    // Tanda "di antrean" hanya berlaku selama kirimannya masih menunggu di antrean HP.
    async syncQueued() {
        const items = await outbox.items().catch(() => []);
        const waiting = new Set();
        items.filter((i) => i.url === config.saveUrl && i.status !== 'failed')
            .forEach((i) => (i.json?.lines || []).forEach((l) => waiting.add(`${l.product_variant_id}:${l.warehouse_location_id ?? 'none'}`)));
        this.lines.forEach((l) => (l.queued = waiting.has(l.key)));
        this.persist();
    },

    // Muat lembar dari server; hitungan di HP yang belum terkirim tetap dipertahankan.
    async load() {
        try {
            const data = await getJson(config.linesUrl);
            const pending = Object.fromEntries(this.lines.filter((l) => l.dirty || l.queued).map((l) => [l.key, l]));
            this.lines = data.lines.map((l) => {
                const row = { ...l, key: `${l.variant_id}:${l.location_id ?? 'none'}` };
                const mine = pending[row.key];
                return mine ? { ...row, counted_qty: mine.counted_qty, dirty: !!mine.dirty, queued: !!mine.queued } : row;
            });
            // Baris yang sudah tidak ada di server dikirim sebagai barang baru (tanpa id lama).
            Object.values(pending).filter((p) => !this.lines.some((l) => l.key === p.key)).forEach((p) => this.lines.push({ ...p, id: null, found: true }));
            this.scope = { scope: data.scope, label: data.scope_label, unbinned: data.allow_unbinned, bins: data.allowed_location_ids };
            this.persist();
        } catch (e) {
            toast(e.message, 'bad');
        }
    },

    persist() {
        kvSet(`opname-${config.id}`, JSON.parse(JSON.stringify({ lines: this.lines, scope: this.scope, touched: this.touched }))).catch(() => null);
    },

    // Rak di luar cakupan lembar (zona lain / tanpa bin) ditolak saat discan, bukan saat dikirim.
    coversBin(id) {
        if (!this.scope) return true;
        if (id === null || id === undefined) return this.scope.unbinned !== false;
        return !Array.isArray(this.scope.bins) || this.scope.bins.includes(id);
    },

    get bins() {
        const map = new Map();
        this.lines.forEach((l) => {
            const k = l.location ?? 'Tanpa bin';
            const entry = map.get(k) || { code: k, id: l.location_id, total: 0, counted: 0 };
            entry.total += 1;
            if (l.counted_qty !== null && l.counted_qty !== undefined) entry.counted += 1;
            map.set(k, entry);
        });
        return Array.from(map.values());
    },

    get binLines() {
        if (!this.bin) return [];
        return this.lines.filter((l) => (l.location_id ?? null) === (this.bin.id ?? null));
    },

    get dirtyCount() {
        return this.lines.filter((l) => l.dirty).length;
    },

    get queuedCount() {
        return this.lines.filter((l) => l.queued && !l.dirty).length;
    },

    get online() {
        return navigator.onLine;
    },

    openBin(entry) {
        this.bin = { id: entry.id ?? null, code: entry.code };
        this.last = null;
        this.showAll = false;
    },

    // Setelah scan SKU, hanya barang itu yang tampil, supaya qty tidak masuk ke SKU lain.
    get focused() {
        return this.lastLine && !this.showAll;
    },

    leaveBin() {
        this.closeCamera();
        this.bin = null;
    },

    // Rak: sekali scan, kamera penuh. Barang: kamera di atas tetap terbuka, daftar tetap terlihat.
    openCamera() {
        if (!this.bin) return openScanner({ mode: 'full', continuous: false, hint: 'Scan kode rak' });
        if (this.camera) return this.closeCamera();
        openScanner({ mode: 'top', continuous: true, hint: 'Scan SKU / barcode barang' });
        if (bridge.isApp) this.camera = true;
    },

    closeCamera() {
        if (this.camera) bridge.closeScanner();
        this.camera = false;
    },

    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        const key = norm(code);

        // Cocokkan dulu ke lembar di HP: langsung tampil tanpa menunggu data barang dimuat.
        const line = this.lines.find((l) => l.location && norm(l.location) === key);
        if (line) return this.enterBin({ id: line.location_id, code: line.location });
        if (this.bin) {
            const local = this.binLines.find((l) => norm(l.sku) === key || (l.barcode && norm(l.barcode) === key));
            if (local) return this.count(local);
        }

        const hit = await resolveCode(code).catch(() => null);
        if (hit?.type === 'location') return this.enterBin(hit.item);
        if (!this.bin) {
            bridge.feedback('warn');
            return toast('Scan kode rak dulu, baru barangnya.', 'warn');
        }
        const variantId = hit?.type === 'variant' ? hit.item.id : null;
        let row = this.binLines.find((l) => (variantId && l.variant_id === variantId) || norm(l.sku) === key || (l.barcode && norm(l.barcode) === key));
        if (!row) {
            if (!variantId) {
                bridge.feedback('error');
                return toast(hit?.type === 'bundle' ? `"${code}" adalah SKU paket. Scan barang satuannya.` : `Barang "${code}" tidak dikenal.`, 'bad');
            }
            row = {
                id: null, variant_id: variantId, sku: hit.item.sku, barcode: hit.item.barcode, name: variantLabel(hit.item),
                location_id: this.bin.id, location: this.bin.id ? this.bin.code : null, system_qty: 0, counted_qty: null,
                key: `${variantId}:${this.bin.id ?? 'none'}`, found: true,
            };
            this.lines.push(row);
            row = this.lines[this.lines.length - 1];
            toast(`${row.sku} belum tercatat di rak ini, ditambahkan.`, 'warn');
        }
        this.count(row);
    },

    enterBin(loc) {
        if (!this.coversBin(loc.id ?? null)) {
            bridge.feedback('error');
            return toast(`Rak ${loc.code} di luar cakupan opname ini (${this.scope.label}).`, 'bad', 4000);
        }
        this.bin = { id: loc.id ?? null, code: loc.code };
        this.last = null;
        this.showAll = false;
        bridge.feedback('ok');
    },

    // Tiap scan +1, lalu tampilkan barangnya: kartu "terakhir discan" + baris disorot.
    count(row) {
        // Qty yang sedang diketik disimpan dulu ke barang sebelumnya, baru pindah ke barang baru.
        if (document.activeElement?.closest?.('.step')) document.activeElement.blur();
        // Barang ini sudah dihitung orang lain (ada hasil dari server, belum pernah disentuh di HP ini):
        // tanya dulu supaya scan pertama tidak diam-diam menambah hitungan mereka.
        let base = row.counted_qty ?? 0;
        if (base > 0 && !row.dirty && !this.touched[row.key]) {
            const restart = confirm(`${row.sku} sudah dihitung ${base} oleh petugas lain.\n\nOK = hitung ulang dari awal (mulai 1)\nBatal = tambahkan ke hitungan yang ada (${base + 1})`);
            if (restart) base = 0;
        }
        this.touched[row.key] = true;
        this.set(row, base + 1);
        this.last = row.key;
        this.showAll = false;
        bridge.feedback('scan');
        this.$nextTick(() => {
            const el = this.$root.querySelector(`[data-line="${CSS.escape(row.key)}"]`);
            if (!el) return;
            el.classList.remove('flash-ok');
            void el.offsetWidth;
            el.classList.add('flash-ok');
            el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        });
    },

    get lastLine() {
        return this.last ? this.binLines.find((l) => l.key === this.last) || null : null;
    },

    set(row, value) {
        // Kolom dikosongkan = belum dihitung (bukan 0); 0 berarti rak benar-benar kosong.
        const empty = value === '' || value === null || value === undefined;
        row.counted_qty = empty ? null : Math.max(0, Number.isFinite(+value) ? +value : 0);
        row.dirty = true;
        this.persist();
    },

    diff(row) {
        return row.counted_qty === null || row.counted_qty === undefined ? null : row.counted_qty - row.system_qty;
    },

    /**
     * Kelebihan hitung di bin yang saat posting diambil dari stok Tanpa bin SKU yang sama
     * (stok pindah ke bin, tidak dobel). Tidak berlaku bila baris Tanpa bin SKU itu ikut dihitung.
     */
    pulled(row) {
        const d = this.diff(row);
        if (d === null || d <= 0 || row.location_id === null || row.location_id === undefined) return 0;
        const unbinned = this.lines.find((l) => l.variant_id === row.variant_id && (l.location_id ?? null) === null);
        if (!unbinned || unbinned.counted_qty !== null && unbinned.counted_qty !== undefined) return 0;
        return Math.min(d, Math.max(0, unbinned.system_qty));
    },

    async save(action = 'save') {
        const dirty = this.lines.filter((l) => l.dirty);
        const post = action === 'post';
        if (!dirty.length && !post) return toast('Belum ada hitungan baru.', 'warn');
        // Posting mengubah stok dari saldo saat ini, jadi harus online; tidak boleh menunggu di antrean.
        if (post && !navigator.onLine) return toast('Posting butuh koneksi internet. Kirim hitungan dulu, posting nanti saat online.', 'warn', 4000);
        this.busy = true;
        const body = {
            action,
            lines: dirty.map((l) => ({ id: l.id, product_variant_id: l.variant_id, warehouse_location_id: l.location_id, counted_qty: l.counted_qty })),
        };
        try {
            const result = await outbox.send({ url: config.saveUrl, body, label: `Opname ${config.number} (${dirty.length} barang)`, kind: 'opname' });
            dirty.forEach((l) => {
                l.dirty = false;
                l.queued = result.queued;
            });
            this.persist();
            toast(result.queued ? 'Hitungan disimpan di HP, dikirim saat online.' : result.data.message, result.queued ? 'warn' : 'ok', 3500);
            if (!result.queued && result.data.posted) return (window.location.href = '/m/opname');
            this.leaveBin();
            // Ambil saldo sistem baris baru & hitungan petugas lain yang sudah masuk.
            if (!result.queued) await this.load();
        } catch (e) {
            toast(e.message, 'bad', 6000);
        } finally {
            this.busy = false;
        }
    },
}));

/* ---------- Cek stok rak -> penyesuaian menunggu approval ---------- */

Alpine.data('stockCheckApp', (config) => ({
    location: null,
    items: [],
    code: '',
    reason: '',
    notes: '',
    busy: false,
    loading: false,

    init() {
        useScan((code) => this.scan(code), { hint: 'Scan kode rak' });
        catalog().catch(() => null);
    },

    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        const hit = await resolveCode(code).catch(() => null);
        if (!this.location || hit?.type === 'location') return this.openBin(code, hit);

        const variant = hit?.type === 'variant' ? hit.item : null;
        let row = this.items.find((i) => (variant && i.variant_id === variant.id) || norm(i.sku) === norm(code) || (i.barcode && norm(i.barcode) === norm(code)));
        if (!row) {
            if (!variant) {
                bridge.feedback('error');
                return toast(`Barang "${code}" tidak dikenal.`, 'bad');
            }
            // Barang tidak tercatat di rak ini. Kalau stoknya tercatat Tanpa bin, kelebihan hitung
            // nanti dipindah dari sana (bukan ditambah), jadi tampilkan jumlahnya sebagai petunjuk.
            const unbinned = await this.unbinnedOf(variant.id);
            this.items.push({ variant_id: variant.id, sku: variant.sku, barcode: variant.barcode, name: variantLabel(variant), system_qty: 0, unbinned, counted: null, found: true });
            row = this.items[this.items.length - 1];
            if (unbinned > 0) toast(`${variant.sku} tercatat ${unbinned} di Tanpa bin; kelebihan di rak ini akan dipindah dari sana.`, 'info', 3600);
        }
        row.counted = (row.counted ?? 0) + 1;
        bridge.feedback('scan');
    },

    /** Stok Tanpa bin SKU ini menurut data di HP (0 bila tidak ada). */
    async unbinnedOf(variantId) {
        const data = await catalog().catch(() => null);
        if (!data) return 0;
        return data.stock.filter(([vid, loc, qty]) => vid === variantId && loc === null && qty > 0).reduce((a, [, , qty]) => a + qty, 0);
    },

    /** Bagian kelebihan hitung yang akan diambil dari stok Tanpa bin, bukan ditambah. */
    pulled(row) {
        const d = this.diff(row);
        return d === null || d <= 0 ? 0 : Math.min(d, row.unbinned || 0);
    },

    async openBin(code, hit) {
        this.loading = true;
        try {
            const data = await getJson(`/m/stock-check/bin?code=${encodeURIComponent(code)}`);
            this.location = data.location;
            this.items = data.items.map((i) => ({ ...i, counted: null }));
        } catch (e) {
            if (e instanceof ApiError || hit?.type !== 'location') {
                bridge.feedback('error');
                toast(e.message, 'bad');
                return;
            }
            // Offline: pakai stok yang tersimpan di HP.
            const data = await catalog();
            this.location = { id: hit.item.id, code: hit.item.code };
            this.items = data.stock.filter(([, loc]) => loc === hit.item.id).map(([vid, , qty]) => {
                const v = data.variants.get(vid);
                return { variant_id: vid, sku: v?.sku, barcode: v?.barcode, name: v ? variantLabel(v) : `#${vid}`, system_qty: qty, counted: null };
            });
            toast('Offline: stok sistem dari data tersimpan di HP.', 'warn');
        } finally {
            this.loading = false;
        }
        bridge.feedback('ok');
    },

    diff(row) {
        return row.counted === null ? null : row.counted - row.system_qty;
    },

    get changes() {
        return this.items.filter((i) => i.counted !== null && i.counted !== i.system_qty);
    },

    get counted() {
        return this.items.filter((i) => i.counted !== null).length;
    },

    get autoReason() {
        const d = this.changes.map((i) => this.diff(i));
        if (d.length && d.every((x) => x < 0)) return 'lost';
        if (d.length && d.every((x) => x > 0)) return 'found';
        return 'input_error';
    },

    async submit() {
        if (!this.changes.length) {
            toast('Semua cocok, tidak ada selisih. Rak berikutnya!', 'ok');
            return this.reset();
        }
        this.busy = true;
        const reason = this.reason || this.autoReason;
        const body = {
            reason,
            reference: `Cek rak ${this.location.code}`,
            notes: this.notes || (reason === 'other' ? 'Cek stok rak dari aplikasi' : ''),
            items: this.changes.map((i) => ({ product_variant_id: i.variant_id, warehouse_location_id: this.location.id, qty: this.diff(i) })),
        };
        try {
            const result = await outbox.send({ url: '/m/stock-check', body, label: `Cek rak ${this.location.code}`, kind: 'adjustment' });
            toast(result.queued ? 'Disimpan di HP, diajukan saat online.' : result.data.message, result.queued ? 'warn' : 'ok', 4000);
            this.reset();
        } catch (e) {
            toast(e.message, 'bad', 6000);
        } finally {
            this.busy = false;
        }
    },

    reset() {
        this.location = null;
        this.items = [];
        this.reason = '';
        this.notes = '';
    },
}));

/* ---------- Retur: layak jual / rusak + foto ---------- */

Alpine.data('returnApp', (config) => ({
    code: '',
    order: null,
    rows: [],
    notes: '',
    busy: false,
    loading: false,
    data: null,

    async init() {
        useScan((code) => (this.order ? toast('Selesaikan retur ini dulu, atau tekan Ganti.', 'warn') : this.lookup(code)), { hint: 'Scan resi retur' });
        this.data = await catalog().catch(() => null);
    },

    async lookup(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        if (!navigator.onLine) return toast('Cari pesanan retur butuh internet.', 'warn');
        this.loading = true;
        try {
            const data = await getJson(`/sales/returns/lookup?code=${encodeURIComponent(code)}`);
            const order = data.orders[0];
            this.order = { ...order, scanned: code };
            this.rows = order.items.filter((i) => i.remaining > 0).map((i) => ({
                ...i,
                condition: 'good',
                qty: i.remaining,
                reason: '',
                photo: null,
                photoUrl: null,
                location_id: this.data?.variants.get(i.product_variant_id)?.bins?.[0] ?? '',
            }));
            if (!this.rows.length) toast(`Semua barang ${order.number} sudah diretur sebelumnya.`, 'warn', 5000);
            bridge.feedback('ok');
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 5000);
        } finally {
            this.loading = false;
        }
    },

    locationCode(id) {
        return id ? this.data?.locationById.get(Number(id))?.code : null;
    },

    get locations() {
        return this.data ? Array.from(this.data.locationById.values()) : [];
    },

    async pickPhoto(row, event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;
        row.photo = await shrinkPhoto(file);
        row.photoUrl = URL.createObjectURL(row.photo);
    },

    get ready() {
        return this.rows.some((r) => r.qty > 0) && this.rows.every((r) => r.qty === 0 || r.condition === 'missing' || r.reason);
    },

    async submit(action) {
        if (!this.ready) return toast('Pilih alasan retur untuk tiap barang.', 'warn');
        this.busy = true;
        const body = new FormData();
        body.append('sales_order_id', this.order.id);
        body.append('warehouse_id', this.order.warehouse_id);
        body.append('tracking_number', this.order.scanned);
        body.append('notes', this.notes);
        body.append('action', action);
        this.rows.filter((r) => r.qty > 0).forEach((r, i) => {
            body.append(`items[${i}][sales_order_item_id]`, r.id);
            body.append(`items[${i}][qty_good]`, r.condition === 'good' ? r.qty : 0);
            body.append(`items[${i}][qty_damaged]`, r.condition === 'damaged' ? r.qty : 0);
            body.append(`items[${i}][qty_missing]`, r.condition === 'missing' ? r.qty : 0);
            body.append(`items[${i}][reason]`, r.condition === 'missing' ? 'missing' : r.reason);
            body.append(`items[${i}][warehouse_location_id]`, r.condition === 'good' ? r.location_id || '' : '');
            if (r.photo) body.append(`items[${i}][photo]`, r.photo, `retur-${i}.jpg`);
        });
        try {
            const result = await outbox.send({ url: '/m/returns', body, label: `Retur ${this.order.number}`, kind: 'return' });
            toast(result.queued ? 'Retur disimpan di HP, dikirim saat online.' : result.data.message, result.queued ? 'warn' : 'ok', 4500);
            setTimeout(() => window.location.reload(), 1200);
        } catch (e) {
            bridge.feedback('error');
            toast(e.message, 'bad', 6000);
        } finally {
            this.busy = false;
        }
    },
}));

/* ---------- Cetak label & printer ---------- */

Alpine.data('printApp', (config) => ({
    s: printer.settings(),
    printers: [],
    loadingPrinters: false,
    mode: config.canProducts ? 'product' : 'location',
    code: '',
    target: null,
    copies: 1,
    preview: null,
    busy: false,
    isApp: bridge.isApp,

    init() {
        useScan((code) => this.scan(code), { hint: 'Scan SKU atau kode rak' });
        catalog().catch(() => null);
        this.$watch('s', () => {
            printer.saveSettings(this.s);
            this.render();
        }, { deep: true });
    },

    async loadPrinters() {
        this.loadingPrinters = true;
        try {
            this.printers = await bridge.listPrinters();
            if (!this.printers.length) toast('Belum ada printer. Pasangkan (pairing) printer di pengaturan Bluetooth HP dulu.', 'warn', 6000);
        } catch (e) {
            toast(e.message, 'bad', 5000);
        } finally {
            this.loadingPrinters = false;
        }
    },

    choose(p) {
        this.s.address = p.address;
        this.s.name = p.name;
        this.printers = [];
    },

    async scan(raw) {
        const code = String(raw || this.code).trim();
        this.code = '';
        if (!code) return;
        const hit = await resolveCode(code).catch(() => null);
        if (!hit) {
            bridge.feedback('error');
            return toast(`Kode "${code}" tidak dikenal.`, 'bad');
        }
        if (hit.type === 'location' && config.canLocations) {
            this.mode = 'location';
            this.target = { code: hit.item.code };
        } else if (hit.type === 'variant' && config.canProducts) {
            this.mode = 'product';
            const v = hit.item;
            const bin = v.bins?.[0] ? (await catalog()).locationById.get(v.bins[0])?.code : null;
            this.target = { name: v.name, variant: v.variant, sku: v.sku, barcode: v.barcode, location: bin };
        } else {
            bridge.feedback('warn');
            return toast('Kode ini tidak bisa dibuatkan label di sini.', 'warn');
        }
        bridge.feedback('ok');
        this.render();
    },

    render() {
        if (!this.target) return;
        try {
            const canvas = this.mode === 'location'
                ? printer.locationLabel({ code: this.target.code, warehouse: config.warehouse })
                : printer.productLabel(this.target);
            this.preview = canvas.toDataURL();
            this.canvas = canvas;
        } catch (e) {
            toast(e.message, 'bad');
        }
    },

    async print() {
        if (!this.canvas) return;
        this.busy = true;
        try {
            await printer.printCanvas(this.canvas, this.copies);
            toast(`${this.copies} label dicetak.`, 'ok');
        } catch (e) {
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },

    async test() {
        this.busy = true;
        try {
            await printer.printCanvas(printer.productLabel({ name: 'Tes printer Optima', variant: new Date().toLocaleString('id-ID'), sku: 'TES-123' }));
            toast('Halaman tes dikirim ke printer.', 'ok');
        } catch (e) {
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },
}));

/* Tombol cetak resi di halaman hasil scan pesanan. */
Alpine.data('printResi', (url) => ({
    busy: false,
    async go() {
        this.busy = true;
        try {
            await printer.printUrl(url);
            toast('Resi dicetak.', 'ok');
        } catch (e) {
            toast(e.message, 'bad', 5000);
        } finally {
            this.busy = false;
        }
    },
}));

/* Tombol aksi sederhana (POST JSON lalu muat ulang), cth. konfirmasi terima barang. */
Alpine.data('postAction', (url, confirmText = '') => ({
    busy: false,
    /** Isi tambahan (mis. catatan persetujuan) yang ikut dikirim. */
    body: {},
    async go() {
        if (confirmText && !confirm(confirmText)) return;
        this.busy = true;
        try {
            const data = await request(url, { method: 'POST', body: this.body || {} });
            toast(data.message || 'Tersimpan.', 'ok');
            setTimeout(() => window.location.reload(), 900);
        } catch (e) {
            toast(e.message, 'bad', 6000);
            this.busy = false;
        }
    },
}));

/* ---------- Antrean offline ---------- */

Alpine.data('outboxApp', () => ({
    items: [],
    filter: 'all',
    async init() {
        await this.load();
        bridge.on('outbox', () => this.load());
    },
    async load() {
        this.items = (await outbox.items().catch(() => [])).sort((a, b) => b.createdAt.localeCompare(a.createdAt));
    },
    get shown() {
        return this.filter === 'all' ? this.items : this.items.filter((i) => i.status === this.filter);
    },
    get pending() {
        return this.items.filter((i) => i.status === 'pending').length;
    },
    get failed() {
        return this.items.filter((i) => i.status === 'failed').length;
    },
    async sync() {
        if (!navigator.onLine) return toast('Masih offline. Antrean dikirim otomatis begitu online.', 'warn');
        await outbox.flush();
        await this.load();
    },
    retry(item) {
        outbox.retry(item.id).then(() => this.load());
    },
    discard(item) {
        if (confirm(`Hapus "${item.label}" dari antrean? Data ini tidak akan dikirim.`)) outbox.discard(item.id).then(() => this.load());
    },
    when(item) {
        return new Date(item.createdAt).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    },
    icon(kind) {
        return { qc: 'pkgcheck', handover: 'truck', receipt: 'inbox', opname: 'clip', adjustment: 'layers', return: 'undo' }[kind] || 'cloud';
    },
    tone(kind) {
        return { qc: 'vio', handover: 'info', receipt: 'ok', opname: 'warn', adjustment: 'amber', return: 'bad' }[kind] || 'plain';
    },
}));

/* ---------- Akun ---------- */

Alpine.data('accountApp', () => ({
    theme: window.optimaTheme?.get() || 'system',
    info: bridge.appInfo(),
    setTheme(theme) {
        this.theme = theme;
        window.optimaTheme?.set(theme);
    },
    checking: false,
    async checkUpdate() {
        this.checking = true;
        const store = Alpine.store('update');
        sessionStorage.removeItem('optima-update-later');
        await store.check();
        this.checking = false;
        if (store.available) store.open = true;
        else toast(navigator.onLine ? 'Aplikasi sudah versi terbaru.' : 'Offline. Coba cek lagi saat ada sinyal.', 'ok');
    },
    changeServer() {
        if (confirm('Ganti alamat server? Anda perlu login lagi.')) bridge.changeServer();
    },
    async logout(form) {
        // Antrean yang belum terkirim akan dikirim atas nama akun yang login berikutnya.
        const waiting = (await outbox.items().catch(() => [])).length;
        if (waiting && !confirm(`Masih ada ${waiting} aksi di Antrean yang belum terkirim. Kirim dulu dari menu Antrean sebelum keluar. Tetap keluar?`)) return;
        // Bersihkan halaman tersimpan supaya akun berikutnya tidak melihat data akun ini.
        try {
            const keys = await caches.keys();
            await Promise.all(keys.filter((k) => k.startsWith('optima-m')).map((k) => caches.delete(k)));
        } catch (e) {
            // abaikan
        }
        form.submit();
    },
}));

/* ---------- Service worker: halaman tetap terbuka saat offline ---------- */

if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
    navigator.serviceWorker.register('/m-sw.js', { scope: '/m' }).catch(() => null);
}

window.optimaMobile = { refreshSession, flush: outbox.flush };

Alpine.start();
