"use client";

import { useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { CubeIcon, DocumentIcon, DocumentTextIcon, LockClosedIcon, PaperAirplaneIcon, PlusIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { AdjustmentForm, AdjustmentItemInput } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { ResourceForm, Input, Select, Textarea } from "@/components/forms/resource-form";
import { findVariant, ItemsError, reportScanMiss, RowError, ScanBox } from "../doc-shared";
import { SelectInput } from "@/components/ui/select-input";

type Row = AdjustmentItemInput & { key: number };

const BLANK: AdjustmentItemInput = { product_variant_id: "", warehouse_location_id: "", qty: "", notes: "" };

export function AdjustmentFormView({ data }: { data: AdjustmentForm }) {
  const { record: r, options } = data;
  const edit = r.id !== null;
  const [warehouse, setWarehouse] = useState(r.warehouse_id ? String(r.warehouse_id) : "");
  const [items, setItems] = useState<Row[]>(() => (r.items.length ? r.items : [BLANK]).map((it, i) => ({ ...BLANK, ...it, key: i })));
  const keyRef = useRef(r.items.length || 1);
  const takeKey = () => keyRef.current++;
  const [scanError, setScanError] = useState("");

  const variantOptions = useMemo(() => options.variants.map((v) => ({ value: String(v.id), text: v.label, search: `${v.sku} ${v.barcode ?? ""}` })), [options.variants]);
  const locations = useMemo(() => options.locations.filter((l) => String(l.warehouse_id) === warehouse), [options.locations, warehouse]);

  /** Saldo sistem di gudang + lokasi baris; null bila gudang / barang belum dipilih. */
  const systemQty = (item: Row) => (!warehouse || !item.product_variant_id ? null : (options.balances[`${warehouse}|${item.product_variant_id}|${item.warehouse_location_id || ""}`] ?? 0));
  const afterQty = (item: Row) => {
    const current = systemQty(item);
    const qty = parseInt(String(item.qty), 10);
    return current === null || Number.isNaN(qty) ? null : current + qty;
  };

  const update = (key: number, patch: Partial<AdjustmentItemInput>) => setItems((rows) => rows.map((row) => (row.key === key ? { ...row, ...patch } : row)));

  const onScan = (code: string) => {
    const variant = findVariant(options.variants, code);
    if (!variant) {
      reportScanMiss(code, "adjustment");
      setScanError(`SKU / barcode ${code} tidak ditemukan.`);
      return;
    }
    setScanError("");
    setItems((rows) => {
      const empty = rows.find((row) => !row.product_variant_id);
      return empty ? rows.map((row) => (row === empty ? { ...row, product_variant_id: String(variant.id) } : row)) : [...rows, { ...BLANK, product_variant_id: String(variant.id), key: takeKey() }];
    });
  };

  return (
    <ResourceForm
      action={edit ? `/api/inventory/adjustments/${r.id}` : "/api/inventory/adjustments"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan"
      title="Simpan penyesuaian"
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <LockClosedIcon className="size-4" /> Stok belum berubah sampai penyesuaian disetujui.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" name="action" value="draft" className="btn-secondary" disabled={busy}>
              <DocumentIcon className="size-5" /> Simpan Draft
            </button>
            <button type="submit" name="action" value="submit" className="btn-primary" disabled={busy}>
              <PaperAirplaneIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan & Ajukan"}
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
              <div className="card">
                <div className="border-b border-slate-100 px-5 py-3">
                  <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                    <DocumentTextIcon className="size-5 text-slate-400" /> Informasi Dokumen
                  </h2>
                  <p className="mt-0.5 text-sm text-slate-500">{r.number ? `Nomor dokumen: ${r.number}` : "Nomor dokumen dibuat otomatis saat disimpan."}</p>
                </div>
                <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                  <Select name="warehouse_id" label="Gudang" tip="Gudang yang stoknya dikoreksi." required selectProps={{ value: warehouse, onChange: (e) => setWarehouse(e.target.value) }}>
                    <option value="">Pilih gudang</option>
                    {options.warehouses.map((w) => (
                      <option key={w.id} value={w.id}>
                        {w.label}
                      </option>
                    ))}
                  </Select>
                  <Input name="adjustment_date" type="date" label="Tanggal" defaultValue={r.adjustment_date} required inputProps={{ max: options.today }} />
                  <Select name="reason" label="Alasan" tip="Penyebab selisih stok. Dipakai untuk filter dan analisis." required defaultValue={r.reason ?? ""}>
                    <option value="">Pilih alasan</option>
                    {options.reasons.map((o) => (
                      <option key={o.value} value={o.value}>
                        {o.label}
                      </option>
                    ))}
                  </Select>
                  <Input name="reference" label="Referensi" tip="Nomor acuan bebas, misalnya nomor berita acara. Muncul di kartu stok." placeholder="opsional" defaultValue={r.reference} />
                  <Textarea
                    name="notes"
                    label="Catatan"
                    rows={2}
                    className="sm:col-span-2 lg:col-span-4"
                    placeholder="Jelaskan penyebab selisih supaya penyetuju bisa memutuskan."
                    defaultValue={r.notes}
                  />
                </div>
              </div>

              <div className="card">
                <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                      <CubeIcon className="size-5 text-slate-400" /> Barang
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-500">Pilih varian atau scan SKU / barcode. Lokasi bin boleh dikosongkan (stok &quot;Tanpa bin&quot; di gudang).</p>
                  </div>
                  <ScanBox onScan={onScan} error={scanError} className="sm:w-72" />
                </div>

                <ItemsError message={err("items") ?? err("adjustment")} />
                {!warehouse && <p className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">Pilih gudang dulu agar daftar lokasi bin dan stok sistem muncul.</p>}

                <div className="overflow-x-auto p-5 pt-4">
                  <table className="min-w-full text-sm">
                    <thead className="text-left text-[13px] text-slate-500">
                      <tr>
                        <th className="py-2 pr-2 font-normal">Varian *</th>
                        <th className="px-2 py-2 font-normal">
                          Lokasi <Hint text="Bin yang dikoreksi. Lokasi nonaktif hanya bisa dikurangi." />
                        </th>
                        <th className="px-2 py-2 text-right font-normal">
                          <span className="whitespace-nowrap">
                            Stok Sistem <Hint text="Saldo saat ini di lokasi tersebut. Saat disetujui, penyesuaian dihitung dari saldo terbaru." />
                          </span>
                        </th>
                        <th className="px-2 py-2 font-normal">
                          Jumlah (+/-){" "}
                          <span className="whitespace-nowrap">
                            * <Hint text="Angka positif menambah stok, negatif mengurangi." />
                          </span>
                        </th>
                        <th className="px-2 py-2 text-right font-normal">Menjadi</th>
                        <th className="px-2 py-2 font-normal">Keterangan</th>
                        <th className="py-2 pl-2" />
                      </tr>
                    </thead>
                    <tbody>
                      {items.map((item, index) => {
                        const after = afterQty(item);
                        return (
                          <tr key={item.key} className="align-top" data-testid="item-row">
                            <td className="py-1.5 pr-2">
                              <LocalSelect
                                name={`items[${index}][product_variant_id]`}
                                value={item.product_variant_id}
                                options={variantOptions}
                                placeholder="Cari SKU / nama varian"
                                className="min-w-64"
                                invalid={!!err(`items.${index}.product_variant_id`)}
                                aria-label="Varian"
                                onChange={(value) => update(item.key, { product_variant_id: value })}
                              />
                              <RowError message={err(`items.${index}.product_variant_id`)} />
                            </td>
                            <td className="px-2 py-1.5">
                              <SelectInput
                                className={clsx("form-input min-w-40", err(`items.${index}.warehouse_location_id`) && "form-input-error")}
                                name={`items[${index}][warehouse_location_id]`}
                                value={item.warehouse_location_id}
                                aria-label="Lokasi"
                                onChange={(e) => update(item.key, { warehouse_location_id: e.target.value })}
                              >
                                <option value="">Tanpa bin</option>
                                {locations.map((l) => (
                                  <option key={l.id} value={l.id}>
                                    {l.active === false ? `${l.code} (nonaktif)` : l.code}
                                  </option>
                                ))}
                              </SelectInput>
                              <RowError message={err(`items.${index}.warehouse_location_id`)} />
                            </td>
                            <td className="px-2 py-1.5 pt-3.5 text-right tabular-nums text-slate-600" data-testid="system-qty">
                              {systemQty(item) ?? "—"}
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="number"
                                step={1}
                                className={clsx("form-input w-28", err(`items.${index}.qty`) && "form-input-error")}
                                name={`items[${index}][qty]`}
                                value={item.qty}
                                aria-label="Jumlah"
                                onChange={(e) => update(item.key, { qty: e.target.value })}
                              />
                              <RowError message={err(`items.${index}.qty`)} />
                            </td>
                            <td className={clsx("px-2 py-1.5 pt-3.5 text-right font-medium tabular-nums", after !== null && after < 0 ? "text-rose-600" : "text-slate-900")} data-testid="after-qty">
                              {after ?? "—"}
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
                  </table>
                  <button type="button" className="btn-secondary mt-3" onClick={() => setItems((rows) => [...rows, { ...BLANK, key: takeKey() }])}>
                    <PlusIcon className="size-5" /> Tambah Baris
                  </button>
                </div>
              </div>
            </div>
          </>
        );
      }}
    </ResourceForm>
  );
}
