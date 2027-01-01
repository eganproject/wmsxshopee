"use client";

import { useEffect, useRef, useState } from "react";
import { ArrowDownTrayIcon, ArrowUpTrayIcon, ChevronDownIcon, TableCellsIcon } from "@heroicons/react/24/outline";
import { num } from "@/lib/format";

type Props = {
  exportUrl: string;
  /** Jumlah pesanan yang ikut diekspor (sesuai tab, pencarian dan filter). */
  total: number;
  /** URL halaman impor; kosong bila user tidak boleh membuat pesanan. */
  importUrl?: string;
};

const ITEM = "flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-100";

/** Tombol "Excel" di kepala halaman Pesanan: ekspor (sesuai filter) dan impor dalam satu menu supaya baris aksi tetap ringkas. */
export function ExcelMenu({ exportUrl, total, importUrl }: Props) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const onClick = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && setOpen(false);
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setOpen(false);
    document.addEventListener("mousedown", onClick);
    document.addEventListener("keydown", onKey);

    return () => {
      document.removeEventListener("mousedown", onClick);
      document.removeEventListener("keydown", onKey);
    };
  }, [open]);

  return (
    <div ref={ref} className="relative">
      <button type="button" className="btn-secondary" onClick={() => setOpen(!open)} aria-expanded={open} aria-haspopup="menu" data-testid="excel-menu">
        <TableCellsIcon className="size-5" /> Excel <ChevronDownIcon className="size-4" />
      </button>
      {open && (
        <div role="menu" className="absolute right-0 z-20 mt-2 w-72 overflow-hidden rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
          <a
            href={exportUrl}
            role="menuitem"
            className={ITEM}
            onClick={() => setOpen(false)}
            title="Isi file: sheet Pesanan, sheet Item (per SKU) dan sheet Info (filter yang dipakai). Centang pesanan untuk mengekspor yang dipilih saja."
          >
            <ArrowDownTrayIcon className="size-5 shrink-0 text-slate-400" />
            <span>
              Ekspor Excel <span className="text-slate-500">({num(total)})</span>
              <span className="block text-xs text-slate-400">Sesuai tab, pencarian dan filter yang dipakai</span>
            </span>
          </a>
          {importUrl && (
            <>
              <div className="my-1 border-t border-slate-100" />
              <a href={importUrl} role="menuitem" className={ITEM} onClick={() => setOpen(false)}>
                <ArrowUpTrayIcon className="size-5 shrink-0 text-slate-400" />
                <span>
                  Impor Excel / CSV
                  <span className="block text-xs text-slate-400">Unggah pesanan dari file</span>
                </span>
              </a>
            </>
          )}
        </div>
      )}
    </div>
  );
}
