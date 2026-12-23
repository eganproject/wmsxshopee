import type { Metadata } from "next";
import { ArrowUpTrayIcon } from "@heroicons/react/24/outline";
import type { ReleaseForm } from "@/lib/types";
import { loadDoc } from "@/lib/master";
import { SettingsPageHead } from "@/components/settings/settings-shared";
import { ReleaseFormView } from "@/components/settings/mobile-app-view";

export const metadata: Metadata = { title: "Upload Versi Aplikasi" };
export const dynamic = "force-dynamic";

export default async function Page() {
  const data = await loadDoc<ReleaseForm>("/admin/mobile-app/releases/form");

  return (
    <>
      <SettingsPageHead
        title="Upload Versi Aplikasi"
        description="Terbitkan APK baru. Aplikasi di HP mengecek versi saat dibuka lalu menawarkan update yang bisa dipasang langsung dari dalam aplikasi."
        icon={ArrowUpTrayIcon}
        crumbs={[{ label: "Aplikasi Android", href: "/pengaturan/aplikasi-android" }]}
        current="Upload Versi"
      />
      <ReleaseFormView data={data} />
    </>
  );
}
