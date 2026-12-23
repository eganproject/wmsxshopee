import type { Metadata } from "next";
import type { NotificationsPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { NotificationsView } from "@/components/notifications/notifications-view";

export const metadata: Metadata = { title: "Notifikasi" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<NotificationsPage>("/notifications");

  return <NotificationsView data={data} />;
}
