/*
 * Lokasi tetap SKU berurutan (bin utama lalu cadangan) di form penerimaan & transfer.
 * Port dari resources/js/fixed-bins.js; di sini bekerja atas salinan baris supaya cocok dengan state React.
 *
 * defaults: [[gudang, varian, [[lokasi, sisaRuang|null], ...]], ...] dari server.
 * Sisa ruang = kapasitas bin dikurangi stok di bin itu; null = tanpa batas.
 */
export type FixedBinDefaults = [number, number, [number, number | null][]][];

export type FixedBin = { id: string; room: number | null };

export function fixedBinsFor(defaults: FixedBinDefaults, warehouse: string | number | null | undefined, variant: string | number | null | undefined): FixedBin[] {
  const hit = (defaults || []).find((d) => String(d[0]) === String(warehouse) && String(d[1]) === String(variant));
  return hit ? hit[2].map(([id, room]) => ({ id: String(id), room })) : [];
}

type SpreadOptions<Row> = {
  bins: FixedBin[];
  qtyKey: keyof Row;
  locKey: keyof Row;
  /** Baris lain dengan barang (& asal) yang sama. */
  same: (row: Row) => boolean;
  /** Baris baru untuk bin berikutnya. */
  make: (locId: string, qty: number) => Row;
  /** Hook saat qty dipindah dari satu baris ke baris lain. */
  moved?: (from: Row, to: Row, qty: number) => void;
};

/**
 * Bila qty baris melebihi sisa ruang bin lokasi tetapnya, kelebihannya dipindah ke bin lokasi
 * tetap berikutnya (ditambahkan ke baris yang sudah ada untuk bin itu, atau baris baru).
 * Baris di bin di luar lokasi tetap tidak diubah. Mengembalikan daftar baris baru dan penanda berubah.
 */
export function spreadToFixedBins<Row extends Record<string, unknown>>(rows: Row[], index: number, opts: SpreadOptions<Row>): { items: Row[]; changed: boolean } {
  const items = rows.map((r) => ({ ...r }));
  const { bins, qtyKey, locKey, same, make, moved } = opts;
  let current = items[index];
  let at = bins.findIndex((b) => b.id === String(current[locKey]));
  if (at < 0) return { items: rows, changed: false };

  const qtyOf = (row: Row) => parseInt(String(row[qtyKey])) || 0;
  const set = (row: Row, key: keyof Row, value: unknown) => {
    (row as Record<string, unknown>)[key as string] = value;
  };
  let changed = false;

  while (at < bins.length - 1) {
    const bin = bins[at];
    const used = items.filter((r) => r !== current && same(r) && String(r[locKey]) === bin.id).reduce((t, r) => t + qtyOf(r), 0);
    const left = bin.room === null || bin.room === undefined ? Infinity : Math.max(0, bin.room - used);
    const qty = qtyOf(current);
    if (qty <= left) break;

    const next = bins[at + 1].id;
    const excess = qty - left;
    const target = items.find((r) => r !== current && same(r) && String(r[locKey]) === next);

    if (left === 0 && !target) {
      // Bin ini sudah penuh: seluruh baris pindah ke bin berikutnya.
      set(current, locKey, next);
    } else if (target) {
      set(target, qtyKey, qtyOf(target) + excess);
      moved?.(current, target, excess);
      if (left === 0) items.splice(items.indexOf(current), 1);
      else set(current, qtyKey, left);
      current = target;
    } else {
      set(current, qtyKey, left);
      const row = make(next, excess);
      moved?.(current, row, excess);
      items.push(row);
      current = row;
    }

    changed = true;
    at++;
  }

  return { items: changed ? items : rows, changed };
}
