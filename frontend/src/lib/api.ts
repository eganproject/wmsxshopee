import "server-only";
import { headers } from "next/headers";
import { redirect } from "next/navigation";

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
  ) {
    super(message);
  }
}

/**
 * Alamat Laravel untuk dipanggil dari server Next.js. Bawaan: host yang sama dengan
 * request browser (lewat nginx), jadi live & sandbox tidak perlu konfigurasi.
 */
async function baseUrl(): Promise<string> {
  if (process.env.API_URL) return process.env.API_URL.replace(/\/$/, "");

  const h = await headers();
  const host = h.get("x-forwarded-host") ?? h.get("host") ?? "127.0.0.1";
  const proto = h.get("x-forwarded-proto") ?? (host.startsWith("localhost") || host.startsWith("127.") ? "http" : "https");

  return `${proto}://${host}`;
}

/**
 * Panggil API Laravel dengan cookie sesi login yang sama (Sanctum mode SPA).
 * Referer diisi alamat aplikasi supaya Sanctum menganggap request ini dari frontend sendiri.
 */
export async function apiFetch<T>(path: string, init: RequestInit = {}): Promise<T> {
  const h = await headers();
  const base = await baseUrl();

  const response = await fetch(`${base}/api${path}`, {
    ...init,
    cache: "no-store",
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
      Cookie: h.get("cookie") ?? "",
      Referer: `${base}/app`,
      "User-Agent": h.get("user-agent") ?? "OptimaFrontend",
      ...(init.headers ?? {}),
    },
  });

  if (response.status === 401 || response.status === 419) {
    // Halaman login milik Laravel (di luar basePath /app), jadi URL absolut supaya tidak diberi awalan /app.
    const back = h.get("x-optima-path") ?? "/app";
    redirect(`${base}/login?redirect=${encodeURIComponent(back)}`);
  }

  if (!response.ok) {
    let message = `Permintaan ke server gagal (${response.status}).`;
    try {
      const body = await response.json();
      if (body?.message) message = body.message;
    } catch {
      // bukan JSON
    }
    throw new ApiError(response.status, message);
  }

  return (await response.json()) as T;
}
