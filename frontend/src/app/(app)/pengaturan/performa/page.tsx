import type { Metadata } from "next";
import type { PerformancePage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { PerformanceView } from "@/components/settings/performance-view";

export const metadata: Metadata = { title: "Performa Halaman" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/pengaturan/performa">) {
  const data = await apiFetch<PerformancePage>(`/admin/performance${toQuery(await searchParams)}`);

  return <PerformanceView key={JSON.stringify(data.query)} data={data} />;
}
