import type { Metadata } from "next";
import { PencilSquareIcon } from "@heroicons/react/24/outline";
import type { UserForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { SettingsPageHead } from "@/components/settings/settings-shared";
import { UserFormView } from "@/components/settings/user-form";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/pengaturan/pengguna/[id]/edit">): Promise<Metadata> {
  const { id } = await params;
  const data = await loadDoc<UserForm>(`/admin/users/${id}/form`, id);

  return { title: `Edit ${data.record.name ?? "Akun"}` };
}

export default async function Page({ params }: PageProps<"/pengaturan/pengguna/[id]/edit">) {
  const { id } = await params;
  const data = await loadDoc<UserForm>(`/admin/users/${id}/form`, id);

  return (
    <>
      <SettingsPageHead
        title={`Edit Akun: ${data.record.name ?? ""}`}
        description="Perubahan hak akses langsung berlaku saat user memuat halaman berikutnya."
        icon={PencilSquareIcon}
        crumbs={[{ label: "Manajemen User", href: "/pengaturan/pengguna" }]}
        current="Edit Akun"
      />
      <UserFormView key={JSON.stringify(data.record)} data={data} />
    </>
  );
}
