import type { Metadata } from "next";
import type { HandoverDetail } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { HandoverDetailView } from "@/components/sales/handovers/handover-detail";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<HandoverDetail>(`/sales/handovers/${id}`, id);

export async function generateMetadata({ params }: PageProps<"/serah-terima/[id]">): Promise<Metadata> {
  return { title: `Manifest ${(await load((await params).id)).handover.number}` };
}

export default async function Page({ params }: PageProps<"/serah-terima/[id]">) {
  return <HandoverDetailView data={await load((await params).id)} />;
}
