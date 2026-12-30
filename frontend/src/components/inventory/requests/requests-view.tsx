"use client";

import Link from "next/link";
import clsx from "clsx";
import {
    ClipboardDocumentListIcon,
    ClockIcon,
    EyeIcon,
    TruckIcon,
} from "@heroicons/react/24/outline";
import type { StockRequestList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";
import {
    ListFilters,
    ListFooter,
    SelectAllHeader,
    SelectCell,
    useSelection,
} from "@/components/master/list-tools";
import { DocItemsCell, DocStatusBadge } from "../doc-shared";

const PATH = "/inventori/permintaan";
const th = "h-8 px-4 py-0 font-normal";

/** Daftar Permintaan Barang; centang beberapa PB (pemasok & peminta sama) → satu transfer "Kirim Sebagian". */
export function StockRequestsView({ data }: { data: StockRequestList }) {
    const { query } = data;
    const sendable = data.rows.filter((r) => r.can_send && r.remaining > 0);
    const selection = useSelection(sendable.map((r) => r.id));
    const picked = data.rows.filter((r) => selection.isSelected(r.id));
    const sameRoute =
        picked.length > 0 &&
        picked.every(
            (r) =>
                r.from.id === picked[0].from.id && r.to.id === picked[0].to.id,
        );
    const sendHref = sameRoute
        ? `${data.urls.send}${data.urls.send.includes("?") ? "&" : "?"}request=${picked.map((r) => r.id).join(",")}`
        : null;
    const pills: { key: string; label: string }[] = [
        { key: "", label: "Semua" },
        { key: "open", label: "Masih terbuka" },
        ...data.options.statuses.map((s) => ({ key: s.value, label: s.label })),
    ];

    return (
        <div className="card">
            <div
                className="flex flex-wrap gap-2 border-b border-slate-100 px-4 py-3"
                data-testid="status-pills"
            >
                {pills.map((pill) => {
                    const active = (query.status ?? "") === pill.key;
                    const count =
                        pill.key === ""
                            ? null
                            : pill.key === "open"
                              ? (data.counts.requested ?? 0) +
                                (data.counts.partial ?? 0)
                              : (data.counts[pill.key] ?? 0);
                    return (
                        <Link
                            key={pill.key}
                            href={`${PATH}${withQuery(query, { status: pill.key || null })}`}
                            className={clsx(
                                "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium",
                                active
                                    ? "border-brand-600 bg-brand-600 text-white"
                                    : "border-slate-200 text-slate-600 hover:bg-slate-50",
                            )}
                        >
                            {pill.label}
                            {count !== null && (
                                <span
                                    className={clsx(
                                        "rounded-full px-1.5 tabular-nums",
                                        active
                                            ? "bg-white/20"
                                            : "bg-slate-100 text-slate-500",
                                    )}
                                >
                                    {num(count)}
                                </span>
                            )}
                        </Link>
                    );
                })}
            </div>
            <ListFilters
                path={PATH}
                search={query.search ?? ""}
                placeholder="Cari no. permintaan, referensi, SKU, atau nama produk..."
                filtered={data.filtered}
                wrap
            >
                {query.status && (
                    <input type="hidden" name="status" value={query.status} />
                )}
                <SelectInput
                    name="from"
                    defaultValue={query.from ?? ""}
                    className="form-input lg:w-48"
                    aria-label="Gudang pemasok"
                    title="Gudang pemasok (pengirim)"
                >
                    <option value="">Semua pemasok</option>
                    {data.options.suppliers.map((w) => (
                        <option key={w.id} value={w.id}>
                            {w.code} · {w.name}
                        </option>
                    ))}
                </SelectInput>
                <SelectInput
                    name="to"
                    defaultValue={query.to ?? ""}
                    className="form-input lg:w-48"
                    aria-label="Gudang peminta"
                    title="Gudang peminta (penerima)"
                >
                    <option value="">Semua peminta</option>
                    {data.options.warehouses.map((w) => (
                        <option key={w.id} value={w.id}>
                            {w.code} · {w.name}
                        </option>
                    ))}
                </SelectInput>
                <SelectInput
                    name="due"
                    defaultValue={query.due ?? ""}
                    className="form-input lg:w-52"
                    aria-label="Kebutuhan"
                    title="Berdasarkan tanggal dibutuhkan"
                >
                    <option value="">Semua kebutuhan</option>
                    {data.options.due.map((o) => (
                        <option key={o.value} value={o.value}>
                            {o.label}
                        </option>
                    ))}
                </SelectInput>
                {data.options.creators.length > 1 && (
                    <SelectInput
                        name="creator"
                        defaultValue={query.creator ?? ""}
                        className="form-input lg:w-44"
                        aria-label="Dibuat oleh"
                    >
                        <option value="">Semua pembuat</option>
                        {data.options.creators.map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.name}
                            </option>
                        ))}
                    </SelectInput>
                )}
                <DateInput
                    type="date"
                    name="date_from"
                    defaultValue={query.date_from ?? ""}
                    className="form-input lg:w-40"
                    placeholder="Dari tanggal"
                    title="Tanggal permintaan dari"
                    aria-label="Dari tanggal"
                />
                <DateInput
                    type="date"
                    name="date_to"
                    defaultValue={query.date_to ?? ""}
                    className="form-input lg:w-40"
                    placeholder="Sampai tanggal"
                    title="Tanggal permintaan sampai"
                    aria-label="Sampai tanggal"
                />
            </ListFilters>

            {picked.length > 0 && (
                <div
                    className="flex flex-wrap items-center gap-3 border-b border-slate-100 bg-slate-50 px-4 py-2 text-sm"
                    data-testid="selection-bar"
                >
                    <span className="text-slate-600">
                        <span className="font-semibold text-slate-900">
                            {picked.length}
                        </span>{" "}
                        permintaan dipilih
                    </span>
                    {sendHref ? (
                        <AppLink href={sendHref} className="btn-primary">
                            <TruckIcon className="size-5" /> Kirim Sebagian
                            dalam 1 Transfer
                        </AppLink>
                    ) : (
                        <span className="text-amber-700">
                            Pilih permintaan dengan gudang pemasok dan peminta
                            yang sama untuk dikirim dalam satu surat jalan.
                        </span>
                    )}
                    <button
                        type="button"
                        className="text-slate-500 hover:text-slate-900"
                        onClick={selection.clear}
                    >
                        Batalkan pilihan
                    </button>
                </div>
            )}

            <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                    <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                        <tr>
                            {sendable.length > 0 ? (
                                <SelectAllHeader
                                    checked={selection.allSelected}
                                    onChange={selection.toggleAll}
                                />
                            ) : (
                                <th className="w-10 py-0 pr-0 pl-4" />
                            )}
                            <th className={th}>No. Permintaan</th>
                            <th className={th}>Tanggal</th>
                            <th className={th}>
                                <span className="whitespace-nowrap">
                                    Pemasok → Peminta{" "}
                                    <Hint text="Gudang pemasok mengirim barang ke gudang peminta." />
                                </span>
                            </th>
                            <th className={th}>
                                <span className="whitespace-nowrap">
                                    Barang{" "}
                                    <Hint text="SKU yang diminta beserta jumlahnya (pcs), urut jumlah terbesar. Arahkan kursor untuk nama produk dan daftar lengkap." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>Diminta</th>
                            <th className={`${th} text-right`}>
                                <span className="whitespace-nowrap">
                                    Dikirim{" "}
                                    <Hint text="Total pcs di transfer yang sudah dikirim untuk permintaan ini (transfer batal tidak dihitung)." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>
                                Dalam{" "}
                                <span className="whitespace-nowrap">
                                    Perjalanan{" "}
                                    <Hint text="Pcs di transfer yang sudah dikirim tapi belum diterima gudang peminta." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>Diterima</th>
                            <th className={`${th} text-right`}>
                                <span className="whitespace-nowrap">
                                    Sisa{" "}
                                    <Hint text="Diminta dikurangi dikirim: yang masih harus dikirim gudang pemasok." />
                                </span>
                            </th>
                            <th className={th}>
                                <span className="whitespace-nowrap">
                                    Status{" "}
                                    <Hint text="Diminta: belum ada kiriman. Sebagian: sebagian dikirim / belum semua diterima. Selesai: semua terkirim dan diterima. Ditutup: sisa tidak jadi dikirim." />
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
                                {r.can_send && r.remaining > 0 ? (
                                    <SelectCell
                                        checked={selection.isSelected(r.id)}
                                        onChange={() => selection.toggle(r.id)}
                                    />
                                ) : (
                                    <td className="w-10 py-2.5 pr-0 pl-4" />
                                )}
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
                                    {r.needed_by && (
                                        <p
                                            className={clsx(
                                                "flex items-center gap-1 text-xs",
                                                r.overdue
                                                    ? "text-rose-600"
                                                    : "text-slate-400",
                                            )}
                                            title="Dibutuhkan sebelum tanggal ini"
                                        >
                                            <ClockIcon className="size-3.5" />{" "}
                                            Butuh {r.needed_by}
                                            {r.overdue && (
                                                <span className="font-medium">
                                                    · lewat
                                                </span>
                                            )}
                                        </p>
                                    )}
                                </td>
                                <td
                                    className="px-4 py-2.5 whitespace-nowrap text-slate-700"
                                    title={`${r.from.name ?? r.from.code ?? "—"} → ${r.to.name ?? r.to.code ?? "—"}`}
                                >
                                    {r.from.code ?? "—"}{" "}
                                    <span className="text-slate-400">→</span>{" "}
                                    {r.to.code ?? "—"}
                                </td>
                                <td className="px-4 py-2.5">
                                    <DocItemsCell summary={r.items} />
                                </td>
                                <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                    {num(r.requested)}
                                </td>
                                <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                    {num(r.sent)}
                                </td>
                                <td
                                    className={clsx(
                                        "px-4 py-2.5 text-right tabular-nums",
                                        r.in_transit > 0
                                            ? "font-medium text-sky-700"
                                            : "text-slate-400",
                                    )}
                                    data-testid="in-transit"
                                >
                                    {r.in_transit > 0 ? num(r.in_transit) : "—"}
                                </td>
                                <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                    {num(r.received)}
                                </td>
                                <td
                                    className={clsx(
                                        "px-4 py-2.5 text-right font-medium tabular-nums",
                                        r.remaining > 0
                                            ? "text-amber-700"
                                            : "text-emerald-700",
                                    )}
                                >
                                    {num(r.remaining)}
                                </td>
                                <td className="px-4 py-2.5">
                                    <DocStatusBadge status={r.status} />
                                    {r.status.key === "partial" &&
                                        r.remaining === 0 &&
                                        r.in_transit > 0 && (
                                            <p
                                                className="mt-0.5 text-xs whitespace-nowrap text-slate-500"
                                                title="Semua sudah dikirim; menunggu diterima gudang peminta."
                                            >
                                                menunggu diterima
                                            </p>
                                        )}
                                </td>
                                <td className="px-4 py-2.5">
                                    <div className="flex justify-end gap-1">
                                        {r.can_send && r.remaining > 0 && (
                                            <AppLink
                                                href={`${data.urls.send}${data.urls.send.includes("?") ? "&" : "?"}request=${r.id}`}
                                                className="btn-icon"
                                                title="Kirim sebagian / semua lewat Transfer"
                                            >
                                                <TruckIcon className="size-5" />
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
                                colSpan={12}
                                icon={ClipboardDocumentListIcon}
                                title="Belum ada permintaan barang"
                                description="Gudang peminta mencatat kebutuhannya di sini; gudang pemasok mengirimnya lewat Transfer Antar Gudang."
                            >
                                {data.can.create && (
                                    <Link
                                        href="/inventori/permintaan/baru"
                                        className="btn-primary"
                                    >
                                        Buat Permintaan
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
