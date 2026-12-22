import type { Metadata } from "next";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { QcManualLog } from "@/lib/types";
import { QcPageHead, QcTabs } from "@/components/qc/qc-page";
import { LogFilters } from "@/components/qc/log-filters";
import { LogPagination, ManualStats, ManualTable } from "@/components/qc/log-tables";

export const metadata: Metadata = { title: "Hitung Manual QC" };
export const dynamic = "force-dynamic";

export default async function ManualPage({ searchParams }: PageProps<"/qc/hitung-manual">) {
  const data = await apiFetch<QcManualLog>(`/sales/qc-log/manual${toQuery(await searchParams)}`);

  return (
    <>
      <QcPageHead
        crumb="Hitung Manual"
        description="Barang yang dihitung lewat tombol + / − di aplikasi (tanpa scan barcode) saat QC, beserta alasan dan petugasnya. Hanya pemilik izin Hitung Manual yang bisa melakukannya."
        exportUrl={data.export_url}
      />
      <QcTabs active="manual" />
      <ManualStats data={data} />
      <div className="card">
        <LogFilters data={data} path="/qc/hitung-manual" placeholder="Cari no. SO, resi, SKU atau alasan..." keep={["user"]} />
        <ManualTable data={data} />
        <LogPagination pagination={data.pagination} query={data.query} path="/qc/hitung-manual" />
      </div>
    </>
  );
}
