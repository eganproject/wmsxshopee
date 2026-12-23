import type { Metadata } from "next";
import type { ChannelProductsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { ChannelProductsView } from "@/components/marketplace/channel-products-view";

export const metadata: Metadata = { title: "Produk Channel" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/marketplace/produk-channel">) {
  const data = await apiFetch<ChannelProductsPage>(`/marketplace/channel-products${toQuery(await searchParams)}`);

  return <ChannelProductsView key={JSON.stringify([data.query, data.rows.map((r) => [r.key, r.variants.map((v) => [v.id, v.target?.value])])])} data={data} />;
}
