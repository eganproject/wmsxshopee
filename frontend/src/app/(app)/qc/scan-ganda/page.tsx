import type { Metadata } from "next";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { QcDuplicateLog } from "@/lib/types";
import { QcPageHead, QcTabs } from "@/components/qc/qc-page";
import { LogFilters } from "@/components/qc/log-filters";
import { DuplicatesTable, LogPagination } from "@/components/qc/log-tables";
import { SelectInput } from "@/components/ui/select-input";

export const metadata: Metadata = { title: "Scan Resi Ganda" };
export const dynamic = "force-dynamic";

export default async function DuplicatesPage({ searchParams }: PageProps<"/qc/scan-ganda">) {
  const data = await apiFetch<QcDuplicateLog>(`/sales/qc-log/duplicates${toQuery(await searchParams)}`);

  return (
    <>
      <QcPageHead
        crumb="Scan Resi Ganda"
        description="Resi yang di-scan lagi di QC kemas atau serah terima padahal sudah lolos QC / sudah dikirim. Cek kemungkinan paket dobel atau label tercetak ulang."
        exportUrl={data.export_url}
      />
      <QcTabs active="duplicates" />
      <div className="card">
        <LogFilters data={data} path="/qc/scan-ganda" placeholder="Cari resi atau no. SO...">
          <SelectInput name="context" defaultValue={data.query.context ?? ""} className="form-input lg:w-44" aria-label="Tempat scan">
            <option value="">Semua tempat scan</option>
            {data.contexts.map((c) => (
              <option key={c.value} value={c.value}>
                {c.label}
              </option>
            ))}
          </SelectInput>
        </LogFilters>
        <DuplicatesTable data={data} />
        <LogPagination pagination={data.pagination} query={data.query} path="/qc/scan-ganda" />
      </div>
    </>
  );
}
