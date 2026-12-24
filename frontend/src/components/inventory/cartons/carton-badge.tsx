import clsx from "clsx";

const COLORS: Record<string, string> = {
  emerald: "bg-emerald-50 text-emerald-700",
  amber: "bg-amber-50 text-amber-700",
  sky: "bg-sky-50 text-sky-700",
  violet: "bg-violet-50 text-violet-700",
  rose: "bg-rose-50 text-rose-700",
  slate: "bg-slate-100 text-slate-600",
};

/** Pil status koli / jenis kejadian, warnanya dari server (Carton::STATUSES / CartonEvent::TYPES). */
export function CartonBadge({ label, color, hint }: { label: string; color: string; hint?: string }) {
  return (
    <span className={clsx("inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap", hint && "cursor-help", COLORS[color] ?? COLORS.slate)} data-hint={hint || undefined}>
      {label}
    </span>
  );
}
