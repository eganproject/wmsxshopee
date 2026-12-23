import type { Metadata } from "next";
import type { AreaZone } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { ZoneView } from "@/components/inventory/areas/zone-view";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/inventori/area/zona/[id]">): Promise<Metadata> {
  const { id } = await params;

  return { title: `Zona ${(await loadDoc<AreaZone>(`/inventory/areas/zones/${id}`, id)).zone.code}` };
}

export default async function Page({ params }: PageProps<"/inventori/area/zona/[id]">) {
  const { id } = await params;
  const data = await loadDoc<AreaZone>(`/inventory/areas/zones/${id}`, id);

  return <ZoneView data={data} />;
}
