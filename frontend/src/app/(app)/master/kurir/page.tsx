import type { Metadata } from "next";
import { TruckIcon } from "@heroicons/react/24/outline";
import type { CourierList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { CourierButtons, CouriersView } from "@/components/master/couriers";

export const metadata: Metadata = { title: "Kurir" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/kurir">) {
  const data = await loadMasterList<CourierList>("couriers", await searchParams);

  return (
    <>
      <MasterPageHead title="Kurir" description="Ekspedisi dan jenis layanannya untuk pengiriman pesanan." icon={TruckIcon} crumbs={[{ label: "Master" }, { label: "Kurir" }]}>
        <CourierButtons data={data} />
      </MasterPageHead>
      <CouriersView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
