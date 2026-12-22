import type { Metadata } from "next";
import { BuildingOffice2Icon } from "@heroicons/react/24/outline";
import type { WarehouseForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { WarehouseFormView } from "@/components/master/warehouses";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/gudang/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<WarehouseForm>("warehouses", (await params).id);

  return { title: `Edit ${data.record.code}` };
}

export default async function Page({ params }: PageProps<"/master/gudang/[id]/edit">) {
  const data = await loadMasterForm<WarehouseForm>("warehouses", (await params).id);

  return (
    <>
      <MasterPageHead
        title="Edit Gudang"
        description={data.record.code ?? undefined}
        icon={BuildingOffice2Icon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Edit" }]}
      />
      <WarehouseFormView data={data} />
    </>
  );
}
