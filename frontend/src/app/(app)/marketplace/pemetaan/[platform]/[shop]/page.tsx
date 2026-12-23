import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { cache } from "react";
import type { SkuMappingsPage } from "@/lib/types";
import { apiFetch, ApiError } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { SkuMappingsView } from "@/components/marketplace/sku-mappings-view";

export const dynamic = "force-dynamic";

const load = cache(async (platform: string, shop: string, params: Record<string, string | string[] | undefined>) => {
  if (!["shopee", "tiktok"].includes(platform) || !/^\d+$/.test(shop)) notFound();
  try {
    return await apiFetch<SkuMappingsPage>(`/marketplace/shops/${platform}/${shop}/mappings${toQuery(params)}`);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    throw e;
  }
});

type Props = PageProps<"/marketplace/pemetaan/[platform]/[shop]">;

export async function generateMetadata({ params, searchParams }: Props): Promise<Metadata> {
  const { platform, shop } = await params;
  const data = await load(platform, shop, await searchParams);

  return { title: `Pemetaan SKU ${data.platform_name} · ${data.shop.name}` };
}

export default async function Page({ params, searchParams }: Props) {
  const { platform, shop } = await params;
  const query = await searchParams;
  const data = await load(platform, shop, query);

  return <SkuMappingsView key={JSON.stringify([data.query, data.rows.map((r) => [r.id, r.target?.value])])} data={data} />;
}
