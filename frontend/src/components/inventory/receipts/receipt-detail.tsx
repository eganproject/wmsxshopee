"use client";

import clsx from "clsx";
import { ArrowLeftIcon, CheckIcon, InformationCircleIcon, LockClosedIcon, PaperClipIcon, PencilSquareIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { ReceiptDetail } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { ActivityHistory } from "@/components/order-detail/activity-history";
import { DocAction, DocStatusBadge, InfoCell } from "../doc-shared";

const th = "h-8 px-4 py-0 font-normal";

export function ReceiptDetailView({ data }: { data: ReceiptDetail }) {
  const { receipt: r, items, can } = data;

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900" data-testid="receipt-number">
            {r.number}
          </h1>
          <p className="mt-0.5 text-sm text-slate-500">Penerimaan dari {r.supplier.name}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <AppLink href={data.urls.list} className="btn-secondary">
            <ArrowLeftIcon className="size-5" /> Kembali
          </AppLink>
          {can.delete && (
            <DocAction
              url={`/api/inventory/receipts/${r.id}`}
              method="DELETE"
              className="btn-secondary hover:text-rose-600"
              confirm={{ title: "Hapus draft?", message: `Draft ${r.number} akan dihapus permanen.`, confirmText: "Hapus" }}
              label={
                <>
                  <TrashIcon className="size-5" /> Hapus
                </>
              }
            />
          )}
          {can.edit && (
            <AppLink href={data.urls.edit} className="btn-secondary">
              <PencilSquareIcon className="size-5" /> Edit
            </AppLink>
          )}
          {can.receive && (
            <DocAction
              url={`/api/inventory/receipts/${r.id}/receive`}
              className="btn-primary"
              confirm={{
                title: "Konfirmasi diterima?",
                message: `Stok ${r.totals.received} barang kondisi baik akan masuk ke lokasi bin. Setelah ini dokumen tidak bisa diubah.`,
                confirmText: "Terima",
                variant: "primary",
              }}
              label={
                <>
                  <CheckIcon className="size-5" /> Terima
                </>
              }
            />
          )}
        </div>
      </div>

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <InfoCell label="Status">
          <DocStatusBadge status={r.status} />
        </InfoCell>
        <InfoCell label="Tanggal Terima">{r.date}</InfoCell>
        <InfoCell label="Supplier">
          {r.supplier.name}
          <p className="font-mono text-xs font-normal text-slate-500">{r.supplier.code}</p>
        </InfoCell>
        <InfoCell
          label={
            <>
              Gudang{" "}
              <span className="whitespace-nowrap">
                Tujuan <Hint text="Gudang yang menerima barang ini." />
              </span>
            </>
          }
        >
          {r.warehouse.code} · {r.warehouse.name}
        </InfoCell>
        <InfoCell
          label={
            <>
              No. PO / Surat{" "}
              <span className="whitespace-nowrap">
                Jalan <Hint text="Nomor dokumen dari supplier untuk pencocokan." />
              </span>
            </>
          }
        >
          {r.reference ?? "—"}
        </InfoCell>
        <InfoCell label="Lampiran" muted>
          {r.attachment ? (
            <a href={r.attachment.url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-brand-600 hover:underline">
              <PaperClipIcon className="size-4" /> {r.attachment.label}
            </a>
          ) : (
            <span className="text-slate-400">—</span>
          )}
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {r.creator ?? "—"} · {r.created_at}
        </InfoCell>
        <InfoCell
          label={
            <>
              Diterima{" "}
              <span className="whitespace-nowrap">
                oleh <Hint text="Orang yang mengonfirmasi penerimaan. Nomor di bawahnya adalah dokumen mutasi stok yang tercatat." />
              </span>
            </>
          }
          muted
        >
          {r.received_at ? (
            <>
              {r.receiver ?? "—"} · {r.received_at}
              {r.movement && (
                <p className="font-mono text-xs">
                  {r.movement.url ? (
                    <AppLink href={r.movement.url} className="text-brand-600 hover:underline">
                      {r.movement.number}
                    </AppLink>
                  ) : (
                    <span className="text-slate-600">{r.movement.number}</span>
                  )}
                </p>
              )}
              {r.damaged_url && (
                <p className="text-xs">
                  <a href={r.damaged_url} className="text-brand-600 hover:underline">
                    {r.totals.damaged} rusak di Stok Rusak
                  </a>
                </p>
              )}
            </>
          ) : (
            <span className="text-slate-400">Belum diterima</span>
          )}
        </InfoCell>
        {r.notes && (
          <InfoCell label="Catatan" className="sm:col-span-2 lg:col-span-4" muted>
            <span className="whitespace-pre-line">{r.notes}</span>
          </InfoCell>
        )}
      </div>

      <div className="card">
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>#</th>
                <th className={th}>SKU</th>
                <th className={th}>Produk / Varian</th>
                {r.has_ordered && (
                  <th className={`${th} text-right`}>
                    <span className="whitespace-nowrap">
                      Dipesan <Hint text="Jumlah yang dipesan ke supplier." />
                    </span>
                  </th>
                )}
                {r.has_cartons && (
                  <th className={th}>
                    <span className="whitespace-nowrap">
                      Koli <Hint text="Rincian koli yang diterima: jumlah koli dan isi tiap koli (boleh berbeda) ditambah pcs lepas. Totalnya = Diterima Baik." />
                    </span>
                  </th>
                )}
                <th className={`${th} text-right`}>
                  Diterima{" "}
                  <span className="whitespace-nowrap">
                    Baik <Hint text="Barang kondisi baik yang masuk stok di lokasi bin." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Rusak <Hint text="Barang rusak yang masuk Stok Rusak gudang." />
                  </span>
                </th>
                {r.has_ordered && (
                  <th className={`${th} text-right`}>
                    <span className="whitespace-nowrap">
                      Selisih <Hint text="(Diterima Baik + Rusak) dikurangi Dipesan. Negatif berarti kiriman kurang dari pesanan." />
                    </span>
                  </th>
                )}
                <th className={th}>
                  Lokasi{" "}
                  <span className="whitespace-nowrap">
                    Bin <Hint text="Bin tempat barang ditaruh. Tanpa bin berarti stok belum ditaruh di rak." />
                  </span>
                </th>
                <th className={th}>Keterangan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((item) => (
                <tr key={item.no} data-testid="item-row">
                  <td className="px-4 py-2.5 text-slate-400">{item.no}</td>
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{item.sku}</td>
                  <td className="cell-wrap px-4 py-2.5">
                    <p className="font-medium text-slate-900">{item.product}</p>
                    {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                  </td>
                  {r.has_ordered && <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">{item.qty_ordered === null ? "—" : num(item.qty_ordered)}</td>}
                  {r.has_cartons && (
                    <td className="cell-wrap px-4 py-2.5 text-slate-600" data-testid="cartons">
                      {item.cartons ?? "—"}
                    </td>
                  )}
                  <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">
                    {num(item.qty_received)} <span className="text-xs font-normal text-slate-500">{item.unit}</span>
                  </td>
                  <td className={clsx("px-4 py-2.5 text-right tabular-nums", item.qty_damaged > 0 ? "text-rose-600" : "text-slate-400")}>{num(item.qty_damaged)}</td>
                  {r.has_ordered && (
                    <td
                      className={clsx(
                        "px-4 py-2.5 text-right font-medium tabular-nums",
                        item.variance === null ? "text-slate-400" : item.variance < 0 ? "text-rose-600" : item.variance > 0 ? "text-amber-600" : "text-emerald-600",
                      )}
                    >
                      {item.variance === null ? "—" : item.variance > 0 ? `+${item.variance}` : item.variance}
                    </td>
                  )}
                  <td className={clsx("px-4 py-2.5", item.location ? "font-mono text-slate-700" : "text-slate-400")}>{item.location ?? "Tanpa bin"}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-600">{item.notes ?? "—"}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t border-slate-200 bg-slate-50 text-[13px]">
              <tr>
                <td colSpan={3} className="px-4 py-2 text-right text-slate-500">
                  Total
                </td>
                {r.has_ordered && <td className="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{num(r.totals.ordered)}</td>}
                {r.has_cartons && <td className="px-4 py-2 font-medium tabular-nums text-slate-700">{num(r.cartons_total)} koli</td>}
                <td className="px-4 py-2 text-right font-semibold tabular-nums text-slate-900">{num(r.totals.received)}</td>
                <td className="px-4 py-2 text-right font-medium tabular-nums text-slate-700">{num(r.totals.damaged)}</td>
                <td colSpan={r.has_ordered ? 3 : 2} />
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <p className="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
        {r.is_draft ? (
          <>
            <InformationCircleIcon className="size-4" /> Stok belum bertambah. Klik Terima setelah barang dicek dan ditaruh di lokasi bin.
          </>
        ) : (
          <>
            <LockClosedIcon className="size-4" /> Penerimaan yang sudah diterima tidak bisa diubah. Untuk koreksi, catat penyesuaian stok.
          </>
        )}
      </p>

      <ActivityHistory history={data.history} />
    </>
  );
}
