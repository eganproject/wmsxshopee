"use client";

import { useState, useTransition } from "react";
import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
  ArrowDownTrayIcon,
  ArrowLeftIcon,
  ArrowPathIcon,
  ArrowsRightLeftIcon,
  CheckIcon,
  CloudArrowDownIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  FunnelIcon,
  GiftIcon,
  InformationCircleIcon,
  MagnifyingGlassIcon,
  PlusIcon,
  ShieldCheckIcon,
  ShieldExclamationIcon,
  SparklesIcon,
  TrashIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { MasterResult, SkuMappingProblem, SkuMappingRow, SkuMappingsPage } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { Icon } from "@/components/icon";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { TargetSearch } from "@/components/ui/target-search";
import { useToast } from "@/components/ui/toast";
import { ListFooter } from "@/components/master/list-tools";
import { MarketplacePageHead } from "./marketplace-page";
import { SelectInput } from "@/components/ui/select-input";

export const mappingsPath = (platform: string, shop: number) => `/marketplace/pemetaan/${platform}/${shop}`;

const LEVEL = {
  danger: { icon: ExclamationCircleIcon, iconTone: "text-rose-500", title: "text-rose-700", row: "bg-rose-50/40" },
  warning: { icon: ExclamationTriangleIcon, iconTone: "text-amber-500", title: "text-amber-800", row: "bg-amber-50/40" },
  info: { icon: InformationCircleIcon, iconTone: "text-slate-400", title: "text-slate-700", row: "" },
};

function useActions() {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [, startTransition] = useTransition();

  const act = async (key: string, url: string, init: Parameters<typeof clientApi>[1] = {}): Promise<boolean> => {
    setBusy(key);
    setErrors({});
    try {
      const result = await clientApi<MasterResult>(url, { method: "POST", ...init });
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());

      return true;
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 422) {
        setErrors(e.errors);
        toast.push("error", Object.values(e.errors).flat()[0] ?? e.message);
      } else toast.push("error", e instanceof Error ? e.message : "Aksi gagal.");

      return false;
    } finally {
      setBusy(null);
    }
  };

  return { act, busy, errors };
}

