import Link from "next/link";
import clsx from "clsx";
import { ArrowsRightLeftIcon, DocumentDuplicateIcon, HandRaisedIcon } from "@heroicons/react/24/outline";
import type { PageInfo, QcDuplicateLog, QcManualLog, QcSubstitutionLog, Query } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { OrderLink } from "./qc-page";

const th = "h-8 px-4 py-0 font-normal";

export function LogPagination({ pagination, query, path }: { pagination: PageInfo; query: Query; path: string }) {
  if (pagination.last_page <= 1) return null;

  return (
    <div className="border-t border-slate-100 px-5 py-4">
      <Pagination
        current={pagination.current_page}
        last={pagination.last_page}
        total={pagination.total}
        from={pagination.from}
        to={pagination.to}
        href={(page) => `${path}${withQuery(query, { page: String(page) })}`}
      />
    </div>
  );
}

export function SubstitutionsTable({ data }: { data: QcSubstitutionLog }) {
  return (
    <div className="overflow-x-auto">
      <table className="min-w-full text-sm">
        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
          <tr>
            <th className={th}>Waktu</th>
            <th className={th}>Pesanan</th>
            <th className={th}>SKU Asal</th>
            <th className={th}>SKU Pengganti</th>
            <th className={clsx(th, "text-right")}>Qty</th>
            <th className={th}>Alasan</th>
            <th className={th}>Oleh</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {data.rows.map((row) => (
            <tr key={row.id} className="hover:bg-slate-50/60">
              <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{row.at}</td>
              <td className="px-4 py-2.5 font-mono">
                <OrderLink order={row.order} />
                {row.order?.tracking_number && <p className="text-xs text-slate-500">{row.order.tracking_number}</p>}
                {row.order?.warehouse && <p className="text-xs text-slate-400">{row.order.warehouse}</p>}
              </td>
              <td className="px-4 py-2.5">
                <p className="font-mono text-slate-700">{row.from.sku ?? "—"}</p>
                <p className="text-xs text-slate-500">{row.from.name}</p>
              </td>
              <td className="px-4 py-2.5">
                <p className="font-mono font-medium text-slate-900">{row.to.sku ?? "—"}</p>
                <p className="text-xs text-slate-500">{row.to.name}</p>
              </td>
              <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">{num(row.qty)}</td>
              <td className="cell-wrap px-4 py-2.5 text-slate-700">{row.reason}</td>
              <td className="px-4 py-2.5 text-slate-600">{row.user ?? "—"}</td>
            </tr>
          ))}
          {data.rows.length === 0 && <EmptyState colSpan={7} icon={ArrowsRightLeftIcon} title="Belum ada substitusi" description="Barang yang diganti SKU lain saat QC akan tercatat di sini." />}
        </tbody>
      </table>
    </div>
  );
}

export function ManualStats({ data }: { data: QcManualLog }) {
  if (data.by_user.length === 0) return null;

  return (
    <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      {data.by_user.map((stat) => (
        <Link
          key={stat.user_id}
          href={`/qc/hitung-manual${withQuery(data.query, { user: String(stat.user_id) })}`}
          className={clsx("card flex items-center gap-3 px-4 py-3 hover:bg-slate-50", data.query.user === String(stat.user_id) && "ring-2 ring-brand-200")}
        >
          <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600">
            <HandRaisedIcon className="size-5" />
          </span>
          <div className="min-w-0">
            <p className="truncate text-sm font-medium text-slate-900">{stat.name ?? "—"}</p>
            <p className="text-xs text-slate-500">
              {num(stat.rows)} kali · {num(stat.qty)} pcs tanpa scan
            </p>
          </div>
        </Link>
      ))}
    </div>
  );
}

export function ManualTable({ data }: { data: QcManualLog }) {
  return (
    <div className="overflow-x-auto">
      <table className="min-w-full text-sm">
        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
          <tr>
            <th className={th}>Waktu</th>
            <th className={th}>Pesanan</th>
            <th className={th}>SKU</th>
            <th className={clsx(th, "text-right")}>
              <span className="whitespace-nowrap">
                Qty Manual <Hint text="Jumlah yang dihitung dengan tombol + / −, bukan hasil scan barcode." />
              </span>
            </th>
            <th className={th}>Alasan</th>
            <th className={th}>Sumber</th>
            <th className={th}>Oleh</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {data.rows.map((row) => (
            <tr key={row.id} className="hover:bg-slate-50/60">
              <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{row.at}</td>
              <td className="px-4 py-2.5 font-mono">
                <OrderLink order={row.order} />
                {row.order?.tracking_number && <p className="text-xs text-slate-500">{row.order.tracking_number}</p>}
                {row.order?.warehouse && <p className="text-xs text-slate-400">{row.order.warehouse}</p>}
              </td>
              <td className="px-4 py-2.5">
                <p className="font-mono font-medium text-slate-900">{row.variant.sku ?? "—"}</p>
                <p className="text-xs text-slate-500">{row.variant.name}</p>
              </td>
              <td className="px-4 py-2.5 text-right text-base font-semibold tabular-nums text-amber-700">{num(row.qty)}</td>
              <td className="cell-wrap px-4 py-2.5 text-slate-700">{row.reason ?? "—"}</td>
              <td className="px-4 py-2.5 text-slate-600">{row.source}</td>
              <td className="px-4 py-2.5 text-slate-600">{row.user ?? "—"}</td>
            </tr>
          ))}
          {data.rows.length === 0 && <EmptyState colSpan={7} icon={HandRaisedIcon} title="Belum ada hitung manual" description="Barang yang dihitung tanpa scan saat QC akan tercatat di sini." />}
        </tbody>
      </table>
    </div>
  );
}

export function DuplicatesTable({ data }: { data: QcDuplicateLog }) {
  return (
    <div className="overflow-x-auto">
      <table className="min-w-full text-sm">
        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
          <tr>
            <th className={th}>Waktu</th>
            <th className={th}>Kode Di-scan</th>
            <th className={th}>Tempat Scan</th>
            <th className={th}>Pesanan</th>
            <th className={th}>
              <span className="whitespace-nowrap">
                Status Saat Itu <Hint text="Status pesanan ketika resinya di-scan ulang." />
              </span>
            </th>
            <th className={th}>Gudang</th>
            <th className={th}>Oleh</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {data.rows.map((row) => (
            <tr key={row.id} className="hover:bg-slate-50/60">
              <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{row.at}</td>
              <td className="px-4 py-2.5 font-mono font-medium text-slate-900">{row.code}</td>
              <td className="px-4 py-2.5 text-slate-700">{row.context}</td>
              <td className="px-4 py-2.5 font-mono">
                <OrderLink order={row.order} />
              </td>
              <td className="px-4 py-2.5 text-slate-700">{row.order_status}</td>
              <td className="px-4 py-2.5 text-slate-600">{row.warehouse ?? "—"}</td>
              <td className="px-4 py-2.5 text-slate-600">{row.user ?? "—"}</td>
            </tr>
          ))}
          {data.rows.length === 0 && <EmptyState colSpan={7} icon={DocumentDuplicateIcon} title="Tidak ada scan ganda" description="Belum ada resi yang di-scan ulang pada rentang tanggal ini." />}
        </tbody>
      </table>
    </div>
  );
}
