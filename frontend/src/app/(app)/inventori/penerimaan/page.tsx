import type { Metadata } from "next";
import Link from "next/link";
import { InboxArrowDownIcon, PlusIcon } from "@heroicons/react/24/outline";
import type { ReceiptList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { ReceiptsView } from "@/components/inventory/receipts/receipts-view";

export const metadata: Metadata = { title: "Penerimaan Barang" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/penerimaan">) {
  const data = await apiFetch<ReceiptList>(`/inventory/receipts${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Penerimaan Barang"
        description="Catat barang yang datang dari supplier. Stok bertambah setelah penerimaan dikonfirmasi diterima."
        icon={InboxArrowDownIcon}
        exportUrl={data.urls.export}
      >
        {data.can.create && (
          <Link href="/inventori/penerimaan/baru" className="btn-primary">
            <PlusIcon className="size-5" /> Catat Penerimaan
          </Link>
        )}
      </InventoryPageHead>
      <ReceiptsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
