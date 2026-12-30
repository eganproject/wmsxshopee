"use client";

import { useState, useTransition, type ReactNode } from "react";
import Link from "next/link";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowPathIcon, ArrowUturnRightIcon, CheckCircleIcon, ExclamationTriangleIcon, FunnelIcon, MagnifyingGlassIcon, TrashIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { MasterResult, FailedJobRow, SyncLogRow, SyncLogTime, SyncLogsPage, SyncPushRow } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { ConfirmDialog, type ConfirmOptions } from "@/components/ui/confirm-dialog";
import { useToast } from "@/components/ui/toast";
import { ListFooter } from "@/components/master/list-tools";
import { PlatformBadge } from "./marketplace-page";
import { SelectInput } from "@/components/ui/select-input";

export const SYNC_LOGS_PATH = "/marketplace/riwayat-sinkron";

const PUSH_TONES: Record<string, string> = {
  pending: "bg-slate-100 text-slate-600",
  retrying: "bg-amber-50 text-amber-700",
  processed: "bg-emerald-50 text-emerald-700",
  ignored: "bg-slate-100 text-slate-500",
  failed: "bg-rose-50 text-rose-700",
};

const EMPTY = {
  logs: { title: "Belum ada riwayat sinkron", description: "Riwayat muncul setelah sinkron terjadwal atau manual berjalan." },
  push: { title: "Belum ada push masuk", description: "Push muncul bila URL webhook sudah didaftarkan di Shopee / TikTok dan Optima bisa diakses dari internet." },
  jobs: { title: "Tidak ada job gagal", description: "Semua pekerjaan latar berjalan normal." },
};

/** Tombol-tombol kepala halaman (Kirim Ulang Stok Gagal, Proses Ulang Push Gagal); dipisah agar bisa ditaruh di page head. */
export function SyncLogsActions({ data }: { data: SyncLogsPage }) {
  const { act, busy } = useActions();
  if (!data.can.retry) return null;

  return (
    <>
      {data.summary.failed_stock > 0 && (
        <button type="button" className="btn-secondary" disabled={busy !== null} onClick={() => act("stock", data.urls.retry_stock, { method: "POST" })} data-testid="retry-stock">
          <ArrowPathIcon className={clsx("size-5", busy === "stock" && "animate-spin")} /> {busy === "stock" ? "Mengirim..." : "Kirim Ulang Stok Gagal"}
        </button>
      )}
      {data.summary.failed_push > 0 && (
        <button type="button" className="btn-secondary" disabled={busy !== null} onClick={() => act("push", data.urls.retry_push, { method: "POST" })} data-testid="retry-push">
          <ArrowUturnRightIcon className="size-5" /> Proses Ulang Push Gagal
        </button>
      )}
    </>
  );
}

function useActions() {
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [, startTransition] = useTransition();

  const act = async (key: string, url: string, init: Parameters<typeof clientApi>[1]) => {
    setBusy(key);
    try {
      const result = await clientApi<MasterResult>(url, init);
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());
    } catch (e) {
      toast.push("error", e instanceof Error ? e.message : "Aksi gagal.");
    } finally {
      setBusy(null);
    }
  };

  return { act, busy };
}

