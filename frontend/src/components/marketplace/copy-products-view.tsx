"use client";

import { useState, useTransition } from "react";
import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowLongRightIcon, BuildingStorefrontIcon, DocumentDuplicateIcon, ExclamationTriangleIcon, FunnelIcon, MagnifyingGlassIcon, Squares2X2Icon, XMarkIcon } from "@heroicons/react/24/outline";
import { ShoppingBagIcon as ShoppingBagSolid } from "@heroicons/react/24/solid";
import type { CopyProductsPage, MasterResult } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { withQuery } from "@/lib/query";
import { money, num } from "@/lib/format";
import { appHref, AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { useToast } from "@/components/ui/toast";
import { ListFooter } from "@/components/master/list-tools";
import { MarketplacePageHead } from "./marketplace-page";
import { SyncProductsButton } from "./sync-products-button";
import { SelectInput } from "@/components/ui/select-input";

export const COPY_PRODUCTS_PATH = "/marketplace/salin-produk";

/** Halaman Salin Produk antar toko Shopee (padanan marketplace/copy-products/index.blade.php). */
export function CopyProductsView({ data }: { data: CopyProductsPage }) {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [selected, setSelected] = useState<number[]>([]);
  const [itemStatus, setItemStatus] = useState("source");
  const [stockMode, setStockMode] = useState("source");
  const [confirm, setConfirm] = useState<ConfirmOptions | null>(null);
  const [, startTransition] = useTransition();
  const { query, source, target } = data;
  const path = COPY_PRODUCTS_PATH;
  const pageIds = data.rows.map((r) => r.item_id);
  const allChecked = pageIds.length > 0 && pageIds.every((id) => selected.includes(id));
  const pick = (overrides: Record<string, string | null>) => router.push(path + withQuery(query, overrides, ["page"]));

  async function submit() {
    if (!source || !target) return;
    setBusy(true);
    try {
      const result = await clientApi<MasterResult>(data.urls.store, {
        method: "POST",
        json: { source: source.id, target: target.id, items: selected, item_status: itemStatus, stock_mode: stockMode },
      });
      toast.push(result.type, result.message);
      const next = result.redirect ? appHref(result.redirect) : null;
      if (next) router.push(next);
      else if (result.redirect) window.location.assign(result.redirect);
      else startTransition(() => router.refresh());
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 422) toast.push("error", Object.values(e.errors).flat()[0] ?? e.message);
      else toast.push("error", e instanceof Error ? e.message : "Gagal memulai salin produk.");
    } finally {
      setBusy(false);
    }
  }

  const head = (
    <MarketplacePageHead
      title="Salin Produk Antar Toko Shopee"
      description="Buat produk yang sudah ada di satu toko Shopee ke toko Shopee lain: nama, deskripsi, kategori, atribut, merek, gambar, berat dan variasinya ikut disalin. Daftar produk diambil dari tarik produk terakhir (Produk Channel)."
      icon={DocumentDuplicateIcon}
      current="Salin Produk"
    >
      <SyncProductsButton button={data.sync_products} />
    </MarketplacePageHead>
  );

  if (data.shops.length < 2) {
    return (
      <>
        {head}
        <div className="card">
          <table className="w-full">
            <tbody>
              <EmptyState
                colSpan={1}
                icon={BuildingStorefrontIcon}
                title="Butuh minimal dua toko Shopee"
                description="Salin produk bekerja antar toko Shopee yang terhubung di Optima. Hubungkan toko lain dulu di halaman Toko Marketplace."
              >
                {data.can.connect && (
                  <AppLink href={data.urls.shops} className="btn-primary">
                    Ke Toko Marketplace
                  </AppLink>
                )}
              </EmptyState>
            </tbody>
          </table>
        </div>
      </>
    );
  }

  return (
    <>
      {head}

      <div className="card mb-6">
        <div className="grid gap-4 p-4 md:grid-cols-2 lg:grid-cols-[1fr_auto_1fr]">
          <label className="block">
            <span className="form-label">
              Toko sumber <Hint text="Toko Shopee yang produknya akan disalin. Produk yang tampil adalah hasil tarik produk terakhir dari toko ini." />
            </span>
            <SelectInput
              className="form-input"
              value={source ? String(source.id) : ""}
              onChange={(e) => pick({ source: e.target.value || null, target: null, search: null, listing: null })}
              data-testid="copy-source"
            >
              <option value="">Pilih toko sumber...</option>
              {data.shops.map((s) => (
                <option key={s.value} value={s.value}>
                  {s.label}
                </option>
              ))}
            </SelectInput>
          </label>
          <div className="hidden items-end justify-center pb-2 text-slate-400 lg:flex">
            <ArrowLongRightIcon className="size-6" />
          </div>
          <label className="block">
            <span className="form-label">
              Toko tujuan <Hint text="Toko Shopee tempat produk baru dibuat. Harus satu negara & satu lingkungan (live/test) dengan toko sumber." />
            </span>
            <SelectInput className="form-input" value={target ? String(target.id) : ""} onChange={(e) => pick({ target: e.target.value || null })} data-testid="copy-target">
              <option value="">Pilih toko tujuan...</option>
              {data.targets.map((s) => (
                <option key={s.value} value={s.value}>
                  {s.label}
                </option>
              ))}
            </SelectInput>
          </label>
        </div>
      </div>

      {source && target && data.region_mismatch ? (
        <div className="mb-4 flex gap-3 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
          <ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0" />
          <p>
            Toko sumber ({source.region}) dan toko tujuan ({target.region}) berbeda negara. Kategori, atribut dan merek Shopee berbeda per negara, jadi produk tidak bisa disalin langsung.
          </p>
        </div>
      ) : source && target && !target.connected ? (
        <div className="mb-4 flex gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
          <ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0" />
          <p>
            Toko tujuan {target.name} belum terhubung ({target.status_label}). Otorisasi ulang dulu di halaman Toko Marketplace.
          </p>
        </div>
      ) : null}

      {source && (
        <>
          <div className="card mb-6">
            <div className="grid gap-4 border-b border-slate-100 p-4 md:grid-cols-2">
              <fieldset>
                <legend className="form-label">
                  Status tayang produk baru{" "}
                  <Hint text="Produk yang disembunyikan (UNLIST) bisa diperiksa dulu di Seller Centre lalu ditayangkan. Pilihan aman bila harga atau deskripsi perlu disesuaikan untuk toko tujuan." />
                </legend>
                <div className="mt-1 space-y-1.5 text-sm text-slate-700">
                  {data.item_statuses.map((o) => (
                    <label key={o.value} className="flex items-start gap-2">
                      <input type="radio" name="item_status" value={o.value} className="mt-0.5" checked={itemStatus === o.value} onChange={() => setItemStatus(o.value)} /> <span>{o.label}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
              <fieldset>
                <legend className="form-label">
                  Stok awal di toko tujuan{" "}
                  <Hint text="Bila SKU produk baru sama dengan SKU Optima, ia otomatis terpetakan dan stoknya ditimpa oleh Optima saat kirim stok berikutnya (bila kirim stok toko tujuan menyala)." />
                </legend>
                <div className="mt-1 space-y-1.5 text-sm text-slate-700">
                  {data.stock_modes.map((o) => (
                    <label key={o.value} className="flex items-start gap-2">
                      <input type="radio" name="stock_mode" value={o.value} className="mt-0.5" checked={stockMode === o.value} onChange={() => setStockMode(o.value)} /> <span>{o.label}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
            </div>

            <form
              method="GET"
              className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center"
              onSubmit={(e) => {
                e.preventDefault();
                const form = new FormData(e.currentTarget);
                pick({ search: String(form.get("search") ?? "") || null, listing: String(form.get("listing") ?? "") || null });
              }}
            >
              <div className="relative flex-1">
                <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari nama produk, variasi, SKU atau ID produk..." className="form-input pl-8" />
              </div>
              <SelectInput name="listing" defaultValue={query.listing ?? ""} className="form-input lg:w-44" aria-label="Status toko" onChange={(e) => pick({ listing: e.target.value || null })}>
                <option value="">Semua status toko</option>
                <option value="live">Tayang</option>
                <option value="hidden">Tidak tayang</option>
              </SelectInput>
              <button type="submit" className="btn-secondary">
                <FunnelIcon className="size-5" /> Filter
              </button>
              {data.filtered && (
                <Link href={path + withQuery({}, { source: String(source.id), target: target ? String(target.id) : null })} className="btn-icon" title="Reset filter">
                  <XMarkIcon className="size-5" />
                </Link>
              )}
            </form>

            <div className="overflow-x-auto">
              <table className="min-w-full text-sm">
                <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                  <tr>
                    <th className="h-8 w-10 py-0 pl-4">
                      <input
                        type="checkbox"
                        aria-label="Pilih semua di halaman ini"
                        checked={allChecked}
                        onChange={(e) => setSelected((s) => (e.target.checked ? [...new Set([...s, ...pageIds])] : s.filter((id) => !pageIds.includes(id))))}
                      />
                    </th>
                    <th className="h-8 px-4 py-0 font-normal">Produk di {source.name}</th>
                    <th className="h-8 px-4 py-0 font-normal">SKU / variasi</th>
                    <th className="h-8 px-4 py-0 text-right font-normal">Harga</th>
                    <th className="h-8 px-4 py-0 text-right font-normal">Stok di toko</th>
                    <th className="h-8 px-4 py-0 font-normal">Status</th>
                  </tr>
                </thead>
                <tbody>
                  {data.rows.length === 0 ? (
                    <EmptyState
                      colSpan={6}
                      icon={Squares2X2Icon}
                      title="Belum ada produk dari toko ini"
                      description="Tarik produk toko sumber dulu lewat tombol Sinkron Produk, lalu kembali ke halaman ini."
                    />
                  ) : (
                    data.rows.map((row) => (
                      <tr key={row.item_id} className="border-t border-slate-100 hover:bg-slate-50/60" data-testid="copy-listing">
                        <td className="py-2 pl-4">
                          <input
                            type="checkbox"
                            aria-label={`Pilih ${row.name}`}
                            checked={selected.includes(row.item_id)}
                            onChange={(e) => setSelected((s) => (e.target.checked ? [...s, row.item_id] : s.filter((id) => id !== row.item_id)))}
                          />
                        </td>
                        <td className="px-4 py-2">
                          <div className="flex items-center gap-3">
                            <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white text-slate-300">
                              {/* eslint-disable-next-line @next/next/no-img-element */}
                              {row.image_url ? <img src={row.image_url} alt="" loading="lazy" className="size-full object-cover" /> : <ShoppingBagSolid className="size-5 opacity-60" />}
                            </span>
                            <div className="min-w-0">
                              <a href={row.storefront_url} target="_blank" rel="noopener" className="font-medium text-slate-900 hover:underline">
                                {row.name}
                              </a>
                              <p className="text-xs text-slate-500">
                                ID {row.item_id}
                                {row.existing > 0 && (
                                  <>
                                    {" "}
                                    ·{" "}
                                    <span
                                      className="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-amber-700"
                                      title={`${row.existing} SKU produk ini sudah ada di toko tujuan. Menyalin lagi akan membuat produk dobel di Shopee.`}
                                    >
                                      SKU sudah ada di toko tujuan
                                    </span>
                                  </>
                                )}
                              </p>
                            </div>
                          </div>
                        </td>
                        <td className="px-4 py-2 text-slate-600">
                          {row.has_variants ? (
                            <>
                              <span className="font-medium text-slate-800">{num(row.sku_count)} variasi</span>
                              <p className="max-w-xs truncate text-xs text-slate-500" title={row.variant_names.join(", ")}>
                                {row.variant_names.slice(0, 4).join(", ")}
                                {row.variant_names.length > 4 ? ", ..." : ""}
                              </p>
                            </>
                          ) : (
                            <span className="font-mono text-xs">{row.first_sku || "-"}</span>
                          )}
                        </td>
                        <td className="px-4 py-2 text-right tabular-nums text-slate-700">
                          {row.min_price !== null ? (
                            <>
                              {money(row.min_price)}
                              {row.max_price !== null && row.max_price > row.min_price ? ` - ${money(row.max_price)}` : ""}
                            </>
                          ) : (
                            "-"
                          )}
                        </td>
                        <td className="px-4 py-2 text-right tabular-nums text-slate-700">{row.total_stock !== null ? num(row.total_stock) : "-"}</td>
                        <td className="px-4 py-2">
                          {row.live ? (
                            <span className="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">Tayang</span>
                          ) : row.channel_status ? (
                            <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">Tidak tayang</span>
                          ) : null}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>

            {data.pagination && data.pagination.last_page > 1 && (
              <ListFooter>
                <Pagination
                  {...data.pagination}
                  current={data.pagination.current_page}
                  last={data.pagination.last_page}
                  href={(p) => `${path}${withQuery(query, { page: p > 1 ? String(p) : null })}`}
                />
              </ListFooter>
            )}
          </div>

          <div
            className="sticky bottom-4 z-10 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-lg sm:flex-row sm:items-center sm:justify-between"
            data-testid="copy-bar"
          >
            <p className="text-sm text-slate-600">
              <span className="font-semibold text-slate-900">{selected.length}</span> produk dipilih
              {target ? (
                <>
                  {" "}
                  · akan disalin ke <span className="font-medium text-slate-900">{target.name}</span>
                </>
              ) : (
                " · pilih toko tujuan dulu"
              )}
            </p>
            <button
              type="button"
              className="btn-primary"
              disabled={busy || !selected.length || !data.ready}
              data-testid="copy-submit"
              onClick={() =>
                setConfirm({
                  title: `Salin produk ke ${target?.name ?? "toko tujuan"}?`,
                  message:
                    "Produk yang dicentang akan dibuat sebagai produk BARU di toko tujuan lewat Shopee Open Platform. Produk di toko sumber tidak diubah. Produk yang sudah ada di toko tujuan tidak dideteksi oleh Shopee, jadi bisa dobel bila disalin dua kali.",
                  confirmText: "Ya, salin",
                })
              }
            >
              <DocumentDuplicateIcon className="size-5" /> Salin {selected.length ? `${selected.length} produk` : "produk"}
            </button>
          </div>
        </>
      )}

      {data.history.length > 0 && (
        <div className={clsx("card", source ? "mt-6" : "")} data-testid="copy-history">
          <div className="border-b border-slate-100 px-4 py-3">
            <h2 className="text-sm font-semibold text-slate-900">Riwayat salin produk</h2>
            <p className="text-xs text-slate-500">10 batch terakhir. Klik untuk melihat hasil tiap produk.</p>
          </div>
          <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
              <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                <tr>
                  <th className="h-8 px-4 py-0 font-normal">Waktu</th>
                  <th className="h-8 px-4 py-0 font-normal">Dari → ke</th>
                  <th className="h-8 px-4 py-0 text-right font-normal">Produk</th>
                  <th className="h-8 px-4 py-0 text-right font-normal">Berhasil</th>
                  <th className="h-8 px-4 py-0 text-right font-normal">Gagal</th>
                  <th className="h-8 px-4 py-0 font-normal">Status</th>
                  <th className="h-8 px-4 py-0 font-normal">Oleh</th>
                </tr>
              </thead>
              <tbody>
                {data.history.map((b) => (
                  <tr key={b.id} className="border-t border-slate-100 hover:bg-slate-50/60">
                    <td className="px-4 py-2 whitespace-nowrap text-slate-600">
                      <AppLink href={b.url} className="font-medium text-slate-900 hover:underline">
                        {b.created_at}
                      </AppLink>
                    </td>
                    <td className="px-4 py-2 text-slate-700">
                      {b.from} → {b.to}
                    </td>
                    <td className="px-4 py-2 text-right tabular-nums">{num(b.total)}</td>
                    <td className="px-4 py-2 text-right tabular-nums text-emerald-700">{num(b.succeeded)}</td>
                    <td className={clsx("px-4 py-2 text-right tabular-nums", b.failed ? "text-rose-600" : "text-slate-500")}>{num(b.failed)}</td>
                    <td className="px-4 py-2">
                      <span
                        className={clsx(
                          "inline-flex items-center rounded-full px-2 py-0.5 text-xs",
                          !b.done ? "bg-sky-50 text-sky-700" : b.failed ? "bg-rose-50 text-rose-700" : "bg-emerald-50 text-emerald-700",
                        )}
                      >
                        {b.status_label}
                      </span>
                    </td>
                    <td className="px-4 py-2 text-slate-600">{b.user}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      <ConfirmDialog
        options={confirm}
        busy={busy}
        onCancel={() => setConfirm(null)}
        onConfirm={async () => {
          setConfirm(null);
          await submit();
        }}
      />
    </>
  );
}
