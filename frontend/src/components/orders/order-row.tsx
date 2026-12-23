"use client";

import clsx from "clsx";
import { AppLink } from "@/components/ui/app-link";
import {
  ArrowPathIcon,
  ArrowUpTrayIcon,
  BuildingOffice2Icon,
  BuildingStorefrontIcon,
  CheckCircleIcon,
  ClipboardDocumentListIcon,
  ClockIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  EyeIcon,
  HandRaisedIcon,
  PencilSquareIcon,
  PrinterIcon,
  ShieldCheckIcon,
  ShieldExclamationIcon,
  TruckIcon,
} from "@heroicons/react/24/outline";
import type { OrderRow as Row } from "@/lib/types";
import { MarketplaceLogo } from "@/components/ui/marketplace-logo";
import { StatusBadge } from "@/components/dashboard/status-badge";
import { OrderLines } from "./order-lines";

const mpColors: Record<string, string> = {
  slate: "border-slate-200 text-slate-600",
  sky: "border-sky-200 text-sky-700",
  violet: "border-violet-200 text-violet-700",
  amber: "border-amber-200 text-amber-700",
  emerald: "border-emerald-200 text-emerald-700",
  rose: "border-rose-200 text-rose-700",
};
const shipmentTones = {
  slate: "border-slate-200 text-slate-600",
  sky: "border-sky-200 bg-sky-50 text-sky-700",
  amber: "border-amber-200 bg-amber-50 text-amber-700",
};
const noteTones = { rose: "font-medium text-rose-600", emerald: "text-emerald-600", amber: "text-amber-600" };

type Props = {
  order: Row;
  canFulfill: boolean;
  selected: boolean;
  onSelect: (checked: boolean) => void;
  onHistory: () => void;
  onResync: () => void;
};

