"use client";

import { ArrowDownOnSquareIcon, ArrowUpOnSquareIcon, CubeIcon, ExclamationTriangleIcon, TableCellsIcon } from "@heroicons/react/24/outline";
import type { DamagedBalanceList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { DAMAGED_PATH } from "./damaged-shared";
import { SelectInput } from "@/components/ui/select-input";

const th = "h-8 px-4 py-0 font-normal";

const CARDS = [
  { key: "qty", label: "Total Rusak", icon: ExclamationTriangleIcon, color: "text-rose-600", hint: "Jumlah pcs barang rusak yang masih tersimpan, sesuai filter gudang." },
  { key: "skus", label: "SKU Rusak", icon: CubeIcon, color: "text-slate-900", hint: "Banyaknya SKU yang saldo rusaknya lebih dari nol." },
  { key: "in", label: "Masuk Bulan Ini", icon: ArrowDownOnSquareIcon, color: "text-amber-600", hint: "Barang rusak yang tercatat masuk bulan berjalan: dari penerimaan, retur, dan Pindah ke Rusak." },
  { key: "out", label: "Keluar Bulan Ini", icon: ArrowUpOnSquareIcon, color: "text-emerald-600", hint: "Barang rusak yang keluar bulan berjalan: retur supplier, pemusnahan, perbaikan, rework." },
] as const;

export function BalancesView({ data }: { data: DamagedBalanceList }) {
  const { query } = data;

  return (
    <>
      <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {CARDS.map((c) => (
          <div key={c.key} className="card flex items-center gap-3 px-4 py-3" data-testid={`summary-${c.key}`}>
            <c.icon className={`size-8 shrink-0 ${c.color} opacity-80`} />
            <div>
              <p className="text-xs text-slate-500">
                {c.label} <Hint text={c.hint} />
              </p>
              <p className={`text-lg font-semibold tabular-nums ${c.color}`}>{num(data.summary[c.key])}</p>
            </div>
          </div>
        ))}
      </div>

      {data.drafts > 0 && (
        <AppLink href={data.urls.drafts} className="mb-4 flex items-center gap-2 rounded-lg bg-amber-50 px-4 py-2.5 text-sm text-amber-800 hover:bg-amber-100" data-testid="drafts-banner">
          <ExclamationTriangleIcon className="size-5 shrink-0" />
          <span>
            <strong>{num(data.drafts)} dokumen</strong> masih draft dan belum mengubah stok rusak. Klik untuk melihat.
          </span>
        </AppLink>
      )}

      <div className="card">
        <ListFilters path={DAMAGED_PATH} search={query.search ?? ""} placeholder="Cari SKU atau nama produk..." filtered={data.filtered} multi>
          <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input lg:w-44" aria-label="Gudang">
            <option value="">Semua gudang</option>
            {data.options.warehouses.map((w) => (
              <option key={w.id} value={w.id}>
                {w.code} · {w.name}
              </option>
            ))}
          </SelectInput>
          <label className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600">
            <input type="checkbox" name="zero" value="1" defaultChecked={query.zero === "1"} className="form-checkbox" /> Tampilkan saldo nol
          </label>
        </ListFilters>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className={th}>SKU</th>
                <th className={th}>Produk</th>
                <th className={th}>Gudang</th>
                <th className={`${th} text-right`}>
                  <span className="whitespace-nowrap">
                    Qty Rusak <Hint text="Barang rusak yang tersimpan di gudang ini, terpisah dari stok baik dan tidak dihitung tersedia untuk pesanan." />
                  </span>
                </th>
                <th className={`${th} text-right`}>Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.rows.map((r) => (
                <tr key={r.id} className="hover:bg-slate-50/60" data-testid="row">
                  <td className="px-4 py-2.5 font-mono font-medium whitespace-nowrap text-slate-900">{r.sku}</td>
                  <td className="cell-wrap px-4 py-2.5">
                    <p className="text-slate-900">{r.product}</p>
                    {r.name && <p className="text-xs text-slate-500">{r.name}</p>}
                  </td>
                  <td className="px-4 py-2.5 text-slate-600">{r.warehouse}</td>
                  <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-rose-600">
                    {num(r.qty)} <span className="text-xs font-normal text-slate-500">{r.unit}</span>
                  </td>
                  <td className="px-4 py-2.5">
                    <div className="flex flex-wrap justify-end gap-1">
                      <AppLink href={r.ledger_url} className="btn-icon" title="Kartu stok rusak">
                        <TableCellsIcon className="size-5" />
                      </AppLink>
                      {r.actions.map((a) => (
                        <AppLink key={a.type} href={a.url} className="btn-secondary px-2.5 py-1 text-xs" title={`Buat dokumen ${a.label} untuk SKU ini`}>
                          {a.label}
                        </AppLink>
                      ))}
                    </div>
                  </td>
                </tr>
              ))}
              {data.rows.length === 0 && (
                <EmptyState
                  colSpan={5}
                  icon={ExclamationTriangleIcon}
                  title={data.filtered ? "Tidak ada stok rusak yang cocok" : "Belum ada stok rusak"}
                  description="Barang rusak masuk dari penerimaan, retur pembeli, atau dokumen Pindah ke Rusak dari rak."
                >
                  {data.urls.intake && (
                    <AppLink href={data.urls.intake} className="btn-primary">
                      Pindah ke Rusak
                    </AppLink>
                  )}
                </EmptyState>
              )}
            </tbody>
          </table>
        </div>
        {data.pagination.last_page > 1 && (
          <ListFooter>
            <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${DAMAGED_PATH}${withQuery(query, { page: String(page) })}`} />
          </ListFooter>
        )}
      </div>
    </>
  );
}
