import type { Metadata } from "next";
import { CubeIcon } from "@heroicons/react/24/outline";
import type { ProductList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, ProductTabs } from "@/components/master/master-page";
import { ProductButtons, ProductsView } from "@/components/master/products";

export const metadata: Metadata = { title: "Produk" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/produk">) {
  const data = await loadMasterList<ProductList>("products", await searchParams);

  return (
    <>
      <MasterPageHead title="Produk" description="Produk dan varian (SKU) yang stoknya dicatat di gudang." icon={CubeIcon} crumbs={[{ label: "Master" }, { label: "Produk" }]}>
        <ProductButtons data={data} />
      </MasterPageHead>
      <ProductTabs active="products" barcodesUrl={data.urls.barcodes} />
      <ProductsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
