import type { Metadata } from "next";
import { ArrowDownTrayIcon, CheckBadgeIcon } from "@heroicons/react/24/outline";
import type { ProductStatusPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { MarketplacePageHead } from "@/components/marketplace/marketplace-page";
import { SyncProductsButton } from "@/components/marketplace/sync-products-button";
import { ProductStatusView } from "@/components/marketplace/product-status-view";

export const metadata: Metadata = { title: "Status Produk Marketplace" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/marketplace/status-produk">) {
  const data = await apiFetch<ProductStatusPage>(`/marketplace/products${toQuery(await searchParams)}`);

  return (
    <>
      <MarketplacePageHead
        title="Status Produk Marketplace"
        description="Varian dan paket Optima yang sudah atau belum terhubung ke toko Shopee dan TikTok, beserta stok terakhir yang dikirim."
        icon={CheckBadgeIcon}
      >
        <a href={data.urls.export} className="btn-secondary" title="Unduh Excel sesuai filter yang sedang dipakai">
          <ArrowDownTrayIcon className="size-5" /> Ekspor
        </a>
        <SyncProductsButton button={data.sync_products} />
      </MarketplacePageHead>
      <ProductStatusView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
