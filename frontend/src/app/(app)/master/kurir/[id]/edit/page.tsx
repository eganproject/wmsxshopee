import type { Metadata } from "next";
import { TruckIcon } from "@heroicons/react/24/outline";
import type { CourierForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { CourierFormView } from "@/components/master/couriers";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/kurir/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<CourierForm>("couriers", (await params).id);

  return { title: `Edit ${data.record.code}` };
}

export default async function Page({ params }: PageProps<"/master/kurir/[id]/edit">) {
  const data = await loadMasterForm<CourierForm>("couriers", (await params).id);

  return (
    <>
      <MasterPageHead title="Edit Kurir" description={data.record.code ?? undefined} icon={TruckIcon} crumbs={[{ label: "Master" }, { label: "Kurir", href: "/master/kurir" }, { label: "Edit" }]} />
      <CourierFormView data={data} />
    </>
  );
}
