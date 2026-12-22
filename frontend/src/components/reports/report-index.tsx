import { ChevronRightIcon } from "@heroicons/react/24/outline";
import type { ReportIndex } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { Icon } from "@/components/icon";

/** Halaman Laporan: kartu semua laporan per kelompok (padanan reports/index.blade.php). */
export function ReportIndexView({ data }: { data: ReportIndex }) {
  return (
    <div className="space-y-6">
      {data.groups.map((group) => (
        <section key={group.heading}>
          <h2 className="mb-2 text-xs font-medium tracking-wide text-slate-500 uppercase">{group.heading}</h2>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {group.items.map((item) => (
              <AppLink key={item.key} href={item.href} className="card group flex items-start gap-3 p-4 transition hover:bg-slate-50/60 hover:ring-1 hover:ring-slate-300" data-testid="report-card">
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
  );
}
