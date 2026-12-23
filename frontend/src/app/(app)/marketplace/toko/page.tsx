import type { Metadata } from "next";
import { BuildingStorefrontIcon, CheckBadgeIcon, KeyIcon } from "@heroicons/react/24/outline";
import type { MarketplaceShopsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { AppLink } from "@/components/ui/app-link";
import { MarketplacePageHead } from "@/components/marketplace/marketplace-page";
import { SyncProductsButton } from "@/components/marketplace/sync-products-button";
import { ShopsView } from "@/components/marketplace/shops-view";

export const metadata: Metadata = { title: "Toko Marketplace" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/marketplace/toko">) {
  const data = await apiFetch<MarketplaceShopsPage>(`/marketplace/shops${toQuery(await searchParams)}`);

  return (
    <>
      <MarketplacePageHead title="Toko Marketplace" description="Semua toko Shopee dan TikTok Shop milik sendiri yang terhubung, masing-masing dikirim dari satu gudang." icon={BuildingStorefrontIcon}>
        <SyncProductsButton button={data.sync_products} />
        <AppLink href={data.urls.products} className="btn-secondary">
          <CheckBadgeIcon className="size-5" /> Status Produk
        </AppLink>
        {data.can.settings && (
          <AppLink href={data.urls.settings} className="btn-secondary">
            <KeyIcon className="size-5" /> Pengaturan
          </AppLink>
        )}
      </MarketplacePageHead>
      <ShopsView key={JSON.stringify([data.query, data.rows.map((r) => [r.key, r.warehouse_id, r.stock_push, r.process_orders])])} data={data} />
    </>
  );
}
