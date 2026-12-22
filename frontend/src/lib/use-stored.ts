"use client";

import { useCallback, useSyncExternalStore } from "react";

const EVENT = "optima:storage";

function subscribe(callback: () => void) {
  window.addEventListener("storage", callback);
  window.addEventListener(EVENT, callback);

  return () => {
    window.removeEventListener("storage", callback);
    window.removeEventListener(EVENT, callback);
  };
}

/**
 * Nilai string di localStorage sebagai state React, aman untuk hidrasi: saat render
 * server (dan hidrasi pertama) dipakai nilai bawaan, lalu nilai tersimpan menyusul.
 * Kunci yang sama dengan halaman Blade (theme, sidebar) supaya pilihan pengguna
 * berlaku di kedua sisi.
 */
export function useStored(key: string, fallback: string | null = null): [string | null, (value: string) => void] {
  const value = useSyncExternalStore(
    subscribe,
    () => {
      try {
        return localStorage.getItem(key) ?? fallback;
      } catch {
        return fallback;
      }
    },
    () => fallback,
  );

  const set = useCallback(
    (next: string) => {
      try {
        localStorage.setItem(key, next);
      } catch {}
      window.dispatchEvent(new Event(EVENT));
    },
    [key],
  );

  return [value, set];
}
