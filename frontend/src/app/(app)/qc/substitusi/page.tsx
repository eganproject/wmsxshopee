import type { Metadata } from "next";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { QcSubstitutionLog } from "@/lib/types";
import { QcPageHead, QcTabs } from "@/components/qc/qc-page";
import { LogFilters } from "@/components/qc/log-filters";
import { LogPagination, SubstitutionsTable } from "@/components/qc/log-tables";

export const metadata: Metadata = { title: "Substitusi SKU" };
export const dynamic = "force-dynamic";

export default async function SubstitutionsPage({ searchParams }: PageProps<"/qc/substitusi">) {
  const data = await apiFetch<QcSubstitutionLog>(`/sales/qc-log/substitutions${toQuery(await searchParams)}`);

  return (
    <>
      <QcPageHead crumb="Substitusi SKU" description="Riwayat barang pesanan yang diganti SKU lain saat QC, beserta alasan dan petugasnya." exportUrl={data.export_url} />
      <QcTabs active="substitutions" />
      <div className="card">
        <LogFilters data={data} path="/qc/substitusi" placeholder="Cari no. SO, resi, SKU atau alasan..." />
        <SubstitutionsTable data={data} />
        <LogPagination pagination={data.pagination} query={data.query} path="/qc/substitusi" />
      </div>
    </>
  );
}
