import type { Metadata } from "next";
import { cache } from "react";
import { notFound, redirect } from "next/navigation";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import { ApiError, apiFetch } from "@/lib/api";
import type { QcScan } from "@/lib/types";
import { ScanView } from "@/components/qc/scan-view";

export const dynamic = "force-dynamic";

const load = cache(async (id: string): Promise<QcScan> => {
  if (!/^\d+$/.test(id)) notFound();
  try {
    return await apiFetch<QcScan>(`/sales/qc/${id}`);
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) notFound();
    throw err;
  }
});

export async function generateMetadata({ params }: PageProps<"/qc/[id]">): Promise<Metadata> {
  const { id } = await params;
  const data = await load(id);

  return { title: `QC ${data.order.number}` };
}

export default async function QcScanPage({ params }: PageProps<"/qc/[id]">) {
  const { id } = await params;
  const data = await load(id);

  // Bukan Sedang Diambil: kembali ke antrean, sama seperti halaman Blade.
  if (data.not_picking) redirect(`/qc?notice=${encodeURIComponent(data.not_picking)}`);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/qc" className="hover:text-slate-700">
          QC Kemas
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.order.number}</span>
      </div>
      <ScanView data={data} />
    </>
  );
}
