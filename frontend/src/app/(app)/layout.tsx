import { apiFetch } from "@/lib/api";
import type { Me } from "@/lib/types";
import { AppShell } from "@/components/app-shell";
import { SessionRefresh } from "@/components/session-refresh";
import { ToastProvider } from "@/components/ui/toast";
import { ProgressBar } from "@/components/ui/progress-bar";
import { MeProvider } from "@/lib/me-context";

export const dynamic = "force-dynamic";

/** Kerangka halaman (sidebar + topbar) dengan profil & menu dari /api/me. Sesi habis → halaman login Laravel. */
export default async function AppLayout({ children }: LayoutProps<"/">) {
  const me = await apiFetch<Me>("/me");

  return (
    <MeProvider me={me}>
      <ToastProvider>
        <ProgressBar />
        <AppShell me={me}>
          <SessionRefresh />
          {children}
        </AppShell>
      </ToastProvider>
    </MeProvider>
  );
}
