import type { Metadata } from "next";
import { GiftIcon } from "@heroicons/react/24/outline";
import type { BundleForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { BundleFormView } from "@/components/master/bundles";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/produk/paket/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<BundleForm>("bundles", (await params).id);

  return { title: `Edit ${data.record.sku}` };
}

export default async function Page({ params }: PageProps<"/master/produk/paket/[id]/edit">) {
  const data = await loadMasterForm<BundleForm>("bundles", (await params).id);

  return (
    <>
      <MasterPageHead
        title="Edit Paket"
        description={data.record.sku ?? undefined}
        icon={GiftIcon}
        crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Produk Paket", href: "/master/produk/paket" }, { label: "Edit" }]}
      />
      <BundleFormView data={data} />
    </>
  );
}
