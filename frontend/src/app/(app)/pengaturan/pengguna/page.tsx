import type { Metadata } from "next";
import type { UsersPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { toQuery } from "@/lib/query";
import { UsersView } from "@/components/settings/users-view";

export const metadata: Metadata = { title: "Manajemen User" };
export const dynamic = "force-dynamic";

export default async function Page({ searchParams }: PageProps<"/pengaturan/pengguna">) {
  const data = await apiFetch<UsersPage>(`/admin/users${toQuery(await searchParams)}`);

  return <UsersView key={JSON.stringify(data.query)} data={data} />;
}
