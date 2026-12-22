import { apiFetch } from "@/lib/api";
import type { Me } from "@/lib/types";
import { AppShell } from "@/components/app-shell";
import { SessionRefresh } from "@/components/session-refresh";

export const dynamic = "force-dynamic";

/** Kerangka halaman (sidebar + topbar) dengan profil & menu dari /api/me. Sesi habis → halaman login Laravel. */
export default async function AppLayout({ children }: LayoutProps<"/">) {
  const me = await apiFetch<Me>("/me");

  return (
    <AppShell me={me}>
      <SessionRefresh />
      {children}
    </AppShell>
  );
}
