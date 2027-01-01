"use client";

import { useState } from "react";
import Link from "next/link";
import { AppLink } from "@/components/ui/app-link";
import clsx from "clsx";
import { ArrowDownTrayIcon, ArrowUpTrayIcon, CubeIcon, ExclamationTriangleIcon, PencilSquareIcon, PhotoIcon, PlusIcon, RectangleStackIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { ProductForm, ProductList, ProductVariantForm } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { StatusBadge, STATUS_HINT } from "./master-page";
import { DeleteButton, EditLink, LabelLink, ListFilters, ListFooter, SelectAllHeader, SelectCell, SelectionBar, StatusSelect, useSelection } from "./list-tools";
import { ActiveToggle, FormSection, GroupErrors, Input, ResourceForm, Select, Textarea, useFieldError, useFormErrors } from "@/components/forms/resource-form";
import { SelectInput } from "@/components/ui/select-input";

const PATH = "/master/produk";

export function ProductsView({ data }: { data: ProductList }) {
  const { query, can } = data;
  const sel = useSelection(data.rows.map((p) => p.id));

  return (
    <div className="card">
      <ListFilters path={PATH} search={query.search ?? ""} placeholder="Cari SKU, nama produk, atau barcode..." filtered={data.filtered} multi>
        <SelectInput name="category" defaultValue={query.category ?? ""} className="form-input md:w-48" aria-label="Kategori">
          <option value="">Semua kategori</option>
          {data.options.categories.map((c) => (
            <option key={c} value={c}>
              {c}
            </option>
          ))}
        </SelectInput>
        <StatusSelect value={query.status ?? ""} options={data.options.statuses} />
      </ListFilters>
      <SelectionBar selected={sel.selected} labelsUrl={data.urls.labels} param="products" onClear={sel.clear} />
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <SelectAllHeader checked={sel.allSelected} onChange={sel.toggleAll} />
              <th className="px-5 py-3">Produk</th>
              <th className="px-5 py-3">Kategori / Merek</th>
              <th className="px-5 py-3 text-center">
                <span className="whitespace-nowrap">
                  Varian <Hint text="Jumlah varian (SKU) produk ini. Stok dicatat per varian." />
                </span>
              </th>
              <th className="px-5 py-3">
                <span className="whitespace-nowrap">
                  Satuan <Hint text="Satuan hitung stok, misalnya PCS atau BOX." />
                </span>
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
            {data.rows.map((p) => (
              <tr key={p.id} className="hover:bg-slate-50/60" data-testid="row">
                <SelectCell checked={sel.isSelected(p.id)} onChange={() => sel.toggle(p.id)} />
                <td className="px-5 py-3.5">
                  <div className="flex items-center gap-3">
                    {p.image ? (
                      // eslint-disable-next-line @next/next/no-img-element -- gambar produk dari storage Laravel, ukuran kecil
                      <img src={p.image} alt="" className="size-10 shrink-0 rounded-lg border border-slate-200 object-cover" />
                    ) : (
                      <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-400">
                        <PhotoIcon className="size-5" />
                      </div>
                    )}
                    <div className="min-w-0">
                      <p className="font-medium text-slate-900">{p.name}</p>
                      <p className="font-mono text-xs text-slate-500">{p.sku}</p>
                    </div>
                  </div>
                </td>
                <td className="px-5 py-3.5 text-slate-600">
                  {p.category ?? "—"}
                  {p.brand && <p className="text-xs text-slate-400">{p.brand}</p>}
                </td>
                <td className="px-5 py-3.5 text-center">
                  {p.has_variants ? (
                    <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{p.variants_count} varian</span>
                  ) : (
                    <span className="text-xs text-slate-400">Tanpa varian</span>
                  )}
                </td>
                <td className="px-5 py-3.5 font-mono text-xs text-slate-600">{p.unit}</td>
                <td className="px-5 py-3.5">
                  <StatusBadge active={p.is_active} />
                </td>
                <td className="px-5 py-3.5">
                  <div className="flex items-center justify-end gap-1">
                    <LabelLink href={p.label_url} />
                    {can.edit && <EditLink href={p.edit_url} />}
                    {can.delete && <DeleteButton url={`/api/master/products/${p.id}`} title="Hapus produk?" message={`Produk ${p.name} beserta varian dan gambarnya akan dihapus permanen.`} />}
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 && <EmptyState colSpan={7} icon={CubeIcon} title="Belum ada produk" description="Tambahkan produk beserta SKU dan variannya." />}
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

export function ProductButtons({ data }: { data: ProductList }) {
  return (
    <>
      <a href={data.urls.export} className="btn-secondary">
        <ArrowDownTrayIcon className="size-5" /> Ekspor Excel
      </a>
      {data.urls.bulk_update && (
        <a href={data.urls.bulk_update} className="btn-secondary" title="Ubah berat, dimensi, stok minimum, isi per koli, atau status banyak SKU sekaligus lewat Excel">
          <PencilSquareIcon className="size-5" /> Update Massal
        </a>
      )}
      {data.urls.import && (
        <a href={data.urls.import} className="btn-secondary">
          <ArrowUpTrayIcon className="size-5" /> Impor Excel / CSV
        </a>
      )}
      {data.can.create && (
        <AppLink href={data.urls.create} className="btn-primary">
          <PlusIcon className="size-5" /> Tambah Produk
        </AppLink>
      )}
    </>
  );
}

const BARCODE_TIP = "Kode yang tertera di kemasan (EAN / UPC) atau kode internal. Bisa di-scan menggantikan SKU saat QC kemas, penerimaan dan transfer.";
const WEIGHT_TIP = "Berat satu pcs termasuk kemasan, dalam gram. Dipakai untuk perkiraan ongkir dan sinkron ke Shopee.";
const MIN_STOCK_TIP = "Batas peringatan stok menipis bawaan untuk setiap gudang yang menyimpan SKU ini. Angka per gudang bisa diatur berbeda di halaman SKU per Gudang.";
const CARTON_TIP = "Jumlah pcs dalam satu koli / karton. Saran transfer dari gudang besar dibulatkan ke atas per koli. Kosongkan bila barang tidak dijual per koli.";

type VariantRow = ProductVariantForm & { key: number };

const blankVariant = (key: number): VariantRow => ({
  key,
  id: null,
  sku: "",
  name: "",
  barcode: "",
  weight_gram: null,
  length_cm: null,
  width_cm: null,
  height_cm: null,
  min_stock: null,
  pcs_per_carton: null,
  is_active: true,
});

export function ProductFormView({ data }: { data: ProductForm }) {
  const { record: p } = data;
  const edit = p.id !== null;
  const [hasVariants, setHasVariants] = useState(p.has_variants);
  const [variants, setVariants] = useState<VariantRow[]>(() => (p.variants.length ? p.variants.map((v, i) => ({ ...v, key: i })) : [blankVariant(0)]));
  const [nextKey, setNextKey] = useState(p.variants.length || 1);
  const [sku, setSku] = useState(p.sku ?? "");

  const update = (key: number, patch: Partial<ProductVariantForm>) => setVariants((rows) => rows.map((r) => (r.key === key ? { ...r, ...patch } : r)));
  const addVariant = () => {
    setVariants((rows) => [...rows, blankVariant(nextKey)]);
    setNextKey((k) => k + 1);
  };

  return (
    <ResourceForm
      action={edit ? `/api/master/products/${p.id}` : "/api/master/products"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan Produk"
      title={edit ? "Simpan perubahan produk" : "Simpan produk baru"}
      width="max-w-5xl"
    >
      <div className="space-y-6">
        {data.return_order && (
          <div className="flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">
            <input type="hidden" name="return_order" value={data.return_order.id} />
            <ExclamationTriangleIcon className="mt-0.5 size-5 shrink-0" />
            <p>
              Produk untuk pesanan{" "}
              <Link href={`/pesanan/${data.return_order.id}`} className="font-medium underline">
                {data.return_order.number}
              </Link>
              . Setelah disimpan, Anda kembali ke pesanan tersebut untuk memetakan SKU-nya.
            </p>
          </div>
        )}

        <FormSection title="Informasi Produk">
          <Input
            name="sku"
            label="SKU Induk"
            tip="Kode unik produk di gudang. Untuk produk tanpa varian, SKU ini sekaligus SKU stok yang dicocokkan dengan SKU di Shopee / TikTok."
            defaultValue={p.sku}
            placeholder="cth. KAOS-POLOS"
            hint="Huruf, angka, - dan _. Otomatis huruf kapital."
            uppercase
            required
            inputProps={{ onChange: (e) => setSku(e.target.value.toUpperCase()) }}
          />
          <Input name="name" label="Nama Produk" defaultValue={p.name} placeholder="cth. Kaos Polos Cotton Combed 30s" required />
          <Input
            name="category"
            label="Kategori"
            tip="Pengelompokan bebas untuk filter dan laporan, misalnya Pakaian atau Aksesoris."
            defaultValue={p.category}
            placeholder="cth. Pakaian"
            inputProps={{ list: "product-categories" }}
          />
          <datalist id="product-categories">
            {data.options.categories.map((c) => (
              <option key={c} value={c} />
            ))}
          </datalist>
          <Input name="brand" label="Merek" defaultValue={p.brand} placeholder="opsional" />
          <Select name="unit_id" label="Satuan" tip="Satuan hitung stok yang tampil di samping angka, misalnya PCS." defaultValue={p.unit_id ?? ""} required>
            <option value="">Pilih satuan</option>
            {data.options.units.map((u) => (
              <option key={u.id} value={u.id}>
                {u.label}
              </option>
            ))}
          </Select>
          <Textarea name="description" label="Deskripsi" defaultValue={p.description} rows={4} className="sm:col-span-2" />
        </FormSection>

        <ImagesSection images={p.images} max={data.options.max_images} />

        <div className="card">
          <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-6 py-4">
            <div>
              <h2 className="flex items-center gap-2 font-semibold text-slate-900">
                <RectangleStackIcon className="size-5 text-slate-400" /> Varian, Barcode &amp; Dimensi
              </h2>
              <p className="mt-0.5 text-sm text-slate-500">Berat dan dimensi dipakai untuk ongkir dan sinkron ke Shopee; stok minimum memicu peringatan di laporan.</p>
            </div>
            <label className="flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700">
              <input type="hidden" name="has_variants" value="0" />
              <input type="checkbox" name="has_variants" value="1" className="form-checkbox" checked={hasVariants} onChange={(e) => setHasVariants(e.target.checked)} />
              Produk ini punya varian
            </label>
          </div>
          <div className="space-y-4 p-6">
            <GroupErrors prefix="variants" />
            {!hasVariants ? (
              <SingleVariant variant={variants[0]} sku={sku} onChange={(patch) => update(variants[0].key, patch)} />
            ) : (
              <VariantsTable rows={variants} onChange={update} onRemove={(key) => setVariants((rows) => rows.filter((r) => r.key !== key))} onAdd={addVariant} />
            )}
          </div>
        </div>

        <ActiveToggle checked={p.is_active} title="Status Produk" description="Produk nonaktif tidak bisa dipilih di transaksi baru." />
        <div className="card p-5">
          <Textarea name="notes" label="Catatan" defaultValue={p.notes} />
        </div>
      </div>
    </ResourceForm>
  );
}

/** Produk tanpa varian: satu varian default yang SKU-nya mengikuti SKU induk. */
function SingleVariant({ variant, sku, onChange }: { variant: VariantRow; sku: string; onChange: (patch: Partial<ProductVariantForm>) => void }) {
  const text = (field: "barcode") => ({ name: `variants[0][${field}]`, value: variant[field] ?? "", onChange: (e: React.ChangeEvent<HTMLInputElement>) => onChange({ [field]: e.target.value }) });
  const integer = (field: "weight_gram" | "min_stock" | "pcs_per_carton") => ({
    name: `variants[0][${field}]`,
    value: variant[field] ?? "",
    onChange: (e: React.ChangeEvent<HTMLInputElement>) => onChange({ [field]: e.target.value === "" ? null : Number(e.target.value) }),
  });
  const decimal = (field: "length_cm" | "width_cm" | "height_cm") => ({
    name: `variants[0][${field}]`,
    value: variant[field] ?? "",
    step: 0.01,
    onChange: (e: React.ChangeEvent<HTMLInputElement>) => onChange({ [field]: e.target.value === "" ? null : e.target.value }),
  });

  return (
    <div className="grid gap-5 sm:grid-cols-4">
      <input type="hidden" name="variants[0][id]" value={variant.id ?? ""} />
      <input type="hidden" name="variants[0][sku]" value={sku} />
      <input type="hidden" name="variants[0][name]" value="" />
      <input type="hidden" name="variants[0][is_active]" value="1" />
      <Input name="variants.0.barcode" label="Barcode" tip={BARCODE_TIP} placeholder="EAN / UPC / kode internal" className="sm:col-span-2" inputProps={text("barcode")} />
      <Input name="variants.0.weight_gram" type="number" label="Berat (gram)" tip={WEIGHT_TIP} inputProps={{ min: 0, ...integer("weight_gram") }} />
      <Input
        name="variants.0.length_cm"
        type="number"
        label="Panjang (cm)"
        tip="Dimensi paket satu pcs. Dipakai Shopee untuk menghitung berat volume."
        inputProps={{ min: 0, ...decimal("length_cm") }}
      />
      <Input name="variants.0.width_cm" type="number" label="Lebar (cm)" inputProps={{ min: 0, ...decimal("width_cm") }} />
      <Input name="variants.0.height_cm" type="number" label="Tinggi (cm)" inputProps={{ min: 0, ...decimal("height_cm") }} />
      <Input name="variants.0.min_stock" type="number" label="Stok Minimum" tip={MIN_STOCK_TIP} placeholder="Kosong = tanpa peringatan" inputProps={{ min: 0, ...integer("min_stock") }} />
      <Input
        name="variants.0.pcs_per_carton"
        type="number"
        label="Isi per Koli (pcs)"
        tip={CARTON_TIP}
        placeholder="Kosong = tidak dijual per koli"
        inputProps={{ min: 1, ...integer("pcs_per_carton") }}
      />
    </div>
  );
}

function VariantsTable({
  rows,
  onChange,
  onRemove,
  onAdd,
}: {
  rows: VariantRow[];
  onChange: (key: number, patch: Partial<ProductVariantForm>) => void;
  onRemove: (key: number) => void;
  onAdd: () => void;
}) {
  const errors = useFormErrors();
  const cell = (index: number, field: string) => clsx("form-input", errors[`variants.${index}.${field}`] && "form-input-error");

  return (
    <>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="text-left text-xs text-slate-500">
            <tr>
              <th className="px-2 py-2">Nama Varian *</th>
              <th className="px-2 py-2">
                SKU Varian{" "}
                <span className="whitespace-nowrap">
                  * <Hint text="Kode unik tiap varian. Stok dicatat per SKU varian, dan SKU ini yang dicocokkan dengan SKU di Shopee / TikTok." />
                </span>
              </th>
              <th className="px-2 py-2">
                <span className="whitespace-nowrap">
                  Barcode <Hint text={BARCODE_TIP} />
                </span>
              </th>
              <th className="px-2 py-2">
                Berat{" "}
                <span className="whitespace-nowrap">
                  (g) <Hint text={WEIGHT_TIP} />
                </span>
              </th>
              <th className="px-2 py-2">
                P × L × T{" "}
                <span className="whitespace-nowrap">
                  (cm) <Hint text="Panjang × lebar × tinggi paket satu pcs, dalam cm." />
                </span>
              </th>
              <th className="px-2 py-2">
                Stok{" "}
                <span className="whitespace-nowrap">
                  Min. <Hint text={MIN_STOCK_TIP} />
                </span>
              </th>
              <th className="px-2 py-2">
                <span className="whitespace-nowrap">
                  Isi/Koli <Hint text={CARTON_TIP} />
                </span>
              </th>
              <th className="px-2 py-2 text-center">
                <span className="whitespace-nowrap">
                  Aktif <Hint text="Varian nonaktif tidak bisa dipilih di transaksi baru, tapi riwayat stoknya tetap tersimpan." />
                </span>
              </th>
              <th className="px-2 py-2" />
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.map((v, index) => (
              <tr key={v.key} className="align-top" data-testid="variant-row">
                <td className="px-2 py-1.5">
                  <input type="hidden" name={`variants[${index}][id]`} value={v.id ?? ""} />
                  <input
                    type="text"
                    className={clsx(cell(index, "name"), "min-w-36")}
                    placeholder="cth. Merah / XL"
                    name={`variants[${index}][name]`}
                    value={v.name ?? ""}
                    onChange={(e) => onChange(v.key, { name: e.target.value })}
                    aria-label="Nama varian"
                  />
                </td>
                <td className="px-2 py-1.5">
                  <input
                    type="text"
                    className={clsx(cell(index, "sku"), "min-w-36 uppercase")}
                    placeholder="cth. KAOS-MRH-XL"
                    name={`variants[${index}][sku]`}
                    value={v.sku ?? ""}
                    onChange={(e) => onChange(v.key, { sku: e.target.value })}
                    aria-label="SKU varian"
                  />
                </td>
                <td className="px-2 py-1.5">
                  <input
                    type="text"
                    className={clsx(cell(index, "barcode"), "min-w-32")}
                    name={`variants[${index}][barcode]`}
                    value={v.barcode ?? ""}
                    onChange={(e) => onChange(v.key, { barcode: e.target.value })}
                    aria-label="Barcode"
                  />
                </td>
                <td className="px-2 py-1.5">
                  <input
                    type="number"
                    min={0}
                    className={clsx(cell(index, "weight_gram"), "w-24")}
                    name={`variants[${index}][weight_gram]`}
                    value={v.weight_gram ?? ""}
                    onChange={(e) => onChange(v.key, { weight_gram: e.target.value === "" ? null : Number(e.target.value) })}
                    aria-label="Berat (gram)"
                  />
                </td>
                <td className="px-2 py-1.5">
                  <div className="flex gap-1">
                    {(["length_cm", "width_cm", "height_cm"] as const).map((f, i) => (
                      <input
                        key={f}
                        type="number"
                        min={0}
                        step={0.01}
                        className={clsx(cell(index, f), "w-20")}
                        placeholder={["P", "L", "T"][i]}
                        name={`variants[${index}][${f}]`}
                        value={v[f] ?? ""}
                        onChange={(e) => onChange(v.key, { [f]: e.target.value === "" ? null : e.target.value })}
                        aria-label={["Panjang", "Lebar", "Tinggi"][i]}
                      />
                    ))}
                  </div>
                </td>
                <td className="px-2 py-1.5">
                  <input
                    type="number"
                    min={0}
                    className={clsx(cell(index, "min_stock"), "w-24")}
                    name={`variants[${index}][min_stock]`}
                    value={v.min_stock ?? ""}
                    onChange={(e) => onChange(v.key, { min_stock: e.target.value === "" ? null : Number(e.target.value) })}
                    aria-label="Stok minimum"
                  />
                </td>
                <td className="px-2 py-1.5">
                  <input
                    type="number"
                    min={1}
                    className={clsx(cell(index, "pcs_per_carton"), "w-24")}
                    name={`variants[${index}][pcs_per_carton]`}
                    value={v.pcs_per_carton ?? ""}
                    onChange={(e) => onChange(v.key, { pcs_per_carton: e.target.value === "" ? null : Number(e.target.value) })}
                    aria-label="Isi per koli"
                  />
                </td>
                <td className="px-2 py-1.5 text-center">
                  <input type="hidden" name={`variants[${index}][is_active]`} value={v.is_active ? 1 : 0} />
                  <input type="checkbox" className="form-checkbox mt-2.5" checked={v.is_active} onChange={(e) => onChange(v.key, { is_active: e.target.checked })} aria-label="Aktif" />
                </td>
                <td className="px-2 py-1.5">
                  {rows.length > 1 && (
                    <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus varian" onClick={() => onRemove(v.key)}>
                      <TrashIcon className="size-5" />
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <button type="button" className="btn-secondary" onClick={onAdd}>
        <PlusIcon className="size-5" /> Tambah Varian
      </button>
    </>
  );
}

type NewImage = { key: number; file: File; url: string };

/** Gambar produk: yang sudah ada bisa dihapus / dijadikan utama, unggahan baru dipratinjau sebelum dikirim. */
function ImagesSection({ images, max }: { images: ProductForm["record"]["images"]; max: number }) {
  const [removed, setRemoved] = useState<number[]>([]);
  const [added, setAdded] = useState<NewImage[]>([]);
  const [primary, setPrimary] = useState<string>(() => String(images.find((i) => i.is_primary)?.id ?? ""));
  const [nextKey, setNextKey] = useState(0);
  const imagesError = useFieldError("images");
  const errors = useFormErrors();
  const itemError = Object.keys(errors).find((k) => k.startsWith("images."));
  const total = images.length - removed.length + added.length;

  const pick = (files: FileList | null) => {
    if (!files) return;
    const room = Math.max(0, max - total);
    const picked = Array.from(files).slice(0, room);
    setAdded((a) => [...a, ...picked.map((file, i) => ({ key: nextKey + i, file, url: URL.createObjectURL(file) }))]);
    setNextKey((k) => k + picked.length);
  };

  return (
    <div className="card">
      <div className="border-b border-slate-100 px-6 py-4">
        <h2 className="flex items-center gap-2 font-semibold text-slate-900">
          <PhotoIcon className="size-5 text-slate-400" /> Gambar Produk
        </h2>
        <p className="mt-0.5 text-sm text-slate-500">Maks. {max} gambar JPG / PNG / WebP, masing-masing 2 MB. Gambar utama tampil di daftar produk dan QC.</p>
      </div>
      <div className="p-6">
        {(imagesError || itemError) && (
          <p className="mb-3 flex items-center gap-1 text-sm text-rose-600">
            <ExclamationTriangleIcon className="size-4" /> {imagesError ?? errors[itemError!]}
          </p>
        )}
        <div className="grid grid-cols-3 gap-4 sm:grid-cols-5">
          {images.map((image) => {
            const isRemoved = removed.includes(image.id);
            return (
              <div key={image.id} className={clsx("relative", isRemoved && "opacity-40")} data-testid="existing-image">
                {/* eslint-disable-next-line @next/next/no-img-element -- gambar dari storage Laravel */}
                <img src={image.url} alt="" className="aspect-square w-full rounded-xl border border-slate-200 object-cover" />
                <div className="mt-1.5 flex items-center justify-between text-xs">
                  {!isRemoved && (
                    <label className="flex cursor-pointer items-center gap-1 text-slate-600">
                      <input type="radio" name="primary_image" value={image.id} checked={primary === String(image.id)} onChange={() => setPrimary(String(image.id))} /> Utama
                    </label>
                  )}
                  <button
                    type="button"
                    className={clsx("ml-auto", isRemoved ? "text-slate-600" : "text-rose-600")}
                    onClick={() => {
                      setRemoved((r) => (isRemoved ? r.filter((id) => id !== image.id) : [...r, image.id]));
                      if (!isRemoved && primary === String(image.id)) setPrimary("");
                    }}
                  >
                    {isRemoved ? "Batal" : "Hapus"}
                  </button>
                </div>
              </div>
            );
          })}
          {added.map((image, index) => (
            <div key={image.key} className="relative" data-testid="new-image">
              {/* eslint-disable-next-line @next/next/no-img-element -- pratinjau berkas lokal */}
              <img src={image.url} alt="" className="aspect-square w-full rounded-xl border border-slate-200 object-cover" />
              <div className="mt-1.5 flex items-center justify-between text-xs">
                <label className="flex cursor-pointer items-center gap-1 text-slate-600">
                  <input type="radio" name="primary_image" value={`new-${index}`} checked={primary === `new-${index}`} onChange={() => setPrimary(`new-${index}`)} /> Utama
                </label>
                <button
                  type="button"
                  className="text-rose-600"
                  onClick={() => {
                    URL.revokeObjectURL(image.url);
                    setAdded((a) => a.filter((x) => x.key !== image.key));
                    if (primary === `new-${index}`) setPrimary("");
                  }}
                >
                  Hapus
                </button>
              </div>
            </div>
          ))}
          {total < max && (
            <label className="flex aspect-square cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 text-slate-500 transition hover:border-brand-400 hover:text-brand-600">
              <PlusIcon className="size-8" />
              <span className="text-xs">Tambah gambar</span>
              <input type="file" accept="image/jpeg,image/png,image/webp" multiple className="sr-only" onChange={(e) => pick(e.target.files)} data-testid="image-input" />
            </label>
          )}
        </div>
        {/* Berkas dipilih lewat input tersembunyi tanpa name supaya pratinjau bisa dihapus; berkas yang dikirim dirakit dari state. */}
        <FileCarrier files={added.map((a) => a.file)} />
        {removed.map((id) => (
          <input key={id} type="hidden" name="remove_images[]" value={id} />
        ))}
      </div>
    </div>
  );
}

/** Input file yang nilainya diset dari state (DataTransfer) agar FormData membawa berkas yang masih dipilih saja. */
function FileCarrier({ files }: { files: File[] }) {
  return (
    <input
      type="file"
      name="images[]"
      multiple
      className="hidden"
      tabIndex={-1}
      aria-hidden
      ref={(el) => {
        if (!el) return;
        const dt = new DataTransfer();
        files.forEach((f) => dt.items.add(f));
        el.files = dt.files;
      }}
    />
  );
}
