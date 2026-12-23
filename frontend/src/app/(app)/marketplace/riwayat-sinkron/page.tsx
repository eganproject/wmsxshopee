import type { Metadata } from "next";
import { ArrowPathIcon } from "@heroicons/react/24/outline";
import type { SyncLogsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { MarketplacePageHead } from "@/components/marketplace/marketplace-page";
import { SyncLogsActions, SyncLogsView } from "@/components/marketplace/sync-logs-view";

export const metadata: Metadata = { title: "Riwayat Sinkron Marketplace" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/marketplace/riwayat-sinkron">) {
  const data = await apiFetch<SyncLogsPage>(`/marketplace/sync-logs${toQuery(await searchParams)}`);

  return (
    <>
      <MarketplacePageHead title="Riwayat Sinkron" description="Setiap sinkron pesanan, retur, stok dan produk per toko, serta push yang masuk dari Shopee dan TikTok." icon={ArrowPathIcon}>
        <SyncLogsActions data={data} />
      </MarketplacePageHead>
      <SyncLogsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
