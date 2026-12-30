"use client";

import { useMemo, useState } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
    ClipboardDocumentListIcon,
    ClockIcon,
    MagnifyingGlassIcon,
    TruckIcon,
} from "@heroicons/react/24/outline";
import type { StockRequestSkuList, StockRequestSkuRow } from "@/lib/types";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { EmptyState } from "@/components/ui/empty-state";
import { AppLink } from "@/components/ui/app-link";
import { SelectInput } from "@/components/ui/select-input";
import {
    SelectAllHeader,
    SelectCell,
    useSelection,
} from "@/components/master/list-tools";

const PATH = "/inventori/permintaan/per-sku";
const th = "h-8 px-4 py-0 font-normal";
const int = (v: string | number) => parseInt(String(v)) || 0;

/** Jumlah kirim bawaan: sisa permintaan, dibatasi stok tersedia di gudang pemasok. */
const defaultQty = (row: StockRequestSkuRow) =>
    Math.min(row.remaining, row.available);

/**
 * Tampilan per SKU untuk gudang pemasok: sisa semua PB terbuka satu rute digabung per SKU.
 * Centang SKU, isi jumlah kirim, lalu "Kirim yang dipilih" membuka form Transfer yang
 * membagi jumlah itu otomatis ke PB terkait (dibutuhkan paling dekat / PB terlama dulu).
 */
