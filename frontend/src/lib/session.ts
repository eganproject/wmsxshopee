"use client";

/** Token CSRF Laravel dari cookie XSRF-TOKEN (dipasang di setiap respons web Laravel). */
export function xsrfToken(): string | null {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

  return match ? decodeURIComponent(match[1]) : null;
}

/** Logout lewat route web Laravel yang sama dengan halaman Blade, lalu ke halaman login. */
export async function logout(url: string): Promise<void> {
  try {
    await fetch(url, {
      method: "POST",
      credentials: "same-origin",
      headers: { "X-XSRF-TOKEN": xsrfToken() ?? "", Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
    });
  } finally {
    // Halaman login masih milik Laravel (di luar Next.js), jadi harus navigasi penuh, bukan router Next.
    // eslint-disable-next-line @next/next/no-location-assign-relative-destination
    window.location.href = "/login";
  }
}
