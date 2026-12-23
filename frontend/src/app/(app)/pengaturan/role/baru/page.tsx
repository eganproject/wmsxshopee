import type { Metadata } from "next";
import { ShieldCheckIcon } from "@heroicons/react/24/outline";
import type { RoleForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { SettingsPageHead } from "@/components/settings/settings-shared";
import { RoleFormView } from "@/components/settings/roles-view";

export const metadata: Metadata = { title: "Buat Role" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await loadDoc<RoleForm>("/admin/roles/form");

  return (
    <>
      <SettingsPageHead
        title="Buat Role"
        description="Kelompokkan hak akses ke dalam role baru."
        icon={ShieldCheckIcon}
        crumbs={[{ label: "Role & Permission", href: "/pengaturan/role" }]}
        current="Buat Role"
      />
      <RoleFormView data={data} />
    </>
  );
}
