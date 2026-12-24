import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { StockRequestDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { StockRequestDetailView } from "@/components/inventory/requests/request-detail";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<StockRequestDetail>(`/inventory/requests/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/permintaan/[id]">): Promise<Metadata> {
  return { title: (await load((await params).id)).request.number };
}

export default async function Page({ params }: PageProps<"/inventori/permintaan/[id]">) {
  const data = await load((await params).id);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/permintaan" className="hover:text-slate-700">
          Permintaan Barang
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.request.number}</span>
      </div>
      <StockRequestDetailView data={data} />
    </>
  );
}
