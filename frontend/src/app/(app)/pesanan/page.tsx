import type { Metadata } from "next";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import { apiFetch } from "@/lib/api";
import { redirectToRememberedSource } from "@/lib/orders-source";
import type { OrderList } from "@/lib/types";
import { OrdersView } from "@/components/orders/orders-view";

export const metadata: Metadata = { title: "Pesanan" };
export const dynamic = "force-dynamic";

export default async function OrdersPage({ searchParams }: PageProps<"/pesanan">) {
  const params = await searchParams;
  await redirectToRememberedSource("/pesanan", params);
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (typeof value === "string" && value !== "") query.set(key, value);
  }

  const data = await apiFetch<OrderList>(`/sales/orders${query.size ? `?${query}` : ""}`);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <span>Penjualan</span>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">Pesanan</span>
      </div>
      <OrdersView data={data} />
    </>
  );
}
