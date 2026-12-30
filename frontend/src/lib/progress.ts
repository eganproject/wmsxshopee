"use client";

/**
 * Penghitung aksi yang sedang berjalan (navigasi, request API, transisi router) untuk loading bar
 * di atas halaman. Tiap start() wajib dipasangkan dengan done(); bar tampil selama hitungan > 0.
 */
type Listener = (active: boolean) => void;

let active = 0;
const listeners = new Set<Listener>();

function notify() {
  const on = active > 0;
  listeners.forEach((listener) => listener(on));
}

export const progress = {
  start(): void {
    active += 1;
    if (active === 1) notify();
  },
  done(): void {
    if (active === 0) return;
    active -= 1;
    if (active === 0) notify();
  },
  /** Hentikan semua yang tercatat (mis. halaman dipulihkan dari bfcache). */
  reset(): void {
    if (active === 0) return;
    active = 0;
    notify();
  },
  subscribe(listener: Listener): () => void {
    listeners.add(listener);
    return () => {
      listeners.delete(listener);
    };
  },
  get active(): boolean {
    return active > 0;
  },
};

/** Bungkus promise agar bar tampil selama menunggu. */
export async function withProgress<T>(promise: Promise<T>): Promise<T> {
  progress.start();
  try {
    return await promise;
  } finally {
    progress.done();
  }
}
