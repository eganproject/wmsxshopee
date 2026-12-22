"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import clsx from "clsx";
import { ChevronDownIcon, DocumentTextIcon, ExclamationTriangleIcon, PlusIcon, PuzzlePieceIcon, TableCellsIcon, TrashIcon, TruckIcon, WrenchScrewdriverIcon } from "@heroicons/react/24/outline";
import type { DamagedCreateItem, DamagedType } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";

export const DAMAGED_PATH = "/inventori/stok-rusak";

const TABS = [
  { key: "balances", label: "Saldo Rusak", href: DAMAGED_PATH, icon: ExclamationTriangleIcon },
  { key: "documents", label: "Dokumen", href: `${DAMAGED_PATH}/dokumen`, icon: DocumentTextIcon },
  { key: "ledger", label: "Kartu Stok Rusak", href: `${DAMAGED_PATH}/kartu`, icon: TableCellsIcon },
] as const;

export type DamagedTab = (typeof TABS)[number]["key"];

/** Navigasi Saldo / Dokumen / Kartu; filter gudang ikut terbawa (padanan x-damaged.tabs). */
export function DamagedTabs({ active, warehouse }: { active: DamagedTab; warehouse?: string }) {
  const suffix = warehouse ? `?warehouse=${encodeURIComponent(warehouse)}` : "";

  return (
    <nav className="mb-6 flex gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm" aria-label="Halaman stok rusak">
      {TABS.map((tab) => (
        <Link
          key={tab.key}
          href={`${tab.href}${suffix}`}
          aria-current={tab.key === active ? "page" : undefined}
          className={clsx(
            "flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium whitespace-nowrap",
            tab.key === active ? "bg-brand-50 text-brand-700" : "text-slate-600 hover:bg-slate-100 hover:text-slate-900",
          )}
        >
          <tab.icon className="size-4.5" /> {tab.label}
        </Link>
      ))}
    </nav>
  );
}

const TYPE_CLASS: Record<string, string> = {
  receipt: "bg-amber-50 text-amber-700",
  return: "bg-amber-50 text-amber-700",
  intake: "bg-rose-50 text-rose-700",
  supplier_return: "bg-sky-50 text-sky-700",
  disposal: "bg-slate-100 text-slate-600",
  repair: "bg-emerald-50 text-emerald-700",
  assembly: "bg-violet-50 text-violet-700",
};

/** Label jenis dokumen / sumber kartu stok rusak (padanan x-damaged.type-badge). */
export function DamagedTypeBadge({ type }: { type: DamagedType }) {
  return (
    <span
      className={clsx("inline-flex cursor-help items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap", TYPE_CLASS[type.key] ?? "bg-slate-100 text-slate-600")}
      title={type.hint ?? undefined}
    >
      {type.label}
    </span>
  );
}

const TYPE_ICON: Record<string, typeof PlusIcon> = {
  intake: ExclamationTriangleIcon,
  supplier_return: TruckIcon,
  disposal: TrashIcon,
  repair: WrenchScrewdriverIcon,
  assembly: PuzzlePieceIcon,
};

/** Tombol "Buat Dokumen" dengan jenis yang boleh dibuat pengguna (padanan x-damaged.create-menu). */
export function DamagedCreateMenu({ items }: { items: DamagedCreateItem[] }) {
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

  if (items.length === 0) return null;

  return (
    <div ref={ref} className="relative">
      <button type="button" className="btn-primary" onClick={() => setOpen(!open)} aria-expanded={open} aria-haspopup="menu" data-testid="create-menu">
        <PlusIcon className="size-5" /> Buat Dokumen <ChevronDownIcon className="size-4" />
      </button>
      {open && (
        <div role="menu" className="absolute right-0 z-20 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
          {items.map((item) => {
            const Icon = TYPE_ICON[item.type] ?? PlusIcon;

            return (
              <AppLink
                key={item.type}
                href={item.url}
                role="menuitem"
                className="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-100"
                onClick={() => setOpen(false)}
              >
                <Icon className="size-5 shrink-0 text-slate-400" /> {item.label}
              </AppLink>
            );
          })}
        </div>
      )}
    </div>
  );
}
