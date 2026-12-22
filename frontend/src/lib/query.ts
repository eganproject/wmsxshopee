import type { Query } from "@/lib/types";

/**
 * Bangun query string daftar dari filter yang sedang dipakai: buang kunci tertentu, timpa sebagian.
 * Nilai kosong/null dibuang. Kunci "page" selalu dibuang (ganti filter = kembali ke halaman 1) kecuali di-set lagi.
 */
export function withQuery(current: Query, overrides: Record<string, string | null | undefined> = {}, except: string[] = []): string {
  const params = new URLSearchParams();
  const skip = new Set([...except, "page"]);

  for (const [key, value] of Object.entries(current)) {
    if (!skip.has(key) && value !== "" && !(key in overrides)) params.set(key, value);
  }
  for (const [key, value] of Object.entries(overrides)) {
    if (value !== null && value !== undefined && value !== "") params.set(key, value);
  }

  const qs = params.toString();

  return qs ? `?${qs}` : "";
}
