import type { Metadata } from "next";
import type { BackupsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { BackupsView } from "@/components/settings/backups-view";

export const metadata: Metadata = { title: "Backup Database" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<BackupsPage>("/admin/backups");

  return <BackupsView data={data} />;
}
