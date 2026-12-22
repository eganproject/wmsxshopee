import type { Metadata } from "next";
import { ExclamationTriangleIcon } from "@heroicons/react/24/outline";
import type { DamagedLedgerList } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead } from "@/components/inventory/inventory-page";
import { DamagedCreateMenu, DamagedTabs } from "@/components/inventory/damaged/damaged-shared";
import { LedgerView } from "@/components/inventory/damaged/ledger-view";

export const metadata: Metadata = { title: "Kartu Stok Rusak" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/stok-rusak/kartu">) {
  const data = await apiFetch<DamagedLedgerList>(`/inventory/damaged/ledger${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="Kartu Stok Rusak"
        description="Riwayat barang rusak masuk dan keluar per SKU, lengkap dengan dokumen sumbernya."
        icon={ExclamationTriangleIcon}
        crumb={{ label: "Stok Rusak", href: "/inventori/stok-rusak" }}
        exportUrl={data.urls.export}
      >
        <DamagedCreateMenu items={data.create_menu} />
      </InventoryPageHead>
      <DamagedTabs active="ledger" warehouse={data.query.warehouse} />
      <LedgerView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
