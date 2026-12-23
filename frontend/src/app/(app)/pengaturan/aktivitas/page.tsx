import type { Metadata } from "next";
import type { ActivityLogsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { ActivityView } from "@/components/settings/activity-view";

export const metadata: Metadata = { title: "Log Aktivitas" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/pengaturan/aktivitas">) {
  const data = await apiFetch<ActivityLogsPage>(`/admin/activity${toQuery(await searchParams)}`);

  return <ActivityView key={JSON.stringify(data.query)} data={data} />;
}
