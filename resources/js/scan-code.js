/*
 * QR label bin berisi tautan halaman bin ({APP_URL}/b/{kode}) QR label koli tautan halaman koli ({APP_URL}/k/{kode}), dan QR surat jalan tautan transfer ({APP_URL}/t/{nomor}). Scanner di
 * aplikasi Android dan kolom scan web harus tetap membacanya sebagai kode bin,
 * jadi hasil scan dinormalkan dulu di sini. Padanan PHP: App\Support\ScanCode.
 */
const BIN_LINK = /^https?:\/\/[^/\s]+\/(?:b|k|t)\/([^/?#\s]+)\/?(?:[?#].*)?$/i;

export function normalizeScanCode(raw) {
    const value = String(raw ?? '').trim();
    const match = value.match(BIN_LINK);
    if (!match) return value;

    try {
        return decodeURIComponent(match[1]).trim();
    } catch (e) {
        return match[1];
    }
}
