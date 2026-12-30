import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { TransferDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { TransferDetailView } from "@/components/inventory/transfers/transfer-detail";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<TransferDetail>(`/inventory/transfers/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/transfer/[id]">): Promise<Metadata> {
  return { title: (await load((await params).id)).transfer.number };
}

export default async function Page({ params, searchParams }: PageProps<"/inventori/transfer/[id]">) {
  const data = await load((await params).id);
  // ?cetak=1 dari Kirim Transfer: surat jalan langsung dibuka ke dialog cetak.
  const autoPrint = (await searchParams).cetak === "1";

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/transfer" className="hover:text-slate-700">
          Transfer Antar Gudang
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.transfer.number}</span>
      </div>
      <TransferDetailView data={data} autoPrint={autoPrint} />
    </>
  );
}
