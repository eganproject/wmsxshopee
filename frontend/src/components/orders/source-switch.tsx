"use client";

import clsx from "clsx";
import { BanknotesIcon, BuildingStorefrontIcon } from "@heroicons/react/24/outline";
import type { OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { useRouter } from "@/lib/use-router";
import { useOrdersScope } from "./scope";

/** Cookie pilihan saklar, dibaca server saat halaman dibuka tanpa parameter (lihat lib/orders-speed.ts). */
export const SOURCE_COOKIE = "optima_orders_source";

function rememberSource(key: string) {
  document.cookie = `${SOURCE_COOKIE}=${key}; path=/; max-age=31536000; SameSite=Lax`;
}

/** Kunci saklar yang aktif dari parameter `platform` (Shopee / TikTok ikut ke Marketplace). */
export function sourceGroupOf(platform: string | undefined): string {
  if (!platform) return "";

  return platform === "manual" ? "manual" : "marketplace";
}

/**
 * Saklar Semua / Marketplace / Manual di atas tab status, pengganti menu Penjualan Manual.
 * Manual = penjualan di luar marketplace (WhatsApp, toko offline, reseller) plus barang keluar manual;
 * jenisnya disaring lewat chip Jenis. Pilihan diingat di browser seperti saklar Instan / Reguler.
 */
export function SourceSwitch({ data }: { data: OrderList }) {
  const router = useRouter();
  const { base } = useOrdersScope();
  const current = sourceGroupOf(data.query.platform);

  const choose = (key: string) => {
    rememberSource(key);
    // Toko hanya ada di marketplace, jadi filter toko dilepas saat berpindah.
    router.push(`${base}${withQuery(data.query, { platform: key || null, channel: null })}`);
  };

  return (
    <div className="mb-3 inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-sm" role="tablist" aria-label="Sumber pesanan" data-testid="source-switch">
      {data.source_groups.map((group) => {
        const active = current === group.key;

        return (
          <button
            key={group.key}
            type="button"
            role="tab"
            aria-selected={active}
            title={group.hint}
            onClick={() => choose(group.key)}
            className={clsx(
              "flex items-center gap-1.5 rounded-md px-3 py-1.5 whitespace-nowrap transition",
              active ? "bg-white font-medium text-slate-900 shadow-sm" : "text-slate-600 hover:text-slate-900",
            )}
          >
            {group.key === "marketplace" && <BuildingStorefrontIcon className={clsx("size-4", active ? "text-orange-600" : "text-orange-400")} />}
            {group.key === "manual" && <BanknotesIcon className={clsx("size-4", active ? "text-emerald-600" : "text-emerald-500")} />}
            {group.label} <span className="text-xs text-slate-400">{num(group.total)}</span>
          </button>
        );
      })}
    </div>
  );
}
