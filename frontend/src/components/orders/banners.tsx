"use client";

import Link from "next/link";
import clsx from "clsx";
import { HandRaisedIcon, ShieldExclamationIcon } from "@heroicons/react/24/outline";
import type { OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { useOrdersScope } from "./scope";
import { MarketplaceLogo } from "@/components/ui/marketplace-logo";

/** Peringatan di atas daftar: pembeli minta batal (selalu tampil) dan Terlewat QC belum dicek. */
export function Banners({ data }: { data: OrderList }) {
  const { base } = useOrdersScope();
  const { cancel_requests: cancel, qc, query } = data;

  return (
    <>
      {cancel.total > 0 && (
        <div
          className="mb-4 rounded-lg border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200"
          role="alert"
          data-testid="cancel-request-banner"
        >
          <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
            <HandRaisedIcon className="size-6 shrink-0 text-rose-600 dark:text-rose-400" />
            <div className="min-w-0 flex-1">
              <p className="font-semibold">
                {cancel.total} pesanan diajukan batal oleh pembeli{cancel.packed ? `, ${cancel.packed} sudah dikemas` : ""}. Tahan paketnya.
              </p>
              <p className="mt-0.5 text-rose-700 dark:text-rose-300">
                Jangan dikemas atau diserahkan ke kurir. Terima atau tolak pembatalannya di Seller Center Shopee / TikTok; Optima mengikuti otomatis saat sinkron. Kalau disetujui setelah dikemas,
                bongkar paket dan kembalikan barang ke bin asal.
              </p>
              <div className="mt-2 flex flex-wrap gap-1.5">
                {cancel.items.map((item) => (
                  <a
                    key={item.id}
                    href={item.url}
                    className="inline-flex items-center gap-1.5 rounded-md border border-rose-200 bg-white px-2 py-0.5 text-xs hover:border-rose-400 dark:border-rose-800 dark:bg-slate-900"
                  >
                    <MarketplaceLogo platform={item.platform} className="size-3.5" />
                    <span className="font-mono font-semibold text-slate-900 dark:text-slate-100">{item.number}</span>
                    <span className={clsx("font-medium", item.status === "packed" ? "text-rose-600 dark:text-rose-400" : "text-slate-500")}>{item.status_label}</span>
                    <span className="text-slate-400">{item.warehouse}</span>
                  </a>
                ))}
                {cancel.total > cancel.items.length && <span className="self-center text-xs">+{cancel.total - cancel.items.length} lainnya</span>}
              </div>
            </div>
            {cancel.show_all && (
              <Link href={`${base}?mp=cancel_requested&dates=all`} className="btn-secondary shrink-0 border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-300">
                Lihat semua
              </Link>
            )}
          </div>
        </div>
      )}

      {qc.banner && (
        <div
          className="mb-4 flex flex-col gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800 sm:flex-row sm:items-center dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
          role="alert"
          data-testid="qc-skip-banner"
        >
          <ShieldExclamationIcon className="size-6 shrink-0 text-amber-600 dark:text-amber-400" />
          <div className="min-w-0 flex-1">
            <p className="font-semibold">{qc.count} pesanan terlewat QC dan belum dicek.</p>
            <p className="mt-0.5 text-amber-700 dark:text-amber-300">
              Kurir mengambil paketnya sebelum QC kemas / serah terima, jadi isi paket dan bin yang dipakai belum diperiksa. Barisnya ditandai kuning di bawah.
            </p>
          </div>
          <Link href={`${base}${withQuery(query, { qc: "unchecked" })}`} className="btn-secondary shrink-0 border-amber-300 text-amber-800 dark:border-amber-800 dark:text-amber-200">
            Tampilkan saja yang terlewat QC
          </Link>
        </div>
      )}
    </>
  );
}
