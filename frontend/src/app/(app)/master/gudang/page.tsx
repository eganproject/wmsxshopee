import type { Metadata } from "next";
import { BuildingOffice2Icon } from "@heroicons/react/24/outline";
import type { WarehouseList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, WarehouseTabs } from "@/components/master/master-page";
import { WarehouseButtons, WarehousesView } from "@/components/master/warehouses";

export const metadata: Metadata = { title: "Gudang" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang">) {
  const data = await loadMasterList<WarehouseList>("warehouses", await searchParams);

  return (
    <>
      <MasterPageHead title="Gudang" description="Daftar gudang beserta zona, rak, dan lokasi bin di dalamnya." icon={BuildingOffice2Icon} crumbs={[{ label: "Master" }, { label: "Gudang" }]}>
        <WarehouseButtons data={data} />
      </MasterPageHead>
      <WarehouseTabs active="warehouses" />
      <WarehousesView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
