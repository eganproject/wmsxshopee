"use client";

import { useEffect, useRef } from "react";
import clsx from "clsx";

export type ConfirmOptions = {
  title: string;
  message: string;
  confirmText?: string;
  variant?: "primary" | "danger" | "warning";
};

/** Dialog konfirmasi sebelum aksi, pengganti [data-confirm] di Blade. */
export function ConfirmDialog({ options, onConfirm, onCancel, busy = false }: { options: ConfirmOptions | null; onConfirm: () => void; onCancel: () => void; busy?: boolean }) {
  const confirmRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    if (!options) return;
    confirmRef.current?.focus();
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onCancel();
    document.addEventListener("keydown", onKey);

    return () => document.removeEventListener("keydown", onKey);
  }, [options, onCancel]);

  if (!options) return null;

  return (
    <div className="fixed inset-0 z-[85] flex items-center justify-center bg-slate-900/40 p-4" onClick={onCancel}>
      <div
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="confirm-title"
        className="w-full max-w-md rounded-xl border border-slate-200 bg-white p-5 shadow-xl"
        onClick={(e) => e.stopPropagation()}
      >
        <h3 id="confirm-title" className="text-base font-semibold text-slate-900">
          {options.title}
        </h3>
        <p className="mt-2 text-sm whitespace-pre-line text-slate-600">{options.message}</p>
        <div className="mt-5 flex justify-end gap-2">
          <button type="button" className="btn-secondary" onClick={onCancel} disabled={busy}>
            Batal
          </button>
          <button
            ref={confirmRef}
            type="button"
            className={clsx(options.variant === "danger" ? "btn-danger" : options.variant === "warning" ? "btn-primary bg-amber-600 hover:bg-amber-700" : "btn-primary")}
            onClick={onConfirm}
            disabled={busy}
          >
            {busy ? "Memproses..." : (options.confirmText ?? "Lanjutkan")}
          </button>
        </div>
      </div>
    </div>
  );
}
