"use client";

import Link from "next/link";
import clsx from "clsx";
import { ArrowTopRightOnSquareIcon, BoltIcon, CheckCircleIcon, ClockIcon, PaperAirplaneIcon, TruckIcon } from "@heroicons/react/24/outline";
import type { PendingTracking, PendingTrackingRow } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { useRouter } from "@/lib/use-router";
import { AppLink } from "@/components/ui/app-link";
import { EmptyState } from "@/components/ui/empty-state";
import { MarketplaceLogo } from "@/components/ui/marketplace-logo";
import { DateInput } from "@/components/ui/date-input";
import { Chip, ChipRow } from "./chip";

export const PENDING_TRACKING_PATH = "/pesanan/resi-pending";
const th = "h-8 px-3 py-0 font-normal whitespace-nowrap";

/** Halaman Cek Resi Pending: dua bagian, belum diserahkan ke kurir & belum discan kurir. */
export function PendingTrackingView({ data }: { data: PendingTracking }) {
  const router = useRouter();
  const { query, sections, warehouses } = data;
  const warehouse = query.warehouse ?? "";
  const total = sections.not_handed.total + sections.not_scanned.total;

  return (
    <>
      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
            <ClockIcon className="size-5" />
          </span>
          <div>
            <h1 className="text-xl font-semibold text-slate-900">Cek Resi Pending</h1>
            <p className="mt-1 max-w-3xl text-sm text-slate-500">
              Resi yang terbit sebelum {formatDate(data.before)} tapi paketnya belum beres: belum diserahkan ke kurir di Serah Terima, atau sudah diserahkan tapi kurir belum scan. Cek setiap pagi
              supaya tidak ada paket kemarin yang tertinggal.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap gap-2">
          <AppLink href={data.urls.handovers} className="btn-secondary">
            <PaperAirplaneIcon className="size-5" /> Serah Terima
          </AppLink>
        </div>
      </div>

      <div className="card mb-6">
        <div className="space-y-2 px-4 pt-4 pb-3 text-sm">
          {warehouses.length > 1 && (
            <ChipRow label="Gudang" testId="warehouse-chips">
              <Chip href={`${PENDING_TRACKING_PATH}${withQuery(query, { warehouse: null })}`} active={warehouse === ""}>
                Semua
              </Chip>
              {warehouses.map((w) => (
                <Chip key={w.id} href={`${PENDING_TRACKING_PATH}${withQuery(query, { warehouse: String(w.id) })}`} active={warehouse === String(w.id)} title={w.name}>
                  {w.code}
                </Chip>
              ))}
            </ChipRow>
          )}
          <ChipRow label="Sebelum">
            <DateInput
              name="before"
              value={query.before ?? data.before}
              onChange={(e) => router.push(`${PENDING_TRACKING_PATH}${withQuery(query, { before: e.target.value || null })}`)}
              className="form-input w-40"
              aria-label="Resi terbit sebelum tanggal"
            />
            <span className="text-xs text-slate-500">Bawaan hari ini, jadi yang tampil adalah resi kemarin dan sebelumnya.</span>
          </ChipRow>
        </div>
      </div>

      {total === 0 && (
        <div className="card mb-6 flex items-center gap-3 px-4 py-4 text-sm text-emerald-800" data-testid="pending-clear">
          <CheckCircleIcon className="size-6 text-emerald-600" /> Tidak ada resi pending. Semua resi sebelum {formatDate(data.before)} sudah diserahkan dan discan kurir.
        </div>
      )}

      <Section
        testId="not-handed"
        title="Belum diserahkan ke kurir"
        description="Pesanan Dikonfirmasi / Sedang Diambil / Dikemas yang resinya sudah terbit sebelum tanggal di atas tapi belum discan di Serah Terima. Selesaikan picking & QC lalu serahkan, atau cek apakah paketnya tertinggal di gudang."
        rows={sections.not_handed.orders}
        total={sections.not_handed.total}
        sinceLabel="Resi terbit"
        emptyTitle="Semua resi sudah diserahkan"
        emptyDescription="Tidak ada pesanan dengan resi lama yang masih di gudang."
      />

      <Section
        testId="not-scanned"
        title="Sudah diserahkan, belum discan kurir"
        description="Pesanan Dikirim (sudah serah terima) sebelum tanggal di atas, tapi Shopee / TikTok masih menunggu kurir. Tanyakan ke kurir, atau cek apakah paket masih ada di meja serah terima."
        rows={sections.not_scanned.orders}
        total={sections.not_scanned.total}
        sinceLabel="Diserahkan"
        emptyTitle="Semua paket sudah discan kurir"
        emptyDescription="Tidak ada paket serah terima lama yang belum dipindai kurir."
        footer={
          <Link href={data.urls.awaiting_courier_list.replace(/^\/app/, "")} className="text-brand-600 hover:underline">
            Lihat semua yang belum discan kurir di daftar Pesanan <ArrowTopRightOnSquareIcon className="inline size-3.5" />
          </Link>
        }
      />
    </>
  );
}

