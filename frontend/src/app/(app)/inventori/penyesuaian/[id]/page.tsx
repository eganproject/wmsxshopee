import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { AdjustmentDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { AdjustmentDetailView } from "@/components/inventory/adjustments/adjustment-detail";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<AdjustmentDetail>(`/inventory/adjustments/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/penyesuaian/[id]">): Promise<Metadata> {
  return { title: (await load((await params).id)).adjustment.number };
}

export default async function Page({ params }: PageProps<"/inventori/penyesuaian/[id]">) {
  const data = await load((await params).id);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/penyesuaian" className="hover:text-slate-700">
          Penyesuaian Stok
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.adjustment.number}</span>
      </div>
      <AdjustmentDetailView data={data} />
    </>
  );
}
