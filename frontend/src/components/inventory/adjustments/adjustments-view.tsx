"use client";

import Link from "next/link";
import clsx from "clsx";
import { AdjustmentsHorizontalIcon, EyeIcon, PencilSquareIcon } from "@heroicons/react/24/outline";
import type { AdjustmentList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { DocStatusBadge } from "../doc-shared";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const PATH = "/inventori/penyesuaian";
const th = "h-8 px-4 py-0 font-normal";

export function AdjustmentsView({ data }: { data: AdjustmentList }) {
  const { query } = data;
  const active = query.status ?? "";
  const pill = (value: string, label: string, count: number, highlight = false) => (
    <Link
      key={value}
      href={`${PATH}${withQuery(query, { status: value || null, page: null })}`}
      className={clsx(
        "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm",
        active === value ? "border-brand-500 bg-brand-50 text-brand-700" : "border-slate-200 bg-white text-slate-600 hover:bg-slate-50",
      )}
      data-testid="status-pill"
    >
      {label} <span className={clsx("text-xs tabular-nums", highlight ? "rounded-full bg-amber-100 px-1.5 font-semibold text-amber-700" : "opacity-70")}>{num(count)}</span>
    </Link>
  );

  return (
    <>
      {/* Ringkasan per status: klik untuk memfilter. */}
      <div className="mb-4 flex flex-wrap gap-2">
        {pill("", "Semua", data.counts.all)}
        {data.options.statuses.map((s) => pill(s.value, s.label, data.counts[s.value] ?? 0, s.value === "pending" && (data.counts.pending ?? 0) > 0))}
      </div>

      <div className="card">
        <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari no. dokumen, referensi atau SKU..." filtered={data.filtered}>
          {active && <input type="hidden" name="status" value={active} />}
          <SelectInput name="reason" defaultValue={query.reason ?? ""} className="form-input lg:w-52" aria-label="Alasan">
            <option value="">Semua alasan</option>
            {data.options.reasons.map((r) => (
              <option key={r.value} value={r.value}>
                {r.label}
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
                <th className={th}>Gudang</th>
                <th className={th}>Alasan</th>
                <th className={th}>Referensi</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Tambah / Kurang <Hint text="Total pcs yang ditambah dan dikurangi di semua baris dokumen. Jumlah baris ada di ekspor Excel." />
                  </span>
                </th>
                <th className={th}>
                  <span className="whitespace-nowrap">
                    Status <Hint text="Draft dan Menunggu Approval belum mengubah stok. Stok berubah saat Disetujui." />
                  </span>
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
                  <td className="px-4 py-2.5 text-slate-600">{r.warehouse}</td>
                  <td className="min-w-36 px-4 py-2.5 text-slate-700">{r.reason}</td>
                  <td className="px-4 py-2.5 text-slate-600">{r.reference ?? "—"}</td>
                  <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">
                    <span className="text-emerald-600">+{num(r.plus)}</span> <span className="text-slate-300">/</span> <span className="text-rose-600">−{num(r.minus)}</span>
                  </td>
                  <td className="px-4 py-2.5">
                    <DocStatusBadge status={r.status} />
                  </td>
                  <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{r.creator ?? "—"}</td>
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
                <EmptyState
                  colSpan={9}
                  icon={AdjustmentsHorizontalIcon}
                  title="Belum ada penyesuaian stok"
                  description="Buat penyesuaian untuk mengoreksi selisih stok. Stok berubah setelah disetujui."
                >
                  {data.can.create && (
                    <Link href={`${PATH}/baru`} className="btn-primary">
                      Buat Penyesuaian
                    </Link>
                  )}
                </EmptyState>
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
    </>
  );
}
