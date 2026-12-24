"use client";

import clsx from "clsx";
import { ArrowLeftIcon, CheckCircleIcon, CheckIcon, DocumentIcon, PencilSquareIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { DamagedDetailItem, DamagedDocumentDetail } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { ActivityHistory } from "@/components/order-detail/activity-history";
import { DocAction, DocStatusBadge, InfoCell } from "../doc-shared";
import { DamagedTypeBadge } from "./damaged-shared";

const th = "h-8 px-4 py-0 font-normal";

export function DamagedDocumentDetailView({ data }: { data: DamagedDocumentDetail }) {
  const { document: d, can } = data;
  const base = `/api/inventory/damaged/documents/${d.id}`;
  const total = (rows: DamagedDetailItem[]) => rows.reduce((sum, i) => sum + i.qty, 0);

  const table = (title: string, rows: DamagedDetailItem[], column: "from" | "to" | "leftover") => (
    <div className="card mb-6">
      <div className="border-b border-slate-100 px-5 py-3">
        <h2 className="font-semibold text-slate-900">{title}</h2>
      </div>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>#</th>
              <th className={th}>SKU</th>
              <th className={th}>Produk / Varian</th>
              <th className={th}>
                {column === "from" ? (
                  <span className="whitespace-nowrap">
                    Diambil dari <Hint text="Stok rusak gudang, atau stok baik di bin tertentu (Tanpa bin = stok baik di level gudang)." />
                  </span>
                ) : column === "leftover" ? (
                  <span className="whitespace-nowrap">
                    Perlakuan <Hint text="Kembali ke stok rusak: saldo rusak bertambah lagi sebagai part. Dibuang: hanya catatan, stok tidak berubah." />
                  </span>
                ) : (
                  <span className="whitespace-nowrap">
                    Masuk ke <Hint text="Bin stok baik tujuan. Tanpa bin = stok baik di level gudang." />
                  </span>
                )}
              </th>
              <th className={`${th} text-right`}>Jumlah</th>
              <th className={th}>Keterangan</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.map((item) => (
              <tr key={item.no} data-testid="item-row">
                <td className="px-4 py-2.5 text-slate-400">{item.no}</td>
                <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{item.sku}</td>
                <td className="cell-wrap px-4 py-2.5">
                  <p className="font-medium text-slate-900">{item.product}</p>
                  {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                </td>
                <td className="px-4 py-2.5 text-slate-700">
                  {column === "leftover" ? (
                    item.source === "scrap" ? (
                      <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">Dibuang</span>
                    ) : (
                      <span className="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">Kembali ke stok rusak</span>
                    )
                  ) : column === "from" ? (
                    item.source === "damaged" ? (
                      <span className="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-700">Stok rusak</span>
                    ) : (
                      <span>
                        Stok baik · <span className="font-mono">{item.from_location ?? "Tanpa bin"}</span>
                      </span>
                    )
                  ) : (
                    <span className="font-mono">{item.to_location ?? "Tanpa bin"}</span>
                  )}
                </td>
                <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">
                  {num(item.qty)} <span className="text-xs font-normal text-slate-500">{item.unit}</span>
                </td>
                <td className="cell-wrap px-4 py-2.5 text-slate-600">{item.notes ?? "—"}</td>
              </tr>
            ))}
          </tbody>
          <tfoot className="border-t border-slate-200 bg-slate-50 text-sm">
            <tr>
              <td colSpan={4} className="px-4 py-2 text-right text-slate-500">
                Total
              </td>
              <td className="px-4 py-2 text-right font-semibold tabular-nums">{num(total(rows))}</td>
              <td />
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  );

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="flex items-center gap-2 text-xl font-semibold text-slate-900" data-testid="document-number">
            {d.number} <DamagedTypeBadge type={d.type} />
          </h1>
          <p className="mt-0.5 text-sm text-slate-500">{d.type.hint}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <AppLink href={data.urls.list} className="btn-secondary">
            <ArrowLeftIcon className="size-5" /> Kembali
          </AppLink>
          {can.delete && (
            <DocAction
              url={base}
              method="DELETE"
              className="btn-secondary hover:text-rose-600"
              confirm={{ title: "Hapus draft?", message: `Draft ${d.number} akan dihapus permanen.`, confirmText: "Hapus" }}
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
          {can.approve && (
            <DocAction
              url={`${base}/approve`}
              className="btn-primary"
              confirm={{ title: `Setujui ${d.type.label}?`, message: `${d.effect ?? "Stok akan berubah."} Setelah ini dokumen tidak bisa diubah.`, confirmText: "Setujui", variant: "primary" }}
              label={
                <>
                  <CheckIcon className="size-5" /> Setujui
                </>
              }
            />
          )}
        </div>
      </div>

      <p className={clsx("mb-6 flex items-center gap-2 rounded-lg px-4 py-3 text-sm", d.is_draft ? "bg-slate-100 text-slate-700" : "bg-emerald-50 text-emerald-700")} data-testid="status-notice">
        {d.is_draft ? <DocumentIcon className="size-5 shrink-0" /> : <CheckCircleIcon className="size-5 shrink-0" />}
        {d.is_draft ? `Draft: stok belum berubah. Saat disetujui: ${d.effect ?? ""}` : `Disetujui: ${d.effect ?? ""} Dokumen terkunci.`}
      </p>

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <InfoCell label="Status">
          <DocStatusBadge status={d.status} />
        </InfoCell>
        <InfoCell label="Tanggal">{d.date}</InfoCell>
        <InfoCell label="Gudang">
          {d.warehouse.code} · {d.warehouse.name}
        </InfoCell>
        <InfoCell label="Referensi">{d.reference ?? "—"}</InfoCell>
        {d.recipient && <InfoCell label={d.recipient.label}>{d.recipient.name ?? "—"}</InfoCell>}
        <InfoCell
          label={
            <>
              Mutasi{" "}
              <span className="whitespace-nowrap">
                Stok <Hint text="Mutasi stok baik yang tercatat saat dokumen disetujui (bila ada stok baik yang berubah)." />
              </span>
            </>
          }
        >
          {d.movement ? (
            d.movement.url ? (
              <AppLink href={d.movement.url} className="font-mono text-brand-600 hover:underline">
                {d.movement.number}
              </AppLink>
            ) : (
              <span className="font-mono text-slate-700">{d.movement.number}</span>
            )
          ) : (
            <span className="font-normal text-slate-400">{d.is_draft ? "Dibuat saat disetujui" : "Tidak ada"}</span>
          )}
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {d.creator ?? "—"} · {d.created_at}
        </InfoCell>
        {d.approved_at && (
          <InfoCell label="Disetujui oleh" muted>
            {d.approver ?? "—"} · {d.approved_at}
          </InfoCell>
        )}
        {d.notes && (
          <InfoCell label="Catatan" className="sm:col-span-2 lg:col-span-4" muted>
            <span className="whitespace-pre-line">{d.notes}</span>
          </InfoCell>
        )}
      </div>

      {data.summary && (
        <div className="card mb-6 grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-5" data-testid="rework-summary">
          <InfoCell label="Bahan dari stok rusak">{num(data.summary.damaged_in)}</InfoCell>
          <InfoCell label="Bahan dari stok baik">{num(data.summary.good_in)}</InfoCell>
          <InfoCell label="Hasil ke stok baik">{num(data.summary.output)}</InfoCell>
          <InfoCell label="Sisa kembali ke stok rusak">{num(data.summary.kept)}</InfoCell>
          <InfoCell
            label={
              <span className="whitespace-nowrap">
                Dibuang <Hint text="Sisa yang dicatat dibuang. Bahan rusak yang tidak tercatat sebagai sisa dianggap habis terpakai dalam hasil." />
              </span>
            }
          >
            {num(data.summary.scrap)}
            {data.summary.unaccounted > 0 && <span className="ml-1 text-xs font-normal text-slate-400">· terpakai {num(data.summary.unaccounted)}</span>}
          </InfoCell>
        </div>
      )}

      {table(d.type.key === "assembly" ? "Bahan" : "Barang", data.inputs, d.type.key === "repair" ? "to" : "from")}
      {data.outputs.length > 0 && table("Hasil", data.outputs, "to")}
      {data.leftovers.length > 0 && table("Sisa Bahan", data.leftovers, "leftover")}

      <ActivityHistory history={data.history} />
    </>
  );
}
