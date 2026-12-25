import Link from "next/link";
import clsx from "clsx";
import { DocumentTextIcon, Squares2X2Icon } from "@heroicons/react/24/outline";

const TABS = [
    {
        key: "documents",
        label: "Per Dokumen",
        href: "/inventori/permintaan",
        icon: DocumentTextIcon,
        hint: "Daftar nomor permintaan (PB).",
    },
    {
        key: "sku",
        label: "Per SKU",
        href: "/inventori/permintaan/per-sku",
        icon: Squares2X2Icon,
        hint: "Sisa permintaan digabung per SKU untuk gudang pemasok.",
    },
] as const;

/** Pengalih tampilan Permintaan Barang: per dokumen PB atau per SKU (untuk gudang pemasok). */
export function RequestsViewTabs({
    active,
}: {
    active: (typeof TABS)[number]["key"];
}) {
    return (
        <nav
            className="mb-4 inline-flex gap-1 rounded-xl border border-slate-200 bg-white p-1 shadow-sm"
            aria-label="Tampilan permintaan"
            data-testid="requests-view-tabs"
        >
            {TABS.map((tab) => (
                <Link
                    key={tab.key}
                    href={tab.href}
                    title={tab.hint}
                    aria-current={tab.key === active ? "page" : undefined}
                    className={clsx(
                        "flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium whitespace-nowrap transition",
                        tab.key === active
                            ? "bg-brand-50 text-brand-700"
                            : "text-slate-600 hover:bg-slate-50 hover:text-slate-900",
                    )}
                >
                    <tab.icon className="size-5" /> {tab.label}
                </Link>
            ))}
        </nav>
    );
}
