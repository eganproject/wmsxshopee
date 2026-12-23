import type { Metadata } from "next";
import { UserPlusIcon } from "@heroicons/react/24/outline";
import type { UserForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { SettingsPageHead } from "@/components/settings/settings-shared";
import { UserFormView } from "@/components/settings/user-form";

export const metadata: Metadata = { title: "Buat Akun" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await loadDoc<UserForm>("/admin/users/form");

  return (
    <>
      <SettingsPageHead
        title="Buat Akun"
        description="Tambahkan pengguna baru beserta role dan gudang yang boleh diakses."
        icon={UserPlusIcon}
        crumbs={[{ label: "Manajemen User", href: "/pengaturan/pengguna" }]}
        current="Buat Akun"
      />
      <UserFormView data={data} />
    </>
  );
}
