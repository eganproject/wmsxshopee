import type { Metadata } from "next";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import { apiFetch } from "@/lib/api";
import type { PendingTracking } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { PendingTrackingView } from "@/components/orders/pending-tracking-view";

export const metadata: Metadata = { title: "Cek Resi Pending" };
export const dynamic = "force-dynamic";

/** Resi yang terbit sebelum hari ini tapi belum diserahkan / belum discan kurir. */
export default async function PendingTrackingPage({ searchParams }: PageProps<"/pesanan/resi-pending">) {
  const params = await searchParams;
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (typeof value === "string" && value !== "") query.set(key, value);
  }

  const data = await apiFetch<PendingTracking>(`/sales/orders/pending-tracking${query.size ? `?${query}` : ""}`);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        <span>Penjualan</span>
        <ChevronRightIcon className="size-3.5" />
        <AppLink href={data.urls.orders} className="hover:text-slate-700">
          Pesanan
        </AppLink>
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">Cek Resi Pending</span>
      </div>
      <PendingTrackingView key={JSON.stringify(data.query)} data={data} />
    </>
  );
}
