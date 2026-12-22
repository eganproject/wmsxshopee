import type { Metadata } from "next";
import { DocumentChartBarIcon } from "@heroicons/react/24/outline";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import type { StockCard } from "@/lib/types";
import { InventoryPageHead, InventoryTabs } from "@/components/inventory/inventory-page";
import { StockCardView } from "@/components/inventory/stock-card-view";

export const metadata: Metadata = { title: "Kartu Stok" };
export const dynamic = "force-dynamic";

export default async function StockCardPage({ searchParams }: PageProps<"/inventori/kartu-stok">) {
  const data = await apiFetch<StockCard>(`/inventory/stock-card${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead title="Kartu Stok" description="Riwayat setiap pergerakan stok satu varian beserta saldo berjalannya." icon={DocumentChartBarIcon} createMenu={data.create_menu} />
      <InventoryTabs active="card" />
      <StockCardView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
