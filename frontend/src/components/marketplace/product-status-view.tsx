"use client";

import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { CheckBadgeIcon, CheckCircleIcon, ExclamationTriangleIcon, FunnelIcon, MagnifyingGlassIcon, MinusCircleIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { ProductStatusBreakdown, ProductStatusCell, ProductStatusPage } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ListFooter } from "@/components/master/list-tools";
import { PlatformBadge } from "./marketplace-page";
import { SelectInput } from "@/components/ui/select-input";

export const PRODUCT_STATUS_PATH = "/marketplace/status-produk";

function breakdownText(s: ProductStatusBreakdown): string {
  return (s.has_supply ? `kecil ${num(s.own)} + besar ${num(s.supply)}` : `tersedia ${num(s.own)}`) + (s.transit ? ` + jalan ${num(s.transit)}` : "") + (s.held ? ` − belum bayar ${num(s.held)}` : "");
}

/** Halaman Status Produk Marketplace (padanan marketplace/products.blade.php): matriks SKU Optima × toko. */
export function ProductStatusView({ data }: { data: ProductStatusPage }) {
  const router = useRouter();
  const { query, summary, columns } = data;
  const shopSelected = Boolean(data.shop_key);
  const cards: { status: string | null; label: string; value: number; tone: string }[] = [
    { status: null, label: "Total SKU aktif", value: summary.total, tone: "text-slate-900" },
    { status: "linked", label: shopSelected ? "Terhubung di toko ini" : "Terhubung (min. 1 toko)", value: summary.linked, tone: "text-emerald-600" },
    { status: "unlinked", label: shopSelected ? "Belum di toko ini" : "Belum di toko mana pun", value: summary.unlinked, tone: summary.unlinked ? "text-amber-600" : "text-slate-900" },
    { status: "error", label: "Gagal kirim stok", value: summary.error, tone: summary.error ? "text-rose-600" : "text-slate-900" },
  ];

  return (
    <>
      <div className="mb-4 flex flex-col gap-2 border-b border-slate-200 sm:flex-row sm:items-end sm:justify-between">
        <div className="flex gap-1" data-testid="type-tabs">
          {[
            { value: "variant", label: "Varian" },
            { value: "bundle", label: "Paket" },
          ].map((t) => (
            <Link
              key={t.value}
              href={PRODUCT_STATUS_PATH + withQuery(query, { type: t.value }, ["page"])}
              aria-current={data.type === t.value ? "page" : undefined}
              className={clsx("-mb-px border-b-2 px-3 py-2 text-sm", data.type === t.value ? "border-slate-900 font-medium text-slate-900" : "border-transparent text-slate-500 hover:text-slate-700")}
            >
              {t.label}
            </Link>
          ))}
        </div>
        {data.platforms.length > 1 && (
          <div className="flex gap-1 pb-1.5">
            {[
              { value: "", label: "Semua platform" },
              { value: "shopee", label: "Shopee" },
              { value: "tiktok", label: "TikTok" },
            ].map((p) => (
              <Link
                key={p.value}
                href={PRODUCT_STATUS_PATH + withQuery(query, { platform: p.value || null, shop: null }, ["page"])}
                className={clsx(
                  "rounded-md px-2.5 py-1 text-xs",
                  (data.platform ?? "") === p.value ? "bg-slate-100 font-medium text-slate-900" : "text-slate-500 hover:bg-slate-50 hover:text-slate-700",
                )}
              >
                {p.label}
              </Link>
            ))}
          </div>
        )}
      </div>

      <div className="mb-6 grid gap-3 sm:grid-cols-4">
        {cards.map((card) => {
          const active = (query.status ?? null) === card.status;

          return (
            <Link
              key={card.label}
              href={PRODUCT_STATUS_PATH + withQuery(query, { status: card.status }, ["page"])}
              className={clsx("card px-4 py-3 hover:bg-slate-50/60", active && "ring-1 ring-slate-900")}
              aria-pressed={active}
              data-testid="status-card"
            >
              <p className="text-xs text-slate-500">{card.label}</p>
              <p className={clsx("text-xl font-semibold tabular-nums", card.tone)}>{num(card.value)}</p>
            </Link>
          );
        })}
      </div>

      <div className="card">
        <form
          method="GET"
          className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-center"
          onSubmit={(e) => {
            e.preventDefault();
            const form = new FormData(e.currentTarget);
            router.push(
              PRODUCT_STATUS_PATH +
                withQuery(query, { search: String(form.get("search") ?? "") || null, shop: String(form.get("shop") ?? "") || null, status: String(form.get("status") ?? "") || null }, ["page"]),
            );
          }}
        >
          <div className="relative flex-1">
            <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
            <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari SKU atau nama..." className="form-input pl-8" />
          </div>
          <SelectInput
            name="shop"
            defaultValue={query.shop ?? ""}
            className="form-input md:w-56"
            aria-label="Toko"
            onChange={(e) => router.push(PRODUCT_STATUS_PATH + withQuery(query, { shop: e.target.value || null }, ["page"]))}
          >
            <option value="">Semua toko</option>
            {columns.map((c) => (
              <option key={c.key} value={c.key}>
                {c.platform === "shopee" ? "Shopee" : "TikTok"} · {c.name}
                {c.test ? " (test)" : ""}
              </option>
            ))}
          </SelectInput>
          <SelectInput
            name="status"
            defaultValue={query.status ?? ""}
            className="form-input md:w-48"
            aria-label="Status"
            onChange={(e) => router.push(PRODUCT_STATUS_PATH + withQuery(query, { status: e.target.value || null }, ["page"]))}
          >
            <option value="">Semua status</option>
            {data.statuses.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </SelectInput>
          <div className="flex gap-2">
            <button type="submit" className="btn-secondary">
              <FunnelIcon className="size-5" /> Filter
            </button>
            {data.filtered && (
              <Link href={PRODUCT_STATUS_PATH + withQuery(query, { search: null, status: null, shop: null }, ["page"])} className="btn-icon" title="Reset filter">
                <XMarkIcon className="size-5" />
              </Link>
            )}
          </div>
        </form>

        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">
                  SKU{" "}
                  <span className="whitespace-nowrap">
                    Optima <Hint text="SKU varian atau paket di gudang. Kolom di kanan menunjukkan apakah SKU ini sudah terhubung ke tiap toko dan stok terakhir yang dikirim." />
                  </span>
                </th>
                {columns.map((c) => (
                  <th key={c.key} className="h-auto min-w-44 px-4 py-1.5 font-normal">
                    <PlatformBadge platform={c.platform} />
                    <a href={c.mappings_url} className="mt-0.5 block hover:text-slate-700">
                      {c.name}
                    </a>
                    {c.test && <span className="text-amber-600">test</span>}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.length === 0 ? (
                <EmptyState colSpan={columns.length + 1} icon={CheckBadgeIcon} title="Tidak ada SKU" description={`Belum ada ${data.type === "bundle" ? "paket" : "varian"} aktif.`} />
              ) : (
                data.rows.map((row) => (
                  <tr key={row.id} className="align-top hover:bg-slate-50/60" data-testid="product-row">
                    <td className="px-4 py-2.5">
                      <p className="font-mono text-[13px] text-slate-900">{row.sku}</p>
                      <p className="text-xs text-slate-500">{row.name}</p>
                    </td>
                    {columns.map((c) => (
                      <td key={c.key} className="px-4 py-2.5">
                        <Cell cell={row.cells[c.key]} />
                      </td>
                    ))}
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {data.pagination.last_page > 1 && (
          <ListFooter>
            <Pagination
              {...data.pagination}
              current={data.pagination.current_page}
              last={data.pagination.last_page}
              href={(p) => `${PRODUCT_STATUS_PATH}${withQuery(query, { page: p > 1 ? String(p) : null })}`}
            />
          </ListFooter>
        )}
      </div>

      <p className="mt-4 text-xs text-slate-500">
        SKU dihubungkan di Toko Marketplace › Pemetaan SKU tiap toko. Stok dikirim otomatis begitu berubah (dan semua SKU tiap 30 menit); SKU yang belum terhubung tidak ikut dikirim dan pesanannya
        tertahan sebagai draft.
      </p>
    </>
  );
}

function Cell({ cell }: { cell: ProductStatusCell | undefined }) {
  if (!cell || cell.state === "none") {
    return (
      <span className="inline-flex items-center gap-1 text-xs text-slate-400">
        <MinusCircleIcon className="size-4" /> Belum terhubung
      </span>
    );
  }

  return (
    <>
      {cell.state === "error" ? (
        <>
          <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs text-rose-700">
            <ExclamationTriangleIcon className="size-4" /> Gagal kirim stok
          </span>
          <p className="mt-1 max-w-56 text-xs text-rose-600">{cell.error}</p>
        </>
      ) : (
        <>
          <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">
            <CheckCircleIcon className="size-4" /> Terhubung
          </span>
          <p className="mt-1 text-xs text-slate-500">
            {cell.pushed !== null ? (
              <>
                Stok dikirim <span className="font-medium text-slate-700 tabular-nums">{num(cell.pushed)}</span> · {cell.pushed_human}
              </>
            ) : (
              "Stok belum pernah dikirim"
            )}
          </p>
        </>
      )}
      {cell.breakdown && (
        <p
          className="mt-1 cursor-help text-xs text-slate-500"
          title="Stok jual sekarang: gudang kecil (gudang toko) + jatah gudang besar (cadangan) + barang yang sedang dalam perjalanan transfer, dikurangi pesanan marketplace yang belum dibayar."
        >
          Sekarang <span className="font-medium text-slate-700 tabular-nums">{num(cell.breakdown.pushable)}</span> = {breakdownText(cell.breakdown)}
        </p>
      )}
      {cell.listings > 1 && <p className="text-xs text-slate-400">{num(cell.listings)} listing</p>}
    </>
  );
}
