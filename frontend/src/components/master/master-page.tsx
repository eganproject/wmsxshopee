import type { ComponentType, ReactNode, SVGProps } from "react";
import Link from "next/link";
import clsx from "clsx";
import { ChevronRightIcon, CubeIcon, GiftIcon, HomeIcon, QrCodeIcon, ScaleIcon } from "@heroicons/react/24/outline";

type Crumb = { label: string; href?: string };

type HeadProps = {
  title: string;
  description?: string;
  icon: ComponentType<SVGProps<SVGSVGElement>>;
  crumbs: Crumb[];
  children?: ReactNode;
};

/** Remah roti + kepala halaman Master Data; tombol aksi di kanan lewat children. */
export function MasterPageHead({ title, description, icon: Icon, crumbs, children }: HeadProps) {
  return (
    <>
      <div className="-mt-1 mb-4 flex flex-wrap items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        {crumbs.map((crumb, i) => (
          <span key={i} className="flex items-center gap-1.5">
            <ChevronRightIcon className="size-3.5" />
            {crumb.href ? (
              <Link href={crumb.href} className="hover:text-slate-700">
                {crumb.label}
              </Link>
            ) : (
              <span className={clsx(i === crumbs.length - 1 && "font-medium text-slate-700")}>{crumb.label}</span>
            )}
          </span>
        ))}
      </div>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
            <Icon className="size-6" />
          </span>
          <div>
            <h1 className="text-xl font-semibold text-slate-900">{title}</h1>
            {description && <p className="mt-0.5 text-sm text-slate-500">{description}</p>}
          </div>
        </div>
        {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
      </div>
    </>
  );
}

export type ProductTab = "products" | "bundles" | "barcodes" | "units";

/** Navigasi master produk: Produk → Produk Paket → Barcode (masih Blade) → Satuan. */
export function ProductTabs({ active, barcodesUrl = "/master/barcodes" }: { active: ProductTab; barcodesUrl?: string }) {
  const tabs: { key: ProductTab; label: string; href: string; external?: boolean; icon: ComponentType<SVGProps<SVGSVGElement>> }[] = [
    { key: "products", label: "Produk", href: "/master/produk", icon: CubeIcon },
    { key: "bundles", label: "Produk Paket", href: "/master/produk/paket", icon: GiftIcon },
    { key: "barcodes", label: "Barcode", href: barcodesUrl, external: true, icon: QrCodeIcon },
    { key: "units", label: "Satuan", href: "/master/produk/satuan", icon: ScaleIcon },
  ];

  return (
    <nav className="mb-6 flex gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1 shadow-sm" aria-label="Master produk">
      {tabs.map((tab) => {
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
          <Link key={tab.key} href={tab.href} className={className} aria-current={tab.key === active ? "page" : undefined}>
            {content}
          </Link>
        );
      })}
    </nav>
  );
}

export type WarehouseTab = "warehouses" | "zones" | "racks" | "locations";

/** Navigasi master struktur gudang: Gudang → Zona → Rak → Lokasi Bin. */
export function WarehouseTabs({ active }: { active: WarehouseTab }) {
  const tabs: { key: WarehouseTab; label: string; href: string }[] = [
    { key: "warehouses", label: "Gudang", href: "/master/gudang" },
    { key: "zones", label: "Zona", href: "/master/gudang/zona" },
    { key: "racks", label: "Rak", href: "/master/gudang/rak" },
    { key: "locations", label: "Lokasi Bin", href: "/master/gudang/lokasi" },
  ];

  return (
    <nav className="mb-5 flex gap-5 overflow-x-auto border-b border-slate-200" aria-label="Struktur gudang">
      {tabs.map((tab) => (
        <Link
          key={tab.key}
          href={tab.href}
          aria-current={tab.key === active ? "page" : undefined}
          className={clsx(
            "-mb-px border-b-[1.5px] pt-1 pb-2.5 text-sm whitespace-nowrap transition",
            tab.key === active ? "border-slate-900 text-slate-900" : "border-transparent text-slate-500 hover:text-slate-900",
          )}
        >
          {tab.label}
        </Link>
      ))}
    </nav>
  );
}

/** Badge Aktif / Nonaktif (padanan x-status-badge). */
export function StatusBadge({ active }: { active: boolean }) {
  return active ? (
    <span className="inline-flex cursor-help items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700" title="Bisa dipilih dan dipakai di transaksi baru.">
      Aktif
    </span>
  ) : (
    <span
      className="inline-flex cursor-help items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"
      title="Disembunyikan dari pilihan transaksi baru. Data dan riwayatnya tetap tersimpan."
    >
      Nonaktif
    </span>
  );
}

export const STATUS_HINT = "Data nonaktif tidak bisa dipilih di transaksi baru, tapi riwayatnya tetap tersimpan.";
