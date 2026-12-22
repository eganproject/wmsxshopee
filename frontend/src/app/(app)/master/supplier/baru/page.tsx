import type { Metadata } from "next";
import { BuildingStorefrontIcon } from "@heroicons/react/24/outline";
import type { SupplierForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { SupplierFormView } from "@/components/master/suppliers";

export const metadata: Metadata = { title: "Tambah Supplier" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/supplier/baru">) {
  const data = await loadMasterForm<SupplierForm>("suppliers", undefined, await searchParams);

  return (
    <>
      <MasterPageHead title="Tambah Supplier" icon={BuildingStorefrontIcon} crumbs={[{ label: "Master" }, { label: "Supplier", href: "/master/supplier" }, { label: "Tambah" }]} />
      <SupplierFormView data={data} />
    </>
  );
}
