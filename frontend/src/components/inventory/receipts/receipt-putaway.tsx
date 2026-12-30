"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
    ArrowRightIcon,
    BoltIcon,
    CheckIcon,
    XMarkIcon,
} from "@heroicons/react/24/outline";
import type { MasterResult, PutawayPending, ReceiptDetail } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { num } from "@/lib/format";

/** Kirim aksi dokumen lalu segarkan halaman; mengembalikan true bila sukses. */
function useDocPost() {
    const router = useRouter();
    const toast = useToast();
    const [, startTransition] = useTransition();
    return async (url: string, body: Record<string, unknown>) => {
        try {
            const result = await clientApi<MasterResult>(url, {
                method: "POST",
                json: body,
            });
            toast.push(result.type, result.message);
            if (result.type === "error") return false;
            startTransition(() => router.refresh());
            return true;
        } catch (err) {
            const message =
                err instanceof ClientApiError && err.status === 422
                    ? Object.values(err.errors).flat()[0]
                    : err instanceof Error
                      ? err.message
                      : "Gagal memproses.";
            toast.push("error", message ?? "Gagal memproses.");
            return false;
        }
    };
}

/** Tombol Setujui / Tolak (dengan catatan) untuk dokumen Menunggu Persetujuan. */
export function ReceiptApproval({
    receipt,
}: {
    receipt: ReceiptDetail["receipt"];
}) {
    const post = useDocPost();
    const [mode, setMode] = useState<"approve" | "reject" | null>(null);
    const [note, setNote] = useState("");
    const [busy, setBusy] = useState(false);

    const run = async () => {
        if (!mode) return;
        if (mode === "reject" && !note.trim()) return;
        setBusy(true);
        const ok = await post(`/api/inventory/receipts/${receipt.id}/${mode}`, {
            note,
        });
        setBusy(false);
        if (ok) setMode(null);
    };

    return (
        <>
            <button
                type="button"
                className="btn-secondary hover:text-rose-600"
                onClick={() => setMode("reject")}
                data-testid="receipt-reject"
            >
                <XMarkIcon className="size-5" /> Tolak
            </button>
            <button
                type="button"
                className="btn-primary"
                onClick={() => setMode("approve")}
                data-testid="receipt-approve"
            >
                <CheckIcon className="size-5" /> Setujui
            </button>
            {mode === "approve" && (
                <ConfirmDialog
                    options={{
                        title: "Setujui penerimaan?",
                        message: `Stok ${num(receipt.totals.received)} barang kondisi baik akan masuk${receipt.stages_putaway ? " ke Area Terima lalu menunggu putaway" : " ke lokasi bin"}. Setelah ini dokumen tidak bisa diubah.`,
                        confirmText: "Setujui",
                        variant: "primary",
                    }}
                    onConfirm={run}
                    onCancel={() => !busy && setMode(null)}
                    busy={busy}
                />
            )}
            {mode === "reject" && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
                    role="dialog"
                    aria-modal="true"
                    data-testid="receipt-reject-dialog"
                >
                    <div className="card w-full max-w-md p-5">
                        <h2 className="text-base font-semibold text-slate-900">
                            Tolak penerimaan {receipt.number}?
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Dokumen kembali menjadi Draft dan pembuatnya melihat
                            alasan ini. Stok tidak berubah.
                        </p>
                        <label className="mt-4 block text-sm">
                            <span className="label">Alasan penolakan</span>
                            <textarea
                                className="input mt-1 w-full"
                                rows={3}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                                autoFocus
                                placeholder="mis. jumlah koli tidak sesuai surat jalan"
                            />
                        </label>
                        <div className="mt-4 flex justify-end gap-2">
                            <button
                                type="button"
                                className="btn-secondary"
                                onClick={() => setMode(null)}
                                disabled={busy}
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                className="btn-primary bg-rose-600 hover:bg-rose-700"
                                onClick={run}
                                disabled={busy || !note.trim()}
                            >
                                Tolak
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}

const th = "px-4 py-2.5 font-medium";

/** Kartu putaway: sisa koli & pcs di Area Terima, dengan form taruh ke rak dari web (biasanya dikerjakan di Android). */
/**
 * Kartu "Putaway dari Area Terima": dipakai detail Penerimaan dan detail Transfer masuk
 * (endpoint POST berbeda, isian sama: koli / pcs baris ke rak, atau semua ke rak saran).
 */
export function ReceiptPutaway({
    endpoint,
    putaway,
    racks,
    canPutaway,
}: {
    endpoint: string;
    putaway: PutawayPending;
    racks: { id: number; code: string }[];
    canPutaway: boolean;
}) {
    const post = useDocPost();
    const [busyKey, setBusyKey] = useState<string | null>(null);
    const [rack, setRack] = useState<Record<string, string>>({});
    const [qty, setQty] = useState<Record<number, string>>({});
    const pct = putaway.total
        ? Math.round((putaway.done / putaway.total) * 100)
        : 0;
    const scanRequired = putaway.receipt.rack_scan === "required";
    // "Boleh dilewati": rak boleh kosong, barang (termasuk koli utuh) tercatat sebagai stok Tanpa bin.
    const binOptional = putaway.receipt.rack_scan === "optional";
    const openItems = putaway.items.filter((i) => i.loose_remaining > 0);

    const send = async (key: string, body: Record<string, unknown>) => {
        setBusyKey(key);
        await post(endpoint, body);
        setBusyKey(null);
    };

    // Rak saran (bin tujuan baris / lokasi tetap SKU) langsung terpilih, supaya tombol Taruh cukup sekali klik.
    const suggestedId = (
        suggested: { id: number; code: string } | string | null,
    ) => {
        const code =
            typeof suggested === "string" ? suggested : suggested?.code;
        const id =
            typeof suggested === "string"
                ? racks.find((r) => r.code === code)?.id
                : suggested?.id;
        return id && racks.some((r) => r.id === id) ? String(id) : "";
    };
    const rackValue = (
        key: string,
        suggested: { id: number; code: string } | string | null,
    ) => rack[key] ?? (scanRequired ? "" : suggestedId(suggested));

    const rackSelect = (
        key: string,
        suggested: { id: number; code: string } | string | null,
    ) => (
        <select
            className="input py-1 text-sm"
            value={rackValue(key, suggested)}
            onChange={(e) => setRack({ ...rack, [key]: e.target.value })}
            disabled={scanRequired}
        >
            <option value="">{binOptional ? "Tanpa bin" : "Pilih rak…"}</option>
            {racks.map((r) => (
                <option key={r.id} value={r.id}>
                    {r.code}
                    {(typeof suggested === "string"
                        ? suggested
                        : suggested?.code) === r.code
                        ? " (saran)"
                        : ""}
                </option>
            ))}
        </select>
    );

    return (
        <div className="card mt-6" data-testid="receipt-putaway">
            <div className="flex flex-col gap-2 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                        <ArrowRightIcon className="size-5 text-slate-400" />{" "}
                        Putaway dari Area Terima
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-500">
                        {putaway.remaining > 0 ? (
                            <>
                                Sisa <b>{num(putaway.remaining)}</b> pcs masih
                                di{" "}
                                <span className="font-mono">
                                    {putaway.receipt.area ?? "Area Terima"}
                                </span>{" "}
                                dan belum bisa dipakai picking. Biasanya
                                dinaikkan lewat menu Putaway di Android (scan
                                koli / SKU lalu scan rak)
                                {putaway.suggest_all
                                    ? ", atau klik Taruh semua ke rak saran"
                                    : ""}
                                .
                                {scanRequired &&
                                    " Gudang ini mewajibkan scan label rak, jadi rak tidak bisa dipilih dari web."}
                            </>
                        ) : (
                            "Semua barang dokumen ini sudah di rak."
                        )}
                    </p>
                </div>
                <div className="flex items-center gap-3">
                    {canPutaway && putaway.suggest_all && (
                        <button
                            type="button"
                            className="btn-primary whitespace-nowrap"
                            disabled={busyKey !== null}
                            title="Semua koli dan pcs yang punya saran rak (bin tujuan / lokasi tetap SKU) ditaruh sekaligus tanpa scan. Baris tanpa saran tetap menunggu."
                            data-testid="putaway-all"
                            onClick={() => send("all", { all: true })}
                        >
                            <BoltIcon className="size-5" />{" "}
                            {busyKey === "all"
                                ? "Memproses..."
                                : "Taruh semua ke rak saran"}
                        </button>
                    )}
                    <div className="min-w-40 text-right text-sm text-slate-600">
                        {num(putaway.done)} / {num(putaway.total)} pcs
                        <div className="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                            <div
                                className="h-full rounded-full bg-emerald-500 transition-all"
                                style={{ width: `${pct}%` }}
                            />
                        </div>
                    </div>
                </div>
            </div>
            {putaway.cartons.length > 0 && (
                <div className="overflow-x-auto border-b border-slate-100">
                    <table className="min-w-full text-sm">
                        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                            <tr>
                                <th className={th}>Koli menunggu</th>
                                <th className={th}>SKU</th>
                                <th className={`${th} text-right`}>Isi</th>
                                {canPutaway && (
                                    <th className={th}>Rak tujuan</th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {putaway.cartons.map((c) => {
                                const key = `c${c.id}`;
                                return (
                                    <tr key={c.id}>
                                        <td className="px-4 py-2 font-mono font-medium text-slate-900">
                                            {c.code}
                                        </td>
                                        <td className="px-4 py-2 font-mono text-slate-700">
                                            {c.sku}{" "}
                                            <span className="text-slate-400">
                                                {c.name}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums text-slate-700">
                                            {num(c.qty)}
                                        </td>
                                        {canPutaway && (
                                            <td className="px-4 py-2">
                                                <div className="flex items-center gap-2">
                                                    {rackSelect(
                                                        key,
                                                        c.suggested,
                                                    )}
                                                    <button
                                                        type="button"
                                                        className="btn-secondary py-1"
                                                        disabled={
                                                            scanRequired ||
                                                            (!binOptional &&
                                                                !rackValue(
                                                                    key,
                                                                    c.suggested,
                                                                )) ||
                                                            busyKey === key
                                                        }
                                                        onClick={() =>
                                                            send(key, {
                                                                carton_id: c.id,
                                                                to_location_id:
                                                                    rackValue(
                                                                        key,
                                                                        c.suggested,
                                                                    )
                                                                        ? Number(
                                                                              rackValue(
                                                                                  key,
                                                                                  c.suggested,
                                                                              ),
                                                                          )
                                                                        : null,
                                                            })
                                                        }
                                                    >
                                                        Taruh
                                                    </button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
            {openItems.length > 0 && (
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                            <tr>
                                <th className={th}>Pcs lepas menunggu</th>
                                <th className={`${th} text-right`}>Sisa</th>
                                {canPutaway && (
                                    <th className={th}>Taruh ke rak</th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {openItems.map((i) => {
                                const key = `i${i.id}`;
                                const q =
                                    qty[i.id] ?? String(i.loose_remaining);
                                return (
                                    <tr key={i.id}>
                                        <td className="px-4 py-2">
                                            <span className="font-mono font-medium text-slate-900">
                                                {i.sku}
                                            </span>{" "}
                                            <span className="text-slate-500">
                                                {i.name}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums text-slate-700">
                                            {num(i.loose_remaining)}{" "}
                                            <span className="text-xs text-slate-400">
                                                / {num(i.loose_total)}
                                            </span>
                                        </td>
                                        {canPutaway && (
                                            <td className="px-4 py-2">
                                                <div className="flex items-center gap-2">
                                                    <input
                                                        type="number"
                                                        min={1}
                                                        max={i.loose_remaining}
                                                        className={clsx(
                                                            "input w-20 py-1 text-right text-sm",
                                                        )}
                                                        value={q}
                                                        onChange={(e) =>
                                                            setQty({
                                                                ...qty,
                                                                [i.id]:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                    {rackSelect(
                                                        key,
                                                        i.suggested,
                                                    )}
                                                    <button
                                                        type="button"
                                                        className="btn-secondary py-1"
                                                        disabled={
                                                            scanRequired ||
                                                            (!binOptional &&
                                                                !rackValue(
                                                                    key,
                                                                    i.suggested,
                                                                )) ||
                                                            busyKey === key
                                                        }
                                                        onClick={() =>
                                                            send(key, {
                                                                item_id: i.id,
                                                                qty: Number(q),
                                                                to_location_id:
                                                                    rackValue(
                                                                        key,
                                                                        i.suggested,
                                                                    )
                                                                        ? Number(
                                                                              rackValue(
                                                                                  key,
                                                                                  i.suggested,
                                                                              ),
                                                                          )
                                                                        : null,
                                                            })
                                                        }
                                                    >
                                                        Taruh
                                                    </button>
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
