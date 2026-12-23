import type { Metadata } from "next";
import type { ProfilePage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { ProfileView } from "@/components/settings/profile-view";

export const metadata: Metadata = { title: "Profil Saya" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await apiFetch<ProfilePage>("/profile");

  return <ProfileView key={JSON.stringify(data.user)} data={data} />;
}
