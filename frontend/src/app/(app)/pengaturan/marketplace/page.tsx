import type { Metadata } from "next";
import type { MarketplaceSettingsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { MarketplaceSettingsView } from "@/components/marketplace/marketplace-settings-view";

export const metadata: Metadata = { title: "Pengaturan Marketplace" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/pengaturan/marketplace">) {
  const data = await apiFetch<MarketplaceSettingsPage>(`/marketplace/settings${toQuery(await searchParams)}`);

  return <MarketplaceSettingsView key={JSON.stringify([data.tab, data.shopee?.environment, data.tiktok?.app_key])} data={data} />;
}
