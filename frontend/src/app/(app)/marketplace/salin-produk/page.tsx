import type { Metadata } from "next";
import type { CopyProductsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { CopyProductsView } from "@/components/marketplace/copy-products-view";

export const metadata: Metadata = { title: "Salin Produk Antar Toko Shopee" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/marketplace/salin-produk">) {
  const data = await apiFetch<CopyProductsPage>(`/marketplace/copy-products${toQuery(await searchParams)}`);

  return <CopyProductsView key={JSON.stringify(data.query)} data={data} />;
}
