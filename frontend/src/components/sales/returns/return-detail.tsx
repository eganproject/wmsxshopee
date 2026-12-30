"use client";

import clsx from "clsx";
import {
  ArrowLeftIcon,
  CheckIcon,
  ClipboardDocumentCheckIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  LockClosedIcon,
  PencilSquareIcon,
  PhotoIcon,
  TrashIcon,
} from "@heroicons/react/24/outline";
import type { ReturnDetail } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { AppLink } from "@/components/ui/app-link";
import { ActivityHistory } from "@/components/order-detail/activity-history";
import { DocAction, DocStatusBadge, InfoCell } from "@/components/inventory/doc-shared";

const th = "h-8 px-4 py-0 font-normal";

/** Penunjuk tahap retur: Barang Datang → Sudah Dicek → Selesai. */
function StageSteps({ stages, current }: { stages: ReturnDetail["stages"]; current: number }) {
  return (
    <ol className="flex flex-wrap items-center gap-1 text-xs" data-testid="stage-steps">
      {stages.map((stage, i) => {
        const n = i + 1;
        const done = n < current;
        const active = n === current;
        return (
          <li key={stage.key} className="flex items-center gap-1" title={stage.hint}>
            <span
              className={clsx(
                "flex size-5 items-center justify-center rounded-full text-[11px] font-semibold",
                done ? "bg-emerald-500 text-white" : active ? "bg-slate-900 text-white" : "border border-slate-300 text-slate-400",
              )}
            >
              {done ? <CheckIcon className="size-3" /> : n}
            </span>
            <span className={clsx("whitespace-nowrap", active ? "font-medium text-slate-900" : "text-slate-500")}>{stage.label}</span>
            {n < stages.length && <span className="mx-1 h-px w-5 bg-slate-300" />}
          </li>
        );
      })}
    </ol>
  );
}

