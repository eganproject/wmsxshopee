import type { Metadata } from "next";
import { MapPinIcon } from "@heroicons/react/24/outline";
import type { LocationList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, WarehouseTabs } from "@/components/master/master-page";
import { LocationButtons, LocationsView } from "@/components/master/locations";

export const metadata: Metadata = { title: "Lokasi Bin" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang/lokasi">) {
  const data = await loadMasterList<LocationList>("locations", await searchParams);

  return (
    <>
      <MasterPageHead
        title="Lokasi Bin"
        description="Titik simpan terkecil yang di-scan saat put-away dan picking."
        icon={MapPinIcon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Lokasi Bin" }]}
      >
        <LocationButtons data={data} />
      </MasterPageHead>
      <WarehouseTabs active="locations" />
      <LocationsView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
