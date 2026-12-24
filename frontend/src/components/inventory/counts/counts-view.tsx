"use client";

import Link from "next/link";
import { ClipboardDocumentCheckIcon, EyeIcon, PencilSquareIcon, PrinterIcon } from "@heroicons/react/24/outline";
import type { CountList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { DocStatusBadge } from "../doc-shared";
import { SelectInput } from "@/components/ui/select-input";

export const COUNTS_PATH = "/inventori/opname";
const th = "h-8 px-4 py-0 font-normal";

export function CountsView({ data }: { data: CountList }) {
  const { query } = data;

  return (
    <div className="card">
      <ListFilters path={COUNTS_PATH} search={query.search ?? ""} placeholder="Cari no. opname..." filtered={data.filtered}>
        <SelectInput name="status" defaultValue={query.status ?? ""} className="form-input lg:w-44" aria-label="Status">
          <option value="">Semua status</option>
          {data.options.statuses.map((s) => (
            <option key={s.value} value={s.value}>
              {s.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input lg:w-40" aria-label="Gudang">
          <option value="">Semua gudang</option>
          {data.options.warehouses.map((w) => (
            <option key={w.id} value={w.id}>
              {w.code}
            </option>
          ))}
        </SelectInput>
      </ListFilters>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>No.</th>
              <th className={th}>Tanggal</th>
              <th className={th}>Gudang</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Cakupan <Hint text="Bagian gudang yang dihitung: seluruh gudang, satu zona, atau hanya stok tanpa bin." />
                </span>
              </th>
              <th className={`${th} text-right`}>
                <span className="whitespace-nowrap">
                  Dihitung <Hint text="Jumlah baris yang sudah diisi hasil hitung dibanding total baris di lembar." />
                </span>
              </th>
              <th className={`${th} whitespace-nowrap`}>Dibuat oleh</th>
              <th className={th}>
                <span className="whitespace-nowrap">
                  Status <Hint text="Sedang Dihitung: stok belum berubah. Diposting: selisih sudah dicatat sebagai Penyesuaian." />
                </span>
              </th>
              <th className={`${th} text-right`}>Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((r) => (
              <tr key={r.id} className="hover:bg-slate-50/60" data-testid="row">
                <td className="px-4 py-2.5 font-mono font-medium whitespace-nowrap text-slate-900">
                  <AppLink href={r.url} className="hover:text-brand-600">
                    {r.number}
                  </AppLink>
                </td>
                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{r.date}</td>
                <td className="px-4 py-2.5 text-slate-600">{r.warehouse}</td>
                <td className="cell-wrap px-4 py-2.5 text-slate-600">{r.scope}</td>
                <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums text-slate-700">
                  {num(r.counted)} / {num(r.lines)} baris
                </td>
                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{r.creator ?? "—"}</td>
                <td className="px-4 py-2.5">
                  <DocStatusBadge status={r.status} />
                </td>
                <td className="px-4 py-2.5">
                  <div className="flex justify-end gap-1">
                    <a href={r.sheet_url} target="_blank" rel="noreferrer" className="btn-icon" title="Cetak lembar hitung">
                      <PrinterIcon className="size-5" />
                    </a>
                    <AppLink href={r.url} className="btn-icon" title={r.is_draft ? "Isi hasil hitung" : "Lihat detail"}>
                      {r.is_draft ? <PencilSquareIcon className="size-5" /> : <EyeIcon className="size-5" />}
                    </AppLink>
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && (
              <EmptyState colSpan={8} icon={ClipboardDocumentCheckIcon} title="Belum ada stock opname" description="Buat lembar opname untuk satu gudang, satu zona, atau stok tanpa bin.">
                {data.can.create && (
                  <Link href={`${COUNTS_PATH}/baru`} className="btn-primary">
                    Opname Baru
                  </Link>
                )}
              </EmptyState>
            )}
          </tbody>
        </table>
      </div>
      {data.pagination.last_page > 1 && (
        <ListFooter>
          <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${COUNTS_PATH}${withQuery(query, { page: String(page) })}`} />
        </ListFooter>
      )}
    </div>
  );
}
