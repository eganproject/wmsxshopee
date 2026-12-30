"use client";

import { useMemo, useRef, useState } from "react";
import clsx from "clsx";
import {
    CheckIcon,
    CubeIcon,
    DocumentIcon,
    DocumentTextIcon,
    InformationCircleIcon,
    PlusIcon,
    QueueListIcon,
    TrashIcon,
} from "@heroicons/react/24/outline";
import type { ReceiptForm, ReceiptItemInput, VariantOption } from "@/lib/types";
import { fixedBinsFor, spreadToFixedBins } from "@/lib/fixed-bins";
import { AppLink } from "@/components/ui/app-link";
import { AutoTextarea } from "@/components/ui/auto-textarea";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { useToast } from "@/components/ui/toast";
import {
    ResourceForm,
    Field,
    Input,
    Select,
    Textarea,
} from "@/components/forms/resource-form";
import {
    ConfirmSubmit,
    findVariant,
    ItemsError,
    reportScanMiss,
    RowError,
    ScanBox,
} from "../doc-shared";
import { BulkModal, type BulkEntry } from "./receipt-bulk-modal";
import { SelectInput } from "@/components/ui/select-input";

/** koli: baris diisi sebagai koli × isi + pcs lepas (tombol koli di baris); false = jumlah pcs biasa. */
type Row = ReceiptItemInput & {
    key: number;
    koli: boolean;
    carton_qtys: string[];
    carton_codes: string[];
    loose_qty: string;
    per: string;
    open?: boolean;
};

const BLANK: Row = {
    key: 0,
    product_variant_id: "",
    warehouse_location_id: "",
    qty_ordered: "",
    qty_received: "",
    qty_damaged: "",
    notes: "",
    koli: false,
    carton_qtys: [],
    carton_codes: [],
    loose_qty: "",
    per: "",
};
/** Samakan panjang daftar kode QR koli dengan daftar isi koli. */
const alignCodes = (codes: string[], count: number): string[] =>
    count <= codes.length
        ? codes.slice(0, count)
        : [...codes, ...Array.from({ length: count - codes.length }, () => "")];
const int = (v: string | number | undefined | null) =>
    parseInt(String(v ?? "")) || 0;
/** Total pcs baris koli: isi semua koli + pcs lepas. */
const cartonTotal = (row: Pick<Row, "carton_qtys" | "loose_qty">) =>
    row.carton_qtys.reduce((s, q) => s + int(q), 0) + int(row.loose_qty);
/** Jadikan baris koli: jumlah pcs dipecah jadi koli utuh (isi per koli) + pcs lepas. */
const toKoli = (row: Row, perHint: number | null): Row => {
    const per = int(row.per) || int(perHint);
    const pcs = int(row.qty_received);
    const cartons = per > 0 ? Math.floor(pcs / per) : 0;
    return {
        ...row,
        koli: true,
        per: per ? String(per) : row.per,
        carton_qtys: Array.from({ length: cartons }, () => String(per)),
        carton_codes: alignCodes([], cartons),
        loose_qty: pcs - cartons * per > 0 ? String(pcs - cartons * per) : "",
    };
};
/** Ubah jumlah koli: koli lama tetap isinya, koli baru memakai isi per koli (atau isi koli terakhir). */
const resizeCartons = (row: Row, count: number): string[] => {
    const n = Math.max(0, Math.min(500, count));
    const fill =
        row.per !== ""
            ? row.per
            : (row.carton_qtys[row.carton_qtys.length - 1] ?? "");
    return n <= row.carton_qtys.length
        ? row.carton_qtys.slice(0, n)
        : [
              ...row.carton_qtys,
              ...Array.from({ length: n - row.carton_qtys.length }, () => fill),
          ];
};

