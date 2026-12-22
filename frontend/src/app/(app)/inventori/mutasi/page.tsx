import type { Metadata } from "next";
import { ArrowsRightLeftIcon } from "@heroicons/react/24/outline";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { MovementList } from "@/lib/types";
import { InventoryPageHead, InventoryTabs } from "@/components/inventory/inventory-page";
import { MovementsView } from "@/components/inventory/movements-view";

export const metadata: Metadata = { title: "Mutasi Stok" };
export const dynamic = "force-dynamic";

export default async function MovementsPage({ searchParams }: PageProps<"/inventori/mutasi">) {
  const data = await apiFetch<MovementList>(`/inventory/movements${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Mutasi Stok"
        description="Dokumen barang masuk, keluar, transfer antar lokasi dan penyesuaian."
        icon={ArrowsRightLeftIcon}
        exportUrl={data.urls.export}
        createMenu={data.create_menu}
      />
      <InventoryTabs active="movements" />
      <MovementsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
