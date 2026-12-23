import type { ReactNode } from "react";
import type { PageHeadProps } from "@/components/ui/page-head";
import { PageHead } from "@/components/ui/page-head";

export const SETTINGS_PATH = "/pengaturan";

/** Kepala halaman di bawah Pengaturan: remah roti Home › Pengaturan › halaman ini. */
export function SettingsPageHead(props: Omit<PageHeadProps, "crumb"> & { children?: ReactNode }) {
  return <PageHead {...props} crumb={{ label: "Pengaturan", href: SETTINGS_PATH }} />;
}
