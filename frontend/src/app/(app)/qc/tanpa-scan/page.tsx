import type { Metadata } from "next";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { QcExemptList } from "@/lib/types";
import { QcPageHead, QcTabs } from "@/components/qc/qc-page";
import { ExemptView } from "@/components/qc/exempt-view";

export const metadata: Metadata = { title: "SKU Tanpa Scan QC" };
export const dynamic = "force-dynamic";

export default async function ExemptPage({ searchParams }: PageProps<"/qc/tanpa-scan">) {
  const data = await apiFetch<QcExemptList>(`/sales/qc-exempt${toQuery(await searchParams)}`);

  return (
    <>
      <QcPageHead
        crumb="SKU Tanpa Scan"
        description="SKU di daftar ini tidak perlu di-scan saat QC kemas (cth. hadiah, bonus, bahan kemasan). Barisnya otomatis dianggap cocok, stok tetap keluar seperti biasa."
      />
      <QcTabs active="exempt" />
      <ExemptView data={data} />
    </>
  );
}
