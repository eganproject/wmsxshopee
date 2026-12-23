import type { Metadata } from "next";
import type { AreaRack } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { RackView } from "@/components/inventory/areas/rack-view";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/inventori/area/rak/[id]">): Promise<Metadata> {
  const { id } = await params;

  return { title: `Rak ${(await loadDoc<AreaRack>(`/inventory/areas/racks/${id}`, id)).rack.code}` };
}

export default async function Page({ params }: PageProps<"/inventori/area/rak/[id]">) {
  const { id } = await params;
  const data = await loadDoc<AreaRack>(`/inventory/areas/racks/${id}`, id);

  return <RackView data={data} />;
}
