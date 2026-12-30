"use client";

import { useCallback, useState, useTransition } from "react";
import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
  ArrowPathIcon,
  ArrowTopRightOnSquareIcon,
  ArrowsRightLeftIcon,
  ArrowsUpDownIcon,
  BuildingStorefrontIcon,
  InformationCircleIcon,
  KeyIcon,
  LinkIcon,
  MagnifyingGlassIcon,
  TrashIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { MasterResult, MarketplacePlatform, MarketplaceShopRow, MarketplaceShopsPage } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useMe } from "@/lib/me-context";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { EmptyState } from "@/components/ui/empty-state";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { useToast } from "@/components/ui/toast";
import { PLATFORM_NAME, PlatformBadge, PlatformIcon } from "./marketplace-page";
import { SelectInput } from "@/components/ui/select-input";

export const SHOPS_PATH = "/marketplace/toko";

type Pending = { options: ConfirmOptions; run: () => Promise<void> } | null;

/** Halaman Toko Marketplace (padanan marketplace/shops.blade.php): hubungkan toko, filter, tabel toko dengan aksi per baris. */
export function ShopsView({ data }: { data: MarketplaceShopsPage }) {
  const router = useRouter();
  const toast = useToast();
  const [, startTransition] = useTransition();
  const [busy, setBusy] = useState<string | null>(null);
  const [pending, setPending] = useState<Pending>(null);
  const { query } = data;

  const act = useCallback(
    async (key: string, url: string, init: Parameters<typeof clientApi>[1]) => {
      setBusy(key);
      try {
        const result = await clientApi<MasterResult>(url, init);
        toast.push(result.type, result.message);
        startTransition(() => router.refresh());
      } catch (e) {
        if (e instanceof ClientApiError && Object.keys(e.errors).length) toast.push("error", Object.values(e.errors).flat()[0] ?? e.message);
        else toast.push("error", e instanceof Error ? e.message : "Aksi gagal.");
      } finally {
        setBusy(null);
      }
    },
    [router, toast],
  );

  const update = (row: MarketplaceShopRow, patch: Partial<{ warehouse_id: number | null; is_active: boolean; stock_push: boolean }>) =>
    act(`update-${row.key}`, row.urls.update, { method: "PUT", json: { warehouse_id: row.warehouse_id, is_active: row.is_active, stock_push: row.stock_push, ...patch } });

  const confirmPending = async () => {
    if (!pending) return;
    const { run } = pending;
    setPending(null);
    await run();
  };

  return (
    <>
      {data.connect && <ConnectCard data={data} />}

      <div className="card">
        <div className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center">
          <div className="flex gap-1 overflow-x-auto" data-testid="platform-tabs">
            {[{ key: "" as const, label: "Semua", count: data.total }, ...data.platforms.map((p) => ({ key: p.key, label: p.label, count: p.count }))].map((tab) =>
              tab.key === "" && data.platforms.length < 2 ? null : (
                <Link
                  key={tab.key}
                  href={SHOPS_PATH + withQuery(query, { platform: tab.key || null })}
                  className={clsx(
                    "inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm whitespace-nowrap",
                    (data.platform ?? "") === tab.key ? "bg-slate-100 font-medium text-slate-900" : "text-slate-500 hover:bg-slate-50 hover:text-slate-700",
                  )}
                >
                  {tab.label}
                  <span className="rounded-full bg-white px-1.5 text-[11px] text-slate-500 tabular-nums ring-1 ring-slate-200">{num(tab.count)}</span>
                </Link>
              ),
            )}
          </div>
          <form
            method="GET"
            className="flex flex-1 flex-col gap-2 sm:flex-row lg:justify-end"
            onSubmit={(e) => {
              e.preventDefault();
              const form = new FormData(e.currentTarget);
              router.push(SHOPS_PATH + withQuery(query, { search: String(form.get("search") ?? "") || null, status: String(form.get("status") ?? "") || null }));
            }}
          >
            <div className="relative sm:w-64">
              <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
              <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari nama / ID toko..." className="form-input pl-8" />
            </div>
            <SelectInput
              name="status"
              defaultValue={query.status ?? ""}
              className="form-input sm:w-48"
              aria-label="Status toko"
              onChange={(e) => router.push(SHOPS_PATH + withQuery(query, { status: e.target.value || null }))}
            >
              <option value="">Semua status</option>
              {data.statuses.map((s) => (
                <option key={s.value} value={s.value}>
                  {s.label}
                  {s.value === "attention" && data.attention ? ` (${num(data.attention)})` : ""}
                </option>
              ))}
            </SelectInput>
            {data.filtered && (
              <Link href={SHOPS_PATH + withQuery(query, { search: null, status: null })} className="btn-icon" title="Reset filter">
                <XMarkIcon className="size-5" />
              </Link>
            )}
          </form>
        </div>

        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-4 py-0 font-normal">Toko</th>
                <th className="h-8 px-4 py-0 font-normal">
                  Gudang{" "}
                  <span className="whitespace-nowrap">
                    Pengirim <Hint text="Gudang yang memproses pesanan toko. Centang Kirim stok supaya Optima memperbarui stok di marketplace." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  <span className="whitespace-nowrap">
                    Status <Hint text="Terhubung: sinkron berjalan. Perlu otorisasi ulang: izin toko kedaluwarsa, sambungkan lagi. Diputus: koneksi dihapus dari marketplace." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  Token &amp;{" "}
                  <span className="whitespace-nowrap">
                    Sinkron <Hint text="Akses: masa berlaku token harian (diperbarui otomatis). Refresh: batas akhir sebelum toko harus diotorisasi ulang. Sinkron: kapan data terakhir diambil." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  Pemetaan{" "}
                  <span className="whitespace-nowrap">
                    SKU <Hint text="Jumlah SKU marketplace yang sudah dihubungkan ke SKU gudang. SKU yang belum dipetakan tidak dikirim stoknya dan pesanannya tertahan." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 text-right font-normal">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.length === 0 ? (
                data.filtered ? (
                  <EmptyState colSpan={6} icon={MagnifyingGlassIcon} title="Tidak ada toko yang cocok" description="Ubah kata kunci atau filter status." />
                ) : (
                  <EmptyState
                    colSpan={6}
                    icon={BuildingStorefrontIcon}
                    title="Belum ada toko terhubung"
                    description="Isi kredensial di Pengaturan Marketplace, lalu pilih platform dan hubungkan toko dengan tombol di atas."
                  />
                )
              ) : (
                data.rows.map((row) => <ShopRow key={row.key} row={row} data={data} busy={busy} update={update} act={act} setPending={setPending} />)
              )}
            </tbody>
          </table>
        </div>
      </div>

      <ConfirmDialog options={pending?.options ?? null} onConfirm={confirmPending} onCancel={() => setPending(null)} busy={busy !== null} />
    </>
  );
}

