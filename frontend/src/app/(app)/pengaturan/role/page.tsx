import type { Metadata } from "next";
import type { RolesPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { RolesView } from "@/components/settings/roles-view";

export const metadata: Metadata = { title: "Role & Permission" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<RolesPage>("/admin/roles");

  return <RolesView data={data} />;
}
