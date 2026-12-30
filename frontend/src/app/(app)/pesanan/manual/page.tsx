import type { Metadata } from "next";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import { apiFetch } from "@/lib/api";
import { redirectToRememberedSpeed } from "@/lib/orders-speed";
import type { OrderList } from "@/lib/types";
import { OrdersView } from "@/components/orders/orders-view";
import { OrdersScopeProvider } from "@/components/orders/scope";

export const metadata: Metadata = { title: "Penjualan Manual" };
export const dynamic = "force-dynamic";

/** Daftar Pesanan yang dikunci ke penjualan non-marketplace (platform=manual, jenis penjualan). */
export default async function ManualOrdersPage({ searchParams }: PageProps<"/pesanan/manual">) {
  const params = await searchParams;
  await redirectToRememberedSpeed("/pesanan/manual", params);
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (typeof value === "string" && value !== "") query.set(key, value);
  }
  query.set("platform", "manual");
  query.set("kind", "sale");

  const data = await apiFetch<OrderList>(`/sales/orders?${query}`);

  return (
    <OrdersScopeProvider value={{ base: "/pesanan/manual", manual: true }}>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <span>Penjualan</span>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">Penjualan Manual</span>
      </div>
      <OrdersView data={data} />
    </OrdersScopeProvider>
  );
}
