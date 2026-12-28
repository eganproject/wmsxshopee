"use client";

import { useState } from "react";
import { AppLink } from "@/components/ui/app-link";
import clsx from "clsx";
import { ArrowDownTrayIcon, ArrowUpTrayIcon, GiftIcon, PlusIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { BundleForm, BundleList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { money, num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, LabelLink, ListFilters, ListFooter, SelectAllHeader, SelectCell, SelectionBar, StatusSelect, useSelection } from "./list-tools";
import { ActiveToggle, FormSection, GroupErrors, Input, ResourceForm, Textarea, useFormErrors } from "@/components/forms/resource-form";
import { SelectInput } from "@/components/ui/select-input";

const PATH = "/master/produk/paket";

export function BundlesView({ data }: { data: BundleList }) {
  const { query, can } = data;
  const sel = useSelection(data.rows.map((b) => b.id));
  const multiWarehouse = data.options.warehouses.length > 1;

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari SKU, nama, atau barcode paket..." filtered={data.filtered} multi>
        {multiWarehouse && (
          <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input md:w-56" aria-label="Gudang" title="Hitung ketersediaan paket dari stok gudang ini">
            {data.options.warehouses.map((w) => (
              <option key={w.id} value={w.id}>
                Stok di {w.code}
              </option>
            ))}
          </SelectInput>
        )}
        <StatusSelect value={query.status ?? ""} options={data.options.statuses} />
      </ListFilters>
      <SelectionBar selected={sel.selected} labelsUrl={data.urls.labels} param="bundles" onClear={sel.clear} />
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <SelectAllHeader checked={sel.allSelected} onChange={sel.toggleAll} />
              <th className="px-5 py-3">Paket</th>
              <th className="px-5 py-3">
                Isi per{" "}
                <span className="whitespace-nowrap">
                  Paket <Hint text="Daftar varian dan jumlahnya di dalam satu paket." />
                </span>
              </th>
              <th className="px-5 py-3 text-right">
                Harga{" "}
                <span className="whitespace-nowrap">
                  Jual <Hint text="Harga default saat paket dipilih di pesanan manual." />
                </span>
              </th>
              <th className="px-5 py-3 text-right">
                Tersedia{data.warehouse && multiWarehouse ? ` di ${data.warehouse.code}` : ""}{" "}
                <Hint text="Jumlah paket yang bisa dipenuhi dari stok tersedia barang isinya. Paket tidak punya stok sendiri." />
              </th>
              <th className="px-5 py-3">
                <span className="whitespace-nowrap">
                  Status <Hint text={STATUS_HINT} />
                </span>
              </th>
              <th className="px-5 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((b) => (
              <tr key={b.id} className="hover:bg-slate-50/60" data-testid="row">
                <SelectCell checked={sel.isSelected(b.id)} onChange={() => sel.toggle(b.id)} />
                <td className="px-5 py-3.5">
                  <p className="font-medium text-slate-900">{b.name}</p>
                  <p className="font-mono text-xs text-slate-500">
                    {b.sku}
                    {b.barcode && <span className="text-slate-400"> · {b.barcode}</span>}
                  </p>
                </td>
                <td className="px-5 py-3.5">
                  <ul className="space-y-0.5 text-xs text-slate-600">
                    {b.items.map((item, i) => (
                      <li key={i}>
                        <span className="font-semibold text-slate-900">{item.qty}×</span> <span className="font-mono">{item.sku ?? "?"}</span>
                        {item.name && <span className="text-slate-400"> · {item.name}</span>}
                      </li>
                    ))}
                  </ul>
                </td>
                <td className="px-5 py-3.5 text-right tabular-nums text-slate-700">{b.price ? money(b.price) : "—"}</td>
                <td className={clsx("px-5 py-3.5 text-right font-semibold tabular-nums", b.available > 0 ? "text-emerald-700" : "text-rose-600")}>{num(b.available)}</td>
                <td className="px-5 py-3.5">
                  <StatusBadge active={b.is_active} />
                </td>
                <td className="px-5 py-3.5">
                  <div className="flex items-center justify-end gap-1">
                    <LabelLink href={b.label_url} />
                    {can.edit && <EditLink href={b.edit_url} />}
                    {can.delete && (
                      <DeleteButton url={`/api/master/bundles/${b.id}`} title="Hapus produk paket?" message={`Paket ${b.name} akan dihapus permanen. Stok barang isinya tidak berubah.`} />
                    )}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={7} icon={GiftIcon} title="Belum ada produk paket" description="Buat paket seperti “Beli 3 Kaos” yang isinya beberapa varian gudang." />}
          </tbody>
        </table>
      </div>
      {data.pagination.last_page > 1 && (
        <ListFooter>
          <Pagination {...data.pagination} current={data.pagination.current_page} last={data.pagination.last_page} href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`} />
        </ListFooter>
      )}
    </div>
  );
}

export function BundleButtons({ data }: { data: BundleList }) {
  return (
    <>
      <a href={data.urls.export} className="btn-secondary">
        <ArrowDownTrayIcon className="size-5" /> Ekspor Excel
      </a>
      {data.urls.import && (
        <a href={data.urls.import} className="btn-secondary">
          <ArrowUpTrayIcon className="size-5" /> Impor Excel / CSV
        </a>
      )}
      {data.can.create && (
        <AppLink href={data.urls.create} className="btn-primary">
          <PlusIcon className="size-5" /> Tambah Paket
        </AppLink>
      )}
    </>
  );
}

type ItemRow = { key: number; product_variant_id: number | ""; qty: number | "" };

export function BundleFormView({ data }: { data: BundleForm }) {
  const { record: b } = data;
  const edit = b.id !== null;
  const [items, setItems] = useState<ItemRow[]>(() => (b.items.length ? b.items.map((i, k) => ({ ...i, key: k })) : [{ key: 0, product_variant_id: "", qty: 1 }]));
  const [nextKey, setNextKey] = useState(b.items.length || 1);
  const errors = useFormErrors();

  return (
    <ResourceForm
      action={edit ? `/api/master/bundles/${b.id}` : "/api/master/bundles"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Paket"
      title={edit ? "Simpan perubahan paket" : "Simpan paket baru"}
    >
      <div className="space-y-6">
        {data.map && <input type="hidden" name="map" value={data.map} />}
        <FormSection title="Informasi Paket" description="Paket adalah SKU jualan yang isinya beberapa varian gudang. Stok paket dihitung dari stok barang isinya.">
          <Input
            name="sku"
            label="SKU Paket"
            tip="SKU yang dipakai di Shopee / TikTok untuk listing paket. Saat paket terjual, stok barang isinya yang berkurang, bukan stok paket."
            defaultValue={b.sku}
            placeholder="cth. PAKET-3KAOS"
            hint="Huruf, angka, - dan _. Otomatis huruf kapital."
            uppercase
            required
          />
          <Input name="name" label="Nama Paket" defaultValue={b.name} placeholder="cth. Paket Hemat 3 Kaos" required />
          <Input
            name="barcode"
            label="Barcode"
            tip="Kode yang bisa di-scan untuk memilih paket di form pesanan dan QC kemas."
            defaultValue={b.barcode}
            hint="Opsional, untuk scan di form pesanan."
            uppercase
          />
          <Input
            name="price"
            type="number"
            label="Harga Jual"
            tip="Harga yang terisi otomatis saat paket dipilih di pesanan manual. Masih bisa diubah per pesanan."
            defaultValue={b.price}
            placeholder="0"
            inputProps={{ min: 0, step: 1 }}
          />
          <Textarea name="description" label="Deskripsi" defaultValue={b.description} rows={2} className="sm:col-span-2" />
        </FormSection>

        <div className="card">
          <div className="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-3">
            <div>
              <h2 className="text-base font-semibold text-slate-900">Isi Paket</h2>
              <p className="mt-0.5 text-sm text-slate-500">Varian gudang dan jumlahnya di dalam satu paket.</p>
            </div>
            <button
              type="button"
              className="btn-secondary"
              onClick={() => {
                setItems((rows) => [...rows, { key: nextKey, product_variant_id: "", qty: 1 }]);
                setNextKey((k) => k + 1);
              }}
            >
              <PlusIcon className="size-5" /> Tambah Barang
            </button>
          </div>
          <div className="space-y-3 p-5">
            <GroupErrors prefix="items" />
            <table className="min-w-full text-sm">
              <thead className="text-left text-xs text-slate-500">
                <tr>
                  <th className="py-2 pr-2 font-normal">
                    Barang{" "}
                    <span className="whitespace-nowrap">
                      * <Hint text="Varian (SKU) yang menjadi isi paket. Stok varian inilah yang dicadangkan dan dikurangi saat paket dipesan." />
                    </span>
                  </th>
                  <th className="px-2 py-2 text-right font-normal">
                    Jumlah per Paket{" "}
                    <span className="whitespace-nowrap">
                      * <Hint text="Berapa pcs varian ini dalam satu paket. Contoh paket isi 3 kaos: isi 3." />
                    </span>
                  </th>
                  <th className="py-2 pl-2" />
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {items.map((item, index) => (
                  <tr key={item.key} data-testid="item-row">
                    <td className="py-1.5 pr-2">
                      <SelectInput
                        className={clsx("form-input min-w-72", errors[`items.${index}.product_variant_id`] && "form-input-error")}
                        name={`items[${index}][product_variant_id]`}
                        value={item.product_variant_id}
                        onChange={(e) => setItems((rows) => rows.map((r) => (r.key === item.key ? { ...r, product_variant_id: e.target.value === "" ? "" : Number(e.target.value) } : r)))}
                        aria-label="Barang"
                      >
                        <option value="">Pilih varian</option>
                        {data.options.variants.map((v) => (
                          <option key={v.id} value={v.id}>
                            {v.label}
                          </option>
                        ))}
                      </SelectInput>
                    </td>
                    <td className="px-2 py-1.5 text-right">
                      <input
                        type="number"
                        min={1}
                        step={1}
                        className={clsx("form-input w-28 text-right", errors[`items.${index}.qty`] && "form-input-error")}
                        name={`items[${index}][qty]`}
                        value={item.qty}
                        onChange={(e) => setItems((rows) => rows.map((r) => (r.key === item.key ? { ...r, qty: e.target.value === "" ? "" : Number(e.target.value) } : r)))}
                        aria-label="Jumlah per paket"
                      />
                    </td>
                    <td className="py-1.5 pl-2 text-right">
                      {items.length > 1 && (
                        <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus baris" onClick={() => setItems((rows) => rows.filter((r) => r.key !== item.key))}>
                          <TrashIcon className="size-5" />
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        <ActiveToggle checked={b.is_active} title="Status Paket" description="Paket nonaktif tidak bisa dipilih di pesanan baru." />
      </div>
    </ResourceForm>
  );
}
