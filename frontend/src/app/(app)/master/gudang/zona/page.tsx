import type { Metadata } from "next";
import { Squares2X2Icon } from "@heroicons/react/24/outline";
import type { ZoneList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, WarehouseTabs } from "@/components/master/master-page";
import { ZoneButtons, ZonesView } from "@/components/master/zones";

export const metadata: Metadata = { title: "Zona" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang/zona">) {
  const data = await loadMasterList<ZoneList>("zones", await searchParams);

  return (
    <>
      <MasterPageHead
        title="Zona"
        description="Area gudang menurut fungsinya: penerimaan, penyimpanan, packing, dan lainnya."
        icon={Squares2X2Icon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Zona" }]}
      >
        <ZoneButtons data={data} />
      </MasterPageHead>
      <WarehouseTabs active="zones" />
      <ZonesView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
