import Link from "next/link";
import clsx from "clsx";
import { num } from "@/lib/format";

export type BarcodeTab = "aliases" | "misses";

/** Sub-tab halaman Barcode: Barcode Alias → Barcode Tidak Dikenali (dengan jumlah yang belum selesai). */
export function BarcodeTabs({ active, openMisses }: { active: BarcodeTab; openMisses: number }) {
  const tabs: { key: BarcodeTab; label: string; href: string }[] = [
    { key: "aliases", label: "Barcode Alias", href: "/master/barcodes" },
    { key: "misses", label: "Barcode Tidak Dikenali", href: "/master/barcodes/tidak-dikenali" },
  ];

  return (
    <nav className="mb-5 flex gap-5 overflow-x-auto border-b border-slate-200" aria-label="Barcode">
      {tabs.map((tab) => (
        <Link
          key={tab.key}
          href={tab.href}
          aria-current={tab.key === active ? "page" : undefined}
          className={clsx(
            "-mb-px flex items-center gap-1.5 border-b-[1.5px] pt-1 pb-2.5 text-sm whitespace-nowrap transition",
            tab.key === active ? "border-slate-900 text-slate-900" : "border-transparent text-slate-500 hover:text-slate-900",
          )}
        >
          {tab.label}
          {tab.key === "misses" && openMisses > 0 && (
            <span className="rounded-full bg-rose-100 px-1.5 text-xs font-medium text-rose-700" data-testid="open-misses">
              {num(openMisses)}
            </span>
          )}
        </Link>
      ))}
    </nav>
  );
}