/** Halaman Riwayat Sinkron (padanan marketplace/sync-logs.blade.php): kartu ringkasan, tiga tab, filter, tabel. */
export function SyncLogsView({ data }: { data: SyncLogsPage }) {
  const router = useRouter();
  const { act, busy } = useActions();
  const [confirm, setConfirm] = useState<{ options: ConfirmOptions; run: () => Promise<void> } | null>(null);
  const { query, summary, tab } = data;
  const fmtCount = (n: number) => <p className={clsx("text-xl font-semibold tabular-nums", n ? "text-rose-600" : "text-slate-900")}>{num(n)}</p>;

  const tabs = [{ value: "logs", label: "Riwayat Sinkron" }, { value: "push", label: "Push Masuk" }, ...(data.jobs_visible ? [{ value: "jobs", label: "Job Gagal" }] : [])];

  const submitFilters = (form: FormData) =>
    router.push(
      SYNC_LOGS_PATH +
        withQuery(
          query,
          {
            search: String(form.get("search") ?? "") || null,
            shop: String(form.get("shop") ?? "") || null,
            part: String(form.get("part") ?? "") || null,
            status: String(form.get("status") ?? "") || null,
          },
          ["page"],
        ),
    );

  return (
    <>
      {data.health.map((problem) => (
        <div key={problem.title} className="mb-3 flex gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">
          <ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0" />
          <div>
            <p className="font-medium">{problem.title}</p>
            <p className="mt-0.5 text-xs">
              {problem.body.split(/`([^`]+)`/).map((part, i) =>
                i % 2 ? (
                  <code key={i} className="rounded bg-white/70 px-1 font-mono">
                    {part}
                  </code>
                ) : (
                  part
                ),
              )}
            </p>
          </div>
        </div>
      ))}

      <div className={clsx("mb-6 grid gap-3 sm:grid-cols-3", data.jobs_visible ? "lg:grid-cols-5" : "lg:grid-cols-4")} data-testid="summary-cards">
        <Link href={`${SYNC_LOGS_PATH}?status=failed`} className="card px-4 py-3 hover:bg-slate-50/60">
          <p className="text-xs text-slate-500">
            Sinkron gagal hari{" "}
            <span className="whitespace-nowrap">
              ini <Hint text="Jumlah proses sinkron hari ini yang gagal, misalnya karena token kedaluwarsa atau API marketplace error." />
            </span>
          </p>
          {fmtCount(summary.failed_today)}
        </Link>
        <AppLink href={data.urls.products_error} className="card px-4 py-3 hover:bg-slate-50/60">
          <p className="text-xs text-slate-500">
            SKU gagal kirim{" "}
            <span className="whitespace-nowrap">
              stok <Hint text="SKU yang stoknya ditolak marketplace saat terakhir dikirim. Klik untuk melihat daftarnya." />
            </span>
          </p>
          {fmtCount(summary.failed_stock)}
        </AppLink>
        <Link href={`${SYNC_LOGS_PATH}?tab=push&status=failed`} className="card px-4 py-3 hover:bg-slate-50/60">
          <p className="text-xs text-slate-500">
            Push gagal{" "}
            <span className="whitespace-nowrap">
              diproses <Hint text="Notifikasi seketika dari Shopee / TikTok (misalnya pesanan baru) yang gagal diproses walau sudah dicoba ulang." />
            </span>
          </p>
          {fmtCount(summary.failed_push)}
        </Link>
        <Link href={`${SYNC_LOGS_PATH}?tab=push`} className="card px-4 py-3 hover:bg-slate-50/60">
          <p className="text-xs text-slate-500">
            Push terakhir{" "}
            <span className="whitespace-nowrap">
              masuk <Hint text="Kapan notifikasi terakhir dari marketplace diterima. Bila sudah lama, cek pengaturan Live Push / Webhook." />
            </span>
          </p>
          <p className="text-sm font-semibold text-slate-900" title={summary.last_push?.title ?? ""}>
            {summary.last_push?.human ?? "Belum ada"}
          </p>
        </Link>
        {data.jobs_visible && (
          <Link href={`${SYNC_LOGS_PATH}?tab=jobs`} className="card px-4 py-3 hover:bg-slate-50/60">
            <p className="text-xs text-slate-500">
              Job antrean{" "}
              <span className="whitespace-nowrap">
                gagal <Hint text="Pekerjaan latar (kirim stok, sinkron toko, proses push, tarik produk) yang berhenti karena error. Buka untuk melihat penyebab dan mengulanginya." />
              </span>
            </p>
            {fmtCount(summary.failed_jobs)}
          </Link>
        )}
      </div>

      <div className="mb-4 flex gap-1 border-b border-slate-200" data-testid="log-tabs">
        {tabs.map((t) => (
          <Link
            key={t.value}
            href={SYNC_LOGS_PATH + withQuery({}, { tab: t.value === "logs" ? null : t.value, shop: t.value === "jobs" ? null : (query.shop ?? null) })}
            aria-current={tab === t.value ? "page" : undefined}
            className={clsx("-mb-px border-b-2 px-3 py-2 text-sm", tab === t.value ? "border-slate-900 font-medium text-slate-900" : "border-transparent text-slate-500 hover:text-slate-700")}
          >
            {t.label}
            {t.value === "jobs" && summary.failed_jobs > 0 && <span className="ml-1.5 rounded-full bg-rose-50 px-1.5 text-xs text-rose-700 tabular-nums">{num(summary.failed_jobs)}</span>}
          </Link>
        ))}
      </div>

      <div className="card">
        {tab === "jobs" ? (
          <div className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-center md:justify-between">
            <p className="text-sm text-slate-500">Job yang gagal tidak diulang otomatis. Perbaiki penyebabnya (misalnya token toko kedaluwarsa), lalu ulangi.</p>
            {data.can.retry && summary.failed_jobs > 0 && (
              <div className="flex gap-2">
                <button type="button" className="btn-secondary" disabled={busy !== null} onClick={() => act("jobs", data.urls.retry_job, { method: "POST" })}>
                  <ArrowPathIcon className="size-5" /> Ulangi Semua
                </button>
                <button
                  type="button"
                  className="btn-secondary"
                  disabled={busy !== null}
                  onClick={() =>
                    setConfirm({
                      options: { title: "Hapus semua job gagal?", message: "Semua job gagal dihapus dari daftar dan tidak akan diulang.", confirmText: "Hapus Semua", variant: "danger" },
                      run: () => act("forget", data.urls.forget_job, { method: "DELETE" }),
                    })
                  }
                >
                  <TrashIcon className="size-5" /> Hapus Semua
                </button>
              </div>
            )}
          </div>
        ) : (
          <form
            method="GET"
            className="flex flex-col gap-3 border-b border-slate-100 p-4 md:flex-row md:items-center"
            onSubmit={(e) => {
              e.preventDefault();
              submitFilters(new FormData(e.currentTarget));
            }}
          >
            {tab === "push" && (
              <div className="relative flex-1">
                <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari nomor pesanan..." className="form-input pl-8" />
              </div>
            )}
            <SelectInput
              name="shop"
              defaultValue={query.shop ?? ""}
              className="form-input md:w-64"
              aria-label="Toko"
              onChange={(e) => router.push(SYNC_LOGS_PATH + withQuery(query, { shop: e.target.value || null }, ["page"]))}
            >
              <option value="">Semua toko</option>
              {data.options.shops.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </SelectInput>
            {tab === "logs" && (
              <SelectInput
                name="part"
                defaultValue={query.part ?? ""}
                className="form-input md:w-48"
                aria-label="Bagian"
                onChange={(e) => router.push(SYNC_LOGS_PATH + withQuery(query, { part: e.target.value || null }, ["page"]))}
              >
                <option value="">Semua bagian</option>
                {data.options.parts.map((o) => (
                  <option key={o.value} value={o.value}>
                    {o.label}
                  </option>
                ))}
              </SelectInput>
            )}
            <SelectInput
              name="status"
              defaultValue={query.status ?? ""}
              className="form-input md:w-44"
              aria-label="Status"
              onChange={(e) => router.push(SYNC_LOGS_PATH + withQuery(query, { status: e.target.value || null }, ["page"]))}
            >
              <option value="">Semua status</option>
              {data.options.statuses.map((o) => (
                <option key={o.value} value={o.value}>
                  {o.label}
                </option>
              ))}
            </SelectInput>
            <div className="flex gap-2">
              <button type="submit" className="btn-secondary">
                <FunnelIcon className="size-5" /> Filter
              </button>
              {data.filtered && (
                <Link href={SYNC_LOGS_PATH + withQuery({}, { tab: tab === "push" ? "push" : null })} className="btn-icon" title="Reset filter">
                  <XMarkIcon className="size-5" />
                </Link>
              )}
            </div>
          </form>
        )}

        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              {tab === "logs" ? (
                <tr>
                  <Th>Waktu</Th>
                  <Th>Toko</Th>
                  <Th hint="Data yang disinkron: pesanan, retur, stok (semua SKU / yang berubah saja), atau produk & SKU.">Bagian</Th>
                  <Th hint="Terjadwal: otomatis berkala. Manual: tombol sinkron. Otomatis: setelah ada perubahan stok. Push: notifikasi dari marketplace.">Pemicu</Th>
                  <Th hint="Berhasil atau Gagal, beserta ringkasan jumlah data yang diproses atau pesan error.">Hasil</Th>
                  <Th right hint="Lama proses sinkron.">
                    Durasi
                  </Th>
                </tr>
              ) : tab === "jobs" ? (
                <tr>
                  <Th>Gagal</Th>
                  <Th>Job</Th>
                  <Th>Penyebab</Th>
                  <Th right>Aksi</Th>
                </tr>
              ) : (
                <tr>
                  <Th hint="Waktu notifikasi push diterima Optima.">Diterima</Th>
                  <Th>Toko</Th>
                  <Th hint="Jenis notifikasi dari marketplace, misalnya perubahan status pesanan atau resi terbit.">Jenis</Th>
                  <Th>Pesanan</Th>
                  <Th hint="Menunggu: belum diproses. Dicoba ulang: gagal sementara dan akan dicoba lagi. Diproses: berhasil. Diabaikan: tidak perlu tindakan. Gagal: berhenti setelah beberapa kali dicoba.">
                    Status
                  </Th>
                  <Th right hint="Berapa kali notifikasi ini sudah dicoba diproses.">
                    Percobaan
                  </Th>
                </tr>
              )}
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.length === 0 ? (
                <EmptyState colSpan={6} icon={ArrowPathIcon} title={EMPTY[tab].title} description={EMPTY[tab].description} />
              ) : tab === "logs" ? (
                (data.rows as SyncLogRow[]).map((row) => (
                  <tr key={row.id} className="align-top hover:bg-slate-50/60" data-testid="log-row">
                    <TimeCell time={row.time} />
                    <td className="px-4 py-2.5">
                      <PlatformBadge platform={row.platform} />
                      <p className="mt-0.5 text-slate-700">{row.shop}</p>
                    </td>
                    <td className="px-4 py-2.5 text-slate-700">{row.part}</td>
                    <td className="px-4 py-2.5 text-slate-500">{row.trigger}</td>
                    <td className="max-w-md px-4 py-2.5">
                      {row.ok ? (
                        <>
                          <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">
                            <CheckCircleIcon className="size-4" /> Berhasil
                          </span>
                          <p className="mt-1 text-xs text-slate-500">{row.summary}</p>
                        </>
                      ) : (
                        <>
                          <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs text-rose-700">
                            <ExclamationTriangleIcon className="size-4" /> Gagal
                          </span>
                          <p className="mt-1 text-xs break-words text-rose-600">{row.error}</p>
                        </>
                      )}
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap text-slate-500 tabular-nums">{row.duration}</td>
                  </tr>
                ))
              ) : tab === "jobs" ? (
                (data.rows as FailedJobRow[]).map((row) => (
                  <tr key={row.id} className="align-top hover:bg-slate-50/60" data-testid="job-row">
                    <TimeCell time={row.time} />
                    <td className="px-4 py-2.5 text-slate-700">{row.label}</td>
                    <td className="max-w-xl px-4 py-2.5">
                      <p className="text-xs break-words text-rose-600">{row.error}</p>
                      <details className="mt-1">
                        <summary className="cursor-pointer text-xs text-slate-400 hover:text-slate-600">Detail teknis</summary>
                        <pre className="mt-1 max-h-48 overflow-auto rounded bg-slate-50 p-2 text-[11px] whitespace-pre-wrap text-slate-600">{row.detail}</pre>
                      </details>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {data.can.retry && (
                        <>
                          <button
                            type="button"
                            className="btn-icon"
                            title="Ulangi"
                            disabled={busy !== null}
                            onClick={() => act(`job-${row.id}`, `${data.urls.retry_job}/${row.id}`, { method: "POST" })}
                          >
                            <ArrowPathIcon className="size-5" />
                          </button>
                          <button
                            type="button"
                            className="btn-icon"
                            title="Hapus dari daftar"
                            disabled={busy !== null}
                            onClick={() => act(`forget-${row.id}`, `${data.urls.forget_job}/${row.id}`, { method: "DELETE" })}
                          >
                            <TrashIcon className="size-5" />
                          </button>
                        </>
                      )}
                    </td>
                  </tr>
                ))
              ) : (
                (data.rows as SyncPushRow[]).map((row) => (
                  <tr key={row.id} className="align-top hover:bg-slate-50/60" data-testid="push-row">
                    <TimeCell time={row.time} />
                    <td className="px-4 py-2.5">
                      <PlatformBadge platform={row.platform} />
                      <p className="mt-0.5 text-slate-700">{row.shop}</p>
                    </td>
                    <td className="px-4 py-2.5 text-slate-700">{row.type}</td>
                    <td className="px-4 py-2.5 font-mono text-[13px] text-slate-700">{row.order_id ?? "-"}</td>
                    <td className="max-w-md px-4 py-2.5">
                      <span className={clsx("rounded-full px-2 py-0.5 text-xs", PUSH_TONES[row.status.key] ?? "bg-slate-100 text-slate-600")}>{row.status.label}</span>
                      {row.error && <p className="mt-1 text-xs break-words text-rose-600">{row.error}</p>}
                    </td>
                    <td className="px-4 py-2.5 text-right text-slate-500 tabular-nums">{num(row.attempts)}</td>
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
              href={(p) => `${SYNC_LOGS_PATH}${withQuery(query, { page: p > 1 ? String(p) : null })}`}
            />
          </ListFooter>
        )}
      </div>

      <p className="mt-4 text-xs text-slate-500">
        Pesanan disinkron tiap 5 menit dan retur tiap jam. Stok dikirim begitu berubah, dengan kirim ulang semua SKU tiap 30 menit. Gangguan sementara dari Shopee/TikTok diulang otomatis. Riwayat
        disimpan 30 hari.
      </p>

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

function Th({ children, hint, right = false }: { children: ReactNode; hint?: string; right?: boolean }) {
  return (
    <th className={clsx("h-8 px-4 py-0 font-normal", right && "text-right")}>
      {hint ? (
        <span className="whitespace-nowrap">
          {children} <Hint text={hint} />
        </span>
      ) : (
        children
      )}
    </th>
  );
}

function TimeCell({ time }: { time: SyncLogTime }) {
  return (
    <td className="px-4 py-2.5 whitespace-nowrap text-slate-700" title={time.title}>
      {time.text}
      <p className="text-xs text-slate-400">{time.human}</p>
    </td>
  );
}
