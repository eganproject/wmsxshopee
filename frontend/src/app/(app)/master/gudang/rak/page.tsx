import type { Metadata } from "next";
import { ViewColumnsIcon } from "@heroicons/react/24/outline";
import type { RackList } from "@/lib/types";
import { loadMasterList } from "@/lib/master";
import { MasterPageHead, WarehouseTabs } from "@/components/master/master-page";
import { RackButtons, RacksView } from "@/components/master/racks";

export const metadata: Metadata = { title: "Rak" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/master/gudang/rak">) {
  const data = await loadMasterList<RackList>("racks", await searchParams);

  return (
    <>
      <MasterPageHead
        title="Rak"
        description="Rak di setiap zona; lokasi bin dibuat per level dan posisi rak."
        icon={ViewColumnsIcon}
        crumbs={[{ label: "Master" }, { label: "Gudang", href: "/master/gudang" }, { label: "Rak" }]}
      >
        <RackButtons data={data} />
      </MasterPageHead>
      <WarehouseTabs active="racks" />
      <RacksView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