/** Detail Retur Penjualan (padanan sales/returns/show.blade.php). */
export function ReturnDetailView({ data }: { data: ReturnDetail }) {
  const { return: r, items, can } = data;
  const base = `/api/sales/returns/${r.id}`;
  const t = r.totals;
  const damagedAll = t.damaged + t.packaging_damaged;
  const unchecked = items.filter((item) => !item.checked).length;
  const confirmMessage =
    `${t.good} barang layak jual akan masuk stok` +
    (t.packaging_damaged ? `, ${t.packaging_damaged} kemasan rusak masuk Stok Rusak` : "") +
    (t.damaged ? `, ${t.damaged} barang rusak masuk Stok Rusak` : "") +
    (t.missing ? `, ${t.missing} barang hilang dicatat tanpa menambah stok` : "") +
    ". Setelah ini dokumen tidak bisa diubah.";

  return (
    <>
      <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h1 className="text-xl font-semibold text-slate-900" data-testid="return-number">
            {r.number}
          </h1>
          <p className="mt-0.5 text-sm text-slate-500">
            Retur dari {r.sender} · {r.order ? r.order.number : "tanpa pesanan"}
          </p>
          <div className="mt-2">
            <StageSteps stages={data.stages} current={r.stage} />
          </div>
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
              confirm={{ title: "Hapus draft?", message: `Draft ${r.number} akan dihapus permanen.`, confirmText: "Hapus" }}
              label={
                <>
                  <TrashIcon className="size-5" /> Hapus
                </>
              }
            />
          )}
          {can.edit && (
            <AppLink href={data.urls.edit} className="btn-secondary" title="Ubah barang yang datang (tahap 1)">
              <PencilSquareIcon className="size-5" /> Edit
            </AppLink>
          )}
          {can.inspect && (
            <AppLink href={data.urls.inspect} className={r.is_draft ? "btn-primary" : "btn-secondary"} data-testid="inspect-link">
              <ClipboardDocumentCheckIcon className="size-5" /> {r.is_draft ? "Inspeksi" : "Ubah Inspeksi"}
            </AppLink>
          )}
          {can.finalize && (
            <DocAction
              url={`${base}/finalize`}
              className="btn-primary"
              disabled={unchecked > 0}
              title={unchecked > 0 ? `${unchecked} barang kondisinya belum lengkap` : undefined}
              confirm={{ title: "Finalisasi retur?", message: confirmMessage, confirmText: "Finalisasi", variant: "primary" }}
              label={
                <>
                  <CheckIcon className="size-5" /> Finalisasi
                </>
              }
            />
          )}
        </div>
      </div>

      <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <div className="card p-4">
          <p className="text-xs text-slate-500">
            <span className="whitespace-nowrap">
              Datang <Hint text="Jumlah barang yang ada di paket retur, dihitung saat barang datang." />
            </span>
          </p>
          <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums" data-testid="total-received">
            {num(t.received)}
          </p>
        </div>
        <div className="card p-4">
          <p className="text-xs text-slate-500">
            Layak Jual (masuk{" "}
            <span className="whitespace-nowrap">
              stok) <Hint text="Barang dalam kondisi baik yang masuk lagi ke stok jual di lokasi bin." />
            </span>
          </p>
          <p className="mt-1 text-2xl font-semibold text-emerald-600 tabular-nums" data-testid="total-good">
            {num(t.good)}
          </p>
        </div>
        <div className="card p-4">
          <p className="text-xs text-slate-500">
            Rusak (masuk Stok{" "}
            <span className="whitespace-nowrap">
              Rusak) <Hint text="Barang rusak / cacat dan barang yang kemasannya rusak. Masuk ke Stok Rusak gudang dan tidak ikut dijual." />
            </span>
          </p>
          <p className={clsx("mt-1 text-2xl font-semibold tabular-nums", damagedAll > 0 ? "text-rose-600" : "text-slate-400")}>{num(damagedAll)}</p>
          {t.packaging_damaged > 0 && <p className="text-xs text-slate-500">termasuk {num(t.packaging_damaged)} kemasan rusak</p>}
          {r.damaged_url && (
            <AppLink href={r.damaged_url} className="text-xs text-brand-600 hover:underline">
              Lihat Stok Rusak
            </AppLink>
          )}
        </div>
        <div className="card p-4">
          <p className="text-xs text-slate-500">
            Hilang (tidak ada di{" "}
            <span className="whitespace-nowrap">
              paket) <Hint text="Barang yang seharusnya ikut kembali tapi tidak ada di paket. Dicatat di laporan Barang Hilang." />
            </span>
          </p>
          <p className={clsx("mt-1 text-2xl font-semibold tabular-nums", t.missing > 0 ? "text-amber-600" : "text-slate-400")}>{num(t.missing)}</p>
        </div>
        <div className="card p-4">
          <p className="text-xs text-slate-500">
            Mutasi{" "}
            <span className="whitespace-nowrap">
              Stok <Hint text="Dokumen Barang Masuk yang tercatat saat retur difinalisasi." />
            </span>
          </p>
          {r.movement ? (
            r.movement.url ? (
              <AppLink href={r.movement.url} className="mt-1 inline-block font-mono text-lg font-semibold text-brand-600 hover:underline">
                {r.movement.number}
              </AppLink>
            ) : (
              <p className="mt-1 font-mono text-lg font-semibold text-slate-900">{r.movement.number}</p>
            )
          ) : (
            <p className="mt-1 text-sm text-slate-400">{r.is_final ? "Tidak ada (tidak ada yang layak jual)" : "Dibuat saat finalisasi"}</p>
          )}
        </div>
      </div>

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <InfoCell label="Status">
          <DocStatusBadge status={r.status} />
          {r.marketplace_status && (
            <p className="mt-1 cursor-help text-xs font-normal text-slate-500" title="Status pengajuan retur di marketplace, diambil saat sinkron.">
              {r.marketplace_status}
            </p>
          )}
        </InfoCell>
        <InfoCell label="Tanggal Retur">{r.date}</InfoCell>
        <InfoCell label="Pesanan Asal">
          {r.order ? (
            <>
              {r.order.url ? (
                <AppLink href={r.order.url} className="font-mono text-brand-600 hover:underline">
                  {r.order.number}
                </AppLink>
              ) : (
                <span className="font-mono text-slate-700">{r.order.number}</span>
              )}
              {r.channel && <p className="text-xs font-normal text-slate-500">{r.channel}</p>}
            </>
          ) : (
            <>
              <span className="text-amber-700">Tanpa pesanan</span>
              {r.channel && <p className="text-xs font-normal text-slate-500">{r.channel}</p>}
            </>
          )}
        </InfoCell>
        <InfoCell label="Pengirim">
          {r.sender}
          {r.sender_phone && <p className="text-xs font-normal text-slate-500">{r.sender_phone}</p>}
        </InfoCell>
        <InfoCell
          label={
            <>
              No. Resi{" "}
              <span className="whitespace-nowrap">
                Retur <Hint text="Nomor resi paket retur dari pembeli ke gudang." />
              </span>
            </>
          }
        >
          <span className="font-mono">{r.tracking ?? "—"}</span>
        </InfoCell>
        <InfoCell label="Gudang Penerima">
          {r.warehouse.code} · {r.warehouse.name}
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {r.creator ?? "—"} · {r.created_at}
        </InfoCell>
        <InfoCell label="Diinspeksi oleh" muted>
          {r.inspected_at ? `${r.inspector ?? "—"} · ${r.inspected_at}` : <span className="text-slate-400">Belum diinspeksi</span>}
        </InfoCell>
        <InfoCell label="Difinalisasi oleh" muted>
          {r.received_at ? `${r.receiver ?? "—"} · ${r.received_at}` : <span className="text-slate-400">Belum difinalisasi</span>}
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
                <th className={th}>Foto</th>
                <th className={th}>SKU</th>
                <th className={th}>Produk / Varian</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Datang <Hint text="Jumlah yang ada di paket (tahap Barang Datang)." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  Layak{" "}
                  <span className="whitespace-nowrap">
                    Jual <Hint text="Barang dalam kondisi baik yang masuk lagi ke stok jual di lokasi bin." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  Kemasan{" "}
                  <span className="whitespace-nowrap">
                    Rusak <Hint text="Barang baik tapi kemasannya rusak. Masuk ke Stok Rusak gudang." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Rusak <Hint text="Barang rusak / cacat. Masuk ke Stok Rusak gudang dan tidak ikut dijual." />
                  </span>
                </th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Hilang <Hint text="Barang yang seharusnya ikut kembali tapi tidak ada di paket. Dicatat di laporan Barang Hilang." />
                  </span>
                </th>
                <th className={th}>
                  Lokasi{" "}
                  <span className="whitespace-nowrap">
                    Bin <Hint text="Bin tempat barang layak jual ditaruh." />
                  </span>
                </th>
                <th className={th}>Alasan</th>
                <th className={th}>Keterangan</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((item) => (
                <tr key={item.no} data-testid="item-row">
                  <td className="px-4 py-2.5 text-slate-400">{item.no}</td>
                  <td className="px-4 py-2.5">
                    {item.photo_url ? (
                      <a href={item.photo_url} target="_blank" rel="noreferrer" className="block size-10 overflow-hidden rounded-md border border-slate-200">
                        {/* eslint-disable-next-line @next/next/no-img-element */}
                        <img src={item.photo_url} alt={`Foto ${item.sku}`} className="size-full object-cover" />
                      </a>
                    ) : (
                      <span className="flex size-10 items-center justify-center rounded-md border border-dashed border-slate-200 text-slate-300">
                        <PhotoIcon className="size-5" />
                      </span>
                    )}
                  </td>
                  <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{item.sku}</td>
                  <td className="cell-wrap px-4 py-2.5">
                    <p className="font-medium text-slate-900">{item.product}</p>
                    {item.name && <p className="text-xs text-slate-500">{item.name}</p>}
                    {item.bundle && <p className="text-xs text-violet-600">Isi paket {item.bundle}</p>}
                    {item.outside_order && (
                      <p className="inline-flex items-center gap-1 text-xs font-medium text-amber-700">
                        <ExclamationTriangleIcon className="size-3.5" /> Di luar pesanan (kelebihan / barang lain di paket)
                      </p>
                    )}
                  </td>
                  <td className="px-4 py-2.5 text-right font-semibold text-slate-900 tabular-nums">
                    {num(item.received)} <span className="text-xs font-normal text-slate-500">{item.unit}</span>
                    {!item.checked && !r.is_final && <p className="text-[11px] font-normal whitespace-nowrap text-amber-600">belum dicek</p>}
                  </td>
                  <td className={clsx("px-4 py-2.5 text-right tabular-nums", item.good > 0 ? "font-semibold text-slate-900" : "text-slate-400")}>{num(item.good)}</td>
                  <td className={clsx("px-4 py-2.5 text-right tabular-nums", item.packaging_damaged > 0 ? "font-semibold text-orange-600" : "text-slate-400")}>{num(item.packaging_damaged)}</td>
                  <td className={clsx("px-4 py-2.5 text-right tabular-nums", item.damaged > 0 ? "font-semibold text-rose-600" : "text-slate-400")}>{num(item.damaged)}</td>
                  <td className={clsx("px-4 py-2.5 text-right tabular-nums", item.missing > 0 ? "font-semibold text-amber-600" : "text-slate-400")}>{num(item.missing)}</td>
                  <td className={clsx("px-4 py-2.5", item.location ? "font-mono text-slate-700" : "text-slate-400")}>{item.location ?? "—"}</td>
                  <td className={clsx("px-4 py-2.5", item.reason ? "text-slate-700" : "text-slate-400")}>{item.reason ?? "—"}</td>
                  <td className="cell-wrap px-4 py-2.5 text-slate-600">{item.notes ?? "—"}</td>
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t border-slate-200 bg-slate-50 text-[13px]">
              <tr>
                <td colSpan={4} className="px-4 py-2 text-right text-slate-500">
                  Total
                </td>
                <td className="px-4 py-2 text-right font-semibold text-slate-900 tabular-nums">{num(t.received)}</td>
                <td className="px-4 py-2 text-right font-semibold text-emerald-700 tabular-nums">{num(t.good)}</td>
                <td className="px-4 py-2 text-right font-semibold text-orange-600 tabular-nums">{num(t.packaging_damaged)}</td>
                <td className="px-4 py-2 text-right font-semibold text-rose-600 tabular-nums">{num(t.damaged)}</td>
                <td className="px-4 py-2 text-right font-semibold text-amber-600 tabular-nums">{num(t.missing)}</td>
                <td colSpan={3} />
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <p className="mt-4 flex items-center gap-1.5 text-xs text-slate-500">
        {r.is_draft ? (
          <>
            <InformationCircleIcon className="size-4" /> Barang di meja retur, stok belum berubah. Klik Inspeksi untuk mengisi kondisi tiap barang.
          </>
        ) : r.is_inspected ? (
          <>
            <InformationCircleIcon className="size-4" /> Barang sudah dicek dan ada di rak retur, stok belum berubah. Klik Finalisasi agar layak jual masuk stok dan rusak masuk Stok Rusak.
          </>
        ) : (
          <>
            <LockClosedIcon className="size-4" /> Retur yang sudah difinalisasi tidak bisa diubah. Untuk koreksi, catat penyesuaian stok.
          </>
        )}
      </p>

      <ActivityHistory history={data.history} />
    </>
  );
}
