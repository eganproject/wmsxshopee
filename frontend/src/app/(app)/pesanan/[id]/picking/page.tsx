import type { Metadata } from "next";
import { redirect } from "next/navigation";
import type { PickingData } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { PickingView } from "@/components/sales/orders/picking-view";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<PickingData>(`/sales/orders/${id}/picking`, id);

export async function generateMetadata({ params }: PageProps<"/pesanan/[id]/picking">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.blocked ? "Pesanan" : `Picking ${data.order.number}` };
}

export default async function Page({ params }: PageProps<"/pesanan/[id]/picking">) {
  const { id } = await params;
  const data = await load(id);
  // Bukan Dikonfirmasi, atau pembeli mengajukan batal: kembali ke detail (pesan ditampilkan lewat ?notice=).
  if (data.blocked) redirect(`${(data.redirect && appHref(data.redirect)) || `/pesanan/${id}`}?notice=${encodeURIComponent(data.message ?? "")}&notice_type=error`);

  return <PickingView key={JSON.stringify(data.items)} data={data} />;
}
