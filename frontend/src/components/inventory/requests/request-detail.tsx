"use client";

import { useState } from "react";
import clsx from "clsx";
import { ArrowLeftIcon, ArrowPathIcon, ClockIcon, PencilSquareIcon, PrinterIcon, TruckIcon, XCircleIcon } from "@heroicons/react/24/outline";
import type { StockRequestDetail } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { ActivityHistory } from "@/components/order-detail/activity-history";
import { DocAction, DocStatusBadge, InfoCell } from "../doc-shared";

const th = "h-8 px-4 py-0 font-normal";

/** Detail Permintaan Barang: baris diminta/dikirim/diterima/sisa, daftar pengiriman (transfer + surat jalan), aksi kirim / ubah / tutup. */
export function StockRequestDetailView({ data }: { data: StockRequestDetail }) {
  const { request: r, items, shipments } = data;
  const [reason, setReason] = useState("");
  const [closeOpen, setCloseOpen] = useState(false);
  const pct = (n: number) => (r.totals.requested ? Math.min(100, Math.round((n / r.totals.requested) * 100)) : 0);
  const progress = pct(r.totals.sent);
  const progressReceived = pct(r.totals.received);

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900" data-testid="request-number">
            {r.number}
          </h1>
          <p className="mt-0.5 text-sm text-slate-500">
            {r.from.code} → {r.to.code}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <AppLink href={data.urls.list} className="btn-secondary">
            <ArrowLeftIcon className="size-5" /> Kembali
          </AppLink>
          {data.can.edit && (
            <AppLink href={data.urls.edit} className="btn-secondary">
              <PencilSquareIcon className="size-5" /> Ubah
            </AppLink>
          )}
          {data.can.close && (
            <button type="button" className="btn-secondary text-rose-600" onClick={() => setCloseOpen(true)} data-testid="close-button">
              <XCircleIcon className="size-5" /> Tutup
            </button>
          )}
          {data.can.reopen && (
            <DocAction
              url={`/api/inventory/requests/${r.id}/reopen`}
              label={
                <>
                  <ArrowPathIcon className="size-5" /> Buka Kembali
                </>
              }
              confirm={{ title: `Buka kembali ${r.number}?`, message: "Sisa yang belum dikirim bisa dikirim lagi oleh gudang pemasok." }}
            />
          )}
          {data.can.send && (
            <AppLink href={data.urls.send} className="btn-primary" data-testid="send-button">
              <TruckIcon className="size-5" /> Kirim Sebagian / Semua
            </AppLink>
          )}
        </div>
      </div>

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <InfoCell label="Status">
          <DocStatusBadge status={r.status} />
        </InfoCell>
        <InfoCell label="Tanggal Permintaan">{r.date}</InfoCell>
        <InfoCell label="Dibutuhkan Sebelum">
          {r.needed_by ? (
            <span className={clsx("inline-flex items-center gap-1", r.overdue && "text-rose-600")}>
              <ClockIcon className="size-4" /> {r.needed_by}
              {r.overdue && <span className="text-xs font-normal">· lewat</span>}
            </span>
          ) : (
            <span className="text-slate-400">—</span>
          )}
        </InfoCell>
        <InfoCell label="Referensi" muted>
          {r.reference ?? "—"}
        </InfoCell>
        <InfoCell label="Gudang Pemasok">
          {r.from.code}
          <p className="text-xs font-normal text-slate-500">{r.from.name}</p>
        </InfoCell>
        <InfoCell label="Gudang Peminta">
          {r.to.code}
          <p className="text-xs font-normal text-slate-500">{r.to.name}</p>
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {r.creator ?? "—"} · {r.created_at}
        </InfoCell>
        <InfoCell
          label={
            <>
              Progres{" "}
              <span className="whitespace-nowrap">
                Kirim & Terima <Hint text="Bilah atas: dikirim dibanding diminta. Bilah bawah: sudah diterima gudang peminta. Transfer yang dibatalkan tidak dihitung." />
              </span>
            </>
          }
          muted
        >
          <div className="flex items-center gap-2">
            <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-100" title="Dikirim">
              <div className={clsx("h-full rounded-full", progress >= 100 ? "bg-emerald-500" : "bg-brand-600")} style={{ width: `${progress}%` }} />
            </div>
            <span className="w-24 text-right text-xs tabular-nums text-slate-600" data-testid="progress">
              {num(r.totals.sent)}/{num(r.totals.requested)} kirim
            </span>
          </div>
          <div className="mt-1 flex items-center gap-2">
            <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-100" title="Diterima">
              <div className={clsx("h-full rounded-full", progressReceived >= 100 ? "bg-emerald-500" : "bg-sky-500")} style={{ width: `${progressReceived}%` }} />
            </div>
            <span className="w-24 text-right text-xs tabular-nums text-slate-600" data-testid="progress-received">
              {num(r.totals.received)}/{num(r.totals.requested)} terima
            </span>
          </div>
          {r.totals.in_transit > 0 && (
            <p className="mt-1 text-xs text-sky-700" data-testid="in-transit">
              {num(r.totals.in_transit)} pcs dalam perjalanan
            </p>
          )}
        </InfoCell>
        {r.completed_at && (
          <InfoCell label="Selesai" muted>
            <span className="text-emerald-700">{r.completed_at}</span>
          </InfoCell>
        )}
        {r.closed_at && (
          <InfoCell label="Ditutup" className="sm:col-span-2" muted>
            <span className="text-rose-600">
              {r.closed_at}
              {r.closer ? ` · ${r.closer}` : ""}
              {r.close_reason ? ` · ${r.close_reason}` : ""}
            </span>
          </InfoCell>
        )}
        {r.notes && (
          <InfoCell label="Catatan" className="sm:col-span-2 lg:col-span-4" muted>
            <span className="whitespace-pre-line">{r.notes}</span>
          </InfoCell>
        )}
      </div>

      <div className="card mb-6">
        <div className="border-b border-slate-100 px-5 py-3">
          <h2 className="text-base font-semibold text-slate-900">Barang Diminta</h2>
          <p className="mt-0.5 text-sm text-slate-500">Dikirim dan diterima dihitung otomatis dari transfer yang memenuhi permintaan ini.</p>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>SKU</th>
                <th className={th}>Produk / Varian</th>
                <th className={`${th} text-right`}>Diminta</th>
                <th className={`${th} text-right`}>Dikirim</th>
                <th className={`${th} text-right`}>
                  Dalam{" "}
                  <span className="whitespace-nowrap">
                    Perjalanan <Hint text="Pcs di transfer yang sudah dikirim tapi belum diterima gudang peminta." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Diterima <Hint text="Jumlah yang sampai di gudang peminta. Bila kurang dari dikirim, selisihnya tercatat di Barang Hilang pada transfernya." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Sisa <Hint text="Diminta dikurangi dikirim. Inilah yang terisi otomatis saat klik Kirim Sebagian." />
                  </span>
                </th>
                <th className={th}>Keterangan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((item) => (
                <tr key={item.id} data-testid="item-row">
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{item.sku}</td>
                  <td className="cell-wrap px-4 py-2.5">
                    <p className="font-medium text-slate-900">{item.product}</p>
                    {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                  </td>
                  <td className="px-4 py-2.5 text-right tabular-nums text-slate-900">
                    {num(item.requested)}
                    {item.unit && <span className="ml-1 text-xs text-slate-500">{item.unit}</span>}
                    {item.requested_label && <p className="text-xs text-slate-400">{item.requested_label}</p>}
                  </td>
                  <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">{num(item.sent)}</td>
                  <td className={clsx("px-4 py-2.5 text-right tabular-nums", item.in_transit > 0 ? "font-medium text-sky-700" : "text-slate-400")}>{item.in_transit > 0 ? num(item.in_transit) : "—"}</td>
                  <td className={clsx("px-4 py-2.5 text-right tabular-nums", item.received < item.sent && item.in_transit === 0 ? "text-rose-600" : "text-slate-700")}>{num(item.received)}</td>
                  <td className={clsx("px-4 py-2.5 text-right font-medium tabular-nums", item.remaining > 0 ? "text-amber-700" : "text-emerald-700")}>{num(item.remaining)}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-600">{item.notes ?? "—"}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t border-slate-200 bg-slate-50 text-[13px]">
              <tr>
                <td colSpan={2} className="px-4 py-2 text-right text-slate-500">
                  Total
                </td>
                <td className="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{num(r.totals.requested)}</td>
                <td className="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{num(r.totals.sent)}</td>
                <td className="px-4 py-2 text-right font-medium tabular-nums text-sky-700">{r.totals.in_transit > 0 ? num(r.totals.in_transit) : "—"}</td>
                <td className="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{num(r.totals.received)}</td>
                <td className="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{num(r.totals.remaining)}</td>
                <td />
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <div className="card mb-6">
        <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 className="text-base font-semibold text-slate-900">Pengiriman</h2>
            <p className="mt-0.5 text-sm text-slate-500">Setiap pengiriman adalah satu Transfer Antar Gudang dengan surat jalannya sendiri; satu transfer bisa memenuhi beberapa permintaan.</p>
          </div>
          {shipments.length > 0 && (
            <AppLink href={data.urls.transfers} className="text-sm text-brand-600 hover:underline">
              Lihat di daftar Transfer
            </AppLink>
          )}
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>No. Transfer</th>
                <th className={th}>Tanggal Kirim</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Dikirim <Hint text="Pcs di transfer ini yang untuk permintaan ini saja." />
                  </span>
                </th>
                <th className={`${th} text-right`}>Diterima</th>
                <th className={th}>Status</th>
                <th className={th}>Dibuat oleh</th>
                <th className={`${th} text-right`}>Surat Jalan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {shipments.map((s) => (
                <tr key={s.id} data-testid="shipment-row">
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                    <AppLink href={s.url} className="hover:text-brand-600">
                      {s.number}
                    </AppLink>
                  </td>
                  <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{s.date}</td>
                  <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">{num(s.qty)}</td>
                  <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                    {s.received_qty === null ? <span className="text-slate-400">—</span> : num(s.received_qty)}
                    {s.received_at && <p className="text-xs text-slate-400">{s.received_at}</p>}
                  </td>
                  <td className="px-4 py-2.5">
                    <DocStatusBadge status={s.status} />
                  </td>
                  <td className="px-4 py-2.5 text-slate-600">{s.creator ?? "—"}</td>
                  <td className="px-4 py-2.5">
                    <div className="flex justify-end">
                      <a href={s.delivery_note_url} target="_blank" rel="noreferrer" className="btn-icon" title="Cetak surat jalan">
                        <PrinterIcon className="size-5" />
                      </a>
                    </div>
                  </td>
                </tr>
              ))}
              {shipments.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-sm text-slate-500">
                    Belum ada pengiriman. {data.can.send ? "Klik Kirim Sebagian / Semua untuk membuka form Transfer yang sudah terisi sisa permintaan." : "Gudang pemasok akan mengirim lewat Transfer Antar Gudang."}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      <ActivityHistory history={data.history} />

      {data.can.close && closeOpen && (
        <div>
          <div className="fixed inset-0 z-[70] bg-black/40" onClick={() => setCloseOpen(false)} />
          <div className="fixed inset-0 z-[80] flex items-center justify-center p-4" onClick={() => setCloseOpen(false)}>
            <div role="dialog" aria-modal="true" data-testid="close-modal" className="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-xl" onClick={(e) => e.stopPropagation()}>
              <h3 className="text-base font-semibold text-slate-900">Tutup {r.number}?</h3>
              <p className="mt-1 text-sm text-slate-600">
                Sisa {num(r.totals.remaining)} pcs yang belum dikirim tidak akan dikirim. Transfer yang sudah berjalan tidak terpengaruh. Permintaan yang ditutup bisa dibuka kembali.
              </p>
              <label htmlFor="close_reason" className="form-label mt-3">
                Alasan (opsional)
              </label>
              <input id="close_reason" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255} className="form-input" placeholder="cth. Stok pemasok habis" autoFocus />
              <div className="mt-5 flex justify-end gap-2">
                <button type="button" className="btn-secondary" onClick={() => setCloseOpen(false)}>
                  Kembali
                </button>
                <DocAction url={`/api/inventory/requests/${r.id}/close`} label="Tutup Permintaan" className="btn-danger" body={{ close_reason: reason }} />
              </div>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