function ConnectCard({ data }: { data: MarketplaceShopsPage }) {
  const connect = data.connect!;
  const csrfToken = useMe().csrf_token;
  const [platform, setPlatform] = useState<MarketplacePlatform>(connect.default);
  const platforms = data.platforms.filter((p) => p.can_connect);
  const configured = connect.configured[platform];

  return (
    <div className="card mb-6" data-testid="connect-card">
      <div className="flex flex-col gap-4 p-4 lg:flex-row lg:items-end">
        <div>
          <p className="form-label">
            <span className="whitespace-nowrap">
              Platform <Hint text="Pilih Shopee atau TikTok Shop. Kredensial app-nya harus sudah diisi di Pengaturan → Marketplace." />
            </span>
          </p>
          <div className="inline-flex rounded-lg border border-slate-200 p-0.5">
            {platforms.map((p) => (
              <button
                key={p.key}
                type="button"
                onClick={() => setPlatform(p.key)}
                aria-pressed={platform === p.key}
                className={clsx("inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm", platform === p.key ? "bg-slate-900 text-white" : "text-slate-600 hover:bg-slate-50")}
              >
                <PlatformIcon platform={p.key} className="size-4" /> {p.label}
              </button>
            ))}
          </div>
        </div>

        {configured ? (
          /* OAuth tetap lewat Laravel: POST ke route web connect (CSRF sesi), lalu diarahkan ke Shopee / TikTok. */
          <form method="POST" action={connect.actions[platform]} className="flex flex-1 flex-col gap-3 md:flex-row md:items-end">
            <input type="hidden" name="_token" value={csrfToken} />
            <input type="hidden" name="platform" value={platform} />
            <label className="block md:w-80">
              <span className="form-label">
                Gudang pengirim <Hint text="Gudang yang memproses pesanan toko ini. Stok gudang ini (ditambah jatah gudang cadangan) yang dikirim ke toko." />
              </span>
              <SelectInput name="warehouse_id" className="form-input" required defaultValue={data.warehouses.length === 1 ? String(data.warehouses[0].id) : ""}>
                <option value="">Pilih gudang</option>
                {data.warehouses.map((w) => (
                  <option key={w.id} value={w.id}>
                    {w.label}
                  </option>
                ))}
              </SelectInput>
            </label>
            <button type="submit" className="btn-primary">
              <LinkIcon className="size-5" /> Hubungkan Toko
            </button>
            <p className="text-xs text-slate-500 md:ml-2 md:self-center">
              {platform === "shopee" ? (
                <>
                  Mode <span className="font-medium text-slate-700">{connect.shopee_environment}</span>. Anda diarahkan ke Shopee untuk login dengan akun toko lalu menyetujui akses Optima.
                </>
              ) : (
                <>Anda diarahkan ke TikTok untuk login dengan akun Seller Center lalu menyetujui akses Optima. Semua toko di akun itu ikut terhubung.</>
              )}
            </p>
          </form>
        ) : (
          <div className="flex flex-1 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p className="text-sm text-slate-600">
              {platform === "shopee" ? `Partner ID & Partner Key Shopee untuk mode ${connect.shopee_environment} belum diisi.` : "App Key & App Secret TikTok belum diisi."}
            </p>
            {connect.settings_url && (
              <AppLink href={`${connect.settings_url}?tab=${platform}`} className="btn-primary">
                <KeyIcon className="size-5" /> Isi Kredensial
              </AppLink>
            )}
          </div>
        )}
      </div>
    </div>
  );
}

