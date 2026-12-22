import type { Metadata } from "next";
import { TruckIcon } from "@heroicons/react/24/outline";
import type { CourierForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { CourierFormView } from "@/components/master/couriers";

export const metadata: Metadata = { title: "Tambah Kurir" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/kurir/baru">) {
  const data = await loadMasterForm<CourierForm>("couriers", undefined, await searchParams);

  return (
    <>
      <MasterPageHead title="Tambah Kurir" icon={TruckIcon} crumbs={[{ label: "Master" }, { label: "Kurir", href: "/master/kurir" }, { label: "Tambah" }]} />
      <CourierFormView data={data} />
    </>
  );
}
