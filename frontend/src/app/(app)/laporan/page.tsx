import type { Metadata } from "next";
import { ChartBarIcon, ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { ReportIndex } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { ReportIndexView } from "@/components/reports/report-index";

export const metadata: Metadata = { title: "Laporan" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<ReportIndex>("/reports");

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">Laporan</span>
      </div>
      <div className="mb-6 flex items-start gap-3">
        <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
          <ChartBarIcon className="size-6" />
        </span>
        <div>
          <h1 className="text-xl font-semibold text-slate-900">Laporan</h1>
          <p className="mt-0.5 text-sm text-slate-500">
            Semua laporan stok dalam satu tempat: posisi stok, pergerakan barang dan perencanaan pembelian. Di dalam tiap laporan ada tab untuk pindah ke laporan lain.
          </p>
        </div>
      </div>
      <ReportIndexView data={data} />
    </>
  );
}