export function ReceiptFormView({ data }: { data: ReceiptForm }) {
    const { record: r, options } = data;
    const edit = r.id !== null;
    const toast = useToast();
    const [warehouse, setWarehouse] = useState(
        r.warehouse_id ? String(r.warehouse_id) : "",
    );
    const warehouseOf = (id: string) =>
        options.warehouses.find((w) => String(w.id) === id);
    /** Gudang scan QR koli: tiap koli pada baris koli harus punya kode dari label yang sudah menempel (scan atau ketik). */
    const scanCartons = warehouseOf(warehouse)?.carton_label === "scan";
    const binRequired = warehouseOf(warehouse)?.bin_required ?? false;
    const perOf = (variantId: string) =>
        options.variants.find((v) => String(v.id) === variantId)?.per ?? null;
    const [items, setItems] = useState<Row[]>(() =>
        (r.items.length ? r.items : [BLANK]).map((it, i) => {
            const row: Row = {
                ...BLANK,
                ...it,
                key: i,
                koli: it.unit === "carton",
                carton_qtys: it.carton_qtys ?? [],
                carton_codes: alignCodes(
                    it.carton_codes ?? [],
                    (it.carton_qtys ?? []).length,
                ),
                loose_qty: it.loose_qty ?? "",
            };
            row.per =
                row.carton_qtys[0] ??
                (perOf(row.product_variant_id)
                    ? String(perOf(row.product_variant_id))
                    : "");
            return row;
        }),
    );
    // Satu penghitung kunci baris untuk semua jalur (scan, Input Banyak, pecah bin) supaya tidak ada kunci ganda.
    const keyRef = useRef(r.items.length || 1);
    const takeKey = () => keyRef.current++;
    const [scanError, setScanError] = useState("");
    /** Baris yang baru diubah ke mode koli: kotak Koli-nya langsung difokus. */
    const [focusKey, setFocusKey] = useState<number | null>(null);
    const [splitNote, setSplitNote] = useState("");
    const [bulk, setBulk] = useState<"pick" | "paste" | null>(null);

    const variantOptions = useMemo(
        () =>
            options.variants.map((v) => ({
                value: String(v.id),
                text: v.label,
                search: `${v.sku} ${v.barcode ?? ""}`,
            })),
        [options.variants],
    );
    const locations = useMemo(
        () =>
            options.locations.filter(
                (l) => String(l.warehouse_id) === warehouse,
            ),
        [options.locations, warehouse],
    );

    /** Baris baru ikut lokasi bin baris terakhir supaya tidak perlu pilih ulang. */
    const blank = (key: number, from?: Row[]): Row => {
        const last = (from ?? items)[(from ?? items).length - 1];
        return {
            ...BLANK,
            warehouse_location_id: last ? last.warehouse_location_id : "",
            key,
        };
    };

    /**
     * Bin utama penuh (sesuai kapasitas): kelebihan diterima dipindah ke bin cadangan.
     * Jumlah dipesan ikut dipindah supaya selisih per baris tetap benar.
     */
    const spread = (rows: Row[], index: number): Row[] => {
        const item = rows[index];
        // Baris koli tidak dipecah antar bin: satu koli utuh ditaruh di satu bin.
        if (!item?.product_variant_id || item.koli) return rows;
        const bins = fixedBinsFor(
            options.defaults,
            warehouse,
            item.product_variant_id,
        );
        if (bins.length < 2) return rows;
        const { items: next, changed } = spreadToFixedBins(rows, index, {
            bins,
            qtyKey: "qty_received",
            locKey: "warehouse_location_id",
            same: (row) => row.product_variant_id === item.product_variant_id,
            make: (loc, qty) => ({
                ...BLANK,
                product_variant_id: item.product_variant_id,
                warehouse_location_id: loc,
                qty_received: String(qty),
                key: takeKey(),
            }),
            moved: (from, to, qty) => {
                if (from.qty_ordered === "" || from.qty_ordered === null)
                    return;
                const take = Math.min(qty, int(from.qty_ordered));
                from.qty_ordered = String(int(from.qty_ordered) - take);
                to.qty_ordered = String(int(to.qty_ordered) + take);
            },
        });
        if (changed)
            setSplitNote(
                "Bin utama penuh, sisa barang disarankan ke bin cadangan (lihat Inventori > SKU per Gudang).",
            );
        return next;
    };

    /** Bin utama lokasi tetap SKU di gudang ini menggantikan bin baris sebelumnya. */
    const fillDefault = (rows: Row[], index: number): Row[] => {
        const bins = fixedBinsFor(
            options.defaults,
            warehouse,
            rows[index].product_variant_id,
        );
        const per = perOf(rows[index].product_variant_id);
        const next = rows.map((row, i) =>
            i === index
                ? autoKoli({
                      ...row,
                      warehouse_location_id: bins.length
                          ? bins[0].id
                          : row.warehouse_location_id,
                      per: per ? String(per) : row.per,
                  })
                : row,
        );
        return spread(next, index);
    };

    /**
     * Barang yang punya "Isi per Koli" di master produk langsung jadi baris koli dengan isi per koli terisi:
     * pengguna tinggal mengisi jumlah koli (tautan "tanpa koli" bila ternyata datang dalam pcs).
     */
    const autoKoli = (row: Row): Row =>
        row.koli || !int(perOf(row.product_variant_id))
            ? row
            : toKoli(row, perOf(row.product_variant_id));

    const update = (
        key: number,
        patch: Partial<Row>,
        then?: (rows: Row[], index: number) => Row[],
    ) =>
        setItems((rows) => {
            const index = rows.findIndex((row) => row.key === key);
            const next = rows.map((row) =>
                row.key === key ? { ...row, ...patch } : row,
            );
            return then ? then(next, index) : next;
        });

    /**
     * Tambah barang (scan / input banyak): barang yang sudah ada ditambah jumlahnya di baris terakhirnya, barang baru mengisi baris kosong atau baris baru.
     * Mode koli: scan menambah 1 koli; jumlah pcs dari Input Banyak dipecah jadi koli utuh (sesuai isi per koli) + pcs lepas.
     */
    const addEntries = (entries: BulkEntry[]) => {
        setItems((rows) => {
            let next = rows.map((row) => ({ ...row }));
            const add = (
                row: Row,
                field: "qty_received" | "qty_ordered" | "qty_damaged",
                qty: number | "" | undefined,
            ) => {
                if (qty === "" || qty === undefined || qty === null) return;
                if (field === "qty_received" && row.koli) {
                    const per =
                        int(row.per) || int(perOf(row.product_variant_id));
                    const pcs = int(qty);
                    const cartons = per > 0 ? Math.floor(pcs / per) : 0;
                    row.carton_qtys = [
                        ...row.carton_qtys,
                        ...Array.from({ length: cartons }, () => String(per)),
                    ];
                    row.carton_codes = alignCodes(
                        row.carton_codes,
                        row.carton_qtys.length,
                    );
                    row.loose_qty = String(
                        int(row.loose_qty) + (per > 0 ? pcs % per : pcs),
                    );
                    return;
                }
                row[field] = String(int(row[field]) + int(qty));
            };
            const addCartons = (row: Row, count: number) => {
                row.carton_qtys = resizeCartons(
                    row,
                    row.carton_qtys.length + count,
                );
                row.carton_codes = alignCodes(
                    row.carton_codes,
                    row.carton_qtys.length,
                );
            };
            for (const entry of entries) {
                const id = String(entry.id);
                let index = next
                    .map((row) => row.product_variant_id)
                    .lastIndexOf(id);
                const isNew = index < 0;
                if (isNew) {
                    index = next.findIndex((row) => !row.product_variant_id);
                    if (index < 0) {
                        next.push(blank(takeKey(), next));
                        index = next.length - 1;
                    }
                    next[index] = {
                        ...next[index],
                        product_variant_id: id,
                        qty_received: "",
                        carton_qtys: [],
                        carton_codes: [],
                        loose_qty: "",
                        per: perOf(id) ? String(perOf(id)) : "",
                    };
                }
                if (entry.cartons) {
                    next[index].koli = true;
                    addCartons(next[index], entry.cartons);
                }
                add(next[index], "qty_received", entry.received);
                add(next[index], "qty_ordered", entry.ordered);
                add(next[index], "qty_damaged", entry.damaged);
                if (next[index].qty_received === "")
                    next[index].qty_received = "0";
                next = isNew ? fillDefault(next, index) : spread(next, index);
            }
            return next;
        });
        setBulk(null);
        if (entries.length > 1)
            toast.push(
                "success",
                `${entries.length} barang ditambahkan ke daftar.`,
            );
    };

    /** Mode scan QR koli: kode yang bukan barang dianggap label koli untuk baris terakhir yang berisi barang. */
    const addCartonCode = (code: string): boolean => {
        const index = items
            .map((row) => row.product_variant_id)
            .findLastIndex(Boolean);
        if (index < 0) {
            setScanError(
                `Kode ${code} bukan barang. Scan barangnya dulu, lalu QR tiap kolinya.`,
            );
            return false;
        }
        if (items.some((row) => row.carton_codes.includes(code))) {
            setScanError(`QR koli ${code} sudah discan.`);
            return false;
        }
        setItems((rows) =>
            rows.map((row, i) => {
                if (i !== index) return row;
                let j = row.carton_codes.findIndex((c) => !c);
                let qtys = row.carton_qtys;
                if (j < 0) {
                    qtys = resizeCartons(row, row.carton_qtys.length + 1);
                    j = qtys.length - 1;
                }
                const codes = alignCodes(row.carton_codes, qtys.length);
                codes[j] = code;
                return {
                    ...row,
                    koli: true,
                    carton_qtys: qtys,
                    carton_codes: codes,
                    open: true,
                };
            }),
        );
        setScanError("");
        return true;
    };

    const onScan = (code: string) => {
        const variant = findVariant(options.variants, code);
        if (!variant) {
            if (scanCartons && addCartonCode(code)) return;
            reportScanMiss(code, "receipt");
            if (!scanCartons)
                setScanError(`SKU / barcode ${code} tidak ditemukan.`);
            return;
        }
        setScanError("");
        // Baris koli (atau barang baru yang punya isi per koli di master): scan menambah 1 koli; selain itu +1 pcs.
        const existing = items
            .filter((row) => row.product_variant_id === String(variant.id))
            .pop();
        const asKoli = existing
            ? existing.koli
            : int(perOf(String(variant.id))) > 0;
        addEntries(
            asKoli
                ? [{ id: variant.id, cartons: 1 }]
                : [{ id: variant.id, received: 1 }],
        );
    };

    /** Ubah baris pcs ↔ koli. Ke koli: jumlah pcs dipecah jadi koli utuh (isi per koli) + pcs lepas. Ke pcs: total koli jadi jumlah diterima. */
    const toggleKoli = (key: number) => {
        setFocusKey(key);
        update(key, {}, (rows, i) =>
            rows.map((row, j) => {
                if (j !== i) return row;
                if (row.koli)
                    return {
                        ...row,
                        koli: false,
                        qty_received: String(cartonTotal(row)),
                        carton_qtys: [],
                        carton_codes: [],
                        loose_qty: "",
                        open: false,
                    };
                return toKoli(row, perOf(row.product_variant_id));
            }),
        );
    };

    /** Jumlah diterima baik per baris: total koli + pcs lepas di baris koli, kolom Diterima Baik di baris pcs. */
    const receivedOf = (row: Row) =>
        row.koli ? cartonTotal(row) : int(row.qty_received);

    const totals = items.reduce(
        (t, row) => ({
            ordered: t.ordered + int(row.qty_ordered),
            received: t.received + receivedOf(row),
            damaged: t.damaged + int(row.qty_damaged),
            cartons: t.cartons + row.carton_qtys.length,
        }),
        { ordered: 0, received: 0, damaged: 0, cartons: 0 },
    );
    const variance = (row: Row) =>
        row.qty_ordered === ""
            ? null
            : receivedOf(row) + int(row.qty_damaged) - int(row.qty_ordered);

    return (
        <ResourceForm
            action={
                edit
                    ? `/api/inventory/receipts/${r.id}`
                    : "/api/inventory/receipts"
            }
            method={edit ? "PUT" : "POST"}
            back={data.urls.back}
            submitLabel="Simpan"
            title="Simpan penerimaan"
            width="max-w-none"
            footer={({ busy }) => (
                <div className="flex w-full items-center justify-between gap-3">
                    <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
                        <InformationCircleIcon className="size-4" /> Stok baru
                        bertambah setelah penerimaan dikonfirmasi diterima.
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
                            name="action"
                            value="draft"
                            className="btn-secondary"
                            disabled={busy}
                        >
                            <DocumentIcon className="size-5" /> Simpan Draft
                        </button>
                        {data.can.receive && (
                            <ConfirmSubmit
                                name="action"
                                value="receive"
                                disabled={busy}
                                testId="submit-receive"
                                confirm={{
                                    title: "Simpan & terima penerimaan?",
                                    message:
                                        "Stok gudang langsung bertambah sesuai jumlah Diterima Baik dan dokumen tidak bisa diubah lagi. Pastikan barang, jumlah, koli dan lokasi bin sudah benar.",
                                    confirmText: "Simpan & Terima",
                                    variant: "primary",
                                }}
                            >
                                <CheckIcon className="size-5" />{" "}
                                {busy ? "Menyimpan..." : "Simpan & Terima"}
                            </ConfirmSubmit>
                        )}
                    </div>
                </div>
            )}
        >
            {({ errors }) => {
                const err = (key: string) => errors[key]?.[0];
                return (
                    <>
                        <div className="space-y-6">
                            <div className="card">
                                <div className="border-b border-slate-100 px-5 py-3">
                                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                                        <DocumentTextIcon className="size-5 text-slate-400" />{" "}
                                        Informasi Penerimaan
                                    </h2>
                                    <p className="mt-0.5 text-sm text-slate-500">
                                        {r.number ? (
                                            <>
                                                Nomor{" "}
                                                <span className="font-mono font-medium text-slate-700">
                                                    {r.number}
                                                </span>
                                            </>
                                        ) : (
                                            <>
                                                Nomor dibuat otomatis saat
                                                disimpan, cth.{" "}
                                                {r.example_number}.
                                            </>
                                        )}
                                    </p>
                                </div>
                                <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-3">
                                    <Select
                                        name="supplier_id"
                                        label="Supplier"
                                        tip="Pengirim barang. Daftar supplier diatur di Master Data → Supplier."
                                        required
                                        className="sm:col-span-2"
                                        defaultValue={r.supplier_id ?? ""}
                                    >
                                        <option value="">Pilih supplier</option>
                                        {options.suppliers.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.label}
                                            </option>
                                        ))}
                                    </Select>
                                    <Input
                                        name="receipt_date"
                                        type="date"
                                        label="Tanggal Terima"
                                        tip="Tanggal barang benar-benar tiba di gudang. Dipakai di kartu stok dan laporan."
                                        defaultValue={r.receipt_date}
                                        required
                                        inputProps={{ max: options.today }}
                                    />
                                    <Select
                                        name="warehouse_id"
                                        label="Gudang Tujuan"
                                        tip="Gudang yang menerima barang. Pilihan lokasi bin di bawah mengikuti gudang ini."
                                        required
                                        selectProps={{
                                            value: warehouse,
                                            onChange: (e) =>
                                                setWarehouse(e.target.value),
                                        }}
                                    >
                                        <option value="">Pilih gudang</option>
                                        {options.warehouses.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.label}
                                            </option>
                                        ))}
                                    </Select>
                                    <Input
                                        name="supplier_reference"
                                        label="No. PO / Surat Jalan"
                                        tip="Nomor dokumen dari supplier, supaya penerimaan mudah dicocokkan dan dicari kembali."
                                        defaultValue={r.supplier_reference}
                                        placeholder="cth. SJ-0912"
                                    />
                                    <Field
                                        name="attachment"
                                        label="Foto Surat Jalan"
                                        tip="Foto atau PDF surat jalan sebagai bukti. Bisa dibuka lagi dari halaman detail penerimaan."
                                        hint={
                                            r.attachment_url
                                                ? undefined
                                                : "JPG, PNG, WEBP atau PDF, maks. 5 MB."
                                        }
                                    >
                                        {({ id, invalid }) => (
                                            <>
                                                <input
                                                    id={id}
                                                    name="attachment"
                                                    type="file"
                                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                                    className={clsx(
                                                        "form-input file:mr-3 file:border-0 file:bg-transparent file:text-sm file:font-medium",
                                                        invalid &&
                                                            "form-input-error",
                                                    )}
                                                />
                                                {r.attachment_url &&
                                                    !invalid && (
                                                        <label className="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                                                            <a
                                                                href={
                                                                    r.attachment_url
                                                                }
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="text-brand-600 hover:underline"
                                                            >
                                                                Lihat lampiran
                                                            </a>
                                                            ·{" "}
                                                            <input
                                                                type="checkbox"
                                                                name="remove_attachment"
                                                                value="1"
                                                                className="form-checkbox"
                                                            />{" "}
                                                            hapus
                                                        </label>
                                                    )}
                                            </>
                                        )}
                                    </Field>
                                    <Textarea
                                        name="notes"
                                        label="Catatan"
                                        defaultValue={r.notes}
                                        rows={2}
                                        className="sm:col-span-3"
                                    />
                                </div>
                            </div>

                            <div className="card">
                                <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                                            <CubeIcon className="size-5 text-slate-400" />{" "}
                                            Barang Diterima
                                        </h2>
                                        <p className="mt-0.5 text-sm text-slate-500">
                                            Scan SKU / barcode atau pilih
                                            barang, lalu isi jumlah pcs di kolom
                                            Diterima Baik; barang yang datang
                                            dalam koli pakai tombol <b>Koli</b>.{" "}
                                            <Hint text="Scan: barang baru menambah baris, barang yang sama menambah jumlah. Barang yang punya Isi per Koli di master produk otomatis jadi baris koli (scan = 1 koli): tinggal isi jumlah koli dan pcs lepas. Barang lain yang datang dalam koli: klik tombol Koli di barisnya lalu isi jumlah koli, isi per koli, dan pcs lepas; totalnya dihitung otomatis." />
                                            {scanCartons &&
                                                " Gudang ini memberi kode koli dari label yang sudah ada: scan QR tiap koli setelah scan barangnya."}
                                        </p>
                                    </div>
                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-start">
                                        <button
                                            type="button"
                                            className="btn-secondary whitespace-nowrap"
                                            onClick={() => setBulk("pick")}
                                            title="Pilih banyak barang sekaligus dari daftar, atau tempel SKU dan jumlah dari Excel."
                                        >
                                            <QueueListIcon className="size-5" />{" "}
                                            Input Banyak
                                        </button>
                                        <ScanBox
                                            onScan={onScan}
                                            error={scanError}
                                            className="sm:w-72"
                                        />
                                    </div>
                                </div>

                                <ItemsError
                                    message={err("items") ?? err("receipt")}
                                />
                                {splitNote && (
                                    <p className="mx-5 mt-4 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-700">
                                        {splitNote}
                                    </p>
                                )}
                                {!warehouse && (
                                    <p className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">
                                        Pilih gudang tujuan dulu agar daftar
                                        lokasi bin muncul. Lokasi bin boleh
                                        dikosongkan.
                                    </p>
                                )}
                                {binRequired && (
                                    <p
                                        className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700"
                                        data-testid="bin-required"
                                    >
                                        Gudang ini mewajibkan lokasi bin di
                                        setiap baris.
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
                                                        <Hint text="Varian (SKU) yang diterima. Bisa scan barcode / SKU untuk menambah baris." />
                                                    </span>
                                                </th>
                                                <th className="px-2 py-2 text-right font-normal">
                                                    <span className="whitespace-nowrap">
                                                        Dipesan{" "}
                                                        <Hint text="Jumlah yang dipesan ke supplier (opsional). Diisi supaya selisih kiriman terlihat." />
                                                    </span>
                                                </th>
                                                <th className="px-2 py-2 text-right font-normal">
                                                    Diterima Baik{" "}
                                                    <span className="whitespace-nowrap">
                                                        *{" "}
                                                        <Hint text="Jumlah barang kondisi baik, dalam pcs. Hanya angka ini yang masuk stok jual. Barang yang punya Isi per Koli di master otomatis jadi baris koli; untuk barang lain klik tombol Koli bila datang dalam koli: isi jumlah koli, isi per koli, dan pcs lepas; totalnya dihitung otomatis." />
                                                    </span>
                                                </th>
                                                <th className="px-2 py-2 text-right font-normal">
                                                    <span className="whitespace-nowrap">
                                                        Rusak{" "}
                                                        <Hint text="Jumlah barang rusak / cacat dari kiriman ini. Masuk ke Stok Rusak gudang, tidak ikut dijual." />
                                                    </span>
                                                </th>
                                                <th className="px-2 py-2 text-right font-normal">
                                                    <span className="whitespace-nowrap">
                                                        Selisih{" "}
                                                        <Hint text="(Diterima Baik + Rusak) dikurangi Dipesan. Angka negatif berarti kiriman kurang dari pesanan, positif berarti lebih." />
                                                    </span>
                                                </th>
                                                <th className="px-2 py-2 font-normal">
                                                    Lokasi{" "}
                                                    <span className="whitespace-nowrap">
                                                        Bin {binRequired && "*"}{" "}
                                                        <Hint
                                                            text={
                                                                binRequired
                                                                    ? "Bin tempat barang ditaruh. Gudang ini mewajibkan bin di setiap baris."
                                                                    : "Bin tempat barang ditaruh. Otomatis disarankan dari lokasi tetap di SKU per Gudang. Kosong = masuk sebagai stok Tanpa bin."
                                                            }
                                                        />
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
                                                const v = variance(item);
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
                                                                ) => {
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
                                                                    );
                                                                    if (
                                                                        value &&
                                                                        !item.koli &&
                                                                        int(
                                                                            perOf(
                                                                                value,
                                                                            ),
                                                                        ) > 0
                                                                    )
                                                                        setFocusKey(
                                                                            item.key,
                                                                        );
                                                                }}
                                                            />
                                                            <RowError
                                                                message={err(
                                                                    `items.${index}.product_variant_id`,
                                                                )}
                                                            />
                                                        </td>
                                                        <td className="px-2 py-1.5">
                                                            <input
                                                                type="number"
                                                                min={0}
                                                                step={1}
                                                                className={clsx(
                                                                    "form-input w-24 text-right",
                                                                    err(
                                                                        `items.${index}.qty_ordered`,
                                                                    ) &&
                                                                        "form-input-error",
                                                                )}
                                                                name={`items[${index}][qty_ordered]`}
                                                                value={
                                                                    item.qty_ordered
                                                                }
                                                                placeholder="—"
                                                                aria-label="Dipesan"
                                                                onChange={(e) =>
                                                                    update(
                                                                        item.key,
                                                                        {
                                                                            qty_ordered:
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                        <td className="px-2 py-1.5">
                                                            {item.koli ? (
                                                                <div
                                                                    data-testid="row-koli"
                                                                    className="inline-block rounded-lg border border-dashed border-slate-300 bg-slate-50/70 p-2 dark:border-slate-600 dark:bg-slate-800/40"
                                                                >
                                                                    <div className="flex items-end gap-1.5">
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
                                                                                        `items.${index}.carton_qtys`,
                                                                                    ) &&
                                                                                        "form-input-error",
                                                                                )}
                                                                                value={
                                                                                    item
                                                                                        .carton_qtys
                                                                                        .length
                                                                                }
                                                                                autoFocus={
                                                                                    item.key ===
                                                                                    focusKey
                                                                                }
                                                                                aria-label="Jumlah koli"
                                                                                title="Jumlah koli yang datang"
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    update(
                                                                                        item.key,
                                                                                        {},
                                                                                        (
                                                                                            rows,
                                                                                            i,
                                                                                        ) =>
                                                                                            rows.map(
                                                                                                (
                                                                                                    row,
                                                                                                    j,
                                                                                                ) => {
                                                                                                    if (
                                                                                                        j !==
                                                                                                        i
                                                                                                    )
                                                                                                        return row;
                                                                                                    const qtys =
                                                                                                        resizeCartons(
                                                                                                            row,
                                                                                                            int(
                                                                                                                e
                                                                                                                    .target
                                                                                                                    .value,
                                                                                                            ),
                                                                                                        );
                                                                                                    return {
                                                                                                        ...row,
                                                                                                        carton_qtys:
                                                                                                            qtys,
                                                                                                        carton_codes:
                                                                                                            alignCodes(
                                                                                                                row.carton_codes,
                                                                                                                qtys.length,
                                                                                                            ),
                                                                                                    };
                                                                                                },
                                                                                            ),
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
                                                                                title="Jumlah pcs di tiap koli; koli yang isinya sama ikut berubah"
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    update(
                                                                                        item.key,
                                                                                        {},
                                                                                        (
                                                                                            rows,
                                                                                            i,
                                                                                        ) =>
                                                                                            rows.map(
                                                                                                (
                                                                                                    row,
                                                                                                    j,
                                                                                                ) => {
                                                                                                    if (
                                                                                                        j !==
                                                                                                        i
                                                                                                    )
                                                                                                        return row;
                                                                                                    const uniform =
                                                                                                        row.carton_qtys.every(
                                                                                                            (
                                                                                                                q,
                                                                                                            ) =>
                                                                                                                q ===
                                                                                                                row
                                                                                                                    .carton_qtys[0],
                                                                                                        );
                                                                                                    return {
                                                                                                        ...row,
                                                                                                        per: e
                                                                                                            .target
                                                                                                            .value,
                                                                                                        carton_qtys:
                                                                                                            uniform
                                                                                                                ? row.carton_qtys.map(
                                                                                                                      () =>
                                                                                                                          e
                                                                                                                              .target
                                                                                                                              .value,
                                                                                                                  )
                                                                                                                : row.carton_qtys,
                                                                                                    };
                                                                                                },
                                                                                            ),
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
                                                                                className={clsx(
                                                                                    "form-input w-16 text-right",
                                                                                    err(
                                                                                        `items.${index}.loose_qty`,
                                                                                    ) &&
                                                                                        "form-input-error",
                                                                                )}
                                                                                name={`items[${index}][loose_qty]`}
                                                                                value={
                                                                                    item.loose_qty
                                                                                }
                                                                                placeholder="0"
                                                                                aria-label="Pcs lepas"
                                                                                title="Pcs di luar koli (sisa yang tidak genap satu koli)"
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    update(
                                                                                        item.key,
                                                                                        {
                                                                                            loose_qty:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            />
                                                                        </label>
                                                                    </div>
                                                                    {item.carton_qtys.map(
                                                                        (
                                                                            q,
                                                                            j,
                                                                        ) => (
                                                                            <input
                                                                                key={
                                                                                    j
                                                                                }
                                                                                type="hidden"
                                                                                name={`items[${index}][carton_qtys][${j}]`}
                                                                                value={
                                                                                    q
                                                                                }
                                                                            />
                                                                        ),
                                                                    )}
                                                                    {item
                                                                        .carton_qtys
                                                                        .length ===
                                                                        0 && (
                                                                        <input
                                                                            type="hidden"
                                                                            name={`items[${index}][carton_qtys]`}
                                                                            value=""
                                                                        />
                                                                    )}
                                                                    {scanCartons &&
                                                                        item.carton_codes.map(
                                                                            (
                                                                                c,
                                                                                j,
                                                                            ) => (
                                                                                <input
                                                                                    key={
                                                                                        j
                                                                                    }
                                                                                    type="hidden"
                                                                                    name={`items[${index}][carton_codes][${j}]`}
                                                                                    value={
                                                                                        c
                                                                                    }
                                                                                />
                                                                            ),
                                                                        )}
                                                                    {item
                                                                        .carton_qtys
                                                                        .length >
                                                                        0 && (
                                                                        <button
                                                                            type="button"
                                                                            className="mt-1 text-xs text-brand-600 hover:underline"
                                                                            onClick={() =>
                                                                                update(
                                                                                    item.key,
                                                                                    {
                                                                                        open: !item.open,
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            {item.open
                                                                                ? "Tutup rincian"
                                                                                : scanCartons &&
                                                                                    item.carton_codes.some(
                                                                                        (
                                                                                            c,
                                                                                        ) =>
                                                                                            !c,
                                                                                    )
                                                                                  ? `Rinci isi tiap koli (${item.carton_codes.filter((c) => !c).length} belum discan)`
                                                                                  : "Rinci isi tiap koli"}
                                                                        </button>
                                                                    )}
                                                                    {item.open && (
                                                                        <div
                                                                            className={clsx(
                                                                                "mt-1 flex flex-wrap gap-1.5",
                                                                                scanCartons
                                                                                    ? "max-w-md flex-col"
                                                                                    : "max-w-xs",
                                                                            )}
                                                                            data-testid="carton-detail"
                                                                        >
                                                                            {item.carton_qtys.map(
                                                                                (
                                                                                    q,
                                                                                    j,
                                                                                ) => (
                                                                                    <div
                                                                                        key={
                                                                                            j
                                                                                        }
                                                                                        className="flex items-center gap-1 text-xs text-slate-500"
                                                                                    >
                                                                                        <span className="w-6">
                                                                                            K
                                                                                            {j +
                                                                                                1}
                                                                                        </span>
                                                                                        {scanCartons && (
                                                                                            <input
                                                                                                type="text"
                                                                                                className={clsx(
                                                                                                    "form-input w-44 px-2 py-1 font-mono text-xs",
                                                                                                    err(
                                                                                                        `items.${index}.carton_codes.${j}`,
                                                                                                    ) &&
                                                                                                        "form-input-error",
                                                                                                )}
                                                                                                value={
                                                                                                    item
                                                                                                        .carton_codes[
                                                                                                        j
                                                                                                    ] ??
                                                                                                    ""
                                                                                                }
                                                                                                placeholder="scan / ketik QR koli"
                                                                                                aria-label={`Kode koli ${j + 1}`}
                                                                                                onChange={(
                                                                                                    e,
                                                                                                ) =>
                                                                                                    update(
                                                                                                        item.key,
                                                                                                        {},
                                                                                                        (
                                                                                                            rows,
                                                                                                            i,
                                                                                                        ) =>
                                                                                                            rows.map(
                                                                                                                (
                                                                                                                    row,
                                                                                                                    k,
                                                                                                                ) =>
                                                                                                                    k ===
                                                                                                                    i
                                                                                                                        ? {
                                                                                                                              ...row,
                                                                                                                              carton_codes:
                                                                                                                                  alignCodes(
                                                                                                                                      row.carton_codes,
                                                                                                                                      row
                                                                                                                                          .carton_qtys
                                                                                                                                          .length,
                                                                                                                                  ).map(
                                                                                                                                      (
                                                                                                                                          v,
                                                                                                                                          m,
                                                                                                                                      ) =>
                                                                                                                                          m ===
                                                                                                                                          j
                                                                                                                                              ? e.target.value.trim()
                                                                                                                                              : v,
                                                                                                                                  ),
                                                                                                                          }
                                                                                                                        : row,
                                                                                                            ),
                                                                                                    )
                                                                                                }
                                                                                            />
                                                                                        )}
                                                                                        <input
                                                                                            type="number"
                                                                                            min={
                                                                                                0
                                                                                            }
                                                                                            step={
                                                                                                1
                                                                                            }
                                                                                            className="form-input w-16 px-2 py-1 text-right"
                                                                                            value={
                                                                                                q
                                                                                            }
                                                                                            aria-label={`Isi koli ${j + 1}`}
                                                                                            onChange={(
                                                                                                e,
                                                                                            ) =>
                                                                                                update(
                                                                                                    item.key,
                                                                                                    {},
                                                                                                    (
                                                                                                        rows,
                                                                                                        i,
                                                                                                    ) =>
                                                                                                        rows.map(
                                                                                                            (
                                                                                                                row,
                                                                                                                k,
                                                                                                            ) =>
                                                                                                                k ===
                                                                                                                i
                                                                                                                    ? {
                                                                                                                          ...row,
                                                                                                                          carton_qtys:
                                                                                                                              row.carton_qtys.map(
                                                                                                                                  (
                                                                                                                                      v,
                                                                                                                                      m,
                                                                                                                                  ) =>
                                                                                                                                      m ===
                                                                                                                                      j
                                                                                                                                          ? e
                                                                                                                                                .target
                                                                                                                                                .value
                                                                                                                                          : v,
                                                                                                                              ),
                                                                                                                      }
                                                                                                                    : row,
                                                                                                        ),
                                                                                                )
                                                                                            }
                                                                                        />
                                                                                        {scanCartons && (
                                                                                            <span>
                                                                                                pcs
                                                                                            </span>
                                                                                        )}
                                                                                    </div>
                                                                                ),
                                                                            )}
                                                                        </div>
                                                                    )}
                                                                    <RowError
                                                                        message={
                                                                            err(
                                                                                `items.${index}.carton_qtys`,
                                                                            ) ??
                                                                            err(
                                                                                `items.${index}.loose_qty`,
                                                                            ) ??
                                                                            err(
                                                                                `items.${index}.carton_codes`,
                                                                            ) ??
                                                                            item.carton_codes
                                                                                .map(
                                                                                    (
                                                                                        _,
                                                                                        j,
                                                                                    ) =>
                                                                                        err(
                                                                                            `items.${index}.carton_codes.${j}`,
                                                                                        ),
                                                                                )
                                                                                .find(
                                                                                    Boolean,
                                                                                )
                                                                        }
                                                                    />
                                                                    <input
                                                                        type="hidden"
                                                                        name={`items[${index}][qty_received]`}
                                                                        value={cartonTotal(
                                                                            item,
                                                                        )}
                                                                    />
                                                                    <p className="mt-1 text-xs text-slate-500">
                                                                        ={" "}
                                                                        <span
                                                                            className="font-medium tabular-nums text-slate-900"
                                                                            data-testid="row-received"
                                                                        >
                                                                            {cartonTotal(
                                                                                item,
                                                                            )}
                                                                        </span>{" "}
                                                                        pcs
                                                                        diterima
                                                                        baik ·{" "}
                                                                        <button
                                                                            type="button"
                                                                            className="text-brand-600 hover:underline"
                                                                            onClick={() =>
                                                                                toggleKoli(
                                                                                    item.key,
                                                                                )
                                                                            }
                                                                            title="Kembali isi jumlah pcs biasa (total koli jadi jumlah pcs)"
                                                                        >
                                                                            tanpa
                                                                            koli
                                                                        </button>
                                                                    </p>
                                                                </div>
                                                            ) : (
                                                                <div className="flex items-start gap-1.5">
                                                                    <input
                                                                        type="number"
                                                                        min={0}
                                                                        step={1}
                                                                        className={clsx(
                                                                            "form-input w-24 text-right",
                                                                            err(
                                                                                `items.${index}.qty_received`,
                                                                            ) &&
                                                                                "form-input-error",
                                                                        )}
                                                                        name={`items[${index}][qty_received]`}
                                                                        value={
                                                                            item.qty_received
                                                                        }
                                                                        aria-label="Diterima baik"
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            update(
                                                                                item.key,
                                                                                {
                                                                                    qty_received:
                                                                                        e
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
                                                                        title="Barang datang dalam koli: hitung dari jumlah koli × isi per koli + pcs lepas"
                                                                        data-testid="row-koli-toggle"
                                                                    >
                                                                        <CubeIcon className="size-4" />{" "}
                                                                        Koli
                                                                    </button>
                                                                </div>
                                                            )}
                                                            <RowError
                                                                message={err(
                                                                    `items.${index}.qty_received`,
                                                                )}
                                                            />
                                                        </td>
                                                        <td className="px-2 py-1.5">
                                                            <input
                                                                type="number"
                                                                min={0}
                                                                step={1}
                                                                className={clsx(
                                                                    "form-input w-20 text-right",
                                                                    err(
                                                                        `items.${index}.qty_damaged`,
                                                                    ) &&
                                                                        "form-input-error",
                                                                )}
                                                                name={`items[${index}][qty_damaged]`}
                                                                value={
                                                                    item.qty_damaged
                                                                }
                                                                placeholder="0"
                                                                aria-label="Rusak"
                                                                onChange={(e) =>
                                                                    update(
                                                                        item.key,
                                                                        {
                                                                            qty_damaged:
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                        <td className="px-2 py-1.5 text-right">
                                                            <span
                                                                className={clsx(
                                                                    "inline-block pt-1.5 font-medium tabular-nums",
                                                                    v === null
                                                                        ? "text-slate-400"
                                                                        : v < 0
                                                                          ? "text-rose-600"
                                                                          : v >
                                                                              0
                                                                            ? "text-amber-600"
                                                                            : "text-emerald-600",
                                                                )}
                                                                data-testid="variance"
                                                            >
                                                                {v === null
                                                                    ? "—"
                                                                    : v > 0
                                                                      ? `+${v}`
                                                                      : v}
                                                            </span>
                                                        </td>
                                                        <td className="px-2 py-1.5">
                                                            <SelectInput
                                                                className={clsx(
                                                                    "form-input min-w-36",
                                                                    err(
                                                                        `items.${index}.warehouse_location_id`,
                                                                    ) &&
                                                                        "form-input-error",
                                                                )}
                                                                name={`items[${index}][warehouse_location_id]`}
                                                                value={
                                                                    item.warehouse_location_id
                                                                }
                                                                aria-label="Lokasi bin"
                                                                onChange={(e) =>
                                                                    update(
                                                                        item.key,
                                                                        {
                                                                            warehouse_location_id:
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
                                                                {locations.map(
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
                                                                    `items.${index}.warehouse_location_id`,
                                                                )}
                                                            />
                                                        </td>
                                                        <td className="px-2 py-1.5">
                                                            <AutoTextarea
                                                                className="w-64 min-w-56"
                                                                maxLength={255}
                                                                name={`items[${index}][notes]`}
                                                                value={
                                                                    item.notes
                                                                }
                                                                placeholder="cth. salah kirim"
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
                                                <td className="py-2 pr-2 text-right">
                                                    Total
                                                </td>
                                                <td className="px-2 py-2 text-right font-medium tabular-nums text-slate-700">
                                                    {totals.ordered}
                                                </td>
                                                <td
                                                    className="px-2 py-2 text-right font-medium tabular-nums text-slate-700"
                                                    data-testid="total-received"
                                                >
                                                    {totals.received}
                                                    {totals.cartons > 0 && (
                                                        <span className="ml-1 font-normal text-slate-500">
                                                            ({totals.cartons}{" "}
                                                            koli)
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2 text-right font-medium tabular-nums text-slate-700">
                                                    {totals.damaged}
                                                </td>
                                                <td colSpan={4} />
                                            </tr>
                                        </tfoot>
                                    </table>
                                    <button
                                        type="button"
                                        className="btn-secondary mt-3"
                                        onClick={() =>
                                            setItems((rows) => [
                                                ...rows,
                                                blank(takeKey(), rows),
                                            ])
                                        }
                                    >
                                        <PlusIcon className="size-5" /> Tambah
                                        Baris
                                    </button>
                                    {items.length > 200 && (
                                        <p className="mt-3 text-xs text-slate-500">
                                            <span className="font-medium text-rose-600">
                                                Maksimal 200 baris per
                                                penerimaan.
                                            </span>{" "}
                                            Pecah menjadi beberapa penerimaan.
                                        </p>
                                    )}
                                    <p className="mt-3 text-xs text-slate-500">
                                        Hanya jumlah{" "}
                                        <span className="font-medium">
                                            Diterima Baik
                                        </span>{" "}
                                        yang masuk stok. Barang{" "}
                                        <span className="font-medium">
                                            Rusak
                                        </span>{" "}
                                        masuk ke Stok Rusak gudang (tidak ikut
                                        dijual), lalu bisa diretur ke supplier,
                                        dimusnahkan atau diperbaiki. Baris tanpa
                                        lokasi bin masuk sebagai stok
                                        &quot;Tanpa bin&quot; di gudang tujuan.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {bulk && (
                            <BulkModal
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

export type { VariantOption };
