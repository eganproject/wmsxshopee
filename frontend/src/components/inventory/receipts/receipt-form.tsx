"use client";

import { useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { CheckIcon, CubeIcon, DocumentIcon, DocumentTextIcon, InformationCircleIcon, PlusIcon, QueueListIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { ReceiptForm, ReceiptItemInput, VariantOption } from "@/lib/types";
import { fixedBinsFor, spreadToFixedBins } from "@/lib/fixed-bins";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { useToast } from "@/components/ui/toast";
import { ResourceForm, Field, Input, Select, Textarea } from "@/components/forms/resource-form";
import { findVariant, ItemsError, reportScanMiss, RowError, ScanBox } from "../doc-shared";
import { BulkModal, type BulkEntry } from "./receipt-bulk-modal";
import { SelectInput } from "@/components/ui/select-input";

type Row = ReceiptItemInput & { key: number };

const BLANK: ReceiptItemInput = { product_variant_id: "", warehouse_location_id: "", qty_ordered: "", qty_received: "", qty_damaged: "", notes: "" };
const int = (v: string | number) => parseInt(String(v)) || 0;

export function ReceiptFormView({ data }: { data: ReceiptForm }) {
  const { record: r, options } = data;
  const edit = r.id !== null;
  const toast = useToast();
  const [warehouse, setWarehouse] = useState(r.warehouse_id ? String(r.warehouse_id) : "");
  const [items, setItems] = useState<Row[]>(() => (r.items.length ? r.items : [BLANK]).map((it, i) => ({ ...BLANK, ...it, key: i })));
  // Satu penghitung kunci baris untuk semua jalur (scan, Input Banyak, pecah bin) supaya tidak ada kunci ganda.
  const keyRef = useRef(r.items.length || 1);
  const takeKey = () => keyRef.current++;
  const [scanError, setScanError] = useState("");
  const [splitNote, setSplitNote] = useState("");
  const [bulk, setBulk] = useState<"pick" | "paste" | null>(null);

  const variantOptions = useMemo(() => options.variants.map((v) => ({ value: String(v.id), text: v.label, search: `${v.sku} ${v.barcode ?? ""}` })), [options.variants]);
  const locations = useMemo(() => options.locations.filter((l) => String(l.warehouse_id) === warehouse), [options.locations, warehouse]);

  /** Baris baru ikut lokasi bin baris terakhir supaya tidak perlu pilih ulang. */
  const blank = (key: number, from?: Row[]): Row => {
    const last = (from ?? items)[(from ?? items).length - 1];
    return { ...BLANK, warehouse_location_id: last ? last.warehouse_location_id : "", key };
  };

  /**
   * Bin utama penuh (sesuai kapasitas): kelebihan diterima dipindah ke bin cadangan.
   * Jumlah dipesan ikut dipindah supaya selisih per baris tetap benar.
   */
  const spread = (rows: Row[], index: number): Row[] => {
    const item = rows[index];
    if (!item?.product_variant_id) return rows;
    const bins = fixedBinsFor(options.defaults, warehouse, item.product_variant_id);
    if (bins.length < 2) return rows;
    const { items: next, changed } = spreadToFixedBins(rows, index, {
      bins,
      qtyKey: "qty_received",
      locKey: "warehouse_location_id",
      same: (row) => row.product_variant_id === item.product_variant_id,
      make: (loc, qty) => ({ ...BLANK, product_variant_id: item.product_variant_id, warehouse_location_id: loc, qty_received: String(qty), key: takeKey() }),
      moved: (from, to, qty) => {
        if (from.qty_ordered === "" || from.qty_ordered === null) return;
        const take = Math.min(qty, int(from.qty_ordered));
        from.qty_ordered = String(int(from.qty_ordered) - take);
        to.qty_ordered = String(int(to.qty_ordered) + take);
      },
    });
    if (changed) setSplitNote("Bin utama penuh, sisa barang disarankan ke bin cadangan (lihat Inventori > SKU per Gudang).");
    return next;
  };

  /** Bin utama lokasi tetap SKU di gudang ini menggantikan bin baris sebelumnya. */
  const fillDefault = (rows: Row[], index: number): Row[] => {
    const bins = fixedBinsFor(options.defaults, warehouse, rows[index].product_variant_id);
    const next = bins.length ? rows.map((row, i) => (i === index ? { ...row, warehouse_location_id: bins[0].id } : row)) : rows;
    return spread(next, index);
  };

  const update = (key: number, patch: Partial<ReceiptItemInput>, then?: (rows: Row[], index: number) => Row[]) =>
    setItems((rows) => {
      const index = rows.findIndex((row) => row.key === key);
      const next = rows.map((row) => (row.key === key ? { ...row, ...patch } : row));
      return then ? then(next, index) : next;
    });

  /** Tambah barang (scan / input banyak): barang yang sudah ada ditambah jumlahnya di baris terakhirnya, barang baru mengisi baris kosong atau baris baru. */
  const addEntries = (entries: BulkEntry[]) => {
    setItems((rows) => {
      let next = rows.map((row) => ({ ...row }));
      const add = (row: Row, field: "qty_received" | "qty_ordered" | "qty_damaged", qty: number | "" | undefined) => {
        if (qty === "" || qty === undefined || qty === null) return;
        row[field] = String(int(row[field]) + int(qty));
      };
      for (const entry of entries) {
        const id = String(entry.id);
        let index = next.map((row) => row.product_variant_id).lastIndexOf(id);
        const isNew = index < 0;
        if (isNew) {
          index = next.findIndex((row) => !row.product_variant_id);
          if (index < 0) {
            next.push(blank(takeKey(), next));
            index = next.length - 1;
          }
          next[index] = { ...next[index], product_variant_id: id, qty_received: "" };
        }
        add(next[index], "qty_received", entry.received);
        add(next[index], "qty_ordered", entry.ordered);
        add(next[index], "qty_damaged", entry.damaged);
        if (next[index].qty_received === "") next[index].qty_received = "0";
        next = isNew ? fillDefault(next, index) : spread(next, index);
      }
      return next;
    });
    setBulk(null);
    if (entries.length > 1) toast.push("success", `${entries.length} barang ditambahkan ke daftar.`);
  };

  const onScan = (code: string) => {
    const variant = findVariant(options.variants, code);
    if (!variant) {
      reportScanMiss(code, "receipt");
      setScanError(`SKU / barcode ${code} tidak ditemukan.`);
      return;
    }
    setScanError("");
    addEntries([{ id: variant.id, received: 1 }]);
  };

  const totals = items.reduce((t, row) => ({ ordered: t.ordered + int(row.qty_ordered), received: t.received + int(row.qty_received), damaged: t.damaged + int(row.qty_damaged) }), {
    ordered: 0,
    received: 0,
    damaged: 0,
  });
  const variance = (row: Row) => (row.qty_ordered === "" ? null : int(row.qty_received) + int(row.qty_damaged) - int(row.qty_ordered));

  return (
    <ResourceForm
      action={edit ? `/api/inventory/receipts/${r.id}` : "/api/inventory/receipts"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan"
      title="Simpan penerimaan"
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <InformationCircleIcon className="size-4" /> Stok baru bertambah setelah penerimaan dikonfirmasi diterima.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" name="action" value="draft" className="btn-secondary" disabled={busy}>
              <DocumentIcon className="size-5" /> Simpan Draft
            </button>
            {data.can.receive && (
              <button type="submit" name="action" value="receive" className="btn-primary" disabled={busy}>
                <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan & Terima"}
              </button>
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
                    <DocumentTextIcon className="size-5 text-slate-400" /> Informasi Penerimaan
                  </h2>
                  <p className="mt-0.5 text-sm text-slate-500">
                    {r.number ? (
                      <>
                        Nomor <span className="font-mono font-medium text-slate-700">{r.number}</span>
                      </>
                    ) : (
                      <>Nomor dibuat otomatis saat disimpan, cth. {r.example_number}.</>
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
                    selectProps={{ value: warehouse, onChange: (e) => setWarehouse(e.target.value) }}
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
                    hint={r.attachment_url ? undefined : "JPG, PNG, WEBP atau PDF, maks. 5 MB."}
                  >
                    {({ id, invalid }) => (
                      <>
                        <input
                          id={id}
                          name="attachment"
                          type="file"
                          accept="image/jpeg,image/png,image/webp,application/pdf"
                          className={clsx("form-input file:mr-3 file:border-0 file:bg-transparent file:text-sm file:font-medium", invalid && "form-input-error")}
                        />
                        {r.attachment_url && !invalid && (
                          <label className="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                            <a href={r.attachment_url} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">
                              Lihat lampiran
                            </a>
                            · <input type="checkbox" name="remove_attachment" value="1" className="form-checkbox" /> hapus
                          </label>
                        )}
                      </>
                    )}
                  </Field>
                  <Textarea name="notes" label="Catatan" defaultValue={r.notes} rows={2} className="sm:col-span-3" />
                </div>
              </div>

              <div className="card">
                <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                      <CubeIcon className="size-5 text-slate-400" /> Barang Diterima
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-500">Scan SKU / barcode: barang baru menambah baris, barang yang sama menambah jumlah diterima.</p>
                  </div>
                  <div className="flex flex-col gap-2 sm:flex-row sm:items-start">
                    <button
                      type="button"
                      className="btn-secondary whitespace-nowrap"
                      onClick={() => setBulk("pick")}
                      title="Pilih banyak barang sekaligus dari daftar, atau tempel SKU dan jumlah dari Excel."
                    >
                      <QueueListIcon className="size-5" /> Input Banyak
                    </button>
                    <ScanBox onScan={onScan} error={scanError} className="sm:w-72" />
                  </div>
                </div>

                <ItemsError message={err("items") ?? err("receipt")} />
                {splitNote && <p className="mx-5 mt-4 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-700">{splitNote}</p>}
                {!warehouse && (
                  <p className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">Pilih gudang tujuan dulu agar daftar lokasi bin muncul. Lokasi bin boleh dikosongkan.</p>
                )}

                <div className="overflow-x-auto p-5 pt-4">
                  <table className="min-w-full text-sm">
                    <thead className="text-left text-[13px] text-slate-500">
                      <tr>
                        <th className="py-2 pr-2 font-normal">
                          Barang{" "}
                          <span className="whitespace-nowrap">
                            * <Hint text="Varian (SKU) yang diterima. Bisa scan barcode / SKU untuk menambah baris." />
                          </span>
                        </th>
                        <th className="px-2 py-2 text-right font-normal">
                          <span className="whitespace-nowrap">
                            Dipesan <Hint text="Jumlah yang dipesan ke supplier (opsional). Diisi supaya selisih kiriman terlihat." />
                          </span>
                        </th>
                        <th className="px-2 py-2 text-right font-normal">
                          Diterima Baik{" "}
                          <span className="whitespace-nowrap">
                            * <Hint text="Jumlah barang dalam kondisi baik. Hanya angka ini yang masuk stok jual di lokasi bin." />
                          </span>
                        </th>
                        <th className="px-2 py-2 text-right font-normal">
                          <span className="whitespace-nowrap">
                            Rusak <Hint text="Jumlah barang rusak / cacat dari kiriman ini. Masuk ke Stok Rusak gudang, tidak ikut dijual." />
                          </span>
                        </th>
                        <th className="px-2 py-2 text-right font-normal">
                          <span className="whitespace-nowrap">
                            Selisih <Hint text="(Diterima Baik + Rusak) dikurangi Dipesan. Angka negatif berarti kiriman kurang dari pesanan, positif berarti lebih." />
                          </span>
                        </th>
                        <th className="px-2 py-2 font-normal">
                          Lokasi{" "}
                          <span className="whitespace-nowrap">
                            Bin <Hint text="Bin tempat barang ditaruh. Otomatis disarankan dari lokasi tetap di SKU per Gudang. Kosong = masuk sebagai stok Tanpa bin." />
                          </span>
                        </th>
                        <th className="px-2 py-2 font-normal">Keterangan</th>
                        <th className="py-2 pl-2" />
                      </tr>
                    </thead>
                    <tbody>
                      {items.map((item, index) => {
                        const v = variance(item);
                        return (
                          <tr key={item.key} className="align-top" data-testid="item-row">
                            <td className="py-1.5 pr-2">
                              <LocalSelect
                                name={`items[${index}][product_variant_id]`}
                                value={item.product_variant_id}
                                options={variantOptions}
                                placeholder="Cari SKU / nama barang"
                                className="min-w-64"
                                invalid={!!err(`items.${index}.product_variant_id`)}
                                aria-label="Barang"
                                onChange={(value) => update(item.key, { product_variant_id: value }, (rows, i) => (value ? fillDefault(rows, i) : rows))}
                              />
                              <RowError message={err(`items.${index}.product_variant_id`)} />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="number"
                                min={0}
                                step={1}
                                className={clsx("form-input w-24 text-right", err(`items.${index}.qty_ordered`) && "form-input-error")}
                                name={`items[${index}][qty_ordered]`}
                                value={item.qty_ordered}
                                placeholder="—"
                                aria-label="Dipesan"
                                onChange={(e) => update(item.key, { qty_ordered: e.target.value })}
                              />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="number"
                                min={0}
                                step={1}
                                className={clsx("form-input w-24 text-right", err(`items.${index}.qty_received`) && "form-input-error")}
                                name={`items[${index}][qty_received]`}
                                value={item.qty_received}
                                aria-label="Diterima baik"
                                onChange={(e) => update(item.key, { qty_received: e.target.value })}
                                onBlur={() => update(item.key, {}, (rows, i) => spread(rows, i))}
                              />
                              <RowError message={err(`items.${index}.qty_received`)} />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="number"
                                min={0}
                                step={1}
                                className={clsx("form-input w-20 text-right", err(`items.${index}.qty_damaged`) && "form-input-error")}
                                name={`items[${index}][qty_damaged]`}
                                value={item.qty_damaged}
                                placeholder="0"
                                aria-label="Rusak"
                                onChange={(e) => update(item.key, { qty_damaged: e.target.value })}
                              />
                            </td>
                            <td className="px-2 py-1.5 text-right">
                              <span
                                className={clsx(
                                  "inline-block pt-1.5 font-medium tabular-nums",
                                  v === null ? "text-slate-400" : v < 0 ? "text-rose-600" : v > 0 ? "text-amber-600" : "text-emerald-600",
                                )}
                                data-testid="variance"
                              >
                                {v === null ? "—" : v > 0 ? `+${v}` : v}
                              </span>
                            </td>
                            <td className="px-2 py-1.5">
                              <SelectInput
                                className={clsx("form-input min-w-36", err(`items.${index}.warehouse_location_id`) && "form-input-error")}
                                name={`items[${index}][warehouse_location_id]`}
                                value={item.warehouse_location_id}
                                aria-label="Lokasi bin"
                                onChange={(e) => update(item.key, { warehouse_location_id: e.target.value })}
                              >
                                <option value="">Tanpa bin</option>
                                {locations.map((l) => (
                                  <option key={l.id} value={l.id}>
                                    {l.code}
                                  </option>
                                ))}
                              </SelectInput>
                              <RowError message={err(`items.${index}.warehouse_location_id`)} />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="text"
                                className="form-input min-w-40"
                                maxLength={255}
                                name={`items[${index}][notes]`}
                                value={item.notes}
                                aria-label="Keterangan"
                                onChange={(e) => update(item.key, { notes: e.target.value })}
                              />
                            </td>
                            <td className="py-1.5 pl-2">
                              {items.length > 1 && (
                                <button
                                  type="button"
                                  className="btn-icon hover:bg-rose-50 hover:text-rose-600"
                                  title="Hapus baris"
                                  onClick={() => setItems((rows) => rows.filter((row) => row.key !== item.key))}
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
                        <td className="py-2 pr-2 text-right">Total</td>
                        <td className="px-2 py-2 text-right font-medium tabular-nums text-slate-700">{totals.ordered}</td>
                        <td className="px-2 py-2 text-right font-medium tabular-nums text-slate-700" data-testid="total-received">
                          {totals.received}
                        </td>
                        <td className="px-2 py-2 text-right font-medium tabular-nums text-slate-700">{totals.damaged}</td>
                        <td colSpan={4} />
                      </tr>
                    </tfoot>
                  </table>
                  <button type="button" className="btn-secondary mt-3" onClick={() => setItems((rows) => [...rows, blank(takeKey(), rows)])}>
                    <PlusIcon className="size-5" /> Tambah Baris
                  </button>
                  {items.length > 200 && (
                    <p className="mt-3 text-xs text-slate-500">
                      <span className="font-medium text-rose-600">Maksimal 200 baris per penerimaan.</span> Pecah menjadi beberapa penerimaan.
                    </p>
                  )}
                  <p className="mt-3 text-xs text-slate-500">
                    Hanya jumlah <span className="font-medium">Diterima Baik</span> yang masuk stok. Barang <span className="font-medium">Rusak</span> masuk ke Stok Rusak gudang (tidak ikut dijual),
                    lalu bisa diretur ke supplier, dimusnahkan atau diperbaiki. Baris tanpa lokasi bin masuk sebagai stok &quot;Tanpa bin&quot; di gudang tujuan.
                  </p>
                </div>
              </div>
            </div>

            {bulk && <BulkModal tab={bulk} variants={options.variants} onClose={() => setBulk(null)} onApply={addEntries} />}
          </>
        );
      }}
    </ResourceForm>
  );
}

export type { VariantOption };
