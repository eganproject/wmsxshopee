"use client";

import Link from "next/link";
import clsx from "clsx";
import { ArrowUturnLeftIcon, EyeIcon, PencilSquareIcon, PlusIcon, PrinterIcon } from "@heroicons/react/24/outline";
import type { ReturnList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { DocStatusBadge } from "@/components/inventory/doc-shared";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

export const RETURNS_PATH = "/retur";
const th = "h-8 px-4 py-0 font-normal";

/** Daftar Retur Penjualan (padanan sales/returns/index.blade.php). */
export function ReturnsView({ data }: { data: ReturnList }) {
  const { query } = data;
  const submitOnChange = (e: React.ChangeEvent<HTMLInputElement>) => e.currentTarget.form?.requestSubmit();

  return (
    <div className="card">
      <ListFilters path={RETURNS_PATH} search={query.search ?? ""} placeholder="Cari no. retur, resi, SO, pengirim..." filtered={data.filtered}>
        <SelectInput name="status" defaultValue={query.status ?? ""} className="form-input lg:w-32" aria-label="Status">
          <option value="">Semua status</option>
          {data.options.statuses.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput name="source" defaultValue={query.source ?? ""} className="form-input lg:w-40" aria-label="Sumber">
          <option value="">Semua sumber</option>
          {data.options.sources.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input lg:w-36" aria-label="Gudang">
          <option value="">Semua gudang</option>
          {data.options.warehouses.map((w) => (
            <option key={w.id} value={w.id}>
              {w.code}
            </option>
          ))}
        </SelectInput>
        <DateInput type="date" name="from" defaultValue={query.from ?? ""} className="form-input lg:w-36" title="Dari tanggal" aria-label="Dari tanggal" />
        <DateInput type="date" name="to" defaultValue={query.to ?? ""} className="form-input lg:w-36" title="Sampai tanggal" aria-label="Sampai tanggal" />
        <label className="flex items-center gap-1.5 text-sm whitespace-nowrap text-slate-600">
          <input type="checkbox" name="damaged" value="1" className="rounded border-slate-300" defaultChecked={query.damaged === "1"} onChange={submitOnChange} /> Ada rusak
        </label>
        <label className="flex items-center gap-1.5 text-sm whitespace-nowrap text-slate-600">
          <input type="checkbox" name="missing" value="1" className="rounded border-slate-300" defaultChecked={query.missing === "1"} onChange={submitOnChange} /> Ada hilang
        </label>
      </ListFilters>
      <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-2 text-sm">
        <a
          href={data.urls.print_today}
          target="_blank"
          rel="noopener"
          className="btn-secondary"
          title="Cetak daftar retur yang tanggal returnya hari ini, lengkap dengan rincian barang dan kolom cek untuk pengecekan fisik."
          data-testid="print-today"
        >
          <PrinterIcon className="size-5" /> Cetak Retur Hari Ini
        </a>
        {data.filtered && (
          <a href={data.urls.print} target="_blank" rel="noopener" className="btn-secondary" title="Cetak daftar retur sesuai filter yang sedang dipakai (tanggal, status, gudang, pencarian).">
            <PrinterIcon className="size-5" /> Cetak Hasil Filter
          </a>
        )}
        <span className="text-xs text-slate-500">Dokumen pengecekan: tiap retur dengan rincian barang, kolom cek dan catatan.</span>
      </div>

      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>No.</th>
              <th className={th}>Tanggal</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Pesanan <Hint text="Pesanan asal yang diretur. Kosong untuk retur tanpa pesanan." />
                </span>
              </th>
              <th className={th}>Pengirim</th>
              <th className={th}>
                Resi{" "}
                <span className="whitespace-nowrap">
                  Retur <Hint text="Nomor resi paket retur dari pembeli." />
                </span>
              </th>
              <th className={th}>Gudang</th>
              <th className={`${th} text-right`}>
                Layak{" "}
                <span className="whitespace-nowrap">
                  Jual <Hint text="Barang dalam kondisi baik yang masuk lagi ke stok jual di lokasi bin." />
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
                <span className="whitespace-nowrap">
                  Status <Hint text="Draft: stok belum berubah dan masih bisa diubah. Diterima: stok sudah diperbarui dan dokumen terkunci." />
                </span>
              </th>
              <th className={`${th} text-right`}>Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((r) => (
              <tr key={r.id} className="hover:bg-slate-50/60" data-testid="return-row">
                <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                  <AppLink href={r.url} className="hover:text-brand-600">
                    {r.number}
                  </AppLink>
                </td>
                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{r.date}</td>
                <td className="px-4 py-2.5">
                  {r.order ? (
                    <>
                      {r.order.url ? (
                        <AppLink href={r.order.url} className="font-mono text-slate-700 hover:text-brand-600">
                          {r.order.number}
                        </AppLink>
                      ) : (
                        <span className="font-mono text-slate-700">{r.order.number}</span>
                      )}
                      {r.channel && <p className="text-xs text-slate-500">{r.channel}</p>}
                    </>
                  ) : (
                    <span className="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">Tanpa pesanan</span>
                  )}
                </td>
                <td className="cell-wrap px-4 py-2.5 text-slate-700">{r.sender}</td>
                <td className="px-4 py-2.5 font-mono text-xs text-slate-600">{r.tracking ?? "—"}</td>
                <td className="px-4 py-2.5 text-slate-600">{r.warehouse}</td>
                <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">{num(r.good)}</td>
                <td className={clsx("px-4 py-2.5 text-right tabular-nums", r.damaged > 0 ? "text-rose-600" : "text-slate-400")}>{num(r.damaged)}</td>
                <td className={clsx("px-4 py-2.5 text-right tabular-nums", r.missing > 0 ? "font-medium text-amber-600" : "text-slate-400")}>{num(r.missing)}</td>
                <td className="px-4 py-2.5">
                  <DocStatusBadge status={r.status} />
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex justify-end gap-1">
                    {r.is_draft && data.can.create && (
                      <AppLink href={r.edit_url} className="btn-icon" title="Edit">
                        <PencilSquareIcon className="size-5" />
                      </AppLink>
                    )}
                    <AppLink href={r.url} className="btn-icon" title="Lihat detail">
                      <EyeIcon className="size-5" />
                    </AppLink>
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && (
              <EmptyState colSpan={11} icon={ArrowUturnLeftIcon} title="Belum ada retur penjualan" description="Scan resi paket yang kembali untuk mencatat retur.">
                {data.can.create && (
                  <Link href={`${RETURNS_PATH}/baru`} className="btn-primary">
                    <PlusIcon className="size-5" /> Buat Retur
                  </Link>
                )}
              </EmptyState>
            )}
          </tbody>
        </table>
      </div>
      {data.pagination.last_page > 1 && (
        <ListFooter>
          <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${RETURNS_PATH}${withQuery(query, { page: String(page) })}`} />
        </ListFooter>
      )}
    </div>
  );
}