export function StockRequestsSkuView({ data }: { data: StockRequestSkuList }) {
    const router = useRouter();
    const [search, setSearch] = useState("");
    const [qty, setQty] = useState<Record<number, string>>(() =>
        Object.fromEntries(
            data.rows.map((r) => [r.variant_id, String(defaultQty(r))]),
        ),
    );
    const sendable = data.route?.can_send
        ? data.rows.filter((r) => r.available > 0)
        : [];
    const selection = useSelection(sendable.map((r) => r.variant_id));

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data.rows;
        return data.rows.filter((r) =>
            `${r.sku} ${r.product} ${r.name ?? ""} ${r.requests.map((p) => p.number).join(" ")}`
                .toLowerCase()
                .includes(q),
        );
    }, [data.rows, search]);

    const picked = data.rows.filter((r) => selection.isSelected(r.variant_id));
    const pickedQty = (r: StockRequestSkuRow) =>
        Math.max(0, Math.min(int(qty[r.variant_id] ?? ""), r.remaining));
    const totalQty = picked.reduce((t, r) => t + pickedQty(r), 0);
    const valid = picked.filter((r) => pickedQty(r) > 0);
    const sendHref =
        data.route && valid.length > 0
            ? `${data.urls.send}${data.urls.send.includes("?") ? "&" : "?"}from=${data.route.from.id}&to=${data.route.to.id}&sku=${valid.map((r) => `${r.variant_id}:${pickedQty(r)}`).join(",")}`
            : null;

    const routeKey = data.route
        ? `${data.route.from.id}-${data.route.to.id}`
        : "";
    const totals = data.rows.reduce(
        (t, r) => ({
            remaining: t.remaining + r.remaining,
            short: t.short + r.short,
        }),
        { remaining: 0, short: 0 },
    );

    return (
        <div className="card">
            <div className="flex flex-col gap-3 border-b border-slate-100 px-4 py-3 lg:flex-row lg:items-center">
                <label className="flex items-center gap-2 text-sm text-slate-600">
                    <span className="whitespace-nowrap">
                        Rute{" "}
                        <Hint text="Gudang pemasok → gudang peminta. Hanya rute yang masih punya sisa permintaan terbuka yang ditampilkan." />
                    </span>
                    <SelectInput
                        name="route"
                        value={routeKey}
                        className="form-input lg:w-80"
                        aria-label="Rute pengiriman"
                        placeholder="Pilih rute"
                        onChange={(e) => {
                            const [from, to] = e.target.value.split("-");
                            router.push(
                                from && to
                                    ? `${PATH}?from=${from}&to=${to}`
                                    : PATH,
                            );
                        }}
                    >
                        <option value="">Pilih rute</option>
                        {data.routes.map((r) => (
                            <option
                                key={`${r.from.id}-${r.to.id}`}
                                value={`${r.from.id}-${r.to.id}`}
                            >
                                {r.from.code} → {r.to.code} · {r.requests} PB
                                {r.overdue ? ` (${r.overdue} terlambat)` : ""},
                                sisa {num(r.remaining ?? 0)} pcs
                                {r.can_send ? "" : " (hanya lihat)"}
                            </option>
                        ))}
                    </SelectInput>
                </label>
                <label className="relative flex-1">
                    <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                    <input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Saring SKU, nama produk, atau nomor PB..."
                        className="form-input pl-9"
                        aria-label="Saring SKU"
                    />
                </label>
                {data.route && (
                    <p
                        className="text-sm text-slate-500"
                        data-testid="route-summary"
                    >
                        <span className="font-medium text-slate-700">
                            {data.rows.length}
                        </span>{" "}
                        SKU · sisa{" "}
                        <span className="font-medium text-amber-700">
                            {num(totals.remaining)}
                        </span>{" "}
                        pcs
                        {totals.short > 0 && (
                            <>
                                {" "}
                                · kurang stok{" "}
                                <span className="font-medium text-rose-600">
                                    {num(totals.short)}
                                </span>{" "}
                                pcs
                            </>
                        )}
                    </p>
                )}
            </div>

            {data.route_invalid && (
                <div
                    className="border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-800"
                    data-testid="route-invalid"
                >
                    Rute yang dipilih tidak punya permintaan terbuka, atau Anda
                    tidak punya akses ke gudangnya. Pilih rute lain di atas.
                </div>
            )}
            {data.route && !data.route.can_send && (
                <div
                    className="border-b border-slate-100 bg-slate-50 px-4 py-2 text-sm text-slate-600"
                    data-testid="view-only"
                >
                    Anda hanya bisa melihat rute ini. Pengiriman dilakukan
                    petugas gudang pemasok {data.route.from.code}.
                </div>
            )}

            {picked.length > 0 && (
                <div
                    className="flex flex-wrap items-center gap-3 border-b border-slate-100 bg-slate-50 px-4 py-2 text-sm"
                    data-testid="selection-bar"
                >
                    <span className="text-slate-600">
                        <span className="font-semibold text-slate-900">
                            {picked.length}
                        </span>{" "}
                        SKU dipilih ·{" "}
                        <span className="font-semibold text-slate-900">
                            {num(totalQty)}
                        </span>{" "}
                        pcs
                    </span>
                    {sendHref ? (
                        <AppLink
                            href={sendHref}
                            className="btn-primary"
                            data-testid="send-selected"
                        >
                            <TruckIcon className="size-5" /> Kirim yang dipilih
                        </AppLink>
                    ) : (
                        <span className="text-amber-700">
                            Isi jumlah kirim lebih dari 0 pada SKU yang dipilih.
                        </span>
                    )}
                    <span className="text-xs text-slate-500">
                        Jumlah tiap SKU dibagi otomatis ke PB yang dibutuhkan
                        paling dekat / paling lama dulu. Masih bisa diubah di
                        form Transfer.
                    </span>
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
                            <th className={th}>SKU / Barang</th>
                            <th className={`${th} text-right`}>Diminta</th>
                            <th className={`${th} text-right`}>Dikirim</th>
                            <th className={`${th} text-right`}>
                                <span className="whitespace-nowrap">
                                    Sisa{" "}
                                    <Hint text="Total yang masih harus dikirim untuk SKU ini, dijumlahkan dari semua PB terbuka pada rute ini." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>
                                <span className="whitespace-nowrap">
                                    Stok Tersedia{" "}
                                    <Hint text="Stok di gudang pemasok dikurangi pesanan yang sedang menahan stok. Merah bila kurang dari sisa permintaan." />
                                </span>
                            </th>
                            <th className={th}>
                                <span className="whitespace-nowrap">
                                    Dari Permintaan{" "}
                                    <Hint text="PB yang meminta SKU ini beserta sisanya, urut alokasi saat dikirim: tanggal dibutuhkan paling dekat, lalu PB paling lama." />
                                </span>
                            </th>
                            <th className={`${th} text-right`}>
                                <span className="whitespace-nowrap">
                                    Kirim (pcs){" "}
                                    <Hint text="Jumlah yang akan dikirim sekarang. Bawaan: sisa permintaan, dibatasi stok tersedia. Boleh dikurangi untuk kirim sebagian." />
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {visible.map((r) => {
                            const canPick = sendable.some(
                                (s) => s.variant_id === r.variant_id,
                            );
                            const selected = selection.isSelected(r.variant_id);
                            const value = qty[r.variant_id] ?? "";
                            const over = int(value) > r.remaining;
                            const overStock = int(value) > r.available;
                            return (
                                <tr
                                    key={r.variant_id}
                                    className={clsx(
                                        "hover:bg-slate-50/60",
                                        selected && "bg-brand-50/40",
                                    )}
                                    data-testid="sku-row"
                                >
                                    {canPick ? (
                                        <SelectCell
                                            checked={selected}
                                            onChange={() =>
                                                selection.toggle(r.variant_id)
                                            }
                                        />
                                    ) : (
                                        <td className="w-10 py-2.5 pr-0 pl-4" />
                                    )}
                                    <td className="px-4 py-2.5">
                                        <p className="font-mono font-medium text-slate-900">
                                            {r.sku}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {r.product}
                                            {r.name ? ` · ${r.name}` : ""}
                                            {r.per
                                                ? ` · isi ${r.per}/koli`
                                                : ""}
                                        </p>
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                        {num(r.requested)}
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">
                                        {num(r.sent)}
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular-nums">
                                        <span className="font-medium text-amber-700">
                                            {num(r.remaining)}
                                        </span>
                                        {r.remaining_label && (
                                            <p className="text-xs text-slate-400">
                                                {r.remaining_label}
                                            </p>
                                        )}
                                    </td>
                                    <td
                                        className={clsx(
                                            "px-4 py-2.5 text-right tabular-nums",
                                            r.available < r.remaining
                                                ? "font-medium text-rose-600"
                                                : "text-slate-700",
                                        )}
                                    >
                                        {num(r.available)}
                                        {r.short > 0 && (
                                            <p className="text-xs text-rose-500">
                                                kurang {num(r.short)}
                                            </p>
                                        )}
                                    </td>
                                    <td className="px-4 py-2.5">
                                        <div className="flex flex-wrap gap-1">
                                            {r.requests.map((pb) => (
                                                <AppLink
                                                    key={pb.id}
                                                    href={pb.url}
                                                    className={clsx(
                                                        "inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs",
                                                        pb.overdue
                                                            ? "border-rose-200 bg-rose-50 text-rose-700"
                                                            : "border-slate-200 bg-white text-slate-600 hover:border-brand-300",
                                                    )}
                                                    title={
                                                        pb.needed_by
                                                            ? `Dibutuhkan sebelum ${pb.needed_by}`
                                                            : "Tanpa tanggal butuh"
                                                    }
                                                >
                                                    <span className="font-mono">
                                                        {pb.number}
                                                    </span>{" "}
                                                    · {num(pb.remaining)}
                                                    {pb.needed_by && (
                                                        <ClockIcon className="size-3" />
                                                    )}
                                                </AppLink>
                                            ))}
                                        </div>
                                    </td>
                                    <td className="px-4 py-2.5 text-right">
                                        {canPick ? (
                                            <>
                                                <input
                                                    type="number"
                                                    min={0}
                                                    max={r.remaining}
                                                    value={value}
                                                    onChange={(e) =>
                                                        setQty((q) => ({
                                                            ...q,
                                                            [r.variant_id]:
                                                                e.target.value,
                                                        }))
                                                    }
                                                    onFocus={() =>
                                                        !selected &&
                                                        selection.toggle(
                                                            r.variant_id,
                                                        )
                                                    }
                                                    className={clsx(
                                                        "form-input w-24 text-right",
                                                        (over || overStock) &&
                                                            "form-input-error",
                                                    )}
                                                    aria-label={`Jumlah kirim ${r.sku}`}
                                                    data-testid="qty-input"
                                                />
                                                {over && (
                                                    <p className="mt-1 text-xs text-rose-600">
                                                        Melebihi sisa (
                                                        {num(r.remaining)});
                                                        hanya {num(r.remaining)}{" "}
                                                        yang dikirim.
                                                    </p>
                                                )}
                                                {!over && overStock && (
                                                    <p className="mt-1 text-xs text-amber-700">
                                                        Melebihi stok tersedia (
                                                        {num(r.available)}).
                                                    </p>
                                                )}
                                            </>
                                        ) : (
                                            <span className="text-xs text-slate-400">
                                                {r.available === 0 &&
                                                data.route?.can_send
                                                    ? "Stok kosong"
                                                    : "—"}
                                            </span>
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                        {data.rows.length === 0 && (
                            <EmptyState
                                colSpan={8}
                                icon={ClipboardDocumentListIcon}
                                title={
                                    data.routes.length === 0
                                        ? "Tidak ada permintaan terbuka"
                                        : "Pilih rute di atas"
                                }
                                description={
                                    data.routes.length === 0
                                        ? "Semua permintaan barang sudah terkirim atau ditutup."
                                        : "Pilih gudang pemasok → peminta untuk melihat sisa permintaan per SKU."
                                }
                            />
                        )}
                        {data.rows.length > 0 && visible.length === 0 && (
                            <EmptyState
                                colSpan={8}
                                icon={MagnifyingGlassIcon}
                                title="Tidak ada SKU yang cocok"
                                description="Ubah kata kunci saringan."
                            />
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
