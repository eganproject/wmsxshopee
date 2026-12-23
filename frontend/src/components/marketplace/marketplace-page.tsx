import type { ComponentType, ReactNode, SVGProps } from "react";
import clsx from "clsx";
import { ChevronRightIcon, HomeIcon, MusicalNoteIcon } from "@heroicons/react/24/outline";
import { ShoppingBagIcon as ShoppingBagSolid, MusicalNoteIcon as MusicalNoteSolid } from "@heroicons/react/24/solid";
import type { MarketplacePlatform } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";

/** Remah roti + kepala halaman Marketplace (padanan x-page-header di Blade). */
type HeadProps = { title: string; description: string; icon: ComponentType<SVGProps<SVGSVGElement>>; crumb?: { label: string; href: string }; current?: string; children?: ReactNode };

export function MarketplacePageHead({ title, description, icon: Icon, crumb, current, children }: HeadProps) {
  return (
    <>
      <div className="-mt-1 mb-4 flex items-center gap-1.5 text-sm text-slate-500">
        <HomeIcon className="size-4" />
        <ChevronRightIcon className="size-3.5" />
        {crumb ? (
          <AppLink href={crumb.href} className="hover:text-slate-700">
            {crumb.label}
          </AppLink>
        ) : (
          <span>Marketplace</span>
        )}
        <ChevronRightIcon className="size-3.5" />
        <span className="font-medium text-slate-700">{current ?? title}</span>
      </div>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
            <Icon className="size-6" />
          </span>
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

/** Penanda platform: Shopee (oranye) atau TikTok Shop (hitam), padanan x-marketplace.platform-badge. */
export function PlatformBadge({ platform, className }: { platform: MarketplacePlatform; className?: string }) {
  return (
    <span
      className={clsx(
        "inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap",
        platform === "shopee" ? "bg-brand-50 text-brand-700" : "bg-slate-900 text-white",
        className,
      )}
    >
      {platform === "shopee" ? <ShoppingBagSolid className="size-3.5" /> : <MusicalNoteSolid className="size-3.5" />}
      {platform === "shopee" ? "Shopee" : "TikTok"}
    </span>
  );
}

export function PlatformIcon({ platform, className }: { platform: MarketplacePlatform; className?: string }) {
  return platform === "shopee" ? <ShoppingBagSolid className={className} /> : <MusicalNoteIcon className={className} />;
}

export const PLATFORM_NAME: Record<MarketplacePlatform, string> = { shopee: "Shopee", tiktok: "TikTok" };
