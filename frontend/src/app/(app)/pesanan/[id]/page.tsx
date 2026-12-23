import type { Metadata } from "next";
import { cache } from "react";
import { notFound } from "next/navigation";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import { ApiError, apiFetch } from "@/lib/api";
import type { OrderDetail } from "@/lib/types";
import { OrderDetailView } from "@/components/order-detail/order-detail-view";
import { NoticeBanner, noticeFrom } from "@/components/ui/notice";

export const dynamic = "force-dynamic";

/** Satu kali ambil per request, dipakai metadata dan halaman. */
const load = cache(async (id: string): Promise<OrderDetail> => {
  if (!/^\d+$/.test(id)) notFound();
  try {
    return await apiFetch<OrderDetail>(`/sales/orders/${id}`);
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) notFound();
    throw err;
  }
});

export async function generateMetadata({ params }: PageProps<"/pesanan/[id]">): Promise<Metadata> {
  const { id } = await params;
  const data = await load(id);

  return { title: data.order.number };
}

export default async function OrderDetailPage({ params, searchParams }: PageProps<"/pesanan/[id]">) {
  const { id } = await params;
  const data = await load(id);
  // Pesan dari halaman Picking / Atur Pengiriman yang dialihkan ke sini (pesanan tidak dalam status yang tepat).
  const notice = noticeFrom(await searchParams);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <a href={data.order.list_url} className="hover:text-slate-700">
          Pesanan
        </a>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{data.order.number}</span>
      </div>
      <NoticeBanner notice={notice} />
      <OrderDetailView data={data} />
    </>
  );
}
