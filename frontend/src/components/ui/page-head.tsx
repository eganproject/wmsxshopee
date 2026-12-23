import type { ComponentType, ReactNode, SVGProps } from "react";
import { ChevronRightIcon, HomeIcon } from "@heroicons/react/24/outline";
import { AppLink } from "@/components/ui/app-link";

export type PageHeadProps = {
  title: string;
  description: string;
  icon?: ComponentType<SVGProps<SVGSVGElement>>;
  /** Remah roti tengah: tautan (href) atau teks saja. */
  crumb?: { label: string; href?: string };
  /** Teks remah roti terakhir bila berbeda dari judul. */
  current?: string;
  children?: ReactNode;
};

/** Remah roti + kepala halaman (padanan x-page-header + slot breadcrumb di Blade). */
export function PageHead({ title, description, icon: Icon, crumb, current, children }: PageHeadProps) {
  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        {crumb && (
          <>
            {crumb.href ? (
              <AppLink href={crumb.href} className="hover:text-slate-700">
                {crumb.label}
              </AppLink>
            ) : (
              <span>{crumb.label}</span>
            )}
            <ChevronRightIcon className="size-3.5" />
          </>
        )}
        <span className="font-medium text-slate-700">{current ?? title}</span>
      </div>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          {Icon && (
            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
              <Icon className="size-6" />
            </span>
          )}
          <div>
            <h1 className="text-xl font-semibold text-slate-900">{title}</h1>
            <p className="mt-0.5 text-sm text-slate-500">{description}</p>
          </div>
        </div>
        {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
      </div>
    </>
  );
}
