"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
    ArrowLeftIcon,
    ArrowsRightLeftIcon,
    MinusCircleIcon,
    QrCodeIcon,
} from "@heroicons/react/24/outline";
import type { CartonDetail, MasterResult } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { SelectInput } from "@/components/ui/select-input";
import { useToast } from "@/components/ui/toast";
import { InfoCell } from "../doc-shared";
import { CartonBadge } from "./carton-badge";

const th = "h-8 px-4 py-0 font-normal";

/** Detail koli: isi, rak, riwayat; form ambil sebagian isi dan pindah rak (hak cartons.manage). */
export function CartonDetailView({ data }: { data: CartonDetail }) {
    const { carton: c, events, can } = data;
    const router = useRouter();
    const toast = useToast();
    const [, startTransition] = useTransition();
    const [takeQty, setTakeQty] = useState("");
    const [takeNotes, setTakeNotes] = useState("");
    const [toLocation, setToLocation] = useState("");
    const [moveNotes, setMoveNotes] = useState("");
    const [busy, setBusy] = useState<"take" | "move" | null>(null);
    const [errors, setErrors] = useState<Record<string, string[]>>({});

    const run = async (
        kind: "take" | "move",
        body: Record<string, unknown>,
    ) => {
        setBusy(kind);
        setErrors({});
        try {
            const result = await clientApi<MasterResult>(
                `/api/inventory/cartons/${c.id}/${kind}`,
                { method: "POST", json: body },
            );
            toast.push(result.type, result.message);
            if (result.type !== "error") {
                setTakeQty("");
                setTakeNotes("");
                setToLocation("");
                setMoveNotes("");
                startTransition(() => router.refresh());
            }
        } catch (e) {
            if (e instanceof ClientApiError && e.status === 422) {
                setErrors(e.errors);
                toast.push(
                    "error",
                    Object.values(e.errors).flat()[0] ?? "Periksa isian.",
                );
            } else
                toast.push(
                    "error",
                    e instanceof Error ? e.message : "Gagal memproses.",
                );
        } finally {
            setBusy(null);
        }
    };

    return (
        <>
            <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h1
                        className="font-mono text-xl font-semibold text-slate-900"
                        data-testid="carton-code"
                    >
                        {c.code}
                    </h1>
                    <p className="mt-0.5 text-sm text-slate-500">
                        <span className="font-mono">{c.sku}</span> · {c.name}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <AppLink href={data.urls.list} className="btn-secondary">
                        <ArrowLeftIcon className="size-5" /> Kembali
                    </AppLink>
                    {data.urls.labels && (
                        <a
                            href={data.urls.labels}
                            target="_blank"
                            rel="noreferrer"
                            className="btn-secondary"
                        >
                            <QrCodeIcon className="size-5" /> Cetak Label
                        </a>
                    )}
                </div>
            </div>

            <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-2 lg:grid-cols-4">
                <InfoCell label="Status">
                    <CartonBadge {...c.status} />
                    <p className="mt-1 text-xs font-normal text-slate-500">
                        {c.status.hint}
                    </p>
                </InfoCell>
                <InfoCell label="Isi sekarang">
                    <span
                        className="text-2xl tabular-nums"
                        data-testid="carton-qty"
                    >
                        {num(c.qty_current)}
                    </span>{" "}
                    <span className="text-sm font-normal text-slate-500">
                        / {num(c.qty_initial)} pcs
                    </span>
                </InfoCell>
                <InfoCell label="Gudang · Rak">
                    {c.warehouse.code} ·{" "}
                    <span
                        className={clsx(
                            c.location ? "font-mono" : "text-slate-400",
                        )}
                    >
                        {c.location?.code ?? "Tanpa bin"}
                    </span>
                    {data.urls.bin && (
                        <p className="text-xs font-normal">
                            <AppLink
                                href={data.urls.bin}
                                className="text-brand-600 hover:underline"
                            >
                                Lihat isi bin
                            </AppLink>
                        </p>
                    )}
                </InfoCell>
                <InfoCell label="Asal" muted>
                    {c.source}
                    {c.receipt && (
                        <>
                            {" · "}
                            {c.receipt.url ? (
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
                            )}
                        </>
                    )}
                    {!c.receipt && c.transfer && (
                        <>
                            {" · "}
                            {c.transfer.url ? (
                                <AppLink
                                    href={c.transfer.url}
                                    className="font-mono text-brand-600 hover:underline"
                                >
                                    {c.transfer.number}
                                </AppLink>
                            ) : (
                                <span className="font-mono">
                                    {c.transfer.number}
                                </span>
                            )}
                        </>
                    )}
                    <p className="text-xs">
                        {c.received_at ?? "—"} · {c.creator ?? "—"}
                    </p>
                    {data.urls.stock_card && (
                        <p className="text-xs">
                            <AppLink
                                href={data.urls.stock_card}
                                className="text-brand-600 hover:underline"
                            >
                                Kartu stok SKU ini
                            </AppLink>
                        </p>
                    )}
                </InfoCell>
                {c.notes && (
                    <InfoCell
                        label="Catatan"
                        className="sm:col-span-2 lg:col-span-4"
                        muted
                    >
                        {c.notes}
                    </InfoCell>
                )}
            </div>

            {(can.take || can.move) && (
                <div className="mb-6 grid gap-5 lg:grid-cols-2">
                    {can.take && (
                        <form
                            className="card p-5"
                            data-testid="take-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                run("take", { qty: takeQty, notes: takeNotes });
                            }}
                        >
                            <h2 className="flex items-center gap-2 font-semibold text-slate-900">
                                <MinusCircleIcon className="size-5 text-slate-400" />{" "}
                                Ambil sebagian isi
                            </h2>
                            <p className="mt-0.5 text-sm text-slate-500">
                                Mengurangi isi koli ini. Stok pcs tidak berubah
                                karena barang masih di bin yang sama.
                            </p>
                            <div className="mt-3 flex flex-wrap items-end gap-3">
                                <label className="block">
                                    <span className="form-label">
                                        Jumlah (pcs)
                                    </span>
                                    <input
                                        type="number"
                                        min={1}
                                        max={c.qty_current}
                                        required
                                        value={takeQty}
                                        onChange={(e) =>
                                            setTakeQty(e.target.value)
                                        }
                                        className={clsx(
                                            "form-input w-32",
                                            errors.qty && "form-input-error",
                                        )}
                                        aria-label="Jumlah diambil"
                                    />
                                </label>
                                <label className="block flex-1">
                                    <span className="form-label">Catatan</span>
                                    <input
                                        type="text"
                                        value={takeNotes}
                                        onChange={(e) =>
                                            setTakeNotes(e.target.value)
                                        }
                                        className="form-input"
                                        placeholder="opsional"
                                    />
                                </label>
                                <button
                                    type="submit"
                                    className="btn-primary"
                                    disabled={busy !== null}
                                >
                                    Ambil
                                </button>
                            </div>
                            {errors.qty && (
                                <p className="mt-1 text-xs text-rose-600">
                                    {errors.qty[0]}
                                </p>
                            )}
                        </form>
                    )}
                    {can.move && (
                        <form
                            className="card p-5"
                            data-testid="move-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                run("move", {
                                    to_location_id: toLocation,
                                    notes: moveNotes,
                                });
                            }}
                        >
                            <h2 className="flex items-center gap-2 font-semibold text-slate-900">
                                <ArrowsRightLeftIcon className="size-5 text-slate-400" />{" "}
                                Pindah rak
                            </h2>
                            <p className="mt-0.5 text-sm text-slate-500">
                                Isi koli ikut pindah sebagai Transfer Lokasi di
                                kartu stok.
                            </p>
                            <div className="mt-3 flex flex-wrap items-end gap-3">
                                <label className="block">
                                    <span className="form-label">
                                        Rak tujuan
                                    </span>
                                    <SelectInput
                                        value={toLocation}
                                        onChange={(e) =>
                                            setToLocation(e.target.value)
                                        }
                                        className={clsx(
                                            "form-input w-48",
                                            errors.to_location_id &&
                                                "form-input-error",
                                        )}
                                        required
                                        aria-label="Rak tujuan"
                                    >
                                        <option value="">Pilih rak…</option>
                                        {data.locations.map((l) => (
                                            <option key={l.id} value={l.id}>
                                                {l.code}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </label>
                                <label className="block flex-1">
                                    <span className="form-label">Catatan</span>
                                    <input
                                        type="text"
                                        value={moveNotes}
                                        onChange={(e) =>
                                            setMoveNotes(e.target.value)
                                        }
                                        className="form-input"
                                        placeholder="opsional"
                                    />
                                </label>
                                <button
                                    type="submit"
                                    className="btn-primary"
                                    disabled={busy !== null}
                                >
                                    Pindahkan
                                </button>
                            </div>
                            {errors.to_location_id && (
                                <p className="mt-1 text-xs text-rose-600">
                                    {errors.to_location_id[0]}
                                </p>
                            )}
                        </form>
                    )}
                </div>
            )}

            <div className="card">
                <div className="border-b border-slate-100 px-5 py-3">
                    <h2 className="text-base font-semibold text-slate-900">
                        Riwayat koli
                    </h2>
                </div>
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                            <tr>
                                <th className={th}>Waktu</th>
                                <th className={th}>Kejadian</th>
                                <th className={`${th} text-right`}>
                                    Perubahan
                                </th>
                                <th className={`${th} text-right`}>
                                    Isi setelah
                                </th>
                                <th className={th}>Rak</th>
                                <th className={th}>Referensi</th>
                                <th className={th}>Petugas</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {events.map((e) => (
                                <tr key={e.id} data-testid="event-row">
                                    <td className="px-4 py-2 whitespace-nowrap text-slate-600">
                                        {e.at}
                                    </td>
                                    <td className="px-4 py-2">
                                        <CartonBadge
                                            label={e.type.label}
                                            color={e.type.color}
                                        />
                                        {e.notes && (
                                            <span className="ml-2 text-xs text-slate-500">
                                                {e.notes}
                                            </span>
                                        )}
                                    </td>
                                    <td
                                        className={clsx(
                                            "px-4 py-2 text-right tabular-nums",
                                            e.qty_delta > 0
                                                ? "text-emerald-600"
                                                : e.qty_delta < 0
                                                  ? "text-rose-600"
                                                  : "text-slate-400",
                                        )}
                                    >
                                        {e.qty_delta > 0
                                            ? `+${e.qty_delta}`
                                            : e.qty_delta || "—"}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums text-slate-700">
                                        {e.qty_after}
                                    </td>
                                    <td className="px-4 py-2 font-mono text-slate-600">
                                        {e.from && e.to && e.from !== e.to
                                            ? `${e.from} → ${e.to}`
                                            : (e.to ?? e.from ?? "—")}
                                    </td>
                                    <td className="px-4 py-2 font-mono text-slate-600">
                                        {e.reference ?? "—"}
                                    </td>
                                    <td className="px-4 py-2 text-slate-600">
                                        {e.user ?? "—"}
                                    </td>
                                </tr>
                            ))}
                            {events.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="px-5 py-8 text-center text-slate-500"
                                    >
                                        Belum ada riwayat.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
