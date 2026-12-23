import { ArrowDownTrayIcon } from "@heroicons/react/24/outline";
import { PageHead, type PageHeadProps } from "@/components/ui/page-head";

/** Kepala halaman modul Penjualan: remah "Penjualan" (tanpa tautan, seperti Blade) + tombol Ekspor opsional. */
export function SalesPageHead({ exportUrl, children, crumbs = [], ...props }: Omit<PageHeadProps, "crumb"> & { exportUrl?: string }) {
  return (
    <PageHead {...props} crumb={{ label: "Penjualan" }} crumbs={crumbs}>
      {exportUrl && (
        <a href={exportUrl} className="btn-secondary" title="Unduh Excel sesuai filter yang sedang dipakai">
          <ArrowDownTrayIcon className="size-5" /> Ekspor
        </a>
      )}
      {children}
    </PageHead>
  );
}
