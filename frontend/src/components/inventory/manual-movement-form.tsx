"use client";

import { useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { CheckIcon, CubeIcon, DocumentTextIcon, LockClosedIcon, PlusIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { ManualMovementForm } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { ResourceForm, Input, Select, Textarea } from "@/components/forms/resource-form";
import { findVariant, ItemsError, reportScanMiss, RowError, ScanBox } from "./doc-shared";
import { SelectInput } from "@/components/ui/select-input";

type Item = { product_variant_id: string; from_location_id: string; to_location_id: string; qty: string; notes: string };
type Row = Item & { key: number };

const BLANK: Item = { product_variant_id: "", from_location_id: "", to_location_id: "", qty: "", notes: "" };

/** Form Catat Mutasi manual: saat ini hanya Transfer Lokasi (padanan movements/create.blade.php). */
export function ManualMovementFormView({ data }: { data: ManualMovementForm }) {
  const { record: r, options, type } = data;
  const [warehouse, setWarehouse] = useState(r.warehouse_id ? String(r.warehouse_id) : "");
  const [items, setItems] = useState<Row[]>([{ ...BLANK, key: 0 }]);
  const keyRef = useRef(1);
  const takeKey = () => keyRef.current++;
  const [scanError, setScanError] = useState("");

  const variantOptions = useMemo(() => options.variants.map((v) => ({ value: String(v.id), text: v.label, search: `${v.sku} ${v.barcode ?? ""}` })), [options.variants]);
  const locations = useMemo(() => options.locations.filter((l) => String(l.warehouse_id) === warehouse), [options.locations, warehouse]);
  const update = (key: number, patch: Partial<Item>) => setItems((rows) => rows.map((row) => (row.key === key ? { ...row, ...patch } : row)));

  const onScan = (code: string) => {
    const variant = findVariant(options.variants, code);
    if (!variant) {
      reportScanMiss(code, type);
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
      action="/api/inventory/movements"
      method="POST"
      back={data.urls.back}
      submitLabel={`Simpan ${data.meta.label}`}
      title={`Simpan ${data.meta.label}`}
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <LockClosedIcon className="size-4" /> Setelah disimpan, mutasi tidak bisa diubah.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" className="btn-primary" disabled={busy}>
              <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : `Simpan ${data.meta.label}`}
            </button>
          </div>
        </div>
      )}
    >
      {({ errors }) => {
        const err = (key: string) => errors[key]?.[0];
        return (
          <div className="space-y-6">
            <input type="hidden" name="type" value={type} />
            <div className="card">
              <div className="border-b border-slate-100 px-5 py-3">
                <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                  <DocumentTextIcon className="size-5 text-slate-400" /> Informasi Dokumen
                </h2>
                <p className="mt-0.5 text-sm text-slate-500">Nomor dokumen dibuat otomatis saat disimpan.</p>
              </div>
              <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-3">
                <Select name="warehouse_id" label="Gudang" tip="Gudang tempat perpindahan stok ini terjadi." required selectProps={{ value: warehouse, onChange: (e) => setWarehouse(e.target.value) }}>
                  <option value="">Pilih gudang</option>
                  {options.warehouses.map((w) => (
                    <option key={w.id} value={w.id}>
                      {w.label}
                    </option>
                  ))}
                </Select>
                <Input name="movement_date" type="date" label="Tanggal" defaultValue={r.movement_date} required inputProps={{ max: options.today }} />
                <Input name="reference" label="Referensi" tip="Nomor acuan bebas, misalnya nomor berita acara. Muncul di kartu stok." placeholder="opsional" />
                <Textarea name="notes" label="Catatan" rows={2} className="sm:col-span-3" />
              </div>
            </div>

            <div className="card">
              <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                    <CubeIcon className="size-5 text-slate-400" /> Barang
                  </h2>
                  <p className="mt-0.5 text-sm text-slate-500">
                    Pilih varian atau scan SKU / barcode untuk menambah baris. Lokasi bin boleh dikosongkan (stok tercatat &quot;Tanpa bin&quot; di gudang).
                  </p>
                </div>
                <ScanBox onScan={onScan} error={scanError} className="sm:w-72" />
              </div>

              <ItemsError message={err("items")} />
              {!warehouse && <p className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">Pilih gudang dulu agar daftar lokasi bin muncul.</p>}

              <div className="overflow-x-auto p-5 pt-4">
                <table className="min-w-full text-sm">
                  <thead className="text-left text-[13px] text-slate-500">
                    <tr>
                      <th className="py-2 pr-2 font-normal">Varian *</th>
                      <th className="px-2 py-2 font-normal">
                        Lokasi{" "}
                        <span className="whitespace-nowrap">
                          Asal <Hint text="Bin tempat barang diambil. Hanya stok bebas (belum diambil untuk pesanan) yang bisa dipindah." />
                        </span>
                      </th>
                      <th className="px-2 py-2 font-normal">
                        Lokasi Tujuan <Hint text="Bin tempat barang ditaruh." />
                      </th>
                      <th className="px-2 py-2 font-normal">
                        Jumlah{" "}
                        <span className="whitespace-nowrap">
                          * <Hint text="Jumlah pcs yang dipindah." />
                        </span>
                      </th>
                      <th className="px-2 py-2 font-normal">Keterangan</th>
                      <th className="py-2 pl-2" />
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((item, index) => (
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
                            className={clsx("form-input min-w-40", err(`items.${index}.from_location_id`) && "form-input-error")}
                            name={`items[${index}][from_location_id]`}
                            value={item.from_location_id}
                            aria-label="Lokasi asal"
                            onChange={(e) => update(item.key, { from_location_id: e.target.value })}
                          >
                            <option value="">Tanpa bin</option>
                            {locations.map((l) => (
                              <option key={l.id} value={l.id}>
                                {l.active === false ? `${l.code} (nonaktif)` : l.code}
                              </option>
                            ))}
                          </SelectInput>
                          <RowError message={err(`items.${index}.from_location_id`)} />
                        </td>
                        <td className="px-2 py-1.5">
                          <SelectInput
                            className={clsx("form-input min-w-40", err(`items.${index}.to_location_id`) && "form-input-error")}
                            name={`items[${index}][to_location_id]`}
                            value={item.to_location_id}
                            aria-label="Lokasi tujuan"
                            onChange={(e) => update(item.key, { to_location_id: e.target.value })}
                          >
                            <option value="">Tanpa bin</option>
                            {locations
                              .filter((l) => l.active !== false)
                              .map((l) => (
                                <option key={l.id} value={l.id}>
                                  {l.code}
                                </option>
                              ))}
                          </SelectInput>
                          <RowError message={err(`items.${index}.to_location_id`)} />
                        </td>
                        <td className="px-2 py-1.5">
                          <input
                            type="number"
                            min={1}
                            step={1}
                            className={clsx("form-input w-28", err(`items.${index}.qty`) && "form-input-error")}
                            name={`items[${index}][qty]`}
                            value={item.qty}
                            aria-label="Jumlah"
                            onChange={(e) => update(item.key, { qty: e.target.value })}
                          />
                          <RowError message={err(`items.${index}.qty`)} />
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
                    ))}
                  </tbody>
                </table>
                <button type="button" className="btn-secondary mt-3" onClick={() => setItems((rows) => [...rows, { ...BLANK, key: takeKey() }])}>
                  <PlusIcon className="size-5" /> Tambah Baris
                </button>
              </div>
            </div>
          </div>
        );
      }}
    </ResourceForm>
  );
}
