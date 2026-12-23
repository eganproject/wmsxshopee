import type { Metadata } from "next";
import { PencilSquareIcon } from "@heroicons/react/24/outline";
import type { ReleaseForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { SettingsPageHead } from "@/components/settings/settings-shared";
import { ReleaseFormView } from "@/components/settings/mobile-app-view";

export const dynamic = "force-dynamic";

export async function generateMetadata({ params }: PageProps<"/pengaturan/aplikasi-android/versi/[id]/edit">): Promise<Metadata> {
  const { id } = await params;
  const data = await loadDoc<ReleaseForm>(`/admin/mobile-app/releases/${id}/form`, id);

  return { title: `Ubah Versi ${data.record.version_name ?? ""}` };
}

export default async function Page({ params }: PageProps<"/pengaturan/aplikasi-android/versi/[id]/edit">) {
  const { id } = await params;
  const data = await loadDoc<ReleaseForm>(`/admin/mobile-app/releases/${id}/form`, id);

  return (
    <>
      <SettingsPageHead
        title={`Ubah Versi ${data.record.version_name ?? ""}`}
        description={`Build ${data.record.version_code} · ${data.record.size ?? ""}. File APK tidak bisa diganti; untuk APK baru, upload versi baru.`}
        icon={PencilSquareIcon}
        crumbs={[{ label: "Aplikasi Android", href: "/pengaturan/aplikasi-android" }]}
        current={`Versi ${data.record.version_name ?? ""}`}
      />
      <ReleaseFormView key={JSON.stringify(data.record)} data={data} />
    </>
  );
}