function Section({
  testId,
  title,
  description,
  rows,
  total,
  sinceLabel,
  emptyTitle,
  emptyDescription,
  footer,
}: {
  testId: string;
  title: string;
  description: string;
  rows: PendingTrackingRow[];
  total: number;
  sinceLabel: string;
  emptyTitle: string;
  emptyDescription: string;
  footer?: React.ReactNode;
}) {
  return (
    <div className="card mb-6" data-testid={testId}>
      <div className="flex flex-wrap items-start justify-between gap-2 border-b border-slate-100 px-4 py-3">
        <div>
          <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
            {title}
            <span className={clsx("rounded-full px-2 py-0.5 text-xs font-semibold", total ? "bg-rose-100 text-rose-700" : "bg-emerald-100 text-emerald-700")}>{num(total)}</span>
          </h2>
          <p className="mt-0.5 max-w-3xl text-xs text-slate-500">{description}</p>
        </div>
        {total > rows.length && (
          <p className="text-xs text-amber-700">
            Menampilkan {num(rows.length)} dari {num(total)} pesanan (yang paling lama dulu). Persempit per gudang.
          </p>
        )}
      </div>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>Pesanan</th>
              <th className={th}>Status</th>
              <th className={th}>Toko / Pembeli</th>
              <th className={th}>Kurir</th>
              <th className={th}>Resi</th>
              <th className={th}>{sinceLabel}</th>
              <th className={clsx(th, "text-right")}>Umur</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.length === 0 && <EmptyState colSpan={7} icon={CheckCircleIcon} title={emptyTitle} description={emptyDescription} />}
            {rows.map((row) => (
              <tr key={row.id} className="hover:bg-slate-50">
                <td className="px-3 py-2 whitespace-nowrap">
                  <AppLink href={row.url} className="font-mono font-medium text-brand-600 hover:underline">
                    {row.number}
                  </AppLink>
                  {row.warehouse && <span className="ml-1.5 text-xs text-slate-400">{row.warehouse}</span>}
                </td>
                <td className="px-3 py-2 whitespace-nowrap">
                  <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700">{row.status_label}</span>
                  {row.marketplace_status && <span className="ml-1 text-xs text-slate-500">{row.marketplace_status}</span>}
                </td>
                <td className="px-3 py-2">
                  <span className="flex items-center gap-1.5">
                    <MarketplaceLogo platform={row.platform} className="size-3.5" />
                    <span className="truncate">{row.channel}</span>
                  </span>
                  <span className="block truncate text-xs text-slate-500">{row.customer}</span>
                </td>
                <td className="px-3 py-2">
                  <span className="flex items-center gap-1.5">
                    {row.speed ? <BoltIcon className="size-3.5 shrink-0 text-rose-500" /> : <TruckIcon className="size-3.5 shrink-0 text-slate-400" />}
                    <span>{row.courier ?? <span className="text-slate-400">Belum diatur</span>}</span>
                  </span>
                  {row.speed && <span className="ml-5 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 uppercase">{row.speed}</span>}
                </td>
                <td className="px-3 py-2 font-mono text-xs whitespace-nowrap">
                  {row.tracking_number ?? <span className="text-slate-400">—</span>}
                  {row.tracking_number && !row.label_printed && <span className="ml-1.5 font-sans text-[11px] text-amber-700">belum cetak</span>}
                </td>
                <td className="px-3 py-2 text-xs whitespace-nowrap text-slate-600">{row.since_label ?? "—"}</td>
                <td className="px-3 py-2 text-right whitespace-nowrap">
                  {row.days !== null && (
                    <span className={clsx("rounded px-1.5 py-0.5 text-xs font-semibold", row.days >= 2 ? "bg-rose-100 text-rose-700" : "bg-amber-100 text-amber-800")}>{row.days} hari</span>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {footer && <div className="border-t border-slate-100 px-4 py-2 text-xs">{footer}</div>}
    </div>
  );
}

function formatDate(iso: string): string {
  const [y, m, d] = iso.split("-");

  return `${d}/${m}/${y}`;
}
