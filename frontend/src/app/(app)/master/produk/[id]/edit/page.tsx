import type { Metadata } from "next";
import { CubeIcon } from "@heroicons/react/24/outline";
import type { ProductForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { ProductFormView } from "@/components/master/products";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/produk/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<ProductForm>("products", (await params).id);

  return { title: `Edit ${data.record.sku}` };
}

export default async function Page({ params }: PageProps<"/master/produk/[id]/edit">) {
  const data = await loadMasterForm<ProductForm>("products", (await params).id);

  return (
    <>
      <MasterPageHead title="Edit Produk" description={data.record.sku ?? undefined} icon={CubeIcon} crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Edit" }]} />
      <ProductFormView data={data} />
    </>
  );
}
