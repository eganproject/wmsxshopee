import type { Metadata } from "next";
import { ChevronRightIcon } from "@heroicons/react/24/outline";
import type { SettingsHubPage } from "@/lib/types";
import { apiFetch } from "@/lib/api";
import { AppLink } from "@/components/ui/app-link";
import { PageHead } from "@/components/ui/page-head";
import { Icon } from "@/components/icon";

export const metadata: Metadata = { title: "Pengaturan" };
export const dynamic = "force-dynamic";

/** Hub Pengaturan (padanan settings/index.blade.php): kartu menu yang boleh dibuka user. */
export default async function Page() {
  const data = await apiFetch<SettingsHubPage>("/settings");

  return (
    <>
      <PageHead title="Pengaturan" description="Semua pengaturan aplikasi dalam satu tempat: akun, pengguna & akses, integrasi, gudang dan sistem." />
      <div className="space-y-6">
        {data.groups.map((group) => (
          <section key={group.heading}>
            <h2 className="mb-2 text-xs font-medium tracking-wide text-slate-500 uppercase">{group.heading}</h2>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {group.items.map((item) => (
                <AppLink
                  key={item.route}
                  href={item.url}
                  className="card group flex items-start gap-3 p-4 transition hover:bg-slate-50/60 hover:ring-1 hover:ring-slate-300"
                  data-testid="settings-card"
                >
                  <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600 group-hover:bg-white group-hover:text-slate-900">
                    <Icon name={item.icon} className="size-5" />
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="flex items-center gap-1 text-sm font-medium text-slate-900">
                      {item.label}
                      <ChevronRightIcon className="size-3.5 text-slate-400 transition group-hover:translate-x-0.5" />
                    </span>
                    <span className="mt-0.5 block text-xs leading-relaxed text-slate-500">{item.description}</span>
                  </span>
                </AppLink>
              ))}
            </div>
          </section>
        ))}
      </div>
    </>
  );
}
