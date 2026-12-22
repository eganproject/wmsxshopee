"use client";

import { useEffect, useRef, useState } from "react";
import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";

/** Modal "Batalkan pesanan?" dengan alasan opsional. */
export function CancelModal({ number, open, busy, onClose, onSubmit }: { number: string; open: boolean; busy: boolean; onClose: () => void; onSubmit: (reason: string) => void }) {
  const [reason, setReason] = useState("");
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (!open) return;
    inputRef.current?.focus();
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);

    return () => document.removeEventListener("keydown", onKey);
  }, [open, onClose]);

  if (!open) return null;

  return (
    <div className="fixed inset-0 z-[85] flex items-center justify-center bg-slate-900/40 p-4" onClick={onClose}>
      <form
        role="dialog"
        aria-modal="true"
        aria-labelledby="cancel-title"
        className="w-full max-w-md rounded-xl border border-slate-200 bg-white p-5 shadow-xl"
        data-testid="cancel-modal"
        onClick={(e) => e.stopPropagation()}
        onSubmit={(e) => {
          e.preventDefault();
          onSubmit(reason);
        }}
      >
        <div className="flex gap-4">
          <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-rose-100 text-rose-600">
            <ExclamationTriangleIcon className="size-5" />
          </span>
          <div className="flex-1">
            <h3 id="cancel-title" className="text-base font-semibold text-slate-900">
              Batalkan {number}?
            </h3>
            <p className="mt-1.5 text-sm text-slate-600">Cadangan stok dilepas. Pesanan batal tidak bisa diproses lagi.</p>
            <label htmlFor="cancel_reason" className="form-label mt-3">
              Alasan (opsional)
            </label>
            <input id="cancel_reason" ref={inputRef} value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255} className="form-input" placeholder="cth. Dibatalkan pembeli" />
          </div>
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <button type="button" className="btn-secondary" onClick={onClose} disabled={busy}>
            Tidak
          </button>
          <button type="submit" className="btn-danger" disabled={busy}>
            {busy ? "Memproses..." : "Batalkan Pesanan"}
          </button>
        </div>
      </form>
    </div>
  );
}
