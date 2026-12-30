"use client";

import Link from "next/link";
import clsx from "clsx";
import { ExclamationTriangleIcon, ShieldExclamationIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { useOrdersScope } from "./scope";
import { num } from "@/lib/format";
import { MarketplaceLogo } from "@/components/ui/marketplace-logo";

const chip = "inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs whitespace-nowrap transition";
const on = "border-slate-900 bg-slate-900 text-white dark:border-slate-200 dark:bg-slate-200 dark:text-slate-900";
const off = "border-slate-200 bg-white text-slate-600 hover:border-slate-300";

/** Status kedua: status pesanan di Shopee / TikTok, plus chip Tidak sinkron & Terlewat QC. */
export function MarketplaceChips({ data }: { data: OrderList }) {
  const { base } = useOrdersScope();
  const { query, marketplace, qc } = data;
  const mp = query.mp ?? "";
  const qcLabel = { skipped: "Terlewat QC: semua", checked: "Terlewat QC: sudah dicek", unchecked: "Terlewat QC" }[qc.filter ?? "unchecked"];

  return (
    <div className="mb-4 flex flex-wrap items-center gap-1.5" aria-label="Filter status marketplace">
      <span className="mr-1 flex items-center gap-1 text-[11px] font-medium tracking-wide text-slate-500 uppercase">
        <MarketplaceLogo platform="shopee" className="size-3.5" />
        <MarketplaceLogo platform="tiktok" className="size-3.5" /> Status marketplace
      </span>
      <Link
        href={`${base}${withQuery(query, { mp: null })}`}
        title="Pesanan Shopee dan TikTok pada tab yang sedang dibuka, apa pun statusnya di marketplace. Pesanan manual tidak dihitung."
        className={clsx(chip, mp ? off : on)}
      >
        Semua <span className="opacity-60">{num(marketplace.total)}</span>
      </Link>
      {marketplace.statuses.map((status) => {
        const active = mp === status.key;
        const urgent = status.urgent && !active;

        return (
          <Link
            key={status.key}
            href={`${base}${withQuery(query, { mp: status.key })}`}
            title={status.hint}
            className={clsx(chip, active ? on : urgent ? "border-rose-300 bg-rose-50 font-semibold text-rose-700 hover:border-rose-400" : off)}
          >
            {urgent && (
              <span className="relative flex size-2">
                <span className="absolute inline-flex size-full animate-ping rounded-full bg-rose-400 opacity-75" />
                <span className="relative inline-flex size-2 rounded-full bg-rose-500" />
              </span>
            )}
            {status.label} <span className="opacity-60">{num(status.total)}</span>
          </Link>
        );
      })}
      {marketplace.legacy_shopee && (
        <Link href={`${base}${withQuery(query, { shopee: null })}`} className={clsx(chip, "border-sky-200 bg-sky-50 text-sky-700")} title="Hapus filter">
          {marketplace.legacy_shopee} <XMarkIcon className="size-3.5" />
        </Link>
      )}
      <Link
        href={`${base}${withQuery(query, { mp: mp === "out_of_sync" ? null : "out_of_sync" })}`}
        title="Status gudang dan status marketplace bertentangan, misalnya pembeli minta batal tapi gudang masih memproses, atau sudah dikirim di marketplace tapi belum di gudang. Buka pesanannya dan samakan statusnya."
        className={clsx(
          chip,
          "ml-auto font-medium",
          mp === "out_of_sync"
            ? "border-rose-600 bg-rose-600 text-white dark:border-rose-700 dark:bg-rose-700"
            : marketplace.out_of_sync
              ? "border-rose-200 bg-rose-50 text-rose-700 hover:border-rose-300"
              : "border-slate-200 bg-white text-slate-400",
        )}
      >
        <ExclamationTriangleIcon className="size-3.5" /> Tidak sinkron <span className="opacity-70">{num(marketplace.out_of_sync)}</span>
      </Link>
      <Link
        href={`${base}${withQuery(query, { qc: qc.filter ? null : "unchecked" })}`}
        title="Pesanan yang dikirim otomatis karena marketplace melaporkan paket sudah di tangan kurir, padahal di gudang belum lewat QC kemas / serah terima. Buka pesanannya, cek barang & bin yang dipakai, lalu tekan Tandai Sudah Dicek."
        className={clsx(
          chip,
          "font-medium",
          qc.filter
            ? "border-amber-600 bg-amber-600 text-white dark:border-amber-700 dark:bg-amber-700"
            : qc.count
              ? "border-amber-200 bg-amber-50 text-amber-700 hover:border-amber-300"
              : "border-slate-200 bg-white text-slate-400",
        )}
      >
        <ShieldExclamationIcon className="size-3.5" /> {qcLabel}
        {qc.filter ? <XMarkIcon className="size-3.5" /> : <span className="opacity-70">{num(qc.count)}</span>}
      </Link>
    </div>
  );
}
