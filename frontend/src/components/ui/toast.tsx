"use client";

import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from "react";
import clsx from "clsx";
import { CheckCircleIcon, ExclamationTriangleIcon, InformationCircleIcon, XMarkIcon } from "@heroicons/react/24/outline";

export type ToastType = "success" | "info" | "warning" | "error";
type Toast = { id: number; type: ToastType; message: string; details?: Record<string, string> };

const ToastContext = createContext<{ push: (type: ToastType, message: string, details?: Record<string, string>) => void } | null>(null);

/** Notifikasi hasil aksi (pengganti flash session Laravel di halaman Blade). */
export function ToastProvider({ children }: { children: ReactNode }) {
  const [toasts, setToasts] = useState<Toast[]>([]);

  const dismiss = useCallback((id: number) => setToasts((list) => list.filter((t) => t.id !== id)), []);
  const push = useCallback(
    (type: ToastType, message: string, details?: Record<string, string>) => {
      const id = Date.now() + Math.random();
      setToasts((list) => [...list, { id, type, message, details }]);
      // Pesan gagal dibiarkan sampai ditutup supaya rinciannya sempat dibaca.
      if (type !== "error" && !details) setTimeout(() => dismiss(id), 6000);
    },
    [dismiss],
  );
  const value = useMemo(() => ({ push }), [push]);

  const styles: Record<ToastType, { className: string; Icon: typeof CheckCircleIcon }> = {
    success: { className: "border-emerald-200 bg-emerald-50 text-emerald-800", Icon: CheckCircleIcon },
    info: { className: "border-sky-200 bg-sky-50 text-sky-800", Icon: InformationCircleIcon },
    warning: { className: "border-amber-200 bg-amber-50 text-amber-800", Icon: ExclamationTriangleIcon },
    error: { className: "border-rose-200 bg-rose-50 text-rose-800", Icon: ExclamationTriangleIcon },
  };

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div className="pointer-events-none fixed inset-x-0 top-4 z-[90] flex flex-col items-center gap-2 px-4" aria-live="polite">
        {toasts.map((toast) => {
          const style = styles[toast.type];

          return (
            <div
              key={toast.id}
              role="status"
              className={clsx("pointer-events-auto flex w-full max-w-xl items-start gap-2 rounded-lg border px-4 py-3 text-sm shadow-lg", style.className)}
            >
              <style.Icon className="mt-0.5 size-5 shrink-0" />
              <div className="min-w-0 flex-1">
                <p>{toast.message}</p>
                {toast.details && Object.keys(toast.details).length > 0 && (
                  <ul className="mt-1 list-disc space-y-0.5 pl-5 text-xs">
                    {Object.entries(toast.details).map(([number, reason]) => (
                      <li key={number}>
                        <span className="font-mono">{number}</span>: {reason}
                      </li>
                    ))}
                  </ul>
                )}
              </div>
              <button type="button" className="rounded p-0.5 opacity-70 hover:opacity-100" onClick={() => dismiss(toast.id)} aria-label="Tutup">
                <XMarkIcon className="size-4" />
              </button>
            </div>
          );
        })}
      </div>
    </ToastContext.Provider>
  );
}

export function useToast() {
  const ctx = useContext(ToastContext);
  if (!ctx) throw new Error("useToast harus di dalam ToastProvider");

  return ctx;
}
