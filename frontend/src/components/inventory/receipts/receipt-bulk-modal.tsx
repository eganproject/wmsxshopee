"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { CheckCircleIcon, ClipboardDocumentListIcon, MagnifyingGlassIcon, PlusIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { VariantOption } from "@/lib/types";

export type BulkEntry = { id: number; received?: number | ""; ordered?: number | ""; damaged?: number | ""; /** Mode koli: jumlah koli yang ditambahkan (scan = 1). */ cartons?: number };

type PasteRow = { line: number; code: string; variant?: VariantOption; received: number | ""; ordered: number | ""; damaged: number | ""; error: string };

const num = (c: string | undefined): number | "" => (c === undefined || c === "" ? "" : /^\d+$/.test(c) ? parseInt(c) : NaN);
const show = (n: number | "") => (n === "" ? "—" : Number.isNaN(n) ? "?" : n);

/**
 * Modal Input Banyak: pilih banyak barang, atau tempel SKU + jumlah dari Excel.
 * mode "receipt" (bawaan) punya kolom Diterima Baik / Dipesan / Rusak; mode "transfer" hanya satu kolom Jumlah (pcs).
 */
export function BulkModal({
  tab: initial,
  variants,
  onClose,
  onApply,
  mode = "receipt",
}: {
  tab: "pick" | "paste";
  variants: VariantOption[];
  onClose: () => void;
  onApply: (entries: BulkEntry[]) => void;
  mode?: "receipt" | "transfer";
}) {
  const transfer = mode === "transfer";
  const qtyLabel = transfer ? "Jumlah (pcs)" : "Diterima Baik";
  const [tab, setTab] = useState(initial);
  const [query, setQuery] = useState("");
  const [picked, setPicked] = useState<Record<number, string>>({});
  const [all, setAll] = useState("");
  const [text, setText] = useState("");
  const queryRef = useRef<HTMLInputElement>(null);
  const textRef = useRef<HTMLTextAreaElement>(null);

  useEffect(() => {
    (tab === "paste" ? textRef : queryRef).current?.focus();
  }, [tab]);
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);
    return () => document.removeEventListener("keydown", onKey);
  }, [onClose]);

  const results = useMemo(() => {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    return variants.filter((v) => words.every((w) => `${v.label} ${v.sku} ${v.barcode || ""}`.toLowerCase().includes(w))).slice(0, 100);
  }, [variants, query]);
  const pickedCount = Object.keys(picked).length;
  const allPicked = results.length > 0 && results.every((v) => picked[v.id] !== undefined);

  const toggle = (variant: VariantOption) =>
    setPicked((p) => {
      const next = { ...p };
      if (next[variant.id] !== undefined) delete next[variant.id];
      else next[variant.id] = all !== "" ? all : "1";
      return next;
    });
  const pickAll = () =>
    setPicked((p) => {
      const next = { ...p };
      results.forEach((v) => (allPicked ? delete next[v.id] : (next[v.id] ??= all !== "" ? all : "1")));
      return next;
    });

  // Satu baris per barang: SKU / barcode, Diterima, Dipesan (opsional), Rusak (opsional).
  // Kolom dipisah tab (salin dari Excel), koma, titik koma atau spasi. SKU yang sama dijumlah.
  const pasteRows = useMemo<PasteRow[]>(() => {
    const rows: PasteRow[] = [];
    const seen: Record<number, PasteRow> = {};
    text.split(/\r?\n/).forEach((line, i) => {
      const cols = line
        .trim()
        .split(/\t|;|,|\s+/)
        .map((c) => c.trim())
        .filter((c) => c !== "");
      if (!cols.length) return;
      const code = cols[0].toUpperCase();
      const [received, ordered, damaged] = [num(cols[1]), num(cols[2]), num(cols[3])];
      if (i === 0 && cols.length > 1 && Number.isNaN(received)) return; // baris judul dari Excel
      const variant = variants.find((v) => v.sku.toUpperCase() === code || (v.barcode && v.barcode.toUpperCase() === code) || (v.aliases || []).includes(code));
      const invalid = [received, ordered, damaged].some((n) => Number.isNaN(n));
      if (variant && !invalid && seen[variant.id]) {
        const row = seen[variant.id];
        row.received = (row.received || 0) + (received === "" ? 1 : received);
        if (ordered !== "") row.ordered = (row.ordered || 0) + ordered;
        if (damaged !== "") row.damaged = (row.damaged || 0) + damaged;
        return;
      }
      const row: PasteRow = {
        line: i + 1,
        code: cols[0],
        variant,
        received: received === "" ? 1 : received,
        ordered,
        damaged,
        error: !variant ? "SKU / barcode tidak ditemukan" : invalid ? "Jumlah harus angka bulat" : "",
      };
      if (variant && !invalid) seen[variant.id] = row;
      rows.push(row);
    });
    return rows;
  }, [text, variants]);
  const pasteValid = pasteRows.filter((r) => !r.error);

  const applyPicked = () => onApply(Object.entries(picked).map(([id, qty]) => ({ id: Number(id), received: qty === "" ? 1 : parseInt(qty) || 0 })));
  const applyPaste = () => onApply(pasteValid.map((r) => ({ id: r.variant!.id, received: r.received, ordered: r.ordered, damaged: r.damaged })));

  return (
    <div>
      <div className="fixed inset-0 z-[70] bg-black/40" onClick={onClose} />
      <div className="fixed inset-0 z-[80] flex items-start justify-center overflow-y-auto p-4 sm:items-center" onClick={onClose}>
        <div
          role="dialog"
          data-testid="bulk-modal"
          aria-modal="true"
          aria-labelledby="bulk-title"
          className="flex max-h-[90vh] w-full max-w-3xl flex-col rounded-xl border border-slate-200 bg-white shadow-xl"
          onClick={(e) => e.stopPropagation()}
        >
          <div className="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
            <div>
              <h3 id="bulk-title" className="text-base font-semibold text-slate-900">
                Input Banyak Barang
              </h3>
              <p className="mt-0.5 text-sm text-slate-500">
                Barang yang sudah ada di daftar akan ditambah jumlahnya. {transfer ? "Bin tujuan" : "Lokasi bin"} otomatis dari lokasi tetap di SKU per Gudang.
                {transfer && " Barang dengan isi per koli dipecah jadi koli utuh + pcs lepas."}
              </p>
            </div>
            <button type="button" className="btn-icon" title="Tutup" onClick={onClose}>
              <XMarkIcon className="size-5" />
            </button>
          </div>

          <div className="flex gap-1 border-b border-slate-100 px-5 text-sm">
            {(
              [
                ["pick", "Pilih Barang", CheckCircleIcon],
                ["paste", "Tempel dari Excel", ClipboardDocumentListIcon],
              ] as const
            ).map(([key, label, Icon]) => (
              <button
                key={key}
                type="button"
                className={clsx(
                  "-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2.5 font-medium transition",
                  tab === key ? "border-brand-600 text-brand-700" : "border-transparent text-slate-500 hover:text-slate-700",
                )}
                onClick={() => setTab(key)}
              >
                <Icon className="size-4" /> {label}
              </button>
            ))}
          </div>

          {tab === "pick" ? (
            <div className="flex min-h-0 flex-1 flex-col" onKeyDown={(e) => e.key === "Enter" && e.preventDefault()}>
              <div className="flex flex-col gap-2 px-5 pt-4 sm:flex-row sm:items-center">
                <div className="relative flex-1">
                  <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                  <input ref={queryRef} type="search" value={query} onChange={(e) => setQuery(e.target.value)} className="form-input pl-8" placeholder="Cari SKU, barcode atau nama barang" />
                </div>
                <label className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600">
                  {transfer ? "Jumlah semua" : "Diterima semua"}
                  <input
                    type="number"
                    min={0}
                    step={1}
                    value={all}
                    onChange={(e) => {
                      setAll(e.target.value);
                      setPicked((p) => Object.fromEntries(Object.keys(p).map((id) => [id, e.target.value])));
                    }}
                    className="form-input w-24 text-right"
                    placeholder="1"
                  />
                </label>
              </div>
              <div className="mt-3 min-h-0 flex-1 overflow-y-auto border-y border-slate-100">
                <table className="min-w-full text-sm">
                  <thead className="sticky top-0 bg-slate-50 text-left text-[13px] text-slate-500">
                    <tr>
                      <th className="w-10 py-2 pl-5">
                        <input type="checkbox" className="form-checkbox" title="Pilih semua hasil" checked={allPicked} onChange={pickAll} />
                      </th>
                      <th className="py-2 pr-2 font-normal">Barang</th>
                      <th className="py-2 pr-5 text-right font-normal">{qtyLabel}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {results.map((variant) => (
                      <tr
                        key={variant.id}
                        className={clsx("cursor-pointer border-t border-slate-100 hover:bg-slate-50", picked[variant.id] !== undefined && "bg-brand-50/60")}
                        onClick={() => toggle(variant)}
                        data-testid="bulk-row"
                      >
                        <td className="py-2 pl-5">
                          <input type="checkbox" className="form-checkbox pointer-events-none" checked={picked[variant.id] !== undefined} readOnly />
                        </td>
                        <td className="py-2 pr-2">
                          <span className="font-mono text-xs text-slate-500">{variant.sku}</span>
                          <span className="block text-slate-800">{variant.label}</span>
                        </td>
                        <td className="py-1.5 pr-5 text-right" onClick={(e) => e.stopPropagation()}>
                          <input
                            type="number"
                            min={0}
                            step={1}
                            className="form-input ml-auto w-24 text-right"
                            placeholder="1"
                            value={picked[variant.id] ?? ""}
                            onChange={(e) => setPicked((p) => ({ ...p, [variant.id]: e.target.value }))}
                          />
                        </td>
                      </tr>
                    ))}
                    {results.length === 0 && (
                      <tr>
                        <td colSpan={3} className="px-5 py-8 text-center text-slate-500">
                          Barang tidak ditemukan.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
              {results.length >= 100 && <p className="px-5 pt-2 text-xs text-slate-400">Menampilkan 100 barang pertama. Persempit pencarian untuk barang lain.</p>}
              <div className="flex items-center justify-between gap-3 px-5 py-4">
                <p className="text-sm text-slate-600">
                  <span className="font-semibold">{pickedCount}</span> barang dipilih
                </p>
                <div className="flex gap-2">
                  <button type="button" className="btn-secondary" onClick={onClose}>
                    Batal
                  </button>
                  <button type="button" className="btn-primary" disabled={!pickedCount} onClick={applyPicked}>
                    <PlusIcon className="size-5" /> Tambahkan
                  </button>
                </div>
              </div>
            </div>
          ) : (
            <div className="flex min-h-0 flex-1 flex-col">
              <div className="px-5 pt-4">
                <p className="text-sm text-slate-600">
                  Salin kolom dari Excel lalu tempel. Urutan kolom: <span className="font-medium">SKU / barcode</span>, <span className="font-medium">{qtyLabel}</span>
                  {!transfer && (
                    <>
                      , <span className="text-slate-500">Dipesan (opsional)</span>, <span className="text-slate-500">Rusak (opsional)</span>
                    </>
                  )}
                  . Jumlah kosong dianggap 1.
                </p>
                <textarea
                  ref={textRef}
                  value={text}
                  onChange={(e) => setText(e.target.value)}
                  rows={6}
                  className="form-input mt-2 font-mono text-xs"
                  placeholder={transfer ? "KAOS-M\t10\nKAOS-L\t12\n8991003, 5" : "KAOS-M\t10\nKAOS-L\t12\t12\n8991003, 5, 6, 1"}
                  onKeyDown={(e) => {
                    if ((e.ctrlKey || e.metaKey) && e.key === "Enter" && pasteValid.length) {
                      e.preventDefault();
                      applyPaste();
                    }
                  }}
                />
              </div>
              {pasteRows.length > 0 && (
                <div className="mt-3 min-h-0 flex-1 overflow-y-auto border-y border-slate-100">
                  <table className="min-w-full text-sm">
                    <thead className="sticky top-0 bg-slate-50 text-left text-[13px] text-slate-500">
                      <tr>
                        <th className="py-2 pl-5 font-normal">Barang</th>
                        <th className={clsx("px-2 py-2 text-right font-normal", transfer && "pr-5")}>{transfer ? "Jumlah" : "Diterima"}</th>
                        {!transfer && <th className="px-2 py-2 text-right font-normal">Dipesan</th>}
                        {!transfer && <th className="py-2 pr-5 pl-2 text-right font-normal">Rusak</th>}
                      </tr>
                    </thead>
                    <tbody>
                      {pasteRows.map((row) => (
                        <tr key={row.line} className={clsx("border-t border-slate-100", row.error && "bg-rose-50/60")} data-testid="paste-row">
                          <td className="py-2 pl-5">
                            <span className={clsx("font-mono text-xs", row.error ? "text-rose-600" : "text-slate-500")}>{row.code}</span>
                            <span className={clsx("block", row.error ? "text-rose-600" : "text-slate-800")}>{row.error || row.variant?.label}</span>
                          </td>
                          <td className={clsx("px-2 py-2 text-right tabular-nums", transfer && "pr-5")}>{Number.isNaN(row.received) ? "?" : row.received}</td>
                          {!transfer && <td className="px-2 py-2 text-right tabular-nums text-slate-500">{show(row.ordered)}</td>}
                          {!transfer && <td className="py-2 pr-5 pl-2 text-right tabular-nums text-slate-500">{show(row.damaged)}</td>}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
              <div className="flex items-center justify-between gap-3 px-5 py-4">
                <p className="text-sm text-slate-600">
                  <span className="font-semibold">{pasteValid.length}</span> barang siap ditambahkan
                  {pasteRows.length > pasteValid.length && <span className="text-rose-600"> · {pasteRows.length - pasteValid.length} baris dilewati</span>}
                </p>
                <div className="flex gap-2">
                  <button type="button" className="btn-secondary" onClick={onClose}>
                    Batal
                  </button>
                  <button type="button" className="btn-primary" disabled={!pasteValid.length} onClick={applyPaste}>
                    <PlusIcon className="size-5" /> Tambahkan
                  </button>
                </div>
              </div>
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
