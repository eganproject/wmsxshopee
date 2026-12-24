import type { Metadata } from "next";
import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import type { DamagedBalanceList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { DamagedCreateMenu, DamagedTabs } from "@/components/inventory/damaged/damaged-shared";
import { BalancesView } from "@/components/inventory/damaged/balances-view";

export const metadata: Metadata = { title: "Stok Rusak" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/stok-rusak">) {
  const params = await searchParams;
  const data = await apiFetch<DamagedBalanceList>(`/inventory/damaged${toQuery(params)}`);

  return (
    <>
      <InventoryPageHead
        title="Stok Rusak"
        description="Barang rusak per gudang, terpisah dari stok baik. Alokasikan lewat dokumen: retur ke supplier, pemusnahan, perbaikan, atau rework / rakit."
        icon={ExclamationTriangleIcon}
        exportUrl={data.urls.export}
      >
        <DamagedCreateMenu items={data.create_menu} />
      </InventoryPageHead>
      <DamagedTabs active="balances" warehouse={data.query.warehouse} />
      <BalancesView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
