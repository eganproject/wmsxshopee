"use client";

import { useState, useTransition } from "react";
import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
  ArchiveBoxXMarkIcon,
  ArrowTopRightOnSquareIcon,
  CheckCircleIcon,
  FunnelIcon,
  MagnifyingGlassIcon,
  MinusCircleIcon,
  SparklesIcon,
  Squares2X2Icon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { ChannelListing, ChannelProductsPage, ChannelVariant, MasterResult } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { withQuery } from "@/lib/query";
import { money, num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { TargetSearch } from "@/components/ui/target-search";
import { useToast } from "@/components/ui/toast";
import { ListFooter } from "@/components/master/list-tools";
import { MarketplacePageHead, PlatformBadge, PlatformIcon } from "./marketplace-page";
import { SyncProductsButton } from "./sync-products-button";
import { SelectInput } from "@/components/ui/select-input";

export const CHANNEL_PRODUCTS_PATH = "/marketplace/produk-channel";

/** Halaman Produk Channel (padanan marketplace/channel-products.blade.php): listing per toko dengan variasinya. */
export function ChannelProductsView({ data }: { data: ChannelProductsPage }) {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [, startTransition] = useTransition();
  const { query, summary } = data;
  const path = CHANNEL_PRODUCTS_PATH;
  const removed = query.status === "removed";

  const act = async (key: string, url: string, init: Parameters<typeof clientApi>[1] = {}) => {
    setBusy(key);
    try {
      const result = await clientApi<MasterResult>(url, { method: "POST", ...init });
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 422) toast.push("error", Object.values(e.errors).flat()[0] ?? e.message);
      else toast.push("error", e instanceof Error ? e.message : "Aksi gagal.");
    } finally {
      setBusy(null);
    }
  };

  const cards: { status: string | null; label: string; hint: string; value: number; tone: string }[] = [
    {
      status: null,
      label: "Produk di toko",
      hint: "Jumlah listing (produk marketplace) di toko yang dipilih. Satu produk bisa punya beberapa variasi.",
      value: summary.listings,
      tone: "text-slate-900",
    },
    {
      status: "mapped",
      label: "SKU channel",
      hint: "Semua SKU / variasi yang ditarik dari toko. Klik untuk melihat produk yang semua SKU-nya sudah terhubung.",
      value: summary.skus,
      tone: "text-slate-900",
    },
    {
      status: "unmapped",
      label: "SKU belum terhubung",
      hint: "SKU channel yang belum dipetakan ke SKU Optima. Stoknya tidak dikirim dan pesanannya tertahan di Draft.",
      value: summary.unmapped,
      tone: summary.unmapped ? "text-amber-600" : "text-slate-900",
    },
    {
      status: "failed",
      label: "Gagal kirim stok",
      hint: "SKU yang stoknya ditolak marketplace saat terakhir dikirim.",
      value: summary.failed,
      tone: summary.failed ? "text-rose-600" : "text-slate-900",
    },
  ];

  return (
    <>
      <MarketplacePageHead
        title="Produk Channel"
        description="Semua produk yang tayang di toko Shopee dan TikTok beserta variasinya: SKU channel, harga, stok di toko, dan SKU Optima yang terhubung. Klik nama produk untuk membuka etalasenya di marketplace."
        icon={Squares2X2Icon}
      >
        {data.can.map && (
          <button
            type="button"
            className="btn-secondary"
            disabled={busy !== null}
            title="SKU channel yang belum terhubung dan sama persis dengan SKU varian / paket di Optima langsung dipetakan, di semua toko."
            onClick={() => act("auto", data.urls.auto_match)}
            data-testid="auto-match"
          >
            <SparklesIcon className="size-5" /> Cocokkan Otomatis
          </button>
        )}
        <SyncProductsButton button={data.sync_products} />
      </MarketplacePageHead>

      {data.platforms.length > 1 && (
        <div className="mb-4 flex gap-1 border-b border-slate-200">
          {[{ value: "", label: "Semua platform" }, ...data.platforms.map((p) => ({ value: p.value, label: p.value === "tiktok" ? "TikTok Shop" : p.label }))].map((tab) => (
            <Link
              key={tab.value}
              href={path + withQuery(query, { platform: tab.value || null }, ["platform", "shop", "page"])}
              className={clsx(
                "-mb-px border-b-2 px-3 py-2 text-sm",
                (data.platform ?? "") === tab.value ? "border-slate-900 font-medium text-slate-900" : "border-transparent text-slate-500 hover:text-slate-700",
              )}
            >
              {tab.label}
            </Link>
          ))}
        </div>
      )}

      <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-testid="channel-summary">
        {cards.map((card) => {
          const active = (query.status ?? null) === card.status && (card.status !== null || !query.status);

          return (
            <Link
              key={card.label}
              href={path + withQuery(query, { status: card.status }, ["status", "page"])}
              className={clsx("card px-4 py-3 hover:bg-slate-50/60", active && "ring-1 ring-slate-900")}
            >
              <p className="text-xs text-slate-500">
                {card.label} <Hint text={card.hint} />
              </p>
              <p className={clsx("text-xl font-semibold tabular-nums", card.tone)}>{num(card.value)}</p>
            </Link>
          );
        })}
      </div>

      {summary.removed > 0 && !removed && (
        <div className="mb-6 flex items-start gap-2 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
          <ArchiveBoxXMarkIcon className="mt-0.5 size-5 shrink-0 text-slate-400" />
          <p>
            {num(summary.removed)} SKU sudah tidak ada lagi di toko (produk / variasi dihapus di marketplace). Barisnya disembunyikan dan stoknya tidak dikirim.{" "}
            <Link href={path + withQuery(query, { status: "removed" }, ["status", "page"])} className="font-medium text-slate-900 underline underline-offset-2">
              Lihat
            </Link>
          </p>
        </div>
      )}

      <div className="card">
        <form
          method="GET"
          className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center"
          onSubmit={(e) => {
            e.preventDefault();
            const form = new FormData(e.currentTarget);
            router.push(
              path +
                withQuery(
                  query,
                  {
                    search: String(form.get("search") ?? "") || null,
                    shop: String(form.get("shop") ?? "") || null,
                    status: String(form.get("status") ?? "") || null,
                    listing: String(form.get("listing") ?? "") || null,
                  },
                  ["page"],
                ),
            );
          }}
        >
          <div className="relative flex-1">
            <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
            <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari nama produk, variasi, SKU channel atau ID produk..." className="form-input pl-8" />
          </div>
          <SelectInput
            name="shop"
            defaultValue={data.shop ?? ""}
            className="form-input lg:w-56"
            aria-label="Toko"
            onChange={(e) => router.push(path + withQuery(query, { shop: e.target.value || null }, ["page"]))}
          >
            <option value="">Semua toko</option>
            {data.shops.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </SelectInput>
          <SelectInput
            name="status"
            defaultValue={query.status ?? ""}
            className="form-input lg:w-52"
            aria-label="Pemetaan"
            onChange={(e) => router.push(path + withQuery(query, { status: e.target.value || null }, ["page"]))}
          >
            <option value="">Semua pemetaan</option>
            {data.statuses.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </SelectInput>
          <SelectInput
            name="listing"
            defaultValue={query.listing ?? ""}
            className="form-input lg:w-40"
            aria-label="Status toko"
            onChange={(e) => router.push(path + withQuery(query, { listing: e.target.value || null }, ["page"]))}
          >
            <option value="">Semua status toko</option>
            {data.listing_statuses.map((s) => (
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
              <Link href={path + withQuery({}, { platform: data.platform })} className="btn-icon" title="Reset filter">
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
                  Produk &{" "}
                  <span className="whitespace-nowrap">
                    variasi <Hint text="Produk seperti tampil di toko marketplace. Klik namanya untuk membuka etalase di tab baru. Baris di bawahnya adalah variasi / SKU channel produk itu." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  SKU{" "}
                  <span className="whitespace-nowrap">
                    channel <Hint text="SKU yang diisi penjual di marketplace untuk variasi ini. Bila sama dengan SKU Optima, otomatis terhubung saat Sinkron Produk atau pencocokan otomatis." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 text-right font-normal">Harga</th>
                <th className="h-8 px-4 py-0 text-right font-normal">
                  Stok di{" "}
                  <span className="whitespace-nowrap">
                    toko <Hint text="Stok variasi ini di marketplace: dari tarik produk terakhir, atau sama dengan stok terakhir yang berhasil dikirim Optima." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  SKU{" "}
                  <span className="whitespace-nowrap">
                    Optima <Hint text="Varian atau paket di Optima yang terhubung ke variasi ini. Kosong = belum terhubung: stoknya tidak dikirim dan pesanannya tertahan di Draft." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 text-right font-normal">
                  Stok{" "}
                  <span className="whitespace-nowrap">
                    Optima <Hint text="Stok jual sekarang di gudang toko (termasuk jatah gudang cadangan, dikurangi pesanan belum bayar). Angka inilah yang dikirim ke toko saat sinkron stok." />
                  </span>
                </th>
              </tr>
            </thead>
            <tbody>
              {data.rows.length === 0 ? (
                <EmptyState colSpan={6} icon={Squares2X2Icon} title="Belum ada produk channel" description="Klik Sinkron Produk untuk menarik produk dari toko Shopee dan TikTok yang terhubung." />
              ) : (
                data.rows.map((listing) => <ListingRows key={listing.key} listing={listing} removed={removed} lookupUrl={data.urls.lookup} busy={busy} act={act} />)
              )}
            </tbody>
          </table>
        </div>

        {data.pagination.last_page > 1 && (
          <ListFooter>
            <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(p) => `${path}${withQuery(query, { page: p > 1 ? String(p) : null })}`} />
          </ListFooter>
        )}
      </div>
    </>
  );
}

type RowsProps = {
  listing: ChannelListing;
  removed: boolean;
  lookupUrl: string;
  busy: string | null;
  act: (key: string, url: string, init?: Parameters<typeof clientApi>[1]) => Promise<void>;
};

function ListingRows({ listing, removed, lookupUrl, busy, act }: RowsProps) {
  const platformName = listing.platform === "shopee" ? "Shopee" : "TikTok Shop";

  return (
    <>
      <tr className="border-t border-slate-200 bg-slate-50/60" data-testid="channel-listing">
        <td colSpan={6} className="px-4 py-2.5">
          <div className="flex items-start gap-3">
            {listing.storefront_url && (
              <a
                href={listing.storefront_url}
                target="_blank"
                rel="noopener"
                className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-white text-slate-300"
                title={`Buka etalase di ${platformName}`}
              >
                {listing.image_url ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={listing.image_url} alt="" loading="lazy" className="size-full object-cover" />
                ) : (
                  <PlatformIcon platform={listing.platform} className="size-6 opacity-60" />
                )}
              </a>
            )}
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                {listing.storefront_url ? (
                  <a
                    href={listing.storefront_url}
                    target="_blank"
                    rel="noopener"
                    className="inline-flex items-center gap-1 font-medium text-slate-900 hover:underline"
                    title={`Membuka halaman produk ini di ${platformName} (tab baru), seperti yang dilihat pembeli.`}
                  >
                    {listing.name}
                    <ArrowTopRightOnSquareIcon className="size-4 text-slate-400" />
                  </a>
                ) : (
                  <span className="font-medium text-slate-900">{listing.name}</span>
                )}
                {listing.channel_status && (
                  <span
                    className={clsx("rounded-full px-2 py-0.5 text-[11px] font-medium", listing.live ? "bg-emerald-50 text-emerald-700" : "bg-slate-200 text-slate-600")}
                    title={`Status produk di marketplace saat terakhir ditarik: ${listing.channel_status}.`}
                  >
                    {listing.live ? "Tayang" : "Tidak tayang"}
                  </span>
                )}
                {listing.unmapped > 0 && !removed && <span className="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-700">{num(listing.unmapped)} belum terhubung</span>}
                {listing.failed > 0 && <span className="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-medium text-rose-700">{num(listing.failed)} gagal kirim stok</span>}
              </div>
              <p className="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                <PlatformBadge platform={listing.platform} />
                {listing.shop && (
                  <>
                    <AppLink href={listing.shop.mappings_url} className="hover:text-slate-700">
                      {listing.shop.name}
                    </AppLink>
                    {listing.shop.test && <span className="text-amber-600">test</span>}
                  </>
                )}
                <span>
                  · ID <span className="font-mono">{listing.listing_id}</span>
                </span>
                <span>· {num(listing.skus)} variasi</span>
              </p>
            </div>
          </div>
        </td>
      </tr>
      {listing.variants.map((v) => (
        <VariantRow key={v.id} variant={v} listing={listing} lookupUrl={lookupUrl} busy={busy} act={act} />
      ))}
    </>
  );
}

function VariantRow({ variant: v, listing, lookupUrl, busy, act }: { variant: ChannelVariant } & Omit<RowsProps, "removed">) {
  const rowBusy = busy === `update-${listing.platform}-${v.id}`;
  const diff = v.optima_stock !== null && v.channel_stock !== null ? v.optima_stock - v.channel_stock : null;

  return (
    <tr className="border-t border-slate-100 hover:bg-slate-50/60" data-testid="channel-sku">
      <td className="py-2 pr-4 pl-10 lg:pl-[4.75rem]">
        <p className="text-slate-800">{v.name}</p>
        {v.variant_id && <p className="font-mono text-xs text-slate-400">{v.variant_id}</p>}
        {v.removed_since && <span className="mt-1 inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">Tidak ada di toko sejak {v.removed_since}</span>}
      </td>
      <td className="px-4 py-2 font-mono text-[13px] text-slate-700">
        {v.sku ?? "—"}
        {v.bundle_like && (
          <span
            className="ml-1 inline-flex cursor-help rounded-full bg-amber-50 px-2 py-0.5 font-sans text-xs text-amber-700"
            title="SKU ini terlihat seperti paket, tapi dipetakan ke produk biasa. Bila memang paket, pilih Produk Paket di kolom SKU Optima."
          >
            Mirip paket
          </span>
        )}
      </td>
      <td className="px-4 py-2 text-right tabular-nums whitespace-nowrap text-slate-700">{v.price !== null ? money(v.price) : "—"}</td>
      <td className="px-4 py-2 text-right tabular-nums whitespace-nowrap">
        {v.channel_stock !== null ? (
          <span className={v.channel_stock > 0 ? "text-slate-900" : "text-rose-600"}>{num(v.channel_stock)}</span>
        ) : (
          <span className="text-slate-400" title="Stok di toko baru terisi setelah Sinkron Produk berikutnya.">
            —
          </span>
        )}
        {v.stock_error && (
          <p className="mt-0.5 max-w-48 cursor-help text-left text-xs text-rose-600" title={`${v.stock_error.title}: ${v.stock_error.detail}\n${v.stock_error.fix}`}>
            Gagal kirim stok
          </p>
        )}
      </td>
      <td className="px-4 py-2">
        {listing.can_map && !v.removed_since ? (
          <div className="flex items-center gap-2">
            <TargetSearch
              lookupUrl={lookupUrl}
              value={v.target}
              disabled={rowBusy}
              ariaLabel={`SKU Optima untuk ${v.sku ?? v.name}`}
              className="w-64"
              emptyLabel="Lepas"
              onChange={(t) => act(`update-${listing.platform}-${v.id}`, v.update_url, { method: "PUT", json: { target: t?.value ?? "" } })}
            />
            {v.auto && (
              <span className="cursor-help rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-700" title="Dicocokkan otomatis karena SKU channel sama dengan SKU varian / paket di Optima.">
                Otomatis
              </span>
            )}
          </div>
        ) : v.target ? (
          <span className="inline-flex items-center gap-1 text-slate-800">
            <CheckCircleIcon className="size-4 text-emerald-600" /> {v.target.text}
          </span>
        ) : (
          <span className="inline-flex items-center gap-1 text-xs text-amber-700">
            <MinusCircleIcon className="size-4" /> Belum terhubung
          </span>
        )}
      </td>
      <td className="px-4 py-2 text-right tabular-nums whitespace-nowrap">
        {v.optima_stock !== null ? (
          <>
            <span className={v.optima_stock > 0 ? "text-slate-900" : "text-rose-600"}>{num(v.optima_stock)}</span>
            {diff !== null && diff !== 0 && (
              <p className="text-xs text-amber-600" title="Stok di toko berbeda dengan stok Optima; akan disamakan pada sinkron stok berikutnya.">
                beda {diff > 0 ? "+" : ""}
                {num(diff)}
              </p>
            )}
          </>
        ) : (
          <span className="text-slate-400">—</span>
        )}
      </td>
    </tr>
  );
}
