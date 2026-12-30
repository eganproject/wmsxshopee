"use client";

import clsx from "clsx";
import { BoltIcon, TruckIcon } from "@heroicons/react/24/outline";
import type { OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { useRouter } from "@/lib/use-router";
import { useOrdersScope } from "./scope";

/** Cookie pilihan saklar, dibaca server saat halaman dibuka tanpa parameter `speed`. */
export const SPEED_COOKIE = "optima_orders_speed";
const FAST = ["fast", "same_day", "instant", "instant_priority"];

/** Simpan pilihan saklar di cookie (dibaca server, lihat lib/orders-speed.ts). */
function rememberSpeed(key: string) {
  document.cookie = `${SPEED_COOKIE}=${key}; path=/; max-age=31536000; SameSite=Lax`;
}

/** Kunci saklar yang sedang aktif dari parameter `speed` (rincian instan ikut ke Instan). */
export function speedGroupOf(speed: string | undefined): string {
  if (!speed) return "";

  return FAST.includes(speed) ? "fast" : speed === "regular" ? "regular" : "";
}

/**
 * Saklar Semua / Instan / Ekspedisi di atas tab status. Pilihan diingat di browser (cookie),
 * jadi membuka menu Pesanan berikutnya langsung ke kelompok yang terakhir dipilih.
 */
export function SpeedSwitch({ data }: { data: OrderList }) {
  const router = useRouter();
  const { base } = useOrdersScope();
  const current = speedGroupOf(data.query.speed);

  const choose = (key: string) => {
    rememberSpeed(key);
    router.push(`${base}${withQuery(data.query, { speed: key || null })}`);
  };

  return (
    <div className="mb-3 inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-sm" role="tablist" aria-label="Kelompok pengiriman" data-testid="speed-switch">
      {data.speed_groups.map((group) => {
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
            {group.key === "fast" && <BoltIcon className={clsx("size-4", active ? "text-rose-600" : "text-rose-400")} />}
            {group.key === "regular" && <TruckIcon className="size-4" />}
            {group.label} <span className="text-xs text-slate-400">{num(group.total)}</span>
          </button>
        );
      })}
    </div>
  );
}
