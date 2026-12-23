import type { ComponentType, ReactNode, SVGProps } from "react";
import clsx from "clsx";
import { MusicalNoteIcon } from "@heroicons/react/24/outline";
import { ShoppingBagIcon as ShoppingBagSolid, MusicalNoteIcon as MusicalNoteSolid } from "@heroicons/react/24/solid";
import type { MarketplacePlatform } from "@/lib/types";
import { PageHead } from "@/components/ui/page-head";

/** Kepala halaman Marketplace: remah roti "Marketplace" (atau tautan lain lewat crumb). */
type HeadProps = { title: string; description: string; icon: ComponentType<SVGProps<SVGSVGElement>>; crumb?: { label: string; href: string }; current?: string; children?: ReactNode };

export function MarketplacePageHead({ crumb, ...props }: HeadProps) {
  return <PageHead {...props} crumb={crumb ?? { label: "Marketplace" }} />;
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
