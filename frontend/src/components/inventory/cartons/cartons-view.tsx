"use client";

import clsx from "clsx";
import { QrCodeIcon } from "@heroicons/react/24/outline";
import type { CartonList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { SelectInput } from "@/components/ui/select-input";
import { ListFilters, ListFooter } from "@/components/master/list-tools";
import { CartonBadge } from "./carton-badge";

const PATH = "/inventori/koli";
const th = "h-8 px-4 py-0 font-normal";

function Stat({
    label,
    value,
    suffix,
}: {
    label: string;
    value: number;
    suffix?: string;
}) {
    return (
        <div className="card p-4">
            <p className="text-xs text-slate-500">{label}</p>
            <p className="mt-1 text-2xl font-semibold text-slate-900 tabular-nums">
                {num(value)}{" "}
                {suffix && (
                    <span className="text-sm font-normal text-slate-500">
                        {suffix}
                    </span>
                )}
            </p>
        </div>
    );
}

/** Daftar koli berlabel (padanan inventory/cartons/index.blade.php). */
export function CartonsView({ data }: { data: CartonList }) {
    const { query, summary } = data;

    return (
        <>
            <div
                className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4"
                data-testid="carton-summary"
            >
                <Stat label="Koli utuh di rak" value={summary.stored} />
                <Stat label="Koli dibuka" value={summary.opened} />
                <Stat
                    label="Isi koli berisi"
                    value={summary.pcs}
                    suffix="pcs"
                />
                <Stat label="Koli tanpa rak" value={summary.no_bin} />
            </div>
            <div className="card">
                <ListFilters
                    path={PATH}
                    search={query.search ?? ""}
                    placeholder="Cari kode koli, SKU, rak, atau no. penerimaan..."
                    filtered={data.filtered}
                >
                    <SelectInput
                        name="status"
                        defaultValue={query.status ?? ""}
                        className="form-input lg:w-44"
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
                    {query.receipt && (
                        <input
                            type="hidden"
                            name="receipt"
                            value={query.receipt}
                        />
                    )}
                    {query.variant && (
                        <input
                            type="hidden"
                            name="variant"
                            value={query.variant}
                        />
                    )}
                    {query.location && (
                        <input
                            type="hidden"
                            name="location"
                            value={query.location}
                        />
                    )}
                </ListFilters>
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                            <tr>
                                <th className={th}>Kode Koli</th>
                                <th className={th}>SKU / Barang</th>
                                <th className={th}>Gudang</th>
                                <th className={th}>Rak</th>
                                <th className={`${th} text-right`}>
                                    <span className="whitespace-nowrap">
                                        Isi{" "}
                                        <Hint text="Isi sekarang / isi awal koli (pcs)." />
                                    </span>
                                </th>
                                <th className={th}>
                                    <span className="whitespace-nowrap">
                                        Status{" "}
                                        <Hint text="Utuh: belum dibuka. Dibuka: sebagian isi sudah diambil. Dipecah: isinya langsung masuk bin sebagai pcs saat diterima." />
                                    </span>
                                </th>
                                <th className={th}>Asal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {data.rows.map((c) => (
                                <tr
                                    key={c.id}
                                    className="hover:bg-slate-50/60"
                                    data-testid="row"
                                >
                                    <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                                        <AppLink
                                            href={c.url}
                                            className="hover:text-brand-600"
                                        >
                                            {c.code}
                                        </AppLink>
                                    </td>
                                    <td className="cell-wrap px-4 py-2.5">
                                        <p className="font-mono text-slate-900">
                                            {c.sku}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {c.name}
                                        </p>
                                    </td>
                                    <td className="px-4 py-2.5 text-slate-600">
                                        {c.warehouse.code}
                                    </td>
                                    <td
                                        className={clsx(
                                            "px-4 py-2.5",
                                            c.location
                                                ? "font-mono text-slate-700"
                                                : "text-slate-400",
                                        )}
                                    >
                                        {c.location?.code ?? "Tanpa bin"}
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                        {num(c.qty_current)}{" "}
                                        <span className="text-xs text-slate-400">
                                            / {num(c.qty_initial)}
                                        </span>
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <CartonBadge {...c.status} />
                                    </td>
                                    <td className="px-4 py-2.5 text-slate-600">
                                        {c.receipt ? (
                                            c.receipt.url ? (
                                                <AppLink
                                                    href={c.receipt.url}
                                                    className="font-mono text-brand-600 hover:underline"
                                                >
                                                    {c.receipt.number}
                                                </AppLink>
                                            ) : (
                                                <span className="font-mono">
                                                    {c.receipt.number}
                                                </span>
                                            )
                                        ) : c.transfer ? (
                                            c.transfer.url ? (
                                                <AppLink
                                                    href={c.transfer.url}
                                                    className="font-mono text-brand-600 hover:underline"
                                                    title={c.source}
                                                >
                                                    {c.transfer.number}
                                                </AppLink>
                                            ) : (
                                                <span className="font-mono">
                                                    {c.transfer.number}
                                                </span>
                                            )
                                        ) : (
                                            c.source
                                        )}
                                        <span className="block text-xs text-slate-400">
                                            {c.received_at}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                            {data.rows.length === 0 && (
                                <EmptyState
                                    colSpan={7}
                                    icon={QrCodeIcon}
                                    title="Belum ada koli"
                                    description="Koli tercatat saat penerimaan di gudang bermode koli dengan label QR diterima, atau lewat impor koli lama."
                                />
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
        </>
    );
}
