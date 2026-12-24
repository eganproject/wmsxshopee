"use client";

import { useEffect, useRef, useState, type ReactNode } from "react";
import { ArrowsRightLeftIcon, PauseCircleIcon } from "@heroicons/react/24/outline";
import type { QcLine } from "@/lib/types";
import { SelectInput } from "@/components/ui/select-input";

function Modal({ open, onClose, labelledBy, children, wide = false }: { open: boolean; onClose: () => void; labelledBy: string; children: ReactNode; wide?: boolean }) {
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);

    return () => document.removeEventListener("keydown", onKey);
  }, [open, onClose]);

  if (!open) return null;

  return (
    <div className="fixed inset-0 z-[80] flex items-center justify-center bg-black/40 p-4" onClick={onClose}>
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby={labelledBy}
        className={`w-full ${wide ? "max-w-lg" : "max-w-md"} rounded-xl border border-slate-200 bg-white p-5 shadow-xl`}
        onClick={(e) => e.stopPropagation()}
      >
        {children}
      </div>
    </div>
  );
}

/** Tahan QC: alasan wajib; paket tidak bisa ditutup sampai tahanan dilepas. */
export function HoldModal({ open, number, busy, onClose, onSubmit }: { open: boolean; number: string; busy: boolean; onClose: () => void; onSubmit: (reason: string) => void }) {
  const inputRef = useRef<HTMLInputElement>(null);
  useEffect(() => {
    if (open) setTimeout(() => inputRef.current?.focus(), 0);
  }, [open]);

  return (
    <Modal open={open} onClose={onClose} labelledBy="hold-title">
      <form
        onSubmit={(e) => {
          e.preventDefault();
          onSubmit((inputRef.current?.value ?? "").trim());
        }}
      >
        <h2 id="hold-title" className="text-base font-semibold text-slate-900">
          Tahan QC {number}
        </h2>
        <p className="mt-1 text-sm text-slate-500">Paket tidak bisa ditutup sampai tahanan dilepas. Pesanan tetap di antrean QC dengan tanda Ditahan.</p>
        <label htmlFor="hold-reason" className="form-label mt-4">
          Alasan <span className="text-rose-500">*</span>
        </label>
        <input id="hold-reason" ref={inputRef} name="reason" required maxLength={255} className="form-input" placeholder="cth. barang rusak, stok di rak kurang, tunggu konfirmasi pembeli" />
        <div className="mt-5 flex justify-end gap-2">
          <button type="button" className="btn-secondary" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button type="submit" className="btn-primary" disabled={busy}>
            <PauseCircleIcon className="size-5" /> {busy ? "Memproses..." : "Tahan"}
          </button>
        </div>
      </form>
    </Modal>
  );
}

export type SubstitutePayload = {
  from_variant_id: number;
  to_code: string;
  qty: number;
  reason: string;
};

/** Ganti SKU: barang pesanan diganti SKU lain; penggantian dicatat beserta alasannya. */
export function SubstituteModal({ open, lines, busy, onClose, onSubmit }: { open: boolean; lines: QcLine[]; busy: boolean; onClose: () => void; onSubmit: (payload: SubstitutePayload) => void }) {
  const [from, setFrom] = useState<number>(lines[0]?.variant_id ?? 0);
  const reasonRef = useRef<HTMLInputElement>(null);
  const line = lines.find((l) => l.variant_id === from) ?? lines[0];

  return (
    <Modal open={open} onClose={onClose} labelledBy="sub-title" wide>
      <form
        onSubmit={(e) => {
          e.preventDefault();
          const fd = new FormData(e.currentTarget);
          onSubmit({
            from_variant_id: Number(fd.get("from_variant_id")),
            to_code: String(fd.get("to_code") ?? "").trim(),
            qty: Number(fd.get("qty")),
            reason: String(fd.get("reason") ?? "").trim(),
          });
        }}
      >
        <h2 id="sub-title" className="text-base font-semibold text-slate-900">
          Ganti SKU
        </h2>
        <p className="mt-1 text-sm text-slate-500">
          Barang pesanan diganti SKU lain, cth. warna habis dan pembeli setuju. Stok barang pengganti diambil dari bin dengan stok bebas, dan penggantian dicatat beserta alasannya.
        </p>
        <div className="mt-4 grid gap-4 sm:grid-cols-3">
          <div className="sm:col-span-2">
            <label htmlFor="sub-from" className="form-label">
              Barang yang diganti <span className="text-rose-500">*</span>
            </label>
            <SelectInput id="sub-from" name="from_variant_id" value={from} onChange={(e) => setFrom(Number(e.target.value))} className="form-input">
              {lines.map((l) => (
                <option key={l.variant_id} value={l.variant_id}>
                  {l.sku} · {l.name} ({l.qty})
                </option>
              ))}
            </SelectInput>
          </div>
          <div>
            <label htmlFor="sub-qty" className="form-label">
              Jumlah <span className="text-rose-500">*</span>
            </label>
            <input id="sub-qty" type="number" name="qty" min={1} max={line?.qty ?? 1} defaultValue={1} required className="form-input" />
          </div>
        </div>
        <label htmlFor="sub-to" className="form-label mt-4">
          SKU / barcode pengganti <span className="text-rose-500">*</span>
        </label>
        <input
          id="sub-to"
          name="to_code"
          required
          maxLength={100}
          autoComplete="off"
          className="form-input font-mono"
          placeholder="Scan barang pengganti"
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              reasonRef.current?.focus();
            }
          }}
        />
        <label htmlFor="sub-reason" className="form-label mt-4">
          Alasan <span className="text-rose-500">*</span>
        </label>
        <input id="sub-reason" ref={reasonRef} name="reason" required maxLength={255} className="form-input" placeholder="cth. warna merah habis, pembeli setuju diganti biru" />
        <div className="mt-5 flex justify-end gap-2">
          <button type="button" className="btn-secondary" onClick={onClose} disabled={busy}>
            Batal
          </button>
          <button type="submit" className="btn-primary" disabled={busy}>
            <ArrowsRightLeftIcon className="size-5" /> {busy ? "Memproses..." : "Ganti"}
          </button>
        </div>
      </form>
    </Modal>
  );
}
