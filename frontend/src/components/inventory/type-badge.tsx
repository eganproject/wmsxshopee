import clsx from "clsx";
import type { MovementType } from "@/lib/types";

const COLORS: Record<string, string> = {
  emerald: "bg-emerald-50 text-emerald-700",
  rose: "bg-rose-50 text-rose-700",
  sky: "bg-sky-50 text-sky-700",
  amber: "bg-amber-50 text-amber-700",
  violet: "bg-violet-50 text-violet-700",
};

/** Label jenis mutasi stok (padanan x-inventory.type-badge). */
export function TypeBadge({ type }: { type: MovementType }) {
  return (
    <span
      className={clsx("inline-flex cursor-help items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap", COLORS[type.color] ?? "bg-slate-100 text-slate-600")}
      title={type.hint ?? undefined}
    >
      {type.label}
    </span>
  );
}
