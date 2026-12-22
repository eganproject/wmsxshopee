import type { Metadata } from "next";
import { ScaleIcon } from "@heroicons/react/24/outline";
import type { UnitForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { UnitFormView } from "@/components/master/units";

export const metadata: Metadata = { title: "Tambah Satuan" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/produk/satuan/baru">) {
  const data = await loadMasterForm<UnitForm>("units", undefined, await searchParams);

  return (
    <>
      <MasterPageHead
        title="Tambah Satuan"
        icon={ScaleIcon}
        crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Satuan", href: "/master/produk/satuan" }, { label: "Tambah" }]}
      />
      <UnitFormView data={data} />
    </>
  );
}
