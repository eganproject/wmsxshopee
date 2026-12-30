import { CheckCircleIcon, InformationCircleIcon } from "@heroicons/react/24/outline";
import clsx from "clsx";
import type { Dashboard, Tone } from "@/lib/types";
import { num } from "@/lib/format";
import { Icon } from "@/components/icon";
import { GlowingEffect } from "@/components/ui/glowing-effect";
import { WarehouseFilter } from "./warehouse-filter";
import { ResiRecap } from "./resi-recap";
import { MovementChart } from "./movement-chart";
import { StatusBadge } from "./status-badge";
import { EventBadge } from "./event-badge";

const tones: Record<Tone, string> = {
  sky: "bg-sky-50 text-sky-700",
  emerald: "bg-emerald-50 text-emerald-700",
  violet: "bg-violet-50 text-violet-700",
  rose: "bg-rose-50 text-rose-700",
  slate: "bg-slate-100 text-slate-600",
};

export function DashboardView({ data }: { data: Dashboard }) {
  const { cards, orders, resi, chart, low_stock: lowStock, receipts, activities } = data;

  return (
    <>
      <div className="mb-6 flex flex-col gap-4 border-b border-slate-200 pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p className="text-sm text-slate-500">{data.date}</p>
          <h1 className="mt-1 text-xl font-semibold tracking-normal text-slate-900">Halo, {data.user_name} 👋</h1>
          <p className="mt-1 text-sm text-slate-500">Ringkasan operasional hari ini.</p>
        </div>
        <WarehouseFilter warehouses={data.warehouses} value={data.warehouse_id} />
      </div>

      {cards.length > 0 && (
        <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
          {cards.map((card) => {
            const Tag = card.url ? "a" : "div";

            return (
              <Tag
                key={card.key}
                href={card.url ?? undefined}
                className={clsx("card relative flex items-start gap-3 p-4 transition", card.url && "hover:border-slate-300")}
              >
                <GlowingEffect />
                <span className={clsx("flex size-9 shrink-0 items-center justify-center rounded-lg", tones[card.tone])}>
                  <Icon name={card.icon} className="size-5" />
                </span>
                <div className="min-w-0">
                  <p className="text-sm text-slate-500">{card.label}</p>
                  <p className="text-xl font-semibold text-slate-900 tabular-nums">{num(card.value)}</p>
                  <p className="mt-0.5 truncate text-xs text-slate-500">{card.hint}</p>
                </div>
              </Tag>
            );
          })}
        </div>
      )}

      <div className="grid gap-6 lg:grid-cols-3">
        {orders && (
          <div className="card relative lg:col-span-3">
            <GlowingEffect />
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
              <h2 className="text-base font-semibold text-slate-900">Pesanan per Status</h2>
              <a href={orders.url} className="text-sm text-slate-600 hover:text-slate-900">
                Lihat pesanan
              </a>
            </div>
            <div className="grid grid-cols-2 divide-slate-100 sm:grid-cols-4 lg:grid-cols-7 lg:divide-x">
              {orders.statuses.map((row) => (
                <a key={row.status} href={row.url} className="flex flex-col gap-2 px-5 py-4 hover:bg-slate-50/60">
                  <span>
                    <StatusBadge status={row.status} label={row.label} hint={row.hint} />
                  </span>
                  <span className="text-2xl font-semibold text-slate-900 tabular-nums">{num(row.total)}</span>
                </a>
              ))}
            </div>
          </div>
        )}

        {resi && <ResiRecap resi={resi} warehouseId={data.warehouse_id} />}

        {chart && <MovementChart chart={chart} />}

        {lowStock && (
          <div className="card relative">
            <GlowingEffect />
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
              <h2 className="text-base font-semibold text-slate-900">Stok Menipis</h2>
              {lowStock.url && (
                <a href={lowStock.url} className="text-sm text-slate-600 hover:text-slate-900">
                  Lihat semua
                </a>
              )}
            </div>
            <ul className="divide-y divide-slate-100">
              {lowStock.rows.length === 0 && (
                <li className="flex flex-col items-center gap-1.5 px-5 py-10 text-center text-sm text-slate-500">
                  <CheckCircleIcon className="size-6 text-emerald-600" />
                  Semua stok di atas batas minimum.
                </li>
              )}
              {lowStock.rows.map((row) => (
                <li key={`${row.warehouse_code}-${row.sku}`} className="flex items-center gap-3 px-5 py-2.5">
                  <div className="min-w-0 flex-1">
                    <a href={row.url} className="font-mono text-sm font-medium text-slate-900 hover:text-brand-600">
                      {row.sku}
                    </a>
                    <p className="truncate text-xs text-slate-500">
                      {data.warehouse_id ? "" : `${row.warehouse_code} · `}
                      {row.product_name}
                      {row.variant_name ? ` · ${row.variant_name}` : ""}
                    </p>
                  </div>
                  <div className="text-right">
                    <p className={clsx("text-sm font-semibold tabular-nums", row.available <= 0 ? "text-rose-600" : "text-amber-700")}>
                      {num(row.available)} <span className="text-xs font-normal text-slate-500">{row.unit_code}</span>
                    </p>
                    <p className="text-xs text-slate-500 tabular-nums">min. {num(row.min_stock)}</p>
                  </div>
                </li>
              ))}
            </ul>
          </div>
        )}

        {receipts && (
          <div className={clsx("card relative", !activities && "lg:col-span-2")}>
            <GlowingEffect />
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
              <h2 className="text-base font-semibold text-slate-900">Penerimaan Hari Ini</h2>
              <a href={receipts.url} className="text-sm text-slate-600 hover:text-slate-900">
                Lihat semua
              </a>
            </div>
            <ul className="divide-y divide-slate-100">
              {receipts.today.length === 0 && <li className="px-5 py-10 text-center text-sm text-slate-500">Belum ada penerimaan barang hari ini.</li>}
              {receipts.today.map((receipt) => (
                <li key={receipt.id} className="flex items-center gap-3 px-5 py-2.5">
                  <div className="min-w-0 flex-1">
                    <a href={receipt.url} className="text-sm font-medium text-slate-900 hover:text-brand-600">
                      {receipt.number}
                    </a>
                    <p className="truncate text-xs text-slate-500">
                      {receipt.supplier ?? "Tanpa supplier"} · {receipt.warehouse_code} · {receipt.items_count} item
                    </p>
                  </div>
                  <span
                    className={clsx(
                      "rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap",
                      receipt.status === "received" ? "bg-emerald-50 text-emerald-700" : "bg-slate-100 text-slate-600",
                    )}
                  >
                    {receipt.status_label}
                  </span>
                </li>
              ))}
            </ul>
          </div>
        )}

        {activities && (
          <div className={clsx("card relative", receipts ? "lg:col-span-2" : "lg:col-span-3")}>
            <GlowingEffect />
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3">
              <h2 className="text-base font-semibold text-slate-900">Aktivitas Terbaru</h2>
              {data.activities_url && (
                <a href={data.activities_url} className="text-sm text-slate-600 hover:text-slate-900">
                  Log aktivitas
                </a>
              )}
            </div>
            <ul className="divide-y divide-slate-100">
              {activities.length === 0 && <li className="px-5 py-10 text-center text-sm text-slate-500">Belum ada aktivitas.</li>}
              {activities.map((log) => (
                <li key={log.id} className="flex items-start gap-3 px-5 py-2.5">
                  <EventBadge event={log.event} label={log.event_label} className="mt-0.5 w-28 shrink-0 justify-center" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm text-slate-900">{log.description}</p>
                    <p className="truncate text-xs text-slate-500">
                      {log.user_name ?? "Sistem"} · {log.module_label}
                    </p>
                  </div>
                  <span className="shrink-0 text-xs text-slate-500" title={new Date(log.created_at).toLocaleString("id-ID")}>
                    {log.created_human}
                  </span>
                </li>
              ))}
            </ul>
          </div>
        )}

        {cards.length === 0 && !activities && (
          <div className="card relative flex items-start gap-3 p-5 lg:col-span-3">
            <GlowingEffect />
            <InformationCircleIcon className="size-5 shrink-0 text-slate-500" />
            <p className="text-sm text-slate-500">
              Belum ada ringkasan yang bisa ditampilkan untuk akses Anda. Hubungi admin bila Anda perlu melihat data pesanan, stok atau penerimaan.
            </p>
          </div>
        )}
      </div>
    </>
  );
}
