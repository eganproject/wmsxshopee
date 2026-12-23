import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { ReturnDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { ReturnDetailView } from "@/components/sales/returns/return-detail";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<ReturnDetail>(`/sales/returns/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/retur/[id]">): Promise<Metadata> {
  return { title: (await load((await params).id)).return.number };
}

export default async function Page({ params }: PageProps<"/retur/[id]">) {
  const data = await load((await params).id);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <span>Penjualan</span>
        <ChevronRightIcon className="size-3.5" />
        <Link href="/retur" className="hover:text-slate-700">
          Retur Penjualan
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.return.number}</span>
      </div>
      <ReturnDetailView data={data} />
    </>
  );
}
