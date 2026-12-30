import { LoadingSignal } from "@/components/ui/progress-bar";

/** Kerangka halaman detail pesanan saat data dimuat. */
export default function Loading() {
  return (
    <div className="animate-pulse" aria-busy="true" aria-label="Memuat detail pesanan">
      <LoadingSignal />
      <div className="mb-4 h-4 w-48 rounded bg-slate-200" />
      <div className="mb-6 flex items-center justify-between">
        <div className="h-10 w-72 rounded bg-slate-200" />
        <div className="h-9 w-64 rounded bg-slate-200" />
      </div>
      <div className="card mb-6 h-14" />
      <div className="card mb-6 h-40" />
      <div className="card h-64" />
    </div>
  );
}
