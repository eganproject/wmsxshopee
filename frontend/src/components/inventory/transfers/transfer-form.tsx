"use client";

import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from "react";
import clsx from "clsx";
import {
    ClipboardDocumentListIcon,
    CubeIcon,
    DocumentTextIcon,
    InformationCircleIcon,
    PlusIcon,
    QrCodeIcon,
    ShoppingBagIcon,
    TrashIcon,
    TruckIcon,
} from "@heroicons/react/24/outline";
import type {
    CartonDetail,
    TransferForm,
    TransferItemInput,
} from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { fixedBinsFor, spreadToFixedBins } from "@/lib/fixed-bins";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import {
    ResourceForm,
    Input,
    Select,
    Textarea,
} from "@/components/forms/resource-form";
import {
    findVariant,
    ItemsError,
    reportScanMiss,
    RowError,
    ScanBox,
} from "../doc-shared";
import { SelectInput } from "@/components/ui/select-input";
import {
    BulkModal,
    type BulkEntry,
} from "@/components/inventory/receipts/receipt-bulk-modal";

type Row = TransferItemInput & {
    key: number;
    /** Baris koli: jumlah diisi sebagai koli × isi per koli + pcs lepas; qty tetap dikirim ke server dalam pcs. */
    koli: boolean;
    cartons: string;
    per: string;
    loose: string;
};

const BLANK: Omit<Row, "key"> = {
    product_variant_id: "",
    from_location_id: "",
    to_location_id: "",
    qty: "",
    notes: "",
    koli: false,
    cartons: "",
    per: "",
    loose: "",
};
const int = (v: string | number | undefined | null) =>
    parseInt(String(v ?? "")) || 0;
/** Total pcs baris koli. */
const koliQty = (row: Pick<Row, "cartons" | "per" | "loose">) =>
    int(row.cartons) * int(row.per) + int(row.loose);
/** qty baris koli selalu mengikuti koli × isi + lepas. */
const syncQty = (row: Row): Row =>
    row.koli ? { ...row, qty: koliQty(row) ? String(koliQty(row)) : "" } : row;
/** Jadikan baris koli: jumlah pcs dipecah jadi koli utuh (isi per koli dari master / isian) + pcs lepas. */
const toKoli = (row: Row, perHint: number | null): Row => {
    const per = perHint || int(row.per);
    const pcs = int(row.qty);
    const cartons = per > 0 ? Math.floor(pcs / per) : 0;
    const loose = per > 0 ? pcs - cartons * per : pcs;
    return {
        ...row,
        koli: true,
        per: per ? String(per) : "",
        cartons: cartons ? String(cartons) : "",
        loose: loose ? String(loose) : "",
        qty: pcs ? String(pcs) : "",
    };
};
/** Kembali ke baris pcs biasa: total koli jadi jumlah. */
const toPcs = (row: Row): Row => ({
    ...syncQty(row),
    koli: false,
    cartons: "",
    loose: "",
});
const AUTO_PRINT_KEY = "transfer.autoPrintDeliveryNote";

/** Pilihan ya/tidak yang diingat di localStorage; di server (dan render pertama) memakai nilai bawaan supaya hidrasi cocok. */
function usePersistedFlag(
    key: string,
    fallback: boolean,
): [boolean, (value: boolean) => void] {
    const subscribe = useCallback(
        (notify: () => void) => {
            const onStorage = (e: StorageEvent) => e.key === key && notify();
            window.addEventListener("storage", onStorage);
            window.addEventListener(`flag:${key}`, notify);
            return () => {
                window.removeEventListener("storage", onStorage);
                window.removeEventListener(`flag:${key}`, notify);
            };
        },
        [key],
    );
    const value = useSyncExternalStore(
        subscribe,
        () =>
            localStorage.getItem(key) === null
                ? fallback
                : localStorage.getItem(key) === "1",
        () => fallback,
    );
    const set = useCallback(
        (next: boolean) => {
            localStorage.setItem(key, next ? "1" : "0");
            window.dispatchEvent(new Event(`flag:${key}`));
        },
        [key],
    );
    return [value, set];
}

/** Stok lepas per SKU-bin di gudang asal (hanya bin yang berisi koli ber-QR), dari /api/inventory/transfers/loose. */
type LooseRow = {
    variant_id: number;
    location_id: number | null;
    stock: number;
    carton_pcs: number;
    cartons: number;
    loose: number;
};

