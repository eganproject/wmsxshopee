import type { Metadata } from "next";
import { redirect } from "next/navigation";
import type { ShipmentForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { ShipmentFormView } from "@/components/sales/orders/shipment-form";

export const dynamic = "force-dynamic";

const load = (id: string) => loadDoc<ShipmentForm>(`/sales/orders/${id}/shipment`, id);

export async function generateMetadata({ params }: PageProps<"/pesanan/[id]/pengiriman">): Promise<Metadata> {
  const data = await load((await params).id);

  return { title: data.blocked ? "Pesanan" : `Atur Pengiriman ${data.order.number}` };
}

export default async function Page({ params }: PageProps<"/pesanan/[id]/pengiriman">) {
  const { id } = await params;
  const data = await load(id);
  // Sudah diatur di marketplace / belum dikonfirmasi: kembali ke detail dengan pesan.
  if (data.blocked) redirect(`${(data.redirect && appHref(data.redirect)) || `/pesanan/${id}`}?notice=${encodeURIComponent(data.message ?? "")}&notice_type=error`);

  return <ShipmentFormView key={JSON.stringify([data.methods, data.record])} data={data} />;
}
