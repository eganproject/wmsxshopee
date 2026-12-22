import type { ReactNode } from "react";
import Link from "next/link";
import clsx from "clsx";
import { ArrowDownTrayIcon, ArrowsRightLeftIcon, ChevronRightIcon, DocumentDuplicateIcon, HandRaisedIcon, HomeIcon, NoSymbolIcon, ViewfinderCircleIcon } from "@heroicons/react/24/outline";

export type QcTab = "queue" | "substitutions" | "manual" | "duplicates" | "exempt";

const TABS: {
  key: QcTab;
  label: string;
  href: string;
  icon: typeof ViewfinderCircleIcon;
}[] = [
  {
    key: "queue",
    label: "Antrean QC",
    href: "/qc",
    icon: ViewfinderCircleIcon,
  },
  {
    key: "substitutions",
    label: "Substitusi SKU",
    href: "/qc/substitusi",
    icon: ArrowsRightLeftIcon,
  },
  {
    key: "manual",
    label: "Hitung Manual",
    href: "/qc/hitung-manual",
    icon: HandRaisedIcon,
  },
  {
    key: "duplicates",
    label: "Scan Resi Ganda",
    href: "/qc/scan-ganda",
    icon: DocumentDuplicateIcon,
  },
  {
    key: "exempt",
    label: "SKU Tanpa Scan",
    href: "/qc/tanpa-scan",
    icon: NoSymbolIcon,
  },
];

/** Navigasi tab QC Kemas (padanan x-sales.qc-tabs). */
export function QcTabs({ active }: { active: QcTab }) {
  return (
    <nav className="mb-6 flex gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm" aria-label="Halaman QC">
      {TABS.map((tab) => (
        <Link
          key={tab.key}
          href={tab.href}
          aria-current={tab.key === active ? "page" : undefined}
          className={clsx(
            "flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium whitespace-nowrap transition",
            tab.key === active ? "bg-brand-50 text-brand-700" : "text-slate-600 hover:bg-slate-50 hover:text-slate-900",
          )}
        >
          <tab.icon className="size-5" /> {tab.label}
        </Link>
      ))}
    </nav>
  );
}

/** Remah roti + kepala halaman yang sama untuk semua tab QC. */
export function QcPageHead({ crumb, description, exportUrl, children }: { crumb: string | null; description: string; exportUrl?: string; children?: ReactNode }) {
  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        {crumb ? (
          <>
            <Link href="/qc" className="hover:text-slate-700">
              QC Kemas
            </Link>
            <ChevronRightIcon className="size-3.5" />
            <span className="font-medium text-slate-700">{crumb}</span>
          </>
        ) : (
          <>
            <span>Penjualan</span>
            <ChevronRightIcon className="size-3.5" />
            <span className="font-medium text-slate-700">QC Kemas</span>
          </>
        )}
      </div>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
            <ViewfinderCircleIcon className="size-6" />
          </span>
          <div>
            <h1 className="text-xl font-semibold text-slate-900">QC Kemas</h1>
            <p className="mt-0.5 text-sm text-slate-500">{description}</p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {exportUrl && (
            <a href={exportUrl} className="btn-secondary" title="Unduh Excel sesuai filter yang sedang dipakai">
              <ArrowDownTrayIcon className="size-5" /> Ekspor
            </a>
          )}
          {children}
        </div>
      </div>
    </>
  );
}

/** Tautan nomor pesanan ke halaman detail (bila punya izin lihat). */
export function OrderLink({ order }: { order: { number: string; url: string | null } | null }) {
  if (!order) return <span className="text-slate-400">—</span>;

  return order.url ? (
    <a href={order.url} className="font-medium text-brand-700 hover:underline">
      {order.number}
    </a>
  ) : (
    <>{order.number}</>
  );
}