/** Halaman Pemetaan SKU satu toko (padanan shopee/mappings/index.blade.php & tiktok/mappings/index.blade.php). */
export function SkuMappingsView({ data }: { data: SkuMappingsPage }) {
  const router = useRouter();
  const { act, busy, errors } = useActions();
  const [confirm, setConfirm] = useState<{ options: ConfirmOptions; run: () => Promise<unknown> } | null>(null);
  const { query, summary, platform_name: name, shop } = data;
  const path = mappingsPath(data.platform, shop.id);
  const issues = data.problems.filter((p) => p.level !== "info").length;

  return (
    <>
      <MarketplacePageHead
        title={`Pemetaan SKU · ${shop.name}`}
        description={`Setiap produk/variasi di ${name} dihubungkan ke varian gudang atau paket di Optima. Pesanan ${name} nanti memakai pemetaan ini untuk mengurangi stok.`}
        icon={ArrowsRightLeftIcon}
        crumb={{ label: "Toko Marketplace", href: data.urls.shops }}
        current={shop.name}
      >
        <AppLink href={data.urls.shops} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </AppLink>
        <a
          href={data.urls.export}
          className="btn-secondary"
          title={`Mengunduh ${num(data.pagination.total)} SKU sesuai pencarian dan filter status yang sedang dipakai, lengkap dengan SKU Optima, status, stok terakhir dikirim dan alasan gagal kirim stok.`}
        >
          <ArrowDownTrayIcon className="size-5" /> Ekspor Excel <span className="text-slate-500">({num(data.pagination.total)})</span>
        </a>
        {data.can.map && (
          <>
            <button type="button" className="btn-secondary" disabled={busy !== null} onClick={() => act("auto", data.urls.auto_match)} data-testid="auto-match">
              <SparklesIcon className="size-5" /> Cocokkan Otomatis
            </button>
            <button
              type="button"
              className="btn-primary"
              disabled={busy !== null || !shop.connected}
              title={shop.connected ? "Ambil daftar produk & variasi dari toko" : "Toko perlu diotorisasi ulang"}
              onClick={() => act("pull", data.urls.pull)}
              data-testid="pull"
            >
              {busy === "pull" ? <ArrowPathIcon className="size-5 animate-spin" /> : <CloudArrowDownIcon className="size-5" />}
              {busy === "pull" ? "Menarik produk..." : `Tarik dari ${name}`}
            </button>
          </>
        )}
      </MarketplacePageHead>

      <div className="mb-6 grid gap-3 sm:grid-cols-4" data-testid="mapping-summary">
        <Card label={`Total SKU ${name}`} hint={`Semua SKU / variasi produk yang ditarik dari toko ${name} ini.`} value={summary.total} />
        <Card
          label="Sudah dipetakan"
          hint={`SKU ${name} yang sudah terhubung ke varian atau paket di gudang. Stoknya dikirim dan pesanannya bisa diproses.`}
          value={summary.mapped}
          tone="text-emerald-600"
        />
        <Card
          label="Belum dipetakan"
          hint={`SKU ${name} yang belum terhubung. Stoknya tidak dikirim dan pesanan berisi SKU ini tertahan di Draft. Pilih SKU Optima di kolom kanan, atau samakan SKU di ${name} lalu Sinkron Produk.`}
          value={summary.unmapped}
          tone={summary.unmapped ? "text-amber-600" : "text-slate-900"}
        />
        <Card
          label="Gagal kirim stok"
          hint={`SKU yang stoknya ditolak ${name} saat terakhir dikirim. Lihat keterangan merah di baris untuk alasannya.`}
          value={summary.failed}
          tone={summary.failed ? "text-rose-600" : "text-slate-900"}
          href={`${path}?status=failed`}
        />
      </div>

      <div className="card mb-6" data-testid="mapping-problems">
        <div className="flex items-center gap-2 border-b border-slate-100 px-5 py-3">
          {issues ? (
            <>
              <ShieldExclamationIcon className="size-5 text-rose-500" />
              <h2 className="text-sm font-semibold text-slate-900">Masalah pemetaan</h2>
              <span className="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700 tabular-nums">{num(issues)}</span>
              <span className="text-sm text-slate-500">Selesaikan supaya stok yang dikirim dan pesanan yang masuk memakai SKU gudang yang benar.</span>
            </>
          ) : (
            <>
              <ShieldCheckIcon className="size-5 text-emerald-500" />
              <h2 className="text-sm font-semibold text-slate-900">Tidak ada masalah pemetaan</h2>
              <span className="text-sm text-slate-500">
                Semua SKU {name} terhubung ke SKU gudang yang benar dan stok terakhirnya diterima {name}.
              </span>
            </>
          )}
        </div>
        {data.problems.length > 0 && (
          <ul className="divide-y divide-slate-100">
            {data.problems.map((problem) => (
              <ProblemRow key={problem.key} problem={problem} busy={busy} act={act} />
            ))}
          </ul>
        )}
      </div>

      {data.can.map && <AddRowForm data={data} busy={busy} errors={errors} act={act} />}

      <div className="card">
        <form
          method="GET"
          className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-center"
          onSubmit={(e) => {
            e.preventDefault();
            const form = new FormData(e.currentTarget);
            router.push(path + withQuery(query, { search: String(form.get("search") ?? "") || null, status: String(form.get("status") ?? "") || null }, ["page"]));
          }}
        >
          <div className="relative flex-1">
            <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
            <input
              type="search"
              name="search"
              defaultValue={query.search ?? ""}
              placeholder={`Cari SKU, nama produk, variasi atau ${data.platform === "shopee" ? "item ID" : "ID"}...`}
              className="form-input pl-8"
            />
          </div>
          <SelectInput
            name="status"
            defaultValue={query.status ?? ""}
            className="form-input md:w-64"
            aria-label="Status"
            onChange={(e) => router.push(path + withQuery(query, { status: e.target.value || null }, ["page"]))}
          >
            <option value="">Semua baris</option>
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
              <Link href={path} className="btn-icon" title="Reset filter">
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
                  Produk{" "}
                  <span className="whitespace-nowrap">
                    {name} <Hint text={`Nama produk dan variasi di ${name}, beserta ID-nya.`} />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  SKU{" "}
                  <span className="whitespace-nowrap">
                    {name} <Hint text={`SKU yang diisi penjual di ${name}. Bila sama dengan SKU di gudang, otomatis terhubung.`} />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 font-normal">
                  SKU{" "}
                  <span className="whitespace-nowrap">
                    Optima <Hint text="Varian atau paket di gudang yang dihubungkan ke SKU marketplace ini. Kosong = Belum dipetakan." />
                  </span>
                </th>
                <th className="h-8 px-4 py-0 text-right font-normal">
                  Stok di{" "}
                  <span className="whitespace-nowrap">
                    {name} <Hint text={`Stok terakhir yang dikirim Optima ke ${name} untuk SKU ini, dan waktu pengirimannya.`} />
                  </span>
                </th>
                <th className="h-8 w-16 px-4 py-0"></th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.length === 0 ? (
                <EmptyState colSpan={5} icon={ArrowsRightLeftIcon} title={`Belum ada SKU ${name}`} description={`Klik Tarik dari ${name} untuk mengambil produk toko, atau tambah baris manual.`} />
              ) : (
                data.rows.map((row) => <MappingRow key={row.id} row={row} data={data} busy={busy} act={act} setConfirm={setConfirm} />)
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

      <ConfirmDialog
        options={confirm?.options ?? null}
        busy={busy !== null}
        onCancel={() => setConfirm(null)}
        onConfirm={async () => {
          const run = confirm?.run;
          setConfirm(null);
          await run?.();
        }}
      />
    </>
  );
}

function Card({ label, hint, value, tone = "text-slate-900", href }: { label: string; hint: string; value: number; tone?: string; href?: string }) {
  const body = (
    <>
      <p className="text-xs text-slate-500">
        {label} <Hint text={hint} />
      </p>
      <p className={clsx("text-xl font-semibold tabular-nums", tone)}>{num(value)}</p>
    </>
  );

  return href ? (
    <Link href={href} className="card px-4 py-3 hover:border-slate-300">
      {body}
    </Link>
  ) : (
    <div className="card px-4 py-3">{body}</div>
  );
}

function ProblemRow({ problem, busy, act }: { problem: SkuMappingProblem; busy: string | null; act: (key: string, url: string) => Promise<boolean> }) {
  const style = LEVEL[problem.level];

  return (
    <li className={clsx("flex flex-col gap-3 px-5 py-3 md:flex-row md:items-start", style.row)} data-problem={problem.key}>
      <style.icon className={clsx("mt-0.5 size-5 shrink-0", style.iconTone)} />
      <div className="min-w-0 flex-1">
        <p className={clsx("text-sm font-medium", style.title)}>{problem.title}</p>
        <p className="mt-0.5 text-sm text-slate-500">{problem.body}</p>
      </div>
      {problem.actions.length > 0 && (
        <div className="flex shrink-0 flex-wrap items-center gap-2 md:ml-4">
          {problem.actions.map((action) =>
            action.method === "POST" ? (
              <button key={action.label} type="button" className={action.primary ? "btn-primary" : "btn-secondary"} disabled={busy !== null} onClick={() => act(`problem-${problem.key}`, action.href)}>
                <Icon name={action.icon} className="size-4" /> {action.label}
              </button>
            ) : (
              <AppLink key={action.label} href={action.href} className={action.primary ? "btn-primary" : "btn-secondary"}>
                <Icon name={action.icon} className="size-4" /> {action.label}
              </AppLink>
            ),
          )}
        </div>
      )}
    </li>
  );
}

function AddRowForm({
  data,
  busy,
  errors,
  act,
}: {
  data: SkuMappingsPage;
  busy: string | null;
  errors: Record<string, string[]>;
  act: (key: string, url: string, init?: Parameters<typeof clientApi>[1]) => Promise<boolean>;
}) {
  const [target, setTarget] = useState<{ value: string; text: string } | null>(null);
  const [formKey, setFormKey] = useState(0);
  const hasErrors = Object.keys(errors).length > 0;

  return (
    <details className="card mb-6" open={hasErrors || undefined} data-testid="add-row">
      <summary className="flex cursor-pointer items-center gap-2 px-5 py-3 text-sm font-medium text-slate-900">
        <PlusIcon className="size-4" /> Tambah baris manual
        <span className="font-normal text-slate-500">untuk mencoba sebelum produk bisa ditarik dari {data.platform_name}</span>
      </summary>
      <form
        key={formKey}
        className="grid gap-x-6 gap-y-4 border-t border-slate-100 p-5 sm:grid-cols-3"
        onSubmit={async (e) => {
          e.preventDefault();
          const form = new FormData(e.currentTarget);
          const json: Record<string, string | null> = { target: target?.value ?? null };
          for (const field of data.fields) json[field.name] = String(form.get(field.name) ?? "") || null;
          if (await act("store", data.urls.store, { json })) {
            setTarget(null);
            setFormKey((k) => k + 1);
          }
        }}
      >
        {data.fields.map((field) => (
          <label key={field.name} className="block">
            <span className="form-label">
              {field.label} {field.tip && <Hint text={field.tip} />}
            </span>
            <input
              name={field.name}
              type={field.type ?? "text"}
              inputMode={field.inputmode as "numeric" | undefined}
              min={field.min}
              required={field.required}
              className={clsx("form-input", errors[field.name] && "border-rose-400")}
              aria-invalid={errors[field.name] ? true : undefined}
            />
            {errors[field.name] ? <p className="mt-1 text-xs text-rose-600">{errors[field.name][0]}</p> : field.hint && <p className="mt-1 text-xs text-slate-500">{field.hint}</p>}
          </label>
        ))}
        <div>
          <span className="form-label">SKU Optima</span>
          <TargetSearch lookupUrl={data.urls.lookup} value={target} onChange={setTarget} ariaLabel="SKU Optima untuk baris baru" placeholder={`Otomatis dari SKU ${data.platform_name}`} />
          {errors.target && <p className="mt-1 text-xs text-rose-600">{errors.target[0]}</p>}
        </div>
        <div className="flex justify-end sm:col-span-3">
          <button type="submit" className="btn-primary" disabled={busy !== null}>
            <CheckIcon className="size-5" /> Tambah
          </button>
        </div>
      </form>
    </details>
  );
}

type RowProps = {
  row: SkuMappingRow;
  data: SkuMappingsPage;
  busy: string | null;
  act: (key: string, url: string, init?: Parameters<typeof clientApi>[1]) => Promise<boolean>;
  setConfirm: (c: { options: ConfirmOptions; run: () => Promise<unknown> } | null) => void;
};

function MappingRow({ row, data, busy, act, setConfirm }: RowProps) {
  const name = data.platform_name;
  const rowBusy = busy !== null && busy.endsWith(`-${row.id}`);

  return (
    <tr className="hover:bg-slate-50/60" data-testid="mapping-row">
      <td className="px-4 py-2.5">
        <p className="font-medium text-slate-900">{row.name}</p>
        <p className="text-xs text-slate-500">
          {row.variation ? `${row.variation} · ` : ""}
          <span className="font-mono">{row.ids}</span>
        </p>
        {row.removed_since && (
          <span
            className="mt-1 inline-flex cursor-help rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"
            title={`Tidak muncul lagi saat produk ditarik dari ${name}. Stoknya tidak dikirim; pemetaan dipakai lagi bila SKU ini muncul kembali.`}
          >
            Tidak ada di {name} sejak {row.removed_since}
          </span>
        )}
      </td>
      <td className="px-4 py-2.5 font-mono text-[13px] text-slate-700">
        {row.sku ?? "—"}
        {row.bundle_like && (
          <span
            className="ml-1 inline-flex cursor-help rounded-full bg-amber-50 px-2 py-0.5 font-sans text-xs text-amber-700"
            title="SKU ini terlihat seperti paket, tapi dipetakan ke produk biasa. Stoknya dihitung dari produk itu, bukan dari isi paket. Bila memang paket, pilih Produk Paket di kolom kanan."
          >
            Mirip paket
          </span>
        )}
      </td>
      <td className="px-4 py-2.5">
        {data.can.map ? (
          <>
            <div className="flex items-center gap-2">
              <TargetSearch
                lookupUrl={data.urls.lookup}
                value={row.target}
                disabled={rowBusy}
                ariaLabel={`SKU Optima untuk ${row.sku ?? row.ids}`}
                className="w-72"
                emptyLabel="Lepas"
                onChange={(t) => act(`update-${row.id}`, row.urls.update, { method: "PUT", json: { target: t?.value ?? "" } })}
              />
              {row.auto && (
                <span
                  className="cursor-help rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-700"
                  title={`Dicocokkan otomatis karena SKU di ${name} sama dengan SKU varian / paket di gudang. Ikut berubah bila SKU di ${name} diganti.`}
                >
                  Otomatis
                </span>
              )}
            </div>
            {row.bundle_like && (
              <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs">
                {row.create_bundle_url && (
                  <AppLink
                    href={row.create_bundle_url}
                    className="btn-secondary h-7 px-2.5 text-xs"
                    title={`Buka form Produk Paket dengan SKU ${name} dan isi awal dari produk yang sekarang dipetakan. Setelah disimpan, baris ini otomatis dipetakan ke paket baru itu.`}
                  >
                    <GiftIcon className="size-3.5" /> Buat Paket
                  </AppLink>
                )}
                <button
                  type="button"
                  className="btn-secondary h-7 px-2.5 text-xs"
                  disabled={rowBusy}
                  title="SKU ini memang produk biasa. Tanda Mirip paket dihapus dan tidak dihitung masalah lagi."
                  onClick={() => act(`notbundle-${row.id}`, row.urls.not_bundle)}
                >
                  <CheckIcon className="size-3.5" /> Bukan paket
                </button>
              </div>
            )}
          </>
        ) : (
          (row.target?.text ?? "—")
        )}
      </td>
      <td className="px-4 py-2.5 text-right text-xs whitespace-nowrap">
        {row.stock_pushed !== null ? (
          <>
            <p className="text-sm font-medium text-slate-900 tabular-nums">{num(row.stock_pushed)}</p>
            <p className="text-slate-400">{row.stock_pushed_human}</p>
          </>
        ) : (
          <span className="text-slate-400">—</span>
        )}
        {row.stock_error && (
          <div className="mt-1 ml-auto max-w-64 text-left whitespace-normal">
            <p className="font-medium text-rose-600">{row.stock_error.title}</p>
            <p className="text-rose-600/90">{row.stock_error.detail}</p>
            <p className="mt-1 text-slate-500">{row.stock_error.fix}</p>
          </div>
        )}
      </td>
      <td className="px-4 py-2.5">
        {data.can.map && (
          <button
            type="button"
            className="btn-icon hover:bg-rose-50 hover:text-rose-600"
            title="Hapus baris"
            disabled={rowBusy}
            data-testid="destroy-mapping"
            onClick={() =>
              setConfirm({
                options: { title: "Hapus baris pemetaan?", message: `Baris ini akan muncul lagi saat produk ditarik ulang dari ${name}.`, confirmText: "Hapus", variant: "danger" },
                run: () => act(`destroy-${row.id}`, row.urls.destroy, { method: "DELETE" }),
              })
            }
          >
            <TrashIcon className="size-5" />
          </button>
        )}
      </td>
    </tr>
  );
}
