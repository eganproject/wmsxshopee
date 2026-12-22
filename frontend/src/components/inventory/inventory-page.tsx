import type { ComponentType, ReactNode, SVGProps } from "react";
import Link from "next/link";
import clsx from "clsx";
import { AdjustmentsHorizontalIcon, ArchiveBoxIcon, ArrowDownTrayIcon, ArrowsRightLeftIcon, ChevronRightIcon, DocumentChartBarIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { CreateMenuItem } from "@/lib/types";
import { CreateMenu } from "./create-menu";

export type InventoryTab = "stocks" | "card" | "movements" | "settings";

const TABS: { key: InventoryTab; label: string; href: string; external?: boolean; icon: ComponentType<SVGProps<SVGSVGElement>> }[] = [
  { key: "stocks", label: "Stok", href: "/inventori/stok", icon: ArchiveBoxIcon },
  { key: "card", label: "Kartu Stok", href: "/inventori/kartu-stok", icon: DocumentChartBarIcon },
  { key: "movements", label: "Mutasi Stok", href: "/inventori/mutasi", icon: ArrowsRightLeftIcon },
  // SKU per Gudang masih Blade (form ubah massal + impor).
  { key: "settings", label: "SKU per Gudang", href: "/inventory/sku-settings", external: true, icon: AdjustmentsHorizontalIcon },
];

/** Navigasi tab inventori (padanan x-inventory.tabs). */
export function InventoryTabs({ active }: { active: InventoryTab }) {
  return (
    <nav className="mb-6 flex gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm" aria-label="Halaman inventori">
      {TABS.map((tab) => {
        const className = clsx(
          "flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium whitespace-nowrap transition",
          tab.key === active ? "bg-brand-50 text-brand-700" : "text-slate-600 hover:bg-slate-50 hover:text-slate-900",
        );
        const content = (
          <>
            <tab.icon className="size-5" /> {tab.label}
          </>
        );

        return tab.external ? (
          <a key={tab.key} href={tab.href} className={className}>
            {content}
          </a>
        ) : (
          <Link key={tab.key} href={tab.href} aria-current={tab.key === active ? "page" : undefined} className={className}>
            {content}
          </Link>
        );
      })}
    </nav>
  );
}

type HeadProps = {
  title: string;
  description: string;
  icon: ComponentType<SVGProps<SVGSVGElement>>;
  crumb?: { label: string; href: string } | null;
  exportUrl?: string;
  createMenu?: CreateMenuItem[];
  children?: ReactNode;
};

/** Remah roti + kepala halaman inventori, dengan tombol Ekspor dan menu Catat Mutasi. */
export function InventoryPageHead({ title, description, icon: Icon, crumb = null, exportUrl, createMenu, children }: HeadProps) {
  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        {crumb ? (
          <Link href={crumb.href} className="hover:text-slate-700">
            {crumb.label}
          </Link>
        ) : (
          <span>Inventori</span>
        )}
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{title}</span>
      </div>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
            <Icon className="size-6" />
          </span>
          <div>
            <h1 className="text-xl font-semibold text-slate-900">{title}</h1>
            <p className="mt-0.5 text-sm text-slate-500">{description}</p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {exportUrl && (
            <a href={exportUrl} className="btn-secondary" title="Unduh Excel sesuai filter yang sedang dipakai">
              <ArrowDownTrayIcon className="size-5" /> Ekspor
            </a>
          )}
          {createMenu && createMenu.length > 0 && <CreateMenu items={createMenu} />}
          {children}
        </div>
      </div>
    </>
  );
}
