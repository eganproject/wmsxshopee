import type { Metadata } from "next";
import { BuildingStorefrontIcon } from "@heroicons/react/24/outline";
import type { SupplierForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { SupplierFormView } from "@/components/master/suppliers";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/supplier/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<SupplierForm>("suppliers", (await params).id);

  return { title: `Edit ${data.record.code}` };
}

export default async function Page({ params }: PageProps<"/master/supplier/[id]/edit">) {
  const data = await loadMasterForm<SupplierForm>("suppliers", (await params).id);

  return (
    <>
      <MasterPageHead
        title="Edit Supplier"
        description={data.record.code ?? undefined}
        icon={BuildingStorefrontIcon}
        crumbs={[{ label: "Master" }, { label: "Supplier", href: "/master/supplier" }, { label: "Edit" }]}
      />
      <SupplierFormView data={data} />
    </>
  );
}
