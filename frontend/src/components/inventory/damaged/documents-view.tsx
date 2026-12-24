"use client";

import { DocumentTextIcon, EyeIcon, PencilSquareIcon } from "@heroicons/react/24/outline";
import type { DamagedDocumentList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { DocStatusBadge } from "../doc-shared";
import { DAMAGED_PATH, DamagedTypeBadge } from "./damaged-shared";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const PATH = `${DAMAGED_PATH}/dokumen`;
const th = "h-8 px-4 py-0 font-normal";

export function DocumentsView({ data }: { data: DamagedDocumentList }) {
  const { query } = data;

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari no. dokumen, referensi, penerima..." filtered={data.filtered}>
        <SelectInput name="type" defaultValue={query.type ?? ""} className="form-input lg:w-44" aria-label="Jenis">
          <option value="">Semua jenis</option>
          {data.options.types.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput name="status" defaultValue={query.status ?? ""} className="form-input lg:w-36" aria-label="Status">
          <option value="">Semua status</option>
          {data.options.statuses.map((s) => (
            <option key={s.value} value={s.value}>
              {s.label}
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
      </ListFilters>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className={th}>No.</th>
              <th className={th}>Tanggal</th>
              <th className={th}>Jenis</th>
              <th className={th}>Gudang</th>
              <th className={th}>Penerima</th>
              <th className={th}>Referensi</th>
              <th className={`${th} text-right`}>Baris</th>
              <th className={`${th} text-right`}>Total Qty</th>
              <th className={th}>
                Status <Hint text="Draft belum mengubah stok. Stok baik / rusak berubah saat Disetujui." />
              </th>
              <th className={`${th} whitespace-nowrap`}>Dibuat oleh</th>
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
                <td className="px-4 py-2.5">
                  <DamagedTypeBadge type={r.type} />
                </td>
                <td className="px-4 py-2.5 text-slate-600">{r.warehouse ?? "—"}</td>
                <td className="cell-wrap px-4 py-2.5 text-slate-700">{r.recipient ?? "—"}</td>
                <td className="px-4 py-2.5 text-slate-600">{r.reference ?? "—"}</td>
                <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">{num(r.lines)}</td>
                <td className="px-4 py-2.5 text-right font-medium tabular-nums text-slate-900">{num(r.qty)}</td>
                <td className="px-4 py-2.5">
                  <DocStatusBadge status={r.status} />
                </td>
                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{r.creator ?? "—"}</td>
                <td className="px-4 py-2.5">
                  <div className="flex justify-end gap-1">
                    {r.can_edit && (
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
              <EmptyState
                colSpan={11}
                icon={DocumentTextIcon}
                title="Belum ada dokumen barang rusak"
                description="Pindah ke Rusak, Retur ke Supplier, Pemusnahan, Perbaikan, dan Rework / Rakit dicatat sebagai dokumen di sini."
              />
            )}
          </tbody>
        </table>
      </div>
      {data.pagination.last_page > 1 && (
        <ListFooter>
          <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`} />
        </ListFooter>
      )}
    </div>
  );
}
