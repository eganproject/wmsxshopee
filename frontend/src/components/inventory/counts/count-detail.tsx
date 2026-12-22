"use client";

import clsx from "clsx";
import { ArrowLeftIcon, InformationCircleIcon, PrinterIcon } from "@heroicons/react/24/outline";
import type { CountDetail } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { DocStatusBadge, InfoCell } from "../doc-shared";

const th = "h-8 px-4 py-0 font-normal";
const signed = (v: number) => (v > 0 ? `+${num(v)}` : v < 0 ? `−${num(-v)}` : "0");

/** Judul + tombol atas, dipakai lembar draft maupun detail terposting. */
export function CountHeader({ data, children }: { data: CountDetail; children?: React.ReactNode }) {
  const { count: c } = data;

  return (
    <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <h1 className="text-xl font-semibold text-slate-900" data-testid="count-number">
          {c.number}
        </h1>
        <p className="mt-0.5 text-sm text-slate-500">
          Opname {c.warehouse.code} · {c.scope} · {c.date}
        </p>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <AppLink href={data.urls.list} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </AppLink>
        <a href={c.is_draft ? data.urls.sheet : data.urls.sheet_with_system} target="_blank" rel="noreferrer" className="btn-secondary">
          <PrinterIcon className="size-5" /> {c.is_draft ? "Cetak Lembar" : "Cetak"}
        </a>
        {children}
      </div>
    </div>
  );
}

/** Detail opname yang sudah diposting (padanan counts/show.blade.php). */
export function CountDetailView({ data }: { data: CountDetail }) {
  const { count: c, items = [] } = data;

  return (
    <>
      <CountHeader data={data} />

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-3 lg:grid-cols-6">
        <InfoCell label="Status">
          <DocStatusBadge status={c.status} />
        </InfoCell>
        <InfoCell
          label={
            <span className="whitespace-nowrap">
              Dihitung <Hint text="Jumlah baris yang sudah diisi hasil hitung dibanding total baris." />
            </span>
          }
        >
          <span className="tabular-nums">
            {num(c.summary.counted)} / {num(c.summary.total)} baris
          </span>
        </InfoCell>
        <InfoCell
          label={
            <>
              Selisih Lebih /{" "}
              <span className="whitespace-nowrap">
                Kurang <Hint text="Total pcs lebih (hasil hitung di atas sistem) dan kurang (di bawah sistem)." />
              </span>
            </>
          }
        >
          <span className="tabular-nums">
            <span className="text-emerald-600">+{num(c.summary.plus)}</span> / <span className="text-rose-600">{num(c.summary.minus)}</span>
          </span>
        </InfoCell>
        <InfoCell
          label={
            <>
              Mutasi{" "}
              <span className="whitespace-nowrap">
                Penyesuaian <Hint text="Dokumen Penyesuaian stok yang dibuat otomatis dari selisih opname ini." />
              </span>
            </>
          }
        >
          {c.movement ? (
            c.movement.url ? (
              <AppLink href={c.movement.url} className="font-mono text-brand-600 hover:underline">
                {c.movement.number}
              </AppLink>
            ) : (
              <span className="font-mono text-slate-700">{c.movement.number}</span>
            )
          ) : (
            <span className="font-normal text-slate-400">Tidak ada selisih</span>
          )}
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {c.creator ?? "—"} · {c.created_at}
        </InfoCell>
        <InfoCell label="Diposting oleh" muted>
          {c.poster ?? "—"} · {c.posted_at ?? "—"}
        </InfoCell>
        {c.notes && (
          <InfoCell label="Catatan" className="sm:col-span-3 lg:col-span-6" muted>
            <span className="whitespace-pre-line">{c.notes}</span>
          </InfoCell>
        )}
      </div>

      <div className="card">
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>#</th>
                <th className={th}>Lokasi</th>
                <th className={th}>SKU</th>
                <th className={th}>Produk / Varian</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Sistem <Hint text="Saldo stok menurut sistem saat posting." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  Hasil{" "}
                  <span className="whitespace-nowrap">
                    Hitung <Hint text="Jumlah fisik hasil hitung." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Selisih <Hint text="Hasil Hitung dikurangi Sistem. Plus berarti barang lebih, minus berarti barang kurang. Selisih dicatat sebagai Penyesuaian saat posting." />
                  </span>
                </th>
                <th className={th}>
                  Ditaruh ke{" "}
                  <span className="whitespace-nowrap">
                    Bin <Hint text="Bin tujuan untuk stok tanpa bin yang ikut dipindah saat posting." />
                  </span>
                </th>
                <th className={th}>Catatan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((item) => (
                <tr key={item.no} data-testid="item-row">
                  <td className="px-4 py-2.5 text-slate-400">{item.no}</td>
                  <td className={clsx("px-4 py-2.5", item.location ? "font-mono text-slate-700" : "text-slate-400")}>{item.location ?? "Tanpa bin"}</td>
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{item.sku}</td>
                  <td className="cell-wrap px-4 py-2.5">
                    <p className="text-slate-900">{item.product}</p>
                    {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                  </td>
                  <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">{num(item.system_qty)}</td>
                  <td className="px-4 py-2.5 text-right tabular-nums text-slate-900">{item.counted_qty === null ? "—" : num(item.counted_qty)}</td>
                  <td className={clsx("px-4 py-2.5 text-right font-medium tabular-nums", !item.variance ? "text-slate-400" : item.variance > 0 ? "text-emerald-600" : "text-rose-600")}>
                    {item.variance === null ? "Tidak dihitung" : signed(item.variance)}
                  </td>
                  <td className="px-4 py-2.5 font-mono text-slate-700">{item.target ?? ""}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-600">{item.notes ?? ""}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <p className="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
        <InformationCircleIcon className="size-4" /> Kolom Sistem adalah saldo saat posting; stok tiap baris yang dihitung sudah disetel ke hasil hitung.
      </p>
    </>
  );
}
