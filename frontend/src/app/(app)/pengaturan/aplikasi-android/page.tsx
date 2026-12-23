import type { Metadata } from "next";
import type { MobileAppPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { MobileAppView } from "@/components/settings/mobile-app-view";

export const metadata: Metadata = { title: "Aplikasi Android" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<MobileAppPage>("/admin/mobile-app");

  return <MobileAppView data={data} />;
}
