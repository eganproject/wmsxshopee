import type { Metadata } from "next";
import { ArchiveBoxIcon } from "@heroicons/react/24/outline";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { StockList } from "@/lib/types";
import { InventoryPageHead, InventoryTabs } from "@/components/inventory/inventory-page";
import { StockView } from "@/components/inventory/stock-view";

export const metadata: Metadata = { title: "Stok" };
export const dynamic = "force-dynamic";

export default async function StocksPage({ searchParams }: PageProps<"/inventori/stok">) {
  const data = await apiFetch<StockList>(`/inventory/stocks${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Stok"
        description="Stok fisik, yang sudah dipesan dan yang masih tersedia per SKU, serta saldo per lokasi bin."
        icon={ArchiveBoxIcon}
        exportUrl={data.urls.export}
        createMenu={data.create_menu}
      />
      <InventoryTabs active="stocks" />
      <StockView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