type RowProps = {
  row: MarketplaceShopRow;
  data: MarketplaceShopsPage;
  busy: string | null;
  update: (row: MarketplaceShopRow, patch: Partial<{ warehouse_id: number | null; is_active: boolean; stock_push: boolean }>) => Promise<void>;
  act: (key: string, url: string, init: Parameters<typeof clientApi>[1]) => Promise<void>;
  setPending: (p: Pending) => void;
};

function ShopRow({ row, data, busy, update, act, setPending }: RowProps) {
  const name = PLATFORM_NAME[row.platform];
  const rowBusy = busy !== null && busy.endsWith(row.key);
  const tone = row.status.key === "connected" ? "bg-emerald-50 text-emerald-700" : row.status.key === "expired" ? "bg-amber-50 text-amber-700" : "bg-slate-100 text-slate-600";

  const toggleOrderProcessing = () => {
    const next = !row.process_orders;
    setPending({
      options: next
        ? {
            title: "Proses pesanan di Optima?",
            confirmText: "Ya, proses di Optima",
            variant: "primary",
            message: `Pesanan 3 hari terakhir ${row.name} yang di ${name} masih menunggu dikirim akan ditarik dan dikerjakan gudang di Optima. Pastikan alamat gudang di ${name} sudah dipindah.`,
          }
        : {
            title: "Pesanan diproses di sistem lain?",
            confirmText: "Ya, proses di sistem lain",
            variant: "danger",
            message:
              `Pesanan & retur ${row.name} tidak ditarik lagi ke Optima dan kirim stok dimatikan.` +
              (row.open_orders ? `\n\n${num(row.open_orders)} pesanan yang belum dikirim dihapus dari Optima (cadangan stoknya lepas).` : "") +
              "\n\nPesanan yang sudah Dikirim tetap tersimpan dan tidak lagi ditandai Terlewat QC.",
          },
      run: () => act(`orders-${row.key}`, row.urls.order_processing, { method: "PUT", json: { process_orders: next } }),
    });
  };

  const destroy = () =>
    setPending({
      options: {
        title: "Hapus koneksi toko?",
        confirmText: "Hapus",
        variant: "danger",
        message: `Token dan ${num(row.mappings_count)} pemetaan SKU toko ${name} ${row.name} akan dihapus dari Optima. Untuk mencabut akses di sisi ${name}, lakukan dari ${row.seller_center}.`,
      },
      run: () => act(`destroy-${row.key}`, row.urls.destroy, { method: "DELETE" }),
    });

  return (
    <tr className="align-top hover:bg-slate-50/60" data-testid="shop-row" data-platform={row.platform}>
      <td className="px-4 py-2.5">
        <div className="flex items-center gap-2">
          <PlatformBadge platform={row.platform} />
          <p className="font-medium whitespace-nowrap text-slate-900">{row.name}</p>
        </div>
        <p className="mt-0.5 font-mono text-xs text-slate-500">
          {row.meta}
          {row.environment && (
            <>
              {row.meta ? " · " : ""}
              <span className={clsx(row.environment === "Test" && "text-amber-600")}>{row.environment}</span>
            </>
          )}
        </p>
      </td>
      <td className="px-4 py-2.5">
        {row.can.connect ? (
          <>
            <SelectInput
              className="form-input w-56"
              aria-label="Gudang pengirim"
              value={row.warehouse_id ?? ""}
              disabled={rowBusy}
              onChange={(e) => update(row, { warehouse_id: e.target.value ? Number(e.target.value) : null })}
            >
              {!row.warehouse_id && <option value="">Pilih gudang</option>}
              {row.warehouse_missing && <option value={row.warehouse_id ?? ""}>{row.warehouse_missing}</option>}
              {data.warehouses.map((w) => (
                <option key={w.id} value={w.id}>
                  {w.label}
                </option>
              ))}
            </SelectInput>
            {row.warehouse_id && (
              <label
                className="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-xs text-slate-600"
                title={`Nyala: Optima memperbarui stok di ${name} setiap ada perubahan. Mati: stok di ${name} tidak diubah Optima. Nyalakan setelah stok gudang sudah dicek (stock opname).`}
              >
                <input type="checkbox" className="form-checkbox" checked={row.stock_push} disabled={!row.process_orders || rowBusy} onChange={(e) => update(row, { stock_push: e.target.checked })} />
                Kirim stok ke {name}
              </label>
            )}
          </>
        ) : (
          <>
            {row.warehouse_label ?? "—"}
            <p className="mt-1 text-xs text-slate-500">Kirim stok {row.stock_push ? "aktif" : "mati"}</p>
          </>
        )}
        {data.can.super_admin && (
          <label
            className="mt-1.5 flex cursor-pointer items-center gap-1.5 text-xs text-slate-600"
            title={`Nyala: pesanan ${name} toko ini ditarik dan dikerjakan gudang di Optima. Mati: pesanan masih diproses di sistem lain (cth. Ginee), jadi Optima tidak menarik pesanan & retur toko ini dan tidak mengirim stok. Hanya Super Admin yang bisa mengubah.`}
          >
            {/* Centang tidak berubah sebelum dikonfirmasi; data dimuat ulang setelah disimpan. */}
            <input type="checkbox" className="form-checkbox" checked={row.process_orders} disabled={rowBusy} onChange={toggleOrderProcessing} data-testid="process-orders" />
            Proses pesanan di Optima
          </label>
        )}
        {!row.process_orders && (
          <p
            className="mt-1 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700"
            title="Pesanan & retur toko ini masih diproses di luar Optima (cth. Ginee), jadi tidak ditarik ke Optima dan stok tidak dikirim."
          >
            <ArrowTopRightOnSquareIcon className="size-3.5" /> Pesanan diproses di sistem lain
          </p>
        )}
      </td>
      <td className="px-4 py-2.5">
        <span className={clsx("inline-flex items-center rounded-full px-2 py-0.5 text-xs", tone)}>{row.status.label}</span>
        {!row.is_active && <span className="ml-1 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">Nonaktif</span>}
        {row.authorization_until && <p className={clsx("mt-1 text-xs", row.authorization_warn ? "text-amber-600" : "text-slate-400")}>Otorisasi s.d. {row.authorization_until}</p>}
        {row.last_error && <p className="mt-1 max-w-xs text-xs text-rose-600">{row.last_error}</p>}
      </td>
      <td className="px-4 py-2.5 text-xs whitespace-nowrap text-slate-500">
        {row.access_until && <p>Akses s.d. {row.access_until}</p>}
        {row.refresh_until && <p className={clsx(row.refresh_warn && "text-amber-600")}>Refresh s.d. {row.refresh_until}</p>}
        {row.synced_human && <p className="mt-1">Sinkron {row.synced_human}</p>}
      </td>
      <td className="px-4 py-2.5">
        <a href={row.urls.mappings} className="font-medium text-slate-900 hover:underline">
          {num(row.mappings_count)} SKU
        </a>
        {row.unmapped_count > 0 && <p className="text-xs text-amber-600">{num(row.unmapped_count)} belum dipetakan</p>}
        {row.stock_error_count > 0 && (
          <a
            href={row.urls.failed_mappings}
            className="inline-flex items-center gap-1 text-xs text-rose-600 underline decoration-dotted underline-offset-2 hover:text-rose-700"
            title={row.stock_error_hint ? `${row.stock_error_hint.title}\n${row.stock_error_hint.body}\n${row.stock_error_hint.next}` : undefined}
          >
            {num(row.stock_error_count)} gagal kirim stok
            <InformationCircleIcon className="size-3.5 shrink-0" />
          </a>
        )}
      </td>
      <td className="px-4 py-2.5">
        <div className="flex items-center justify-end gap-1">
          <a href={row.urls.mappings} className="btn-icon" title="Pemetaan SKU">
            <ArrowsRightLeftIcon className="size-5" />
          </a>
          {row.can.sync && (
            <button
              type="button"
              className="btn-icon"
              title={row.platform === "shopee" ? "Sinkron pesanan, resi, retur & stok sekarang" : "Sinkron pesanan, retur & stok sekarang"}
              disabled={!row.syncable || rowBusy}
              onClick={() => act(`sync-${row.key}`, row.urls.sync, { method: "POST" })}
              data-testid="sync-shop"
            >
              <ArrowsUpDownIcon className="size-5" />
            </button>
          )}
          {row.can.connect && (
            <>
              <button type="button" className="btn-icon" title="Perbarui token & info toko" disabled={rowBusy} onClick={() => act(`refresh-${row.key}`, row.urls.refresh, { method: "POST" })}>
                <ArrowPathIcon className={clsx("size-5", busy === `refresh-${row.key}` && "animate-spin")} />
              </button>
              <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus koneksi" disabled={rowBusy} onClick={destroy} data-testid="destroy-shop">
                <TrashIcon className="size-5" />
              </button>
            </>
          )}
        </div>
      </td>
    </tr>
  );
}
