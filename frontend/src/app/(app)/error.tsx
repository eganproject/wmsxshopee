"use client";

import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";

export default function Error({ error, reset }: { error: Error & { digest?: string }; reset: () => void }) {
  return (
    <div className="card mx-auto mt-10 max-w-lg p-6 text-center">
      <ExclamationTriangleIcon className="mx-auto size-8 text-amber-600" />
      <h1 className="mt-3 text-base font-semibold text-slate-900">Halaman tidak bisa dimuat</h1>
      <p className="mt-1 text-sm text-slate-500">{error.message || "Terjadi kesalahan saat mengambil data dari server."}</p>
      <div className="mt-4 flex justify-center gap-2">
        <button type="button" className="btn-primary" onClick={reset}>
          Coba lagi
        </button>
        <a href="/dashboard" className="btn-secondary">
          Ke dashboard lama
        </a>
      </div>
    </div>
  );
}
