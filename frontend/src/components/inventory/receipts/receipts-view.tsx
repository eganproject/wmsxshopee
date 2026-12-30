"use client";

import Link from "next/link";
import clsx from "clsx";
import {
    EyeIcon,
    InboxArrowDownIcon,
    PencilSquareIcon,
} from "@heroicons/react/24/outline";
import type { ReceiptList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { DocItemsCell, DocStatusBadge } from "../doc-shared";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const PATH = "/inventori/penerimaan";
const th = "h-8 px-4 py-0 font-normal";

export function ReceiptsView({ data }: { data: ReceiptList }) {
    const { query } = data;

    return (
        <div className="card">
            <ListFilters
                path={PATH}
                search={query.search ?? ""}
                placeholder="Cari no. penerimaan atau PO / surat jalan..."
                filtered={data.filtered}
            >
                <SelectInput
                    name="status"
                    defaultValue={query.status ?? ""}
                    className="form-input lg:w-36"
                    aria-label="Status"
                >
                    <option value="">Semua status</option>
                    {data.options.statuses.map((s) => (
                        <option key={s.value} value={s.value}>
                            {s.label}
                        </option>
                    ))}
                </SelectInput>
                <SelectInput
                    name="supplier"
                    defaultValue={query.supplier ?? ""}
                    className="form-input lg:w-48"
                    aria-label="Supplier"
                >
                    <option value="">Semua supplier</option>
                    {data.options.suppliers.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.name}
                        </option>
                    ))}
                </SelectInput>
                <SelectInput
                    name="warehouse"
                    defaultValue={query.warehouse ?? ""}
                    className="form-input lg:w-40"
                    aria-label="Gudang"
                >
                    <option value="">Semua gudang</option>
                    {data.options.warehouses.map((w) => (
                        <option key={w.id} value={w.id}>
                            {w.code}
                        </option>
                    ))}
                </SelectInput>
                <DateInput
                    type="date"
                    name="from"
                    defaultValue={query.from ?? ""}
                    className="form-input lg:w-40"
                    placeholder="Dari tanggal"
                    title="Tanggal terima dari"
                    aria-label="Dari tanggal"
                />
                <DateInput
                    type="date"
                    name="to"
                    defaultValue={query.to ?? ""}
                    className="form-input lg:w-40"
                    placeholder="Sampai tanggal"
                    title="Tanggal terima sampai"
                    aria-label="Sampai tanggal"
                />
            </ListFilters>
            <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                    <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                        <tr>
                            <th className={th}>No.</th>
                            <th className={th}>Tanggal</th>
                            <th className={th}>Supplier</th>
                            <th className={th}>
                                PO / Surat{" "}
                                <span className="whitespace-nowrap">
                                    Jalan{" "}
                                    <Hint text="Nomor dokumen dari supplier." />
                                </span>
                            </th>
                            <th className={th}>Gudang</th>
                            <th className={th}>
                                <span className="whitespace-nowrap">
                                    Barang{" "}
                                    <Hint text="SKU dalam dokumen beserta jumlahnya (pcs diterima + rusak; draft memakai jumlah dipesan), urut jumlah terbesar. Arahkan kursor untuk nama produk dan daftar lengkap." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>
                                <span className="whitespace-nowrap">
                                    Diterima{" "}
                                    <Hint text="Total barang kondisi baik yang masuk stok." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>
                                <span className="whitespace-nowrap">
                                    Rusak{" "}
                                    <Hint text="Total barang rusak yang masuk Stok Rusak." />
                                </span>
                            </th>
                            <th className={th}>
                                <span className="whitespace-nowrap">
                                    Status{" "}
                                    <Hint text="Draft: belum menambah stok dan masih bisa diubah. Diterima: stok sudah masuk dan dokumen terkunci." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {data.rows.map((r) => (
                            <tr
                                key={r.id}
                                className="hover:bg-slate-50/60"
                                data-testid="row"
                            >
                                <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                                    <AppLink
                                        href={r.url}
                                        className="hover:text-brand-600"
                                    >
                                        {r.number}
                                    </AppLink>
                                </td>
                                <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">
                                    {r.date}
                                </td>
                                <td className="px-4 py-2.5 text-slate-700">
                                    {r.supplier}
                                </td>
                                <td className="px-4 py-2.5 text-slate-600">
                                    {r.reference ?? "—"}
                                </td>
                                <td className="px-4 py-2.5 text-slate-600">
                                    {r.warehouse}
                                </td>
                                <td className="px-4 py-2.5">
                                    <DocItemsCell summary={r.items} />
                                </td>
                                <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                    {num(r.received)}
                                </td>
                                <td
                                    className={clsx(
                                        "px-4 py-2.5 text-right tabular-nums",
                                        r.damaged > 0
                                            ? "text-rose-600"
                                            : "text-slate-400",
                                    )}
                                >
                                    {num(r.damaged)}
                                </td>
                                <td className="px-4 py-2.5">
                                    <DocStatusBadge status={r.status} />
                                </td>
                                <td className="px-4 py-2.5">
                                    <div className="flex justify-end gap-1">
                                        {r.is_draft && data.can.create && (
                                            <AppLink
                                                href={r.edit_url}
                                                className="btn-icon"
                                                title="Edit"
                                            >
                                                <PencilSquareIcon className="size-5" />
                                            </AppLink>
                                        )}
                                        <AppLink
                                            href={r.url}
                                            className="btn-icon"
                                            title="Lihat detail"
                                        >
                                            <EyeIcon className="size-5" />
                                        </AppLink>
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {data.rows.length === 0 && (
                            <EmptyState
                                colSpan={10}
                                icon={InboxArrowDownIcon}
                                title="Belum ada penerimaan barang"
                                description="Catat barang yang datang dari supplier di sini."
                            >
                                {data.can.create && (
                                    <Link
                                        href="/inventori/penerimaan/baru"
                                        className="btn-primary"
                                    >
                                        Catat Penerimaan
                                    </Link>
                                )}
                            </EmptyState>
                        )}
                    </tbody>
                </table>
            </div>
            {data.pagination.last_page > 1 && (
                <ListFooter>
                    <Pagination
                        {...data.pagination}
                        current={data.pagination.current_page}
                        last={data.pagination.last_page}
                        href={(page) =>
                            `${PATH}${withQuery(query, { page: String(page) })}`
                        }
                    />
                </ListFooter>
            )}
        </div>
    );
}
