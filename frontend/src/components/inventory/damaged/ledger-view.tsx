"use client";

import { TableCellsIcon } from "@heroicons/react/24/outline";
import type { DamagedLedgerList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { DAMAGED_PATH, DamagedTypeBadge } from "./damaged-shared";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const PATH = `${DAMAGED_PATH}/kartu`;
const th = "h-8 px-4 py-0 font-normal";

export function LedgerView({ data }: { data: DamagedLedgerList }) {
  const { query } = data;

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari SKU, produk, atau no. dokumen..." filtered={data.filtered} multi>
        {query.variant && <input type="hidden" name="variant" value={query.variant} />}
        <SelectInput name="type" defaultValue={query.type ?? ""} className="form-input lg:w-44" aria-label="Jenis">
          <option value="">Semua jenis</option>
          {data.options.types.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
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
              <th className={th}>Tanggal</th>
              <th className={th}>Jenis</th>
              <th className={th}>Dokumen</th>
              <th className={th}>SKU</th>
              <th className={th}>Produk</th>
              <th className={th}>Gudang</th>
              <th className={`${th} text-right`}>
                Masuk <Hint text="Barang rusak bertambah: dari penerimaan, retur pembeli, atau Pindah ke Rusak." />
              </th>
              <th className={`${th} text-right`}>
                Keluar <Hint text="Barang rusak berkurang: retur ke supplier, pemusnahan, perbaikan, atau dipakai rework / rakit." />
              </th>
              <th className={th}>Keterangan</th>
              <th className={th}>Oleh</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((r) => (
              <tr key={r.id} className="hover:bg-slate-50/60" data-testid="row">
                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{r.date}</td>
                <td className="px-4 py-2.5">
                  <DamagedTypeBadge type={r.type} />
                </td>
                <td className="px-4 py-2.5 font-mono whitespace-nowrap">
                  {r.source_url ? (
                    <AppLink href={r.source_url} className="text-brand-600 hover:underline">
                      {r.reference ?? "Lihat"}
                    </AppLink>
                  ) : (
                    <span className="text-slate-600">{r.reference ?? "—"}</span>
                  )}
                </td>
                <td className="px-4 py-2.5 font-mono font-medium whitespace-nowrap text-slate-900">{r.sku}</td>
                <td className="cell-wrap px-4 py-2.5">
                  <p className="text-slate-900">{r.product}</p>
                  {r.name && <p className="text-xs text-slate-500">{r.name}</p>}
                </td>
                <td className="px-4 py-2.5 text-slate-600">{r.warehouse}</td>
                <td className="px-4 py-2.5 text-right tabular-nums text-amber-600">{r.in ? `+${num(r.in)}` : <span className="text-slate-300">—</span>}</td>
                <td className="px-4 py-2.5 text-right tabular-nums text-emerald-600">{r.out ? `−${num(r.out)}` : <span className="text-slate-300">—</span>}</td>
                <td className="cell-wrap px-4 py-2.5 text-slate-600">{r.notes ?? "—"}</td>
                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{r.creator ?? "—"}</td>
              </tr>
            ))}
            {data.rows.length === 0 && (
              <EmptyState colSpan={10} icon={TableCellsIcon} title="Belum ada riwayat stok rusak" description="Setiap barang rusak yang masuk atau keluar tercatat di sini dengan dokumen sumbernya." />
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
