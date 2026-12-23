import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { PencilSquareIcon } from "@heroicons/react/24/outline";
import type { RoleForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { appHref } from "@/components/ui/app-link";
import { SettingsPageHead } from "@/components/settings/settings-shared";
import { RoleFormView } from "@/components/settings/roles-view";

export const dynamic = "force-dynamic";

type Loaded = RoleForm | { locked: true; redirect: string };

export async function generateMetadata({ params }: PageProps<"/pengaturan/role/[id]/edit">): Promise<Metadata> {
  const { id } = await params;
  const data = await loadDoc<Loaded>(`/admin/roles/${id}/form`, id);

  return { title: "locked" in data ? "Role" : `Edit Role: ${data.record.name ?? ""}` };
}

export default async function Page({ params }: PageProps<"/pengaturan/role/[id]/edit">) {
  const { id } = await params;
  const data = await loadDoc<Loaded>(`/admin/roles/${id}/form`, id);

  // Role Super Admin otomatis punya semua akses dan tidak bisa diubah.
  if ("locked" in data) redirect(appHref(data.redirect) ?? "/");

  return (
    <>
      <SettingsPageHead
        title={`Edit Role: ${data.record.name ?? ""}`}
        description="Perubahan langsung berlaku untuk semua user dengan role ini."
        icon={PencilSquareIcon}
        crumbs={[{ label: "Role & Permission", href: "/pengaturan/role" }]}
        current="Edit Role"
      />
      <RoleFormView data={data} />
    </>
  );
}
