import type { Metadata } from "next";
import { BuildingStorefrontIcon } from "@heroicons/react/24/outline";
import type { SupplierList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { SupplierButtons, SuppliersView } from "@/components/master/suppliers";

export const metadata: Metadata = { title: "Supplier" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/supplier">) {
  const data = await loadMasterList<SupplierList>("suppliers", await searchParams);

  return (
    <>
      <MasterPageHead title="Supplier" description="Pemasok barang untuk dokumen Penerimaan Barang." icon={BuildingStorefrontIcon} crumbs={[{ label: "Master" }, { label: "Supplier" }]}>
        <SupplierButtons data={data} />
      </MasterPageHead>
      <SuppliersView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
