import type { Metadata } from "next";
import { HomeIcon } from "@heroicons/react/24/outline";
import { apiFetch } from "@/lib/api";
import type { Dashboard } from "@/lib/types";
import { DashboardView } from "@/components/dashboard/dashboard-view";

export const metadata: Metadata = { title: "Dashboard" };
export const dynamic = "force-dynamic";

export default async function DashboardPage({ searchParams }: PageProps<"/">) {
  const params = await searchParams;
  const query = new URLSearchParams();
  for (const key of ["warehouse", "resi_from", "resi_to"]) {
    const value = params[key];
    if (typeof value === "string" && value !== "") query.set(key, value);
  }

  const data = await apiFetch<Dashboard>(`/dashboard${query.size ? `?${query}` : ""}`);

  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500 lg:hidden">
        <HomeIcon className="size-4" /> <span className="font-medium text-slate-700">Dashboard</span>
      </div>
      <DashboardView data={data} />
    </>
  );
}
