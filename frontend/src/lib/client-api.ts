"use client";

import { xsrfToken } from "@/lib/session";
import { progress } from "@/lib/progress";

export class ClientApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: Record<string, string[]> = {},
  ) {
    super(message);
  }
}

/**
 * Panggil API Laravel dari browser (same-origin, cookie sesi + token CSRF dari cookie XSRF-TOKEN).
 * Sesi habis → kembali ke halaman login Laravel. Error validasi (422) dan error lain dilempar sebagai ClientApiError.
 */
export async function clientApi<T>(url: string, init: RequestInit & { json?: unknown } = {}): Promise<T> {
  progress.start();
  try {
    return await request<T>(url, init);
  } finally {
    progress.done();
  }
}

async function request<T>(url: string, init: RequestInit & { json?: unknown }): Promise<T> {
  const { json, headers, ...rest } = init;
  const response = await fetch(url, {
    credentials: "same-origin",
    ...rest,
    body: json !== undefined ? JSON.stringify(json) : rest.body,
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
      "X-XSRF-TOKEN": xsrfToken() ?? "",
      ...(json !== undefined ? { "Content-Type": "application/json" } : {}),
      ...(headers ?? {}),
    },
  });

  if (response.status === 401 || response.status === 419) {
    // eslint-disable-next-line @next/next/no-location-assign-relative-destination
    window.location.href = `/login?redirect=${encodeURIComponent(window.location.pathname + window.location.search)}`;
    throw new ClientApiError(response.status, "Sesi berakhir, silakan login lagi.");
  }

  if (!response.ok) {
    let message = `Permintaan gagal (${response.status}).`;
    let errors: Record<string, string[]> = {};
    try {
      const body = await response.json();
      if (body?.message) message = body.message;
      if (body?.errors) errors = body.errors;
    } catch {
      // bukan JSON
    }
    throw new ClientApiError(response.status, message, errors);
  }

  return (await response.json()) as T;
}
