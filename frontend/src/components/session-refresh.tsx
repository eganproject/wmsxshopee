"use client";

import { useEffect } from "react";
import { usePathname } from "next/navigation";

const INTERVAL_MS = 60_000;
let lastPing = 0;

/**
 * Halaman Next.js dirender di server, jadi respons Laravel (yang memperbarui masa
 * berlaku cookie sesi) tidak pernah sampai ke browser. Komponen ini memanggil
 * /api/session langsung dari browser setiap pindah halaman (maks. sekali per menit)
 * supaya cookie sesi tetap diperpanjang seperti saat membuka halaman Blade.
 */
export function SessionRefresh() {
  const pathname = usePathname();

  useEffect(() => {
    const now = Date.now();
    if (now - lastPing < INTERVAL_MS) return;
    lastPing = now;

    fetch("/api/session", {
      credentials: "same-origin",
      headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
    }).catch(() => {
      // offline / sesi habis: layout server yang menangani saat navigasi berikutnya
    });
  }, [pathname]);

  return null;
}
