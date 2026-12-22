import type { Metadata } from "next";
import { MapPinIcon } from "@heroicons/react/24/outline";
import type { LocationForm } from "@/lib/types";
import { loadMasterForm } from "@/lib/master";
import { MasterPageHead } from "@/components/master/master-page";
import { LocationFormView } from "@/components/master/locations";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/master/gudang/lokasi/[id]/edit">): Promise<Metadata> {
  const data = await loadMasterForm<LocationForm>("locations", (await params).id);

  return { title: `Edit ${data.record.code}` };
}

export default async function Page({ params }: PageProps<"/master/gudang/lokasi/[id]/edit">) {
  const data = await loadMasterForm<LocationForm>("locations", (await params).id);

  return (
    <>
      <MasterPageHead
        title="Edit Lokasi"
        description={data.record.code ?? undefined}
        icon={MapPinIcon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Lokasi Bin", href: "/master/gudang/lokasi" }, { label: "Edit" }]}
      />
      <LocationFormView data={data} />
    </>
  );
}
