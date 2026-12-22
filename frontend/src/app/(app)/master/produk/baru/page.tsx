import type { Metadata } from "next";
import { CubeIcon } from "@heroicons/react/24/outline";
import type { ProductForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { ProductFormView } from "@/components/master/products";

export const metadata: Metadata = { title: "Tambah Produk" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/produk/baru">) {
  const data = await loadMasterForm<ProductForm>("products", undefined, await searchParams);

  return (
    <>
      <MasterPageHead title="Tambah Produk" icon={CubeIcon} crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Tambah" }]} />
      <ProductFormView data={data} />
    </>
  );
}
