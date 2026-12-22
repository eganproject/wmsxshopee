import type { NextConfig } from "next";

/**
 * Frontend Optima (migrasi bertahap dari Blade).
 *
 * - basePath "/app": nginx meneruskan /app/* ke proses Node ini; URL lain tetap ke Laravel.
 *   Harus sama dengan NEXT_FRONTEND_PATH di .env Laravel (bawaan /app).
 * - Semua halaman butuh sesi login dan membaca cookie, jadi dirender dinamis per request.
 *   Cache Components dimatikan dulu supaya perilakunya sederhana selama migrasi.
 */
const nextConfig: NextConfig = {
  basePath: "/app",
  poweredByHeader: false,
  cacheComponents: false,
  partialPrefetching: false,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