/** Dua baris per pesanan: judul (nomor, toko, gudang, waktu) lalu isi (barang, pengiriman, status, aksi). */
export function OrderRow({ order, canFulfill, selected, onSelect, onHistory, onResync }: Props) {
  const { shipment, marketplace: mp, courier, label_print: label, deadline } = order;

  return (
    <tbody
      className={clsx("border-t border-slate-200", order.sync_issue && "bg-rose-50/40", !order.sync_issue && order.qc.unchecked && "bg-amber-50/60 dark:bg-amber-950/20", selected && "bg-sky-50/60")}
      data-testid="order-row"
    >
      <tr className="bg-slate-50/70 text-xs">
        {canFulfill && (
          <td className="py-2 pl-4">
            <input type="checkbox" checked={selected} onChange={(e) => onSelect(e.target.checked)} aria-label={`Pilih ${order.number}`} />
          </td>
        )}
        <td colSpan={4} className="px-3 py-2">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
            <a href={order.actions.show} className="font-mono text-[13px] font-semibold text-slate-900 hover:text-brand-600">
              {order.number}
            </a>
            {order.qc.unchecked ? (
              <a
                href={order.actions.show}
                data-testid="qc-skip-badge"
                title="Kurir sudah mengambil paket sebelum QC kemas / serah terima di gudang. Buka pesanan, cek barang & bin yang dipakai, lalu tekan Tandai Sudah Dicek."
                className="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-amber-100 px-2 py-0.5 font-semibold text-amber-800 hover:border-amber-400 dark:border-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
              >
                <ShieldExclamationIcon className="size-3.5" /> Terlewat QC · cek
              </a>
            ) : order.qc.checked ? (
              <span
                className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-slate-500 dark:bg-slate-800"
                title={`Terlewat QC, sudah dicek${order.qc.note ? `: ${order.qc.note}` : ""}`}
              >
                <ShieldCheckIcon className="size-3.5" /> Terlewat QC · sudah dicek
              </span>
            ) : null}
            {order.outbound_purpose && (
              <span className="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 font-medium text-violet-700" title="Barang Keluar Manual (bukan penjualan)">
                <ArrowUpTrayIcon className="size-3.5" /> {order.outbound_purpose}
              </span>
            )}
            <span className="flex min-w-0 items-center gap-1.5 text-slate-700" title={order.channel}>
              <MarketplaceLogo platform={order.platform} className="size-3.5" />
              <span className="max-w-56 truncate">{order.channel}</span>
              {order.external_number && <span className="font-mono text-slate-500">· {order.external_number}</span>}
            </span>
            <span className="flex items-center gap-1 text-slate-500" title={order.warehouse.name}>
              <BuildingOffice2Icon className="size-3.5" /> {order.warehouse.code}
            </span>
            {order.sync_error && (
              <a href={order.sync_error.url} className="inline-flex items-center gap-1 font-medium text-amber-700 hover:underline" title={order.sync_error.message}>
                <ExclamationTriangleIcon className="size-3.5" /> {order.sync_error.unmapped ? "SKU belum terhubung · Selesaikan" : "Perlu dicek"}
              </a>
            )}
            <span className="ml-auto flex items-center gap-4 whitespace-nowrap text-slate-500">
              <span title="Waktu pesanan dibuat">
                Dibuat <span className="text-slate-700">{order.created_at}</span>
              </span>
              {order.completed_at && (
                <span title="Waktu selesai serah terima">
                  Selesai <span className="font-medium text-emerald-700">{order.completed_at}</span>
                </span>
              )}
            </span>
          </div>
        </td>
      </tr>
      <tr className="align-top">
        {canFulfill && <td />}
        <td className="px-3 py-3">
          <OrderLines lines={order.lines} />
        </td>
        <td className="px-3 py-3">
          {shipment && (
            <div>
              <span
                className={clsx(
                  "inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium whitespace-nowrap",
                  shipmentTones[shipment.tone],
                  shipment.title && "cursor-help",
                )}
                title={shipment.title ?? undefined}
              >
                {shipment.kind === "self_pickup" && <HandRaisedIcon className="size-3.5" />}
                {shipment.kind === "pickup" && <TruckIcon className="size-3.5" />}
                {shipment.kind === "dropoff" && <BuildingStorefrontIcon className="size-3.5" />}
                {shipment.kind === "arranged" && <CheckCircleIcon className="size-3.5" />}
                {shipment.kind === "unarranged" && <ExclamationCircleIcon className="size-3.5" />}
                {shipment.label}
              </span>
              {shipment.when && <p className="mt-0.5 text-[11px] whitespace-nowrap text-slate-600">{shipment.when}</p>}
            </div>
          )}
          {courier && (
            <>
              <p className="mt-1 text-xs text-slate-700">
                {courier.name}
                {courier.service ? ` · ${courier.service}` : ""}
                {courier.speed && <span className="ml-1 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 uppercase">{courier.speed}</span>}
              </p>
              {courier.tracking_number && <p className="font-mono text-xs text-slate-500">{courier.tracking_number}</p>}
            </>
          )}
          {label && (
            <div className="mt-1">
              <span
                className={clsx(
                  "inline-flex cursor-help items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium whitespace-nowrap",
                  label.printed ? "border-emerald-200 bg-emerald-50 text-emerald-700" : "border-amber-200 bg-amber-50 text-amber-700",
                )}
                title={label.title}
                data-testid={label.printed ? "label-printed" : "label-unprinted"}
              >
                <PrinterIcon className="size-3.5" /> {label.label}
              </span>
            </div>
          )}
          {deadline && (
            <p
              className={clsx("mt-1 flex items-center gap-1 text-[11px] whitespace-nowrap", {
                "font-medium text-rose-600": deadline.state === "past",
                "text-amber-700": deadline.state === "soon",
                "text-slate-500": deadline.state === "later",
              })}
              title="Batas waktu dari marketplace untuk menyerahkan paket ke kurir. Lewat batas bisa kena penalti toko."
            >
              <ClockIcon className="size-3.5" />
              {deadline.state === "past" ? "Lewat batas kirim" : "Kirim sebelum"} {deadline.at}
            </p>
          )}
        </td>
        <td className="px-3 py-3">
          <div className="flex flex-wrap items-start gap-x-3 gap-y-1.5">
            <div className="flex items-center gap-1">
              <BuildingOffice2Icon className="size-3.5 text-slate-400" />
              <StatusBadge status={order.status} label={order.status_label} />
            </div>
            {mp && (
              <div className="max-w-56 space-y-0.5">
                {mp.raw ? (
                  <>
                    <span
                      className={clsx("inline-flex cursor-help items-center gap-1.5 rounded-full border bg-white px-2 py-0.5 text-xs whitespace-nowrap", mpColors[mp.color] ?? mpColors.slate)}
                      title={mp.hint}
                    >
                      <MarketplaceLogo platform={mp.platform} className="size-3.5" /> {mp.label}
                    </span>
                    <p className="font-mono text-[10.5px] whitespace-nowrap text-slate-400" title={`Kode status asli dari ${mp.platform_name}${mp.synced_at ? ` · disinkron ${mp.synced_at}` : ""}`}>
                      {mp.raw}
                      {mp.synced_ago && <span className="font-sans"> · {mp.synced_ago}</span>}
                    </p>
                  </>
                ) : (
                  <span className="inline-flex items-center gap-1.5 text-xs text-slate-400">
                    <MarketplaceLogo platform={mp.platform} className="size-3.5" /> Belum disinkron
                  </span>
                )}
                {mp.note && (
                  <p className={clsx("flex items-center gap-1 text-[11px] whitespace-nowrap", noteTones[mp.note.tone], mp.note.title && "cursor-help")} title={mp.note.title ?? undefined}>
                    {mp.note.tone === "rose" && <ExclamationTriangleIcon className="size-3.5 shrink-0" />}
                    {mp.note.tone === "emerald" && <CheckCircleIcon className="size-3.5" />}
                    {mp.note.tone === "amber" && <ClockIcon className="size-3.5" />}
                    {mp.note.text}
                  </p>
                )}
                {mp.auto_shipped && (
                  <>
                    <p className="text-[11px] whitespace-nowrap text-slate-500">Dikirim otomatis dari {mp.platform === "shopee" ? "Shopee" : "TikTok"}</p>
                    {mp.qc === "unchecked" && (
                      <p
                        className="flex cursor-help items-center gap-1 text-[11px] font-medium whitespace-nowrap text-amber-600"
                        title="Paket diambil kurir sebelum QC kemas / serah terima di gudang. Buka pesanan, cek barang & bin, lalu tandai sudah dicek."
                      >
                        <ShieldExclamationIcon className="size-3.5" /> Terlewat QC, belum dicek
                      </p>
                    )}
                    {mp.qc === "checked" && <p className="text-[11px] whitespace-nowrap text-emerald-600">Terlewat QC · sudah dicek</p>}
                  </>
                )}
              </div>
            )}
          </div>
        </td>
        <td className="px-3 py-3">
          <div className="flex justify-end gap-0.5">
            {order.actions.edit && (
              <AppLink href={order.actions.edit} className="btn-icon" title="Edit">
                <PencilSquareIcon className="size-5" />
              </AppLink>
            )}
            {order.actions.shipment && (
              <AppLink href={order.actions.shipment.url} className="btn-icon" title={order.actions.shipment.label}>
                <TruckIcon className="size-5" />
              </AppLink>
            )}
            {order.actions.pick_list && (
              <a href={order.actions.pick_list} target="_blank" rel="noreferrer" className="btn-icon" title="Cetak picking list">
                <ClipboardDocumentListIcon className="size-5" />
              </a>
            )}
            {order.actions.resync && (
              <button type="button" className="btn-icon" title="Sinkronkan dari marketplace" onClick={onResync}>
                <ArrowPathIcon className="size-5" />
              </button>
            )}
            <button type="button" className="btn-icon" title="Riwayat operasi" onClick={onHistory}>
              <ClockIcon className="size-5" />
            </button>
            <a href={order.actions.show} className="btn-icon" title="Lihat detail">
              <EyeIcon className="size-5" />
            </a>
          </div>
        </td>
      </tr>
    </tbody>
  );
}
