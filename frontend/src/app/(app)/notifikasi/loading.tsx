import { LoadingSignal } from "@/components/ui/progress-bar";

export default function Loading() {
  return (
    <div className="animate-pulse space-y-4" aria-busy="true" aria-label="Memuat">
      <LoadingSignal />
      <div className="h-14 rounded-xl bg-slate-100" />
      <div className="grid gap-3 sm:grid-cols-4">
        {Array.from({ length: 4 }).map((_, i) => (
          <div key={i} className="h-16 rounded-xl bg-slate-100" />
        ))}
      </div>
      <div className="h-80 rounded-xl bg-slate-100" />
    </div>
  );
}
