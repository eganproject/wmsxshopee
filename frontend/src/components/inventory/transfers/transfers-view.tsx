"use client";

import Link from "next/link";
import clsx from "clsx";
import {
    ArrowsRightLeftIcon,
    ExclamationTriangleIcon,
    EyeIcon,
    InboxArrowDownIcon,
    LightBulbIcon,
    PrinterIcon,
    TruckIcon,
} from "@heroicons/react/24/outline";
import type { TransferList } from "@/lib/types";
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

const PATH = "/inventori/transfer";
const th = "h-8 px-4 py-0 font-normal";

export function TransfersView({ data }: { data: TransferList }) {
    const { query } = data;
    const inbox = query.inbox === "1";
    const pills: {
        key: string;
        label: string;
        count: number | null;
        inbox?: boolean;
        title?: string;
    }[] = [
        { key: "", label: "Semua", count: null },
        {
            key: "inbox",
            label: "Perlu diterima",
            count: data.counts.inbox ?? 0,
            inbox: true,
            title: "Dalam Perjalanan ke gudang Anda: tinggal diterima",
        },
        ...data.options.statuses.map((s) => ({
            key: s.value,
            label: s.label,
            count: data.counts[s.value] ?? 0,
        })),
    ];

    return (
        <>
            {data.suggestions.map((group) => (
                <div
                    key={group.warehouse.id}
                    className="card mb-6"
                    data-testid="suggestion"
                >
                    <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                                <LightBulbIcon className="size-5 text-amber-500" />{" "}
                                Saran Isi Ulang {group.warehouse.code}
                            </h2>
                            <p className="mt-0.5 text-sm text-slate-500">
                                Dari gudang cadangan {group.supply}. Dihitung
                                dari pesanan yang kurang dan stok min/maks per
                                SKU, dibulatkan ke koli utuh.
                            </p>
                        </div>
                        {group.create_url && (
                            <AppLink
                                href={group.create_url}
                                className="btn-primary shrink-0"
                            >
                                <TruckIcon className="size-5" /> Buat Transfer
                                dari Saran
                            </AppLink>
                        )}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                                <tr>
                                    <th className={th}>SKU</th>
                                    <th className={`${th} text-right`}>
                                        <span className="whitespace-nowrap">
                                            Tersedia{" "}
                                            <Hint text="Stok tersedia di gudang kecil ini (fisik dikurangi yang dipesan). Minus berarti pesanan melebihi stok." />
                                        </span>
                                    </th>
                                    <th className={`${th} text-right`}>
                                        Dalam{" "}
                                        <span className="whitespace-nowrap">
                                            Perjalanan{" "}
                                            <Hint text="Barang dari transfer yang sudah dikirim tapi belum diterima." />
                                        </span>
                                    </th>
                                    <th className={`${th} text-right`}>
                                        Min /{" "}
                                        <span className="whitespace-nowrap">
                                            Maks{" "}
                                            <Hint text="Batas stok minimum dan target maksimum dari halaman SKU per Gudang. Saran muncul bila tersedia + dalam perjalanan sama atau di bawah Min." />
                                        </span>
                                    </th>
                                    <th className={`${th} text-right`}>
                                        Stok{" "}
                                        <span className="whitespace-nowrap">
                                            Cadangan{" "}
                                            <Hint text="Stok bebas di gudang cadangan yang bisa dikirim." />
                                        </span>
                                    </th>
                                    <th className={`${th} text-right`}>
                                        Saran{" "}
                                        <span className="whitespace-nowrap">
                                            Kirim{" "}
                                            <Hint text="Jumlah yang disarankan untuk dikirim: menutup kekurangan pesanan lalu mengisi sampai Maks, dibulatkan per koli dan dibatasi stok cadangan." />
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {group.rows.map((row) => (
                                    <tr key={row.sku}>
                                        <td className="px-4 py-2.5">
                                            <p className="font-mono text-[13px] text-slate-900">
                                                {row.sku}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {row.name}
                                            </p>
                                            {row.urgent && (
                                                <span className="mt-1 inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs text-rose-700">
                                                    <ExclamationTriangleIcon className="size-3.5" />{" "}
                                                    Ada pesanan menunggu
                                                </span>
                                            )}
                                        </td>
                                        <td
                                            className={clsx(
                                                "px-4 py-2.5 text-right tabular-nums",
                                                row.available < 0
                                                    ? "font-medium text-rose-600"
                                                    : "text-slate-700",
                                            )}
                                        >
                                            {num(row.available)}
                                        </td>
                                        <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">
                                            {row.transit
                                                ? num(row.transit)
                                                : "—"}
                                        </td>
                                        <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">
                                            {row.min === null
                                                ? "—"
                                                : num(row.min)}{" "}
                                            /{" "}
                                            {row.max === null
                                                ? "—"
                                                : num(row.max)}
                                        </td>
                                        <td className="px-4 py-2.5 text-right tabular-nums text-slate-600">
                                            {num(row.source_free)}
                                            {row.source_free_label && (
                                                <p className="text-xs text-slate-400">
                                                    {row.source_free_label}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-slate-900">
                                            {num(row.qty)}
                                            {row.qty ? (
                                                row.qty_label && (
                                                    <p className="text-xs font-normal text-slate-500">
                                                        {row.qty_label}
                                                    </p>
                                                )
                                            ) : (
                                                <p className="text-xs font-normal text-rose-600">
                                                    Stok cadangan habis
                                                </p>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            ))}

            <div className="card">
                <div
                    className="flex flex-wrap gap-2 border-b border-slate-100 px-4 py-3"
                    data-testid="status-pills"
                >
                    {pills.map((pill) => {
                        const active = pill.inbox
                            ? inbox
                            : !inbox && (query.status ?? "") === pill.key;
                        return (
                            <Link
                                key={pill.key}
                                href={`${PATH}${withQuery(query, {
                                    status: pill.inbox
                                        ? null
                                        : pill.key || null,
                                    inbox: pill.inbox ? "1" : null,
                                    page: null,
                                })}`}
                                title={pill.title}
                                className={clsx(
                                    "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium",
                                    active
                                        ? "border-brand-600 bg-brand-600 text-white"
                                        : pill.inbox && (pill.count ?? 0) > 0
                                          ? "border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100"
                                          : "border-slate-200 text-slate-600 hover:bg-slate-50",
                                )}
                            >
                                {pill.inbox && (
                                    <InboxArrowDownIcon className="size-3.5" />
                                )}
                                {pill.label}
                                {pill.count !== null && (
                                    <span
                                        className={clsx(
                                            "rounded-full px-1.5 tabular-nums",
                                            active
                                                ? "bg-white/20"
                                                : pill.inbox && pill.count > 0
                                                  ? "bg-amber-200/70 text-amber-900"
                                                  : "bg-slate-100 text-slate-500",
                                        )}
                                    >
                                        {num(pill.count)}
                                    </span>
                                )}
                            </Link>
                        );
                    })}
                </div>
                <ListFilters
                    path={PATH}
                    search={query.search ?? ""}
                    placeholder="Cari no. transfer, surat jalan (SJ-…), referensi, SKU, atau nama produk..."
                    filtered={data.filtered}
                    wrap
                >
                    {inbox && <input type="hidden" name="inbox" value="1" />}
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
                        name="from"
                        defaultValue={query.from ?? ""}
                        className="form-input lg:w-48"
                        aria-label="Dari gudang"
                        title="Gudang asal (pengirim)"
                    >
                        <option value="">Dari semua gudang</option>
                        {data.options.warehouses.map((w) => (
                            <option key={w.id} value={w.id}>
                                {w.code} · {w.name}
                            </option>
                        ))}
                    </SelectInput>
                    <SelectInput
                        name="to"
                        defaultValue={query.to ?? ""}
                        className="form-input lg:w-48"
                        aria-label="Ke gudang"
                        title="Gudang tujuan (penerima)"
                    >
                        <option value="">Ke semua gudang</option>
                        {data.options.destinations.map((w) => (
                            <option key={w.id} value={w.id}>
                                {w.code} · {w.name}
                            </option>
                        ))}
                    </SelectInput>
                    <SelectInput
                        name="source"
                        defaultValue={query.source ?? ""}
                        className="form-input lg:w-52"
                        aria-label="Sumber"
                        title="Transfer yang memenuhi Permintaan Barang atau transfer manual"
                    >
                        <option value="">Semua sumber</option>
                        {data.options.sources.map((o) => (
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
                        title="Tanggal kirim dari"
                        aria-label="Dari tanggal"
                    />
                    <DateInput
                        type="date"
                        name="date_to"
                        defaultValue={query.date_to ?? ""}
                        className="form-input lg:w-40"
                        placeholder="Sampai tanggal"
                        title="Tanggal kirim sampai"
                        aria-label="Sampai tanggal"
                    />
                    <input
                        type="text"
                        name="request"
                        defaultValue={query.request ?? ""}
                        className="form-input lg:w-44"
                        placeholder="No. permintaan (PB-…)"
                        aria-label="No. permintaan"
                        title="Hanya transfer yang memenuhi permintaan barang ini"
                    />
                </ListFilters>
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                            <tr>
                                <th className={th}>
                                    No. Transfer /{" "}
                                    <span className="whitespace-nowrap">
                                        Surat Jalan{" "}
                                        <Hint text="Nomor surat jalan (SJ-…) dibuat otomatis mengikuti nomor transfer. Cari dengan salah satunya." />
                                    </span>
                                </th>
                                <th className={th}>Tanggal Kirim</th>
                                <th className={th}>Dari</th>
                                <th className={th}>Ke</th>
                                <th className={th}>
                                    <span className="whitespace-nowrap">
                                        Barang{" "}
                                        <Hint text="SKU yang dikirim beserta jumlahnya (pcs), urut jumlah terbesar. Arahkan kursor untuk nama produk dan daftar lengkap." />
                                    </span>
                                </th>
                                <th className={`${th} text-right`}>
                                    Total{" "}
                                    <span className="whitespace-nowrap">
                                        Qty{" "}
                                        <Hint text="Total pcs semua barang di transfer ini." />
                                    </span>
                                </th>
                                <th className={th}>
                                    <span className="whitespace-nowrap">
                                        Status{" "}
                                        <Hint text="Dalam Perjalanan: sudah dikirim, belum diterima. Diterima: stok sudah masuk gudang tujuan. Dibatalkan: stok kembali ke gudang asal." />
                                    </span>
                                </th>
                                <th className={th}>Dibuat oleh</th>
                                <th className={`${th} text-right`}>Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {data.rows.map((r) => (
                                <tr
                                    key={r.id}
                                    className={clsx(
                                        "hover:bg-slate-50/60",
                                        r.can_receive && "bg-amber-50/40",
                                    )}
                                    data-testid="row"
                                    data-receivable={r.can_receive || undefined}
                                >
                                    <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                                        <AppLink
                                            href={r.url}
                                            className="hover:text-brand-600"
                                        >
                                            {r.number}
                                        </AppLink>
                                        <p
                                            className="mt-0.5 text-xs font-normal text-slate-500"
                                            title="Nomor surat jalan"
                                        >
                                            {r.delivery_note}
                                        </p>
                                        {r.requests.length > 0 && (
                                            <p
                                                className="mt-0.5 text-xs font-normal text-sky-700"
                                                title="Memenuhi permintaan barang"
                                            >
                                                {r.requests.join(", ")}
                                            </p>
                                        )}
                                    </td>
                                    <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">
                                        {r.date}
                                    </td>
                                    <td className="px-4 py-2.5 text-slate-700">
                                        {r.from ?? "—"}
                                    </td>
                                    <td className="px-4 py-2.5 text-slate-700">
                                        {r.to ?? "—"}
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <DocItemsCell summary={r.items} />
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                        {num(r.qty)}
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <DocStatusBadge status={r.status} />
                                    </td>
                                    <td className="px-4 py-2.5 text-slate-600">
                                        {r.creator ?? "—"}
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <div className="flex justify-end gap-1">
                                            {r.can_receive && (
                                                <AppLink
                                                    href={`${r.url}#terima`}
                                                    className="btn-icon text-amber-700 hover:bg-amber-100"
                                                    title="Terima kiriman ini"
                                                    data-testid="receive"
                                                >
                                                    <InboxArrowDownIcon className="size-5" />
                                                </AppLink>
                                            )}
                                            <a
                                                href={r.delivery_note_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="btn-icon"
                                                title={`Cetak surat jalan ${r.delivery_note}`}
                                            >
                                                <PrinterIcon className="size-5" />
                                            </a>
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
                                    colSpan={9}
                                    icon={ArrowsRightLeftIcon}
                                    title="Belum ada transfer"
                                    description="Kirim stok dari satu gudang ke gudang lain dengan surat jalan."
                                >
                                    {data.can.create && (
                                        <Link
                                            href="/inventori/transfer/baru"
                                            className="btn-primary"
                                        >
                                            Buat Transfer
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
        </>
    );
}
