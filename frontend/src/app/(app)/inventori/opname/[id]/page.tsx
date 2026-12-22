import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { CountDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { CountDetailView } from "@/components/inventory/counts/count-detail";
import { CountSheet } from "@/components/inventory/counts/count-sheet";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<CountDetail>(`/inventory/counts/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/opname/[id]">): Promise<Metadata> {
  return { title: (await load((await params).id)).count.number };
}

/** Draft menampilkan lembar hitung yang bisa diisi; yang sudah diposting menampilkan hasil akhir. */
export default async function Page({ params }: PageProps<"/inventori/opname/[id]">) {
  const data = await load((await params).id);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/opname" className="hover:text-slate-700">
          Stock Opname
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.count.number}</span>
      </div>
      {data.count.is_draft && data.sheet ? <CountSheet key={JSON.stringify(data.sheet.lines)} data={data} /> : <CountDetailView data={data} />}
    </>
  );
}
