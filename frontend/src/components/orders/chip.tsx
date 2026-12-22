import Link from "next/link";
import clsx from "clsx";
import type { ReactNode } from "react";

export const pill = "inline-flex max-w-56 items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs whitespace-nowrap transition";
export const pillOn = "border-brand-500 bg-brand-50 font-medium text-brand-700";
export const pillOff = "border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:text-slate-900";

/** Chip filter (pill) yang mengarah ke daftar dengan query baru. */
export function Chip({ href, active, title, children, className, hidden = false }: { href: string; active: boolean; title?: string; children: ReactNode; className?: string; hidden?: boolean }) {
  return (
    <Link href={href} title={title} className={clsx(pill, active ? pillOn : pillOff, hidden && "hidden", className)}>
      {children}
    </Link>
  );
}

/** Baris filter: label kiri, chip di kanan. */
export function ChipRow({ label, children, testId }: { label: string; children: ReactNode; testId?: string }) {
  return (
    <div className="flex flex-col gap-1.5 sm:flex-row sm:items-start">
      <span className="w-20 shrink-0 pt-1 text-xs text-slate-500">{label}</span>
      <div className="flex flex-1 flex-wrap items-center gap-1.5" data-testid={testId}>
        {children}
      </div>
    </div>
  );
}
