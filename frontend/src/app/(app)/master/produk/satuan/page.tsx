import type { Metadata } from "next";
import { ScaleIcon } from "@heroicons/react/24/outline";
import type { UnitList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, ProductTabs } from "@/components/master/master-page";
import { UnitCreateButton, UnitsView } from "@/components/master/units";

export const metadata: Metadata = { title: "Satuan" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/produk/satuan">) {
  const data = await loadMasterList<UnitList>("units", await searchParams);

  return (
    <>
      <MasterPageHead
        title="Satuan"
        description="Satuan hitung stok seperti PCS, BOX, atau KG."
        icon={ScaleIcon}
        crumbs={[{ label: "Master" }, { label: "Produk", href: "/master/produk" }, { label: "Satuan" }]}
      >
        {data.can.create && <UnitCreateButton href={data.urls.create} />}
      </MasterPageHead>
      <ProductTabs active="units" />
      <UnitsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
