import type { Metadata } from "next";
import { AdjustmentsHorizontalIcon, ArrowUpTrayIcon } from "@heroicons/react/24/outline";
import type { SkuSettingsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { InventoryPageHead, InventoryTabs } from "@/components/inventory/inventory-page";
import { SkuSettingsView } from "@/components/inventory/sku-settings-view";

export const metadata: Metadata = { title: "SKU per Gudang" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/inventori/sku-gudang">) {
  const data = await apiFetch<SkuSettingsPage>(`/inventory/sku-settings${toQuery(await searchParams)}`);

  return (
    <>
      <InventoryPageHead
        title="SKU per Gudang"
        description="Atur stok minimum/maksimum dan lokasi tetap (bin) setiap SKU di masing-masing gudang. Stok minimum dipakai notifikasi Stok menipis, laporan Stok Minimum, Saran Pembelian dan saran isi ulang dari gudang cadangan."
        icon={AdjustmentsHorizontalIcon}
      >
        {data.can.edit && (
          <a href={data.urls.import} className="btn-secondary">
            <ArrowUpTrayIcon className="size-5" /> Import
          </a>
        )}
      </InventoryPageHead>
      <InventoryTabs active="settings" />
      <SkuSettingsView key={JSON.stringify([data.query, data.rows.map((r) => r.id)])} data={data} />
    </>
  );
}
