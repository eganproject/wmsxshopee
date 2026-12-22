import type { Metadata } from "next";
import { GiftIcon } from "@heroicons/react/24/outline";
import type { BundleList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, ProductTabs } from "@/components/master/master-page";
import { BundleButtons, BundlesView } from "@/components/master/bundles";

export const metadata: Metadata = { title: "Produk Paket" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/produk/paket">) {
  const data = await loadMasterList<BundleList>("bundles", await searchParams);

  return (
    <>
      <MasterPageHead
        title="Produk Paket"
        description="SKU jualan berisi beberapa varian gudang; stoknya dihitung dari barang isinya."
        icon={GiftIcon}
        crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Produk Paket" }]}
      >
        <BundleButtons data={data} />
      </MasterPageHead>
      <ProductTabs active="bundles" />
      <BundlesView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
