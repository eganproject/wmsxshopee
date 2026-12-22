import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { DamagedDocumentDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { DamagedDocumentDetailView } from "@/components/inventory/damaged/document-detail";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<DamagedDocumentDetail>(`/inventory/damaged/documents/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/stok-rusak/dokumen/[id]">): Promise<Metadata> {
  return { title: (await load((await params).id)).document.number };
}

export default async function Page({ params }: PageProps<"/inventori/stok-rusak/dokumen/[id]">) {
  const data = await load((await params).id);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/stok-rusak" className="hover:text-slate-700">
          Stok Rusak
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/stok-rusak/dokumen" className="hover:text-slate-700">
          Dokumen
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.document.number}</span>
      </div>
      <DamagedDocumentDetailView data={data} />
    </>
  );
}