export function TransferFormView({ data }: { data: TransferForm }) {
    const { record: r, options } = data;
    const [from, setFrom] = useState(
        r.from_warehouse_id ? String(r.from_warehouse_id) : "",
    );
    const [to, setTo] = useState(
        r.to_warehouse_id ? String(r.to_warehouse_id) : "",
    );
    const perOf = (variantId: string) =>
        options.variants.find((v) => String(v.id) === variantId)?.per || null;
    /**
     * Barang yang punya "Isi per Koli" di master produk langsung jadi baris koli dengan isi per koli terisi:
     * pengguna tinggal mengisi jumlah koli (tautan "tanpa koli" bila ternyata dikirim dalam pcs).
     * Baris koli utuh hasil scan QR (carton_code) tetap apa adanya.
     */
    const autoKoli = (row: Row): Row =>
        row.koli || row.carton_code || !int(perOf(row.product_variant_id))
            ? row
            : toKoli(row, perOf(row.product_variant_id));
    const [items, setItems] = useState<Row[]>(() =>
        (r.items.length ? r.items : [BLANK]).map((it, i) =>
            autoKoli({
                ...BLANK,
                ...it,
                key: i,
            }),
        ),
    );
    // Satu penghitung kunci baris untuk semua jalur (scan, tambah baris, pecah bin) supaya tidak ada kunci ganda.
    const keyRef = useRef(r.items.length || 1);
    const takeKey = () => keyRef.current++;
    const [scanError, setScanError] = useState("");
    /** Baris yang baru diubah ke mode koli: kotak Koli-nya langsung difokus. */
    const [focusKey, setFocusKey] = useState<number | null>(null);
    const [splitNote, setSplitNote] = useState("");
    const [bulk, setBulk] = useState<"pick" | "paste" | null>(null);
    // Surat jalan dibuka otomatis setelah Kirim Transfer; pilihan diingat per browser.
    const [autoPrint, setAutoPrint] = usePersistedFlag(AUTO_PRINT_KEY, true);
    // Dibuka dari Permintaan Barang: gudang pemasok tidak perlu memilih rak gudang tujuan; bin akhir dipilih penerima saat Terima.
    // Nilai lokasi tetap yang sudah terisi dari server tetap dikirim tersembunyi sebagai saran untuk penerima; baris tidak dipecah per bin.
    const hideToBin = !!data.requests && data.requests.length > 0;

    const variantOptions = useMemo(
        () =>
            options.variants.map((v) => ({
                value: String(v.id),
                text: v.label,
                search: `${v.sku} ${v.barcode ?? ""}`,
            })),
        [options.variants],
    );
    const fromLocations = useMemo(
        () => options.locations.filter((l) => String(l.warehouse_id) === from),
        [options.locations, from],
    );
    const toLocations = useMemo(
        () =>
            options.locations.filter(
                (l) => String(l.warehouse_id) === to && l.active !== false,
            ),
        [options.locations, to],
    );
    // Bin yang berisi koli ber-QR: pcs tanpa scan dibatasi stok lepas (stok bin − isi koli); sisanya harus discan sebagai koli utuh.
    const [looseData, setLooseData] = useState<{
        from: string;
        rows: LooseRow[];
    }>({ from: "", rows: [] });
    useEffect(() => {
        if (!from) return;
        let alive = true;
        clientApi<{ rows: LooseRow[] }>(
            `/api/inventory/transfers/loose?from=${encodeURIComponent(from)}`,
        )
            .then(
                (res) => alive && setLooseData({ from, rows: res.rows ?? [] }),
            )
            .catch(() => alive && setLooseData({ from, rows: [] }));
        return () => {
            alive = false;
        };
    }, [from]);
    const loose = looseData.from === from ? looseData.rows : [];
    const looseOf = (item: Row) =>
        loose.find(
            (l) =>
                String(l.variant_id) === item.product_variant_id &&
                String(l.location_id ?? "") === (item.from_location_id || ""),
        ) ?? null;
    /** Total pcs tanpa scan yang diambil dari SKU-bin yang sama dengan baris ini. */
    const plainTotal = (item: Row) =>
        items
            .filter(
                (r) =>
                    !r.carton_code &&
                    r.product_variant_id === item.product_variant_id &&
                    (r.from_location_id || "") ===
                        (item.from_location_id || ""),
            )
            .reduce((t, r) => t + int(r.qty), 0);

    /** Bin utama di gudang tujuan penuh: kelebihan jumlah dipindah ke bin cadangan (baris baru). */
    const spread = (rows: Row[], index: number): Row[] => {
        const item = rows[index];
        // Baris koli tidak dipecah antar bin: koli utuh ditaruh di satu bin.
        if (hideToBin || !item?.product_variant_id || item.koli) return rows;
        const bins = fixedBinsFor(
            options.defaults,
            to,
            item.product_variant_id,
        );
        if (bins.length < 2) return rows;
        const { items: next, changed } = spreadToFixedBins(rows, index, {
            bins,
            qtyKey: "qty",
            locKey: "to_location_id",
            same: (row) =>
                row.product_variant_id === item.product_variant_id &&
                row.from_location_id === item.from_location_id,
            make: (loc, qty) => ({
                ...BLANK,
                product_variant_id: item.product_variant_id,
                from_location_id: item.from_location_id,
                to_location_id: loc,
                qty: String(qty),
                key: takeKey(),
            }),
        });
        if (changed)
            setSplitNote(
                "Bin utama di gudang tujuan penuh, sisa barang disarankan ke bin cadangan (lihat Inventori > SKU per Gudang).",
            );
        return next;
    };

    const fillDefault = (rows: Row[], index: number): Row[] => {
        const bins = fixedBinsFor(
            options.defaults,
            to,
            rows[index].product_variant_id,
        );
        const next = rows.map((row, i) =>
            i === index
                ? autoKoli(
                      bins.length
                          ? { ...row, to_location_id: bins[0].id }
                          : row,
                  )
                : row,
        );
        return spread(next, index);
    };

    const update = (
        key: number,
        patch: Partial<TransferItemInput>,
        then?: (rows: Row[], index: number) => Row[],
    ) =>
        setItems((rows) => {
            const index = rows.findIndex((row) => row.key === key);
            const next = rows.map((row) =>
                row.key === key ? { ...row, ...patch } : row,
            );
            return then ? then(next, index) : next;
        });

    /** Ubah satu kolom baris koli (koli / isi / lepas) dan hitung ulang qty. */
    const updateKoli = (
        key: number,
        patch: Partial<Pick<Row, "cartons" | "per" | "loose">>,
    ) =>
        setItems((rows) =>
            rows.map((row) =>
                row.key === key ? syncQty({ ...row, ...patch }) : row,
            ),
        );

    /** Ubah baris pcs ↔ koli. Ke koli: jumlah pcs dipecah jadi koli utuh (isi per koli) + pcs lepas. Ke pcs: total koli jadi jumlah. */
    const toggleKoli = (key: number) => {
        setItems((rows) =>
            rows.map((row) =>
                row.key !== key
                    ? row
                    : row.koli
                      ? toPcs(row)
                      : toKoli(row, perOf(row.product_variant_id)),
            ),
        );
        setFocusKey(key);
    };

    /**
     * Input Banyak: barang yang sudah ada ditambah jumlahnya di baris terakhirnya (baris koli: dipecah
     * jadi koli utuh + pcs lepas sesuai isi per koli), barang baru mengisi baris kosong atau baris baru.
     */
    const addEntries = (entries: BulkEntry[]) => {
        setItems((rows) => {
            let next = rows.map((row) => ({ ...row }));
            for (const entry of entries) {
                const id = String(entry.id);
                const pcs =
                    entry.received === "" || entry.received === undefined
                        ? 1
                        : int(entry.received);
                let index = next
                    .map((row) =>
                        row.carton_code ? "" : row.product_variant_id,
                    )
                    .lastIndexOf(id);
                if (index >= 0) {
                    const row = next[index];
                    if (row.koli) {
                        const per = int(row.per);
                        const cartons = per > 0 ? Math.floor(pcs / per) : 0;
                        next[index] = syncQty({
                            ...row,
                            cartons: String(int(row.cartons) + cartons),
                            loose: String(
                                int(row.loose) + (per > 0 ? pcs % per : pcs),
                            ),
                        });
                        next[index].loose =
                            next[index].loose === "0" ? "" : next[index].loose;
                    } else {
                        next[index] = {
                            ...row,
                            qty: String(int(row.qty) + pcs),
                        };
                        next = spread(next, index);
                    }
                    continue;
                }
                index = next.findIndex(
                    (row) => !row.product_variant_id && !row.carton_code,
                );
                if (index < 0) {
                    next.push({ ...BLANK, key: takeKey() });
                    index = next.length - 1;
                }
                next[index] = {
                    ...next[index],
                    product_variant_id: id,
                    qty: String(pcs),
                };
                next = fillDefault(next, index);
            }
            return next;
        });
        setBulk(null);
    };

    const cartonText = (item: Row) => {
        const per = perOf(item.product_variant_id);
        const qty = int(item.qty);
        if (!per || !qty) return "";
        const koli = Math.floor(qty / per);
        const pcs = qty % per;
        return (
            [koli ? `${koli} koli` : "", pcs ? `${pcs} pcs` : ""]
                .filter(Boolean)
                .join(" + ") + ` (isi ${per}/koli)`
        );
    };

    /** Kode yang bukan barang: coba sebagai QR koli di gudang asal → satu baris koli utuh (barang, bin asal, isi terkunci). */
    const scanCarton = async (code: string) => {
        if (!from) {
            setScanError("Pilih gudang asal dulu sebelum scan koli.");
            return;
        }
        try {
            const { carton } = await clientApi<CartonDetail>(
                `/api/inventory/cartons/${encodeURIComponent(code)}`,
            );
            if (String(carton.warehouse.id) !== from) {
                setScanError(
                    `Koli ${carton.code} berada di gudang ${carton.warehouse.code}, bukan gudang asal.`,
                );
                return;
            }
            if (!carton.is_active) {
                setScanError(
                    `Koli ${carton.code} sudah ${carton.status.label.toLowerCase()}, tidak bisa dikirim.`,
                );
                return;
            }
            setScanError("");
            setItems((rows) => {
                if (rows.some((row) => row.carton_code === carton.code))
                    return rows;
                const row: Row = {
                    ...BLANK,
                    carton_code: carton.code,
                    carton_sku: `${carton.sku} · ${carton.name}`,
                    product_variant_id: String(carton.variant_id),
                    from_location_id: carton.location
                        ? String(carton.location.id)
                        : "",
                    qty: String(carton.qty_current),
                    key: takeKey(),
                };
                const next = rows.map((r) => ({ ...r }));
                const blank = next.findIndex(
                    (r) => !r.product_variant_id && !r.carton_code,
                );
                if (blank >= 0) next[blank] = row;
                else next.push(row);
                return fillDefault(next, blank >= 0 ? blank : next.length - 1);
            });
        } catch {
            reportScanMiss(code, "transfer");
            setScanError(`SKU / barcode / koli ${code} tidak ditemukan.`);
        }
    };

    /** Scan: barang yang sudah ada +1 pcs di baris terakhirnya; barang baru mengisi baris kosong atau baris baru. Bukan barang → coba koli. */
    const onScan = (code: string) => {
        const variant = findVariant(options.variants, code);
        if (!variant) {
            void scanCarton(code);
            return;
        }
        setScanError("");
        setItems((rows) => {
            const id = String(variant.id);
            const next = rows.map((row) => ({ ...row }));
            let index = next
                .map((row) => (row.carton_code ? "" : row.product_variant_id))
                .lastIndexOf(id);
            if (index >= 0) {
                const row = next[index];
                if (row.koli) {
                    // Baris koli: tiap scan barang menambah 1 koli.
                    next[index] = syncQty({
                        ...row,
                        cartons: String(int(row.cartons) + 1),
                    });
                    return next;
                }
                row.qty = String(int(row.qty) + 1);
                return spread(next, index);
            }
            index = next.findIndex(
                (row) => !row.product_variant_id && !row.carton_code,
            );
            if (index < 0) {
                next.push({ ...BLANK, key: takeKey() });
                index = next.length - 1;
            }
            // Barang baru yang punya isi per koli: scan pertama = 1 koli; selain itu 1 pcs.
            const per = perOf(id);
            next[index] = {
                ...next[index],
                product_variant_id: id,
                qty: per ? String(per) : "1",
            };
            if (per) setFocusKey(next[index].key);
            return fillDefault(next, index);
        });
    };

    const total = items.reduce((t, row) => t + int(row.qty), 0);

    return (
        <ResourceForm
            action="/api/inventory/transfers"
            back={data.urls.back}
            submitLabel="Kirim Transfer"
            title="Kirim transfer"
            width="max-w-none"
            footer={({ busy }) => (
                <div className="flex w-full items-center justify-between gap-3">
                    <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
                        <InformationCircleIcon className="size-4" /> Stok gudang
                        asal langsung berkurang dan tercatat dalam perjalanan
                        sampai diterima.
                    </p>
                    <div className="flex gap-2">
                        <AppLink
                            href={data.urls.back}
                            className="btn-secondary"
                        >
                            Batal
                        </AppLink>
                        <button
                            type="submit"
                            className="btn-primary"
                            disabled={busy}
                        >
                            <TruckIcon className="size-5" />{" "}
                            {busy ? "Mengirim..." : "Kirim Transfer"}
                        </button>
                    </div>
                </div>
            )}
        >
            {({ errors }) => {
                const err = (key: string) => errors[key]?.[0];
                return (
                    <>
                        <div className="space-y-6">
                            {data.requests && data.requests.length > 0 && (
                                <div
                                    className="flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800"
                                    data-testid="request-banner"
                                >
                                    <ClipboardDocumentListIcon className="mt-0.5 size-5 shrink-0" />
                                    <p>
                                        Memenuhi permintaan{" "}
                                        {data.requests.map((pb, i) => (
                                            <span key={pb.id}>
                                                {i > 0 && ", "}
                                                <AppLink
                                                    href={pb.url}
                                                    className="font-mono font-medium underline"
                                                >
                                                    {pb.number}
                                                </AppLink>
                                            </span>
                                        ))}
                                        .{" "}
                                        {data.request_by_sku
                                            ? "Jumlah per SKU yang Anda pilih sudah dibagi otomatis ke baris permintaan di atas (dibutuhkan paling dekat / PB paling lama dulu); masih bisa diubah atau dikurangi. Boleh menambah barang lain di luar permintaan."
                                            : "Baris di bawah terisi sisa yang belum dikirim; kurangi jumlahnya untuk kirim sebagian, sisanya bisa dikirim di transfer berikutnya. Boleh menambah barang lain di luar permintaan."}{" "}
                                        Satu transfer ini jadi satu surat jalan
                                        untuk semua permintaan tersebut.
                                    </p>
                                </div>
                            )}
                            {data.sku_excess && data.sku_excess.length > 0 && (
                                <div
                                    className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                                    data-testid="sku-excess"
                                >
                                    <p className="font-medium">
                                        Sebagian jumlah tidak ikut karena
                                        melebihi sisa permintaan:
                                    </p>
                                    <ul className="mt-1 list-disc pl-5">
                                        {data.sku_excess.map((x) => (
                                            <li key={x.variant_id}>
                                                <span className="font-mono">
                                                    {x.sku}
                                                </span>
                                                : diminta kirim{" "}
                                                {x.qty + x.allocated}, sisa PB
                                                hanya {x.allocated}, kelebihan{" "}
                                                {x.qty} pcs tidak dibuat
                                                barisnya. Kalau memang mau
                                                mengirim lebih, tambahkan
                                                sebagai baris baru di luar
                                                permintaan.
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                            {data.request_invalid && (
                                <div
                                    className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                                    data-testid="request-invalid"
                                >
                                    Permintaan yang dipilih tidak bisa digabung:
                                    pastikan semuanya masih terbuka, gudang
                                    pemasok dan peminta sama, dan Anda punya
                                    akses ke gudang pemasok.
                                </div>
                            )}
                            {data.held_order && (
                                <div
                                    className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                                    data-testid="held-banner"
                                >
                                    <ShoppingBagIcon className="mt-0.5 size-5 shrink-0" />
                                    <p>
                                        Barang di bawah diisi dari kekurangan
                                        pesanan{" "}
                                        <AppLink
                                            href={data.held_order.url}
                                            className="font-mono font-medium underline"
                                        >
                                            {data.held_order.number}
                                        </AppLink>
                                        . Setelah transfer diterima, pesanan
                                        bisa dilanjutkan ke picking.
                                    </p>
                                </div>
                            )}

                            <div className="card">
                                <div className="border-b border-slate-100 px-5 py-3">
                                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                                        <DocumentTextIcon className="size-5 text-slate-400" />{" "}
                                        Informasi Transfer
                                    </h2>
                                    <p className="mt-0.5 text-sm text-slate-500">
                                        Nomor transfer dan nomor surat jalan
                                        dibuat otomatis saat dikirim.
                                    </p>
                                </div>
                                <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                                    <Select
                                        name="from_warehouse_id"
                                        label="Gudang Asal"
                                        tip="Gudang yang mengirim. Stoknya langsung berkurang saat transfer dikirim."
                                        required
                                        selectProps={{
                                            value: from,
                                            onChange: (e) =>
                                                setFrom(e.target.value),
                                        }}
                                    >
                                        <option value="">
                                            Pilih gudang asal
                                        </option>
                                        {options.sources.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.label}
                                            </option>
                                        ))}
                                    </Select>
                                    <Select
                                        name="to_warehouse_id"
                                        label="Gudang Tujuan"
                                        tip="Gudang yang menerima. Stok masuk setelah petugas gudang tujuan mengonfirmasi terima."
                                        required
                                        selectProps={{
                                            value: to,
                                            onChange: (e) =>
                                                setTo(e.target.value),
                                        }}
                                    >
                                        <option value="">
                                            Pilih gudang tujuan
                                        </option>
                                        {options.destinations
                                            .filter(
                                                (w) => String(w.id) !== from,
                                            )
                                            .map((w) => (
                                                <option key={w.id} value={w.id}>
                                                    {w.label}
                                                </option>
                                            ))}
                                    </Select>
                                    <Input
                                        name="transfer_date"
                                        type="date"
                                        label="Tanggal Kirim"
                                        defaultValue={r.transfer_date}
                                        required
                                        inputProps={{ max: options.today }}
                                    />
                                    <Input
                                        name="reference"
                                        label="Referensi"
                                        tip="Nomor surat jalan dibuat otomatis (SJ-…). Isi referensi lain bila perlu: resi ekspedisi / plat truk, supaya mudah dilacak."
                                        placeholder="cth. resi / B 1234 XY"
                                    />
                                    <Textarea
                                        name="notes"
                                        label="Catatan"
                                        rows={2}
                                        className="sm:col-span-2 lg:col-span-4"
                                    />
                                    <label
                                        className="flex items-start gap-2 text-sm text-slate-700 sm:col-span-2 lg:col-span-4"
                                        data-testid="auto-print"
                                    >
                                        <input
                                            type="checkbox"
                                            name="print_delivery_note"
                                            value="1"
                                            className="form-checkbox mt-0.5"
                                            checked={autoPrint}
                                            onChange={(e) =>
                                                setAutoPrint(e.target.checked)
                                            }
                                        />
                                        <span>
                                            Cetak surat jalan otomatis setelah
                                            dikirim{" "}
                                            <Hint text="Dialog cetak langsung terbuka di halaman detail setelah transfer dikirim. Nomor surat jalan (SJ-…) selalu dibuat otomatis, dicentang atau tidak." />
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div className="card">
                                <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                                            <CubeIcon className="size-5 text-slate-400" />{" "}
                                            Barang Dikirim
                                        </h2>
                                        <p className="mt-0.5 text-sm text-slate-500">
                                            Barang yang punya Isi per Koli di
                                            master produk otomatis diisi per
                                            koli (koli × isi + pcs lepas);
                                            tautan &quot;tanpa koli&quot; bila
                                            dikirim dalam pcs.{" "}
                                            {hideToBin
                                                ? "Bin tujuan tidak perlu diisi: gudang penerima memilih raknya saat menerima."
                                                : "Lokasi tujuan otomatis terisi bin utama lokasi tetap SKU; bila bin utama penuh, sisanya ke bin cadangan."}
                                        </p>
                                    </div>
                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-start">
                                        <button
                                            type="button"
                                            className="btn-secondary whitespace-nowrap"
                                            onClick={() => setBulk("pick")}
                                            data-testid="bulk-button"
                                        >
                                            <ClipboardDocumentListIcon className="size-5" />{" "}
                                            Input Banyak
                                        </button>
                                        <ScanBox
                                            onScan={onScan}
                                            error={scanError}
                                            placeholder="Scan SKU / barcode / QR koli lalu Enter"
                                            className="sm:w-72"
                                        />
                                    </div>
                                </div>

                                <ItemsError message={err("items")} />
                                {splitNote && (
                                    <p className="mx-5 mt-4 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-700">
                                        {splitNote}
                                    </p>
                                )}
                                {(!from || !to) && (
                                    <p className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">
                                        Pilih gudang asal dan tujuan dulu agar
                                        daftar lokasi bin muncul.
                                    </p>
                                )}

                                <div className="overflow-x-auto p-5 pt-4">
                                    <table className="min-w-full text-sm">
                                        <thead className="text-left text-[13px] text-slate-500">
                                            <tr>
                                                <th className="py-2 pr-2 font-normal">
                                                    Barang{" "}
                                                    <span className="whitespace-nowrap">
                                                        *{" "}
                                                        <Hint text="Varian (SKU) yang dikirim. Bisa scan barcode / SKU untuk menambah baris." />
                                                    </span>
                                                </th>
                                                <th className="px-2 py-2 font-normal">
                                                    Dari{" "}
                                                    <span className="whitespace-nowrap">
                                                        Bin{" "}
                                                        <Hint text="Bin di gudang asal tempat barang diambil. Kosong = stok Tanpa bin." />
                                                    </span>
                                                </th>
                                                {!hideToBin && (
                                                    <th className="px-2 py-2 font-normal">
                                                        Ke{" "}
                                                        <span className="whitespace-nowrap">
                                                            Bin{" "}
                                                            <Hint text="Bin di gudang tujuan tempat barang akan ditaruh. Bisa diubah lagi saat diterima." />
                                                        </span>
                                                    </th>
                                                )}
                                                <th className="px-2 py-2 font-normal">
                                                    Jumlah (pcs){" "}
                                                    <span className="whitespace-nowrap">
                                                        *{" "}
                                                        <Hint text="Jumlah pcs yang dikirim. Baris koli diisi sebagai jumlah koli × isi per koli + pcs lepas; totalnya tetap dikirim dalam pcs." />
                                                    </span>
                                                </th>
                                                <th className="px-2 py-2 font-normal">
                                                    Keterangan
                                                </th>
                                                <th className="py-2 pl-2" />
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {items.map((item, index) => {
                                                const carton = cartonText(item);
                                                if (item.carton_code) {
                                                    return (
                                                        <tr
                                                            key={item.key}
                                                            className="align-top"
                                                            data-testid="item-row"
                                                        >
                                                            <td className="py-1.5 pr-2">
                                                                <input
                                                                    type="hidden"
                                                                    name={`items[${index}][carton_code]`}
                                                                    value={
                                                                        item.carton_code
                                                                    }
                                                                />
                                                                <input
                                                                    type="hidden"
                                                                    name={`items[${index}][product_variant_id]`}
                                                                    value={
                                                                        item.product_variant_id
                                                                    }
                                                                />
                                                                <input
                                                                    type="hidden"
                                                                    name={`items[${index}][from_location_id]`}
                                                                    value={
                                                                        item.from_location_id
                                                                    }
                                                                />
                                                                <input
                                                                    type="hidden"
                                                                    name={`items[${index}][qty]`}
                                                                    value={
                                                                        item.qty
                                                                    }
                                                                />
                                                                <p className="flex items-center gap-1.5 font-mono text-sm font-medium text-violet-700">
                                                                    <QrCodeIcon className="size-4" />{" "}
                                                                    {
                                                                        item.carton_code
                                                                    }
                                                                </p>
                                                                <p className="text-xs text-slate-500">
                                                                    {
                                                                        item.carton_sku
                                                                    }{" "}
                                                                    · koli utuh
                                                                </p>
                                                                <RowError
                                                                    message={
                                                                        err(
                                                                            `items.${index}.carton_code`,
                                                                        ) ??
                                                                        err(
                                                                            `items.${index}.product_variant_id`,
                                                                        )
                                                                    }
                                                                />
                                                            </td>
                                                            <td className="px-2 py-1.5">
                                                                <span
                                                                    className={clsx(
                                                                        "inline-block py-2 text-sm",
                                                                        item.from_location_id
                                                                            ? "font-mono text-slate-700"
                                                                            : "text-slate-400",
                                                                    )}
                                                                >
                                                                    {fromLocations.find(
                                                                        (l) =>
                                                                            String(
                                                                                l.id,
                                                                            ) ===
                                                                            item.from_location_id,
                                                                    )?.code ??
                                                                        "Tanpa bin"}
                                                                </span>
                                                            </td>
                                                            {hideToBin ? (
                                                                <input
                                                                    type="hidden"
                                                                    name={`items[${index}][to_location_id]`}
                                                                    value={
                                                                        item.to_location_id
                                                                    }
                                                                />
                                                            ) : (
                                                                <td className="px-2 py-1.5">
                                                                    <SelectInput
                                                                        className={clsx(
                                                                            "form-input min-w-36",
                                                                            err(
                                                                                `items.${index}.to_location_id`,
                                                                            ) &&
                                                                                "form-input-error",
                                                                        )}
                                                                        name={`items[${index}][to_location_id]`}
                                                                        value={
                                                                            item.to_location_id
                                                                        }
                                                                        aria-label="Ke bin"
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            update(
                                                                                item.key,
                                                                                {
                                                                                    to_location_id:
                                                                                        e
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                            )
                                                                        }
                                                                    >
                                                                        <option value="">
                                                                            Tanpa
                                                                            bin
                                                                        </option>
                                                                        {toLocations.map(
                                                                            (
                                                                                l,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        l.id
                                                                                    }
                                                                                    value={
                                                                                        l.id
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        l.code
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </SelectInput>
                                                                    <RowError
                                                                        message={err(
                                                                            `items.${index}.to_location_id`,
                                                                        )}
                                                                    />
                                                                </td>
                                                            )}
                                                            <td className="px-2 py-1.5 text-right">
                                                                <span className="inline-block py-2 text-sm font-medium tabular-nums text-slate-700">
                                                                    {item.qty}
                                                                </span>
                                                                <p className="text-xs text-slate-400">
                                                                    isi koli
                                                                </p>
                                                            </td>
                                                            <td className="px-2 py-1.5">
                                                                <input
                                                                    type="text"
                                                                    className="form-input min-w-40"
                                                                    maxLength={
                                                                        255
                                                                    }
                                                                    name={`items[${index}][notes]`}
                                                                    value={
                                                                        item.notes
                                                                    }
                                                                    aria-label="Keterangan"
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        update(
                                                                            item.key,
                                                                            {
                                                                                notes: e
                                                                                    .target
                                                                                    .value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            </td>
                                                            <td className="py-1.5 pl-2">
                                                                <button
                                                                    type="button"
                                                                    className="btn-icon hover:bg-rose-50 hover:text-rose-600"
                                                                    title="Hapus baris"
                                                                    onClick={() =>
                                                                        setItems(
                                                                            (
                                                                                rows,
                                                                            ) =>
                                                                                rows.filter(
                                                                                    (
                                                                                        row,
                                                                                    ) =>
                                                                                        row.key !==
                                                                                        item.key,
                                                                                ),
                                                                        )
                                                                    }
                                                                >
                                                                    <TrashIcon className="size-5" />
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    );
                                                }
                                                return (
                                                    <tr
                                                        key={item.key}
                                                        className="align-top"
                                                        data-testid="item-row"
                                                    >
                                                        <td className="py-1.5 pr-2">
                                                            <LocalSelect
                                                                name={`items[${index}][product_variant_id]`}
                                                                value={
                                                                    item.product_variant_id
                                                                }
                                                                options={
                                                                    variantOptions
                                                                }
                                                                placeholder="Cari SKU / nama barang"
                                                                className="min-w-64"
                                                                invalid={
                                                                    !!err(
                                                                        `items.${index}.product_variant_id`,
                                                                    )
                                                                }
                                                                aria-label="Barang"
                                                                onChange={(
                                                                    value,
                                                                ) =>
                                                                    update(
                                                                        item.key,
                                                                        {
                                                                            product_variant_id:
                                                                                value,
                                                                        },
                                                                        (
                                                                            rows,
                                                                            i,
                                                                        ) =>
                                                                            value
                                                                                ? fillDefault(
                                                                                      rows,
                                                                                      i,
                                                                                  )
                                                                                : rows,
                                                                    )
                                                                }
                                                                disabled={
                                                                    !!item.stock_request_item_id
                                                                }
                                                            />
                                                            {item.stock_request_item_id && (
                                                                <p
                                                                    className="mt-1 flex items-center gap-1 text-xs text-sky-700"
                                                                    data-testid="request-chip"
                                                                >
                                                                    <input
                                                                        type="hidden"
                                                                        name={`items[${index}][stock_request_item_id]`}
                                                                        value={
                                                                            item.stock_request_item_id
                                                                        }
                                                                    />
                                                                    <ClipboardDocumentListIcon className="size-3.5" />{" "}
                                                                    <span className="font-mono">
                                                                        {
                                                                            item.request_number
                                                                        }
                                                                    </span>{" "}
                                                                    · sisa{" "}
                                                                    {
                                                                        item.request_remaining
                                                                    }
                                                                </p>
                                                            )}
                                                            <RowError
                                                                message={err(
                                                                    `items.${index}.product_variant_id`,
                                                                )}
                                                            />
                                                        </td>
                                                        <td className="px-2 py-1.5">
                                                            <SelectInput
                                                                className={clsx(
                                                                    "form-input min-w-36",
                                                                    err(
                                                                        `items.${index}.from_location_id`,
                                                                    ) &&
                                                                        "form-input-error",
                                                                )}
                                                                name={`items[${index}][from_location_id]`}
                                                                value={
                                                                    item.from_location_id
                                                                }
                                                                aria-label="Dari bin"
                                                                onChange={(e) =>
                                                                    update(
                                                                        item.key,
                                                                        {
                                                                            from_location_id:
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <option value="">
                                                                    Tanpa bin
                                                                </option>
                                                                {fromLocations.map(
                                                                    (l) => (
                                                                        <option
                                                                            key={
                                                                                l.id
                                                                            }
                                                                            value={
                                                                                l.id
                                                                            }
                                                                        >
                                                                            {
                                                                                l.code
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </SelectInput>
                                                            <RowError
                                                                message={err(
                                                                    `items.${index}.from_location_id`,
                                                                )}
                                                            />
                                                        </td>
                                                        {hideToBin ? (
                                                            <input
                                                                type="hidden"
                                                                name={`items[${index}][to_location_id]`}
                                                                value={
                                                                    item.to_location_id
                                                                }
                                                            />
                                                        ) : (
                                                            <td className="px-2 py-1.5">
                                                                <SelectInput
                                                                    className={clsx(
                                                                        "form-input min-w-36",
                                                                        err(
                                                                            `items.${index}.to_location_id`,
                                                                        ) &&
                                                                            "form-input-error",
                                                                    )}
                                                                    name={`items[${index}][to_location_id]`}
                                                                    value={
                                                                        item.to_location_id
                                                                    }
                                                                    aria-label="Ke bin"
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        update(
                                                                            item.key,
                                                                            {
                                                                                to_location_id:
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    <option value="">
                                                                        Tanpa
                                                                        bin
                                                                    </option>
                                                                    {toLocations.map(
                                                                        (l) => (
                                                                            <option
                                                                                key={
                                                                                    l.id
                                                                                }
                                                                                value={
                                                                                    l.id
                                                                                }
                                                                            >
                                                                                {
                                                                                    l.code
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </SelectInput>
                                                                <RowError
                                                                    message={err(
                                                                        `items.${index}.to_location_id`,
                                                                    )}
                                                                />
                                                            </td>
                                                        )}
                                                        <td className="px-2 py-1.5">
                                                            {item.koli ? (
                                                                <div
                                                                    className="rounded-lg border border-dashed border-slate-300 p-2"
                                                                    data-testid="koli-row"
                                                                >
                                                                    <input
                                                                        type="hidden"
                                                                        name={`items[${index}][qty]`}
                                                                        value={
                                                                            item.qty
                                                                        }
                                                                    />
                                                                    <div className="flex items-end gap-1">
                                                                        <label className="block">
                                                                            <span className="mb-0.5 block text-[11px] leading-none text-slate-500">
                                                                                Koli
                                                                            </span>
                                                                            <input
                                                                                type="number"
                                                                                min={
                                                                                    0
                                                                                }
                                                                                step={
                                                                                    1
                                                                                }
                                                                                className={clsx(
                                                                                    "form-input w-16 text-right",
                                                                                    err(
                                                                                        `items.${index}.qty`,
                                                                                    ) &&
                                                                                        "form-input-error",
                                                                                )}
                                                                                value={
                                                                                    item.cartons
                                                                                }
                                                                                placeholder="0"
                                                                                autoFocus={
                                                                                    item.key ===
                                                                                    focusKey
                                                                                }
                                                                                aria-label="Jumlah koli"
                                                                                title="Jumlah koli yang dikirim"
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateKoli(
                                                                                        item.key,
                                                                                        {
                                                                                            cartons:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            />
                                                                        </label>
                                                                        <span className="pb-2 text-slate-400">
                                                                            ×
                                                                        </span>
                                                                        <label className="block">
                                                                            <span className="mb-0.5 block text-[11px] leading-none text-slate-500">
                                                                                Isi
                                                                                /
                                                                                koli
                                                                            </span>
                                                                            <input
                                                                                type="number"
                                                                                min={
                                                                                    0
                                                                                }
                                                                                step={
                                                                                    1
                                                                                }
                                                                                className="form-input w-16 text-right"
                                                                                value={
                                                                                    item.per
                                                                                }
                                                                                placeholder="—"
                                                                                aria-label="Isi per koli"
                                                                                title="Jumlah pcs di tiap koli (bawaan dari Isi per Koli di master produk)"
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateKoli(
                                                                                        item.key,
                                                                                        {
                                                                                            per: e
                                                                                                .target
                                                                                                .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            />
                                                                        </label>
                                                                        <span className="pb-2 text-slate-400">
                                                                            +
                                                                        </span>
                                                                        <label className="block">
                                                                            <span className="mb-0.5 block text-[11px] leading-none text-slate-500">
                                                                                Pcs
                                                                                lepas
                                                                            </span>
                                                                            <input
                                                                                type="number"
                                                                                min={
                                                                                    0
                                                                                }
                                                                                step={
                                                                                    1
                                                                                }
                                                                                className="form-input w-16 text-right"
                                                                                value={
                                                                                    item.loose
                                                                                }
                                                                                placeholder="0"
                                                                                aria-label="Pcs lepas"
                                                                                title="Pcs di luar koli (sisa yang tidak genap satu koli)"
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    updateKoli(
                                                                                        item.key,
                                                                                        {
                                                                                            loose: e
                                                                                                .target
                                                                                                .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            />
                                                                        </label>
                                                                    </div>
                                                                    <p className="mt-1 text-xs text-slate-500">
                                                                        ={" "}
                                                                        <span
                                                                            className="font-medium tabular-nums text-slate-700"
                                                                            data-testid="koli-total"
                                                                        >
                                                                            {int(
                                                                                item.qty,
                                                                            )}
                                                                        </span>{" "}
                                                                        pcs ·{" "}
                                                                        <button
                                                                            type="button"
                                                                            className="underline hover:text-slate-700"
                                                                            onClick={() =>
                                                                                toggleKoli(
                                                                                    item.key,
                                                                                )
                                                                            }
                                                                        >
                                                                            tanpa
                                                                            koli
                                                                        </button>
                                                                    </p>
                                                                </div>
                                                            ) : (
                                                                <div className="flex items-start gap-1">
                                                                    <input
                                                                        type="number"
                                                                        min={1}
                                                                        step={1}
                                                                        className={clsx(
                                                                            "form-input w-24 text-right",
                                                                            err(
                                                                                `items.${index}.qty`,
                                                                            ) &&
                                                                                "form-input-error",
                                                                        )}
                                                                        name={`items[${index}][qty]`}
                                                                        value={
                                                                            item.qty
                                                                        }
                                                                        aria-label="Jumlah"
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            update(
                                                                                item.key,
                                                                                {
                                                                                    qty: e
                                                                                        .target
                                                                                        .value,
                                                                                },
                                                                            )
                                                                        }
                                                                        onBlur={() =>
                                                                            update(
                                                                                item.key,
                                                                                {},
                                                                                (
                                                                                    rows,
                                                                                    i,
                                                                                ) =>
                                                                                    spread(
                                                                                        rows,
                                                                                        i,
                                                                                    ),
                                                                            )
                                                                        }
                                                                    />
                                                                    <button
                                                                        type="button"
                                                                        className="btn-secondary px-2 py-1.5 text-xs"
                                                                        onClick={() =>
                                                                            toggleKoli(
                                                                                item.key,
                                                                            )
                                                                        }
                                                                        title="Isi jumlah sebagai koli × isi per koli + pcs lepas"
                                                                    >
                                                                        koli
                                                                    </button>
                                                                </div>
                                                            )}
                                                            {!item.koli &&
                                                                carton && (
                                                                    <p className="mt-1 text-xs text-slate-500">
                                                                        {carton}
                                                                    </p>
                                                                )}
                                                            {(() => {
                                                                const info =
                                                                    looseOf(
                                                                        item,
                                                                    );
                                                                if (!info)
                                                                    return null;
                                                                const over =
                                                                    plainTotal(
                                                                        item,
                                                                    ) >
                                                                    info.loose;
                                                                return (
                                                                    <p
                                                                        className={clsx(
                                                                            "mt-1 flex items-start gap-1 text-xs",
                                                                            over
                                                                                ? "text-amber-700"
                                                                                : "text-slate-500",
                                                                        )}
                                                                        data-testid="loose-hint"
                                                                    >
                                                                        <QrCodeIcon className="mt-px size-3.5 shrink-0" />
                                                                        <span>
                                                                            {
                                                                                info.cartons
                                                                            }{" "}
                                                                            koli
                                                                            ber-QR
                                                                            (
                                                                            {
                                                                                info.carton_pcs
                                                                            }{" "}
                                                                            pcs)
                                                                            di
                                                                            bin
                                                                            ini
                                                                            ·
                                                                            lepas{" "}
                                                                            {
                                                                                info.loose
                                                                            }{" "}
                                                                            pcs.
                                                                            {over
                                                                                ? " Scan QR koli untuk mengirim koli utuh; tanpa scan maksimal " +
                                                                                  info.loose +
                                                                                  " pcs."
                                                                                : " Pcs tanpa scan maksimal " +
                                                                                  info.loose +
                                                                                  "."}
                                                                        </span>
                                                                    </p>
                                                                );
                                                            })()}
                                                            {item.stock_request_item_id &&
                                                                int(item.qty) >
                                                                    (item.request_remaining ??
                                                                        0) && (
                                                                    <p className="mt-1 text-xs text-amber-700">
                                                                        Melebihi
                                                                        sisa
                                                                        permintaan
                                                                        (
                                                                        {
                                                                            item.request_remaining
                                                                        }
                                                                        ).
                                                                    </p>
                                                                )}
                                                            <RowError
                                                                message={err(
                                                                    `items.${index}.qty`,
                                                                )}
                                                            />
                                                        </td>
                                                        <td className="px-2 py-1.5">
                                                            <input
                                                                type="text"
                                                                className="form-input min-w-40"
                                                                maxLength={255}
                                                                name={`items[${index}][notes]`}
                                                                value={
                                                                    item.notes
                                                                }
                                                                aria-label="Keterangan"
                                                                onChange={(e) =>
                                                                    update(
                                                                        item.key,
                                                                        {
                                                                            notes: e
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                        <td className="py-1.5 pl-2">
                                                            {items.length >
                                                                1 && (
                                                                <button
                                                                    type="button"
                                                                    className="btn-icon hover:bg-rose-50 hover:text-rose-600"
                                                                    title="Hapus baris"
                                                                    onClick={() =>
                                                                        setItems(
                                                                            (
                                                                                rows,
                                                                            ) =>
                                                                                rows.filter(
                                                                                    (
                                                                                        row,
                                                                                    ) =>
                                                                                        row.key !==
                                                                                        item.key,
                                                                                ),
                                                                        )
                                                                    }
                                                                >
                                                                    <TrashIcon className="size-5" />
                                                                </button>
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                        <tfoot className="border-t border-slate-100 text-[13px] text-slate-500">
                                            <tr>
                                                <td
                                                    colSpan={hideToBin ? 2 : 3}
                                                    className="py-2 pr-2 text-right"
                                                >
                                                    Total
                                                </td>
                                                <td
                                                    className="px-2 py-2 text-right font-medium tabular-nums text-slate-700"
                                                    data-testid="total-qty"
                                                >
                                                    {total}
                                                </td>
                                                <td colSpan={2} />
                                            </tr>
                                        </tfoot>
                                    </table>
                                    <button
                                        type="button"
                                        className="btn-secondary mt-3"
                                        onClick={() =>
                                            setItems((rows) => [
                                                ...rows,
                                                {
                                                    ...BLANK,
                                                    from_location_id:
                                                        rows[rows.length - 1]
                                                            ?.from_location_id ??
                                                        "",
                                                    key: takeKey(),
                                                },
                                            ])
                                        }
                                    >
                                        <PlusIcon className="size-5" /> Tambah
                                        Baris
                                    </button>
                                    <p className="mt-3 text-xs text-slate-500">
                                        Stok di bin asal harus mencukupi. Di bin
                                        yang berisi koli ber-QR, pcs tanpa scan
                                        dibatasi stok lepas; koli utuh dikirim
                                        dengan scan QR koli. Barang yang sama
                                        dari bin asal yang sama tidak boleh
                                        ditulis dua kali ke bin tujuan yang
                                        sama.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {bulk && (
                            <BulkModal
                                mode="transfer"
                                tab={bulk}
                                variants={options.variants}
                                onClose={() => setBulk(null)}
                                onApply={addEntries}
                            />
                        )}
                    </>
                );
            }}
        </ResourceForm>
    );
}
