import type { Metadata } from "next";
import { GiftIcon } from "@heroicons/react/24/outline";
import type { BundleForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { BundleFormView } from "@/components/master/bundles";

export const metadata: Metadata = { title: "Tambah Paket" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/produk/paket/baru">) {
  const data = await loadMasterForm<BundleForm>("bundles", undefined, await searchParams);

  return (
    <>
      <MasterPageHead
        title="Tambah Paket"
        icon={GiftIcon}
        crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Produk Paket", href: "/master/produk/paket" }, { label: "Tambah" }]}
      />
      <BundleFormView data={data} />
    </>
  );
}
