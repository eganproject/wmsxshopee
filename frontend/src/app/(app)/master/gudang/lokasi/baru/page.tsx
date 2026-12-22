import type { Metadata } from "next";
import { MapPinIcon } from "@heroicons/react/24/outline";
import type { LocationForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { LocationFormView } from "@/components/master/locations";

export const metadata: Metadata = { title: "Tambah Lokasi" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang/lokasi/baru">) {
  const data = await loadMasterForm<LocationForm>("locations", undefined, await searchParams);

  return (
    <>
      <MasterPageHead
        title="Tambah Lokasi"
        icon={MapPinIcon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Lokasi Bin", href: "/master/gudang/lokasi" }, { label: "Tambah" }]}
      />
      <LocationFormView data={data} />
    </>
  );
}
