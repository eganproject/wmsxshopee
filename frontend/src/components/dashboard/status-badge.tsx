import clsx from "clsx";
import {
  CheckCircleIcon,
  ClipboardDocumentCheckIcon,
  CubeIcon,
  DocumentTextIcon,
  HandRaisedIcon,
  TruckIcon,
  XCircleIcon,
} from "@heroicons/react/24/outline";

const styles: Record<string, { className: string; Icon: typeof CheckCircleIcon }> = {
  draft: { className: "bg-slate-100 text-slate-600", Icon: DocumentTextIcon },
  confirmed: { className: "bg-sky-50 text-sky-700", Icon: ClipboardDocumentCheckIcon },
  picking: { className: "bg-violet-50 text-violet-700", Icon: HandRaisedIcon },
  packed: { className: "bg-amber-50 text-amber-700", Icon: CubeIcon },
  shipped: { className: "bg-emerald-50 text-emerald-700", Icon: TruckIcon },
  completed: { className: "bg-emerald-50 text-emerald-700", Icon: CheckCircleIcon },
  cancelled: { className: "bg-rose-50 text-rose-700", Icon: XCircleIcon },
};

/** Badge status pesanan, warna sama dengan <x-sales.status-badge> di Blade. */
export function StatusBadge({ status, label, hint }: { status: string; label: string; hint?: string | null }) {
  const style = styles[status] ?? styles.draft;

  return (
    <span
      title={hint ?? undefined}
      className={clsx("inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap", style.className)}
    >
      <style.Icon className="size-3.5" /> {label}
    </span>
  );
}
