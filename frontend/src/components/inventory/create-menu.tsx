"use client";

import { useEffect, useRef, useState } from "react";
import { AdjustmentsHorizontalIcon, ArrowUpTrayIcon, ArrowsRightLeftIcon, ChevronDownIcon, PlusIcon, QuestionMarkCircleIcon } from "@heroicons/react/24/outline";
import type { CreateMenuItem } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";

const ICONS: Record<string, typeof PlusIcon> = {
  "heroicon-o-arrows-right-left": ArrowsRightLeftIcon,
  "heroicon-o-adjustments-horizontal": AdjustmentsHorizontalIcon,
  "heroicon-o-arrow-up-tray": ArrowUpTrayIcon,
};

/** Tombol "Catat Mutasi" dengan pilihan jenis sesuai hak akses (padanan x-inventory.create-menu). Tautan /app dinavigasi client-side, sisanya (impor) halaman Blade. */
export function CreateMenu({ items }: { items: CreateMenuItem[] }) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const onClick = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && setOpen(false);
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setOpen(false);
    document.addEventListener("mousedown", onClick);
    document.addEventListener("keydown", onKey);

    return () => {
      document.removeEventListener("mousedown", onClick);
      document.removeEventListener("keydown", onKey);
    };
  }, [open]);

  return (
    <div ref={ref} className="relative">
      <button type="button" className="btn-primary" onClick={() => setOpen(!open)} aria-expanded={open} aria-haspopup="menu">
        <PlusIcon className="size-5" /> Catat Mutasi <ChevronDownIcon className="size-4" />
      </button>
      {open && (
        <div role="menu" className="absolute right-0 z-20 mt-2 w-64 overflow-hidden rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
          {items.map((item, i) => {
            const Icon = ICONS[item.icon] ?? QuestionMarkCircleIcon;
            const divider = i > 0 && item.icon === "heroicon-o-arrow-up-tray";

            return (
              <div key={item.url}>
                {divider && <div className="my-1 border-t border-slate-100" />}
                <AppLink href={item.url} role="menuitem" className="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-100" onClick={() => setOpen(false)}>
                  <Icon className="size-5 shrink-0 text-slate-400" />
                  <span>
                    {item.label}
                    {item.hint && <span className="block text-xs text-slate-400">{item.hint}</span>}
                  </span>
                </AppLink>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
