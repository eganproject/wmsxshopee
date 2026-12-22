import type { Metadata } from "next";
import { BuildingOffice2Icon } from "@heroicons/react/24/outline";
import type { WarehouseForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { WarehouseFormView } from "@/components/master/warehouses";

export const metadata: Metadata = { title: "Tambah Gudang" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang/baru">) {
  const data = await loadMasterForm<WarehouseForm>("warehouses", undefined, await searchParams);

  return (
    <>
      <MasterPageHead title="Tambah Gudang" icon={BuildingOffice2Icon} crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Tambah" }]} />
      <WarehouseFormView data={data} />
    </>
  );
}
