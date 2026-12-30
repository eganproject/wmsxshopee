import { LoadingSignal } from "@/components/ui/progress-bar";

export default function Loading() {
  return (
    <div className="animate-pulse space-y-4" aria-busy="true" aria-label="Memuat">
      <LoadingSignal />
      <div className="h-14 rounded-xl bg-slate-100" />
      <div className="h-9 rounded-lg bg-slate-100" />
      <div className="h-8 w-2/3 rounded-lg bg-slate-100" />
      <div className="h-[32rem] rounded-xl bg-slate-100" />
    </div>
  );
}
