import clsx from "clsx";

const colors: Record<string, string> = {
  created: "bg-emerald-50 text-emerald-700",
  updated: "bg-sky-50 text-sky-700",
  deleted: "bg-rose-50 text-rose-700",
  status: "bg-amber-50 text-amber-700",
  login: "bg-slate-100 text-slate-600",
  logout: "bg-slate-100 text-slate-600",
  login_failed: "bg-rose-50 text-rose-700",
};

export function EventBadge({ event, label, className }: { event: string; label: string; className?: string }) {
  return (
    <span className={clsx("inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap", colors[event] ?? "bg-slate-100 text-slate-600", className)}>
      {label}
    </span>
  );
}
