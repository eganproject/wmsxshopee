import type { Metadata } from "next";
import { ArrowsRightLeftIcon } from "@heroicons/react/24/outline";
import type { TransferForm } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { TransferFormView } from "@/components/inventory/transfers/transfer-form";

export const metadata: Metadata = { title: "Buat Transfer" };
export const dynamic = "force-dynamic";

/** Parameter suggest (saran isi ulang), held (pesanan tertahan), from, to mengisi form dari server. */
export default async function Page({ searchParams }: PageProps<"/inventori/transfer/baru">) {
  const params = await searchParams;
  const data = await apiFetch<TransferForm>(`/inventory/transfers/form${toQuery(params)}`);

  return (
    <>
      <InventoryPageHead
        title="Buat Transfer"
        description="Stok gudang asal berkurang saat dikirim dan masuk ke gudang tujuan saat diterima."
        icon={ArrowsRightLeftIcon}
        crumb={{ label: "Transfer Antar Gudang", href: "/inventori/transfer" }}
      />
      <TransferFormView key={JSON.stringify(params)} data={data} />
    </>
  );
}
