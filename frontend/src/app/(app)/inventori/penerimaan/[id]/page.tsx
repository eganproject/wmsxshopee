import type { Metadata } from "next";
import Link from "next/link";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import type { ReceiptDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { ReceiptDetailView } from "@/components/inventory/receipts/receipt-detail";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<ReceiptDetail>(`/inventory/receipts/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/inventori/penerimaan/[id]">): Promise<Metadata> {
  return { title: (await load((await params).id)).receipt.number };
}

export default async function Page({ params }: PageProps<"/inventori/penerimaan/[id]">) {
  const data = await load((await params).id);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <Link href="/inventori/penerimaan" className="hover:text-slate-700">
          Penerimaan Barang
        </Link>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.receipt.number}</span>
      </div>
      <ReceiptDetailView data={data} />
    </>
  );
}
