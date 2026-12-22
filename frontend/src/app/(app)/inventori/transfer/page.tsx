import type { Metadata } from "next";
import Link from "next/link";
import { ArrowsRightLeftIcon, PlusIcon } from "@heroicons/react/24/outline";
import type { TransferList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { TransfersView } from "@/components/inventory/transfers/transfers-view";

export const metadata: Metadata = { title: "Transfer Antar Gudang" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/transfer">) {
  const data = await apiFetch<TransferList>(`/inventory/transfers${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Transfer Antar Gudang"
        description="Kirim stok dari satu gudang ke gudang lain. Stok tercatat dalam perjalanan sampai gudang tujuan mengonfirmasi terima."
        icon={ArrowsRightLeftIcon}
      >
        {data.can.create && (
          <Link href="/inventori/transfer/baru" className="btn-primary">
            <PlusIcon className="size-5" /> Buat Transfer
          </Link>
        )}
      </InventoryPageHead>
      <TransfersView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
