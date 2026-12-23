"use client";

import { useMemo, useState } from "react";
import clsx from "clsx";
import {
  ArrowUpTrayIcon,
  BanknotesIcon,
  CheckIcon,
  CubeIcon,
  DocumentIcon,
  DocumentTextIcon,
  HandRaisedIcon,
  InformationCircleIcon,
  PlusIcon,
  ShoppingCartIcon,
  TrashIcon,
  TruckIcon,
} from "@heroicons/react/24/outline";
import type { OrderForm, OrderFormVariant, OrderItemInput } from "@/lib/types";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { ResourceForm, Field, Input, Select, Textarea } from "@/components/forms/resource-form";
import { ItemsError, reportScanMiss, RowError, ScanBox } from "@/components/inventory/doc-shared";

type Row = OrderItemInput & { key: number };

const BLANK: OrderItemInput = { ref: "", qty: "", price: "", notes: "" };
const int = (v: string | number) => parseInt(String(v), 10) || 0;
const num = (v: string | number) => parseFloat(String(v)) || 0;
const fmt = new Intl.NumberFormat("id-ID", { maximumFractionDigits: 2 });
// Kunci baris React; penghitung modul (bukan ref) supaya boleh dipakai saat inisialisasi state.
let seq = 0;
const makeRow = (patch: Partial<Row> = {}): Row => ({ ...BLANK, key: ++seq, ...patch });
const idOf = (ref: string, kind: "v" | "b") => (ref.startsWith(kind + ":") ? ref.slice(2) : "");

/** Pilihan jenis dokumen di form buat: penjualan, atau barang keluar tanpa penjualan. Jenis tidak bisa diubah setelah disimpan. */
export function OrderKindSwitch({ outbound, urls }: { outbound: boolean; urls: OrderForm["urls"] }) {
  const tabs = [
    { outbound: false, href: urls.create_sale, icon: ShoppingCartIcon, title: "Penjualan", text: "WhatsApp, toko offline, reseller. Ada harga & pembayaran." },
    { outbound: true, href: urls.create_outbound, icon: ArrowUpTrayIcon, title: "Barang Keluar Manual", text: "Sampel, endorse, kirim ke kantor, hadiah. Tanpa harga, nomor BKM." },
  ];

  return (
    <div className="mb-4 flex flex-col gap-2 sm:flex-row" role="tablist" aria-label="Jenis pesanan" data-testid="kind-switch">
      {tabs.map((tab) => {
        const active = tab.outbound === outbound;
        return (
          <AppLink
            key={tab.title}
            href={tab.href}
            role="tab"
            aria-selected={active}
            className={clsx(
              "flex flex-1 items-start gap-3 rounded-lg border px-4 py-3 text-left transition sm:min-w-72 sm:flex-none",
              active ? "border-brand-500 bg-brand-50 ring-1 ring-brand-500" : "border-slate-200 bg-white hover:border-slate-300",
            )}
          >
            <tab.icon className={clsx("mt-0.5 size-5 shrink-0", active ? "text-brand-600" : "text-slate-400")} />
            <span>
              <span className="block text-sm font-medium text-slate-900">{tab.title}</span>
              <span className="block text-xs text-slate-500">{tab.text}</span>
            </span>
          </AppLink>
        );
      })}
    </div>
  );
}

/**
 * Form Pesanan Baru / Edit (port resources/views/sales/orders/_form.blade.php): informasi pesanan,
 * pengiriman, pembayaran, baris barang/paket dengan scan SKU dan total berjalan. Satu form untuk
 * penjualan dan Barang Keluar Manual (tanpa harga, saluran, pembayaran).
 */
export function OrderFormView({ data }: { data: OrderForm }) {
  const { record: r, options } = data;
  const edit = r.id !== null;
  const outbound = r.kind === "outbound";

  const [items, setItems] = useState<Row[]>(() => (r.items.length ? r.items.map((row) => makeRow(row)) : [makeRow()]));
  const [delivery, setDelivery] = useState(r.delivery_type || "courier");
  const [shippingFee, setShippingFee] = useState(String(r.shipping_fee ?? ""));
  const [discount, setDiscount] = useState(String(r.discount ?? ""));
  const [scanError, setScanError] = useState("");

  const variantOptions = useMemo(() => options.variants.map((v) => ({ value: v.ref, text: v.label, search: `${v.sku} ${v.barcode ?? ""} ${v.aliases.join(" ")}` })), [options.variants]);
  const variantOf = (ref: string) => options.variants.find((v) => v.ref === ref);

  const update = (key: number, patch: Partial<Row>) => setItems((list) => list.map((row) => (row.key === key ? { ...row, ...patch } : row)));

  /** Pilih barang: harga paket terisi otomatis bila kolom harga masih kosong. */
  const choose = (row: Row, ref: string) => {
    const option = variantOf(ref);
    update(row.key, { ref, price: option?.price && !row.price ? option.price : row.price });
  };

  const onScan = (raw: string) => {
    const code = raw.trim().toUpperCase();
    if (!code) return;
    const variant: OrderFormVariant | undefined = options.variants.find((v) => v.sku === code || (v.barcode && v.barcode.toUpperCase() === code) || v.aliases.includes(code));
    if (!variant) {
      reportScanMiss(code, "order");
      setScanError(`SKU / barcode ${code} tidak ditemukan.`);
      return;
    }
    setScanError("");
    const existing = items.find((i) => i.ref === variant.ref);
    if (existing) return update(existing.key, { qty: int(existing.qty) + 1 });
    const empty = items.find((i) => !i.ref);
    if (empty) return update(empty.key, { ref: variant.ref, qty: empty.qty || 1, price: variant.price && !empty.price ? variant.price : empty.price });
    setItems((list) => [...list, makeRow({ ref: variant.ref, qty: 1, price: variant.price ?? "" })]);
  };

  const lineTotal = (row: Row) => int(row.qty) * num(row.price);
  const totals = {
    qty: items.reduce((t, row) => t + int(row.qty), 0),
    subtotal: items.reduce((t, row) => t + lineTotal(row), 0),
    discount: num(discount),
    shipping: delivery === "courier" ? num(shippingFee) : 0,
  };
  const grand = Math.max(0, totals.subtotal - totals.discount) + totals.shipping;

  return (
    <ResourceForm
      action={data.urls.save}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan"
      title="Simpan pesanan"
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <InformationCircleIcon className="size-4" /> Stok baru dicadangkan setelah pesanan dikonfirmasi.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" name="action" value="draft" className="btn-secondary" disabled={busy}>
              <DocumentIcon className="size-5" /> Simpan Draft
            </button>
            {data.can_confirm && (
              <button type="submit" name="action" value="confirm" className="btn-primary" disabled={busy}>
                <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan & Konfirmasi"}
              </button>
            )}
          </div>
        </div>
      )}
    >
      {({ errors }) => {
        const err = (key: string) => errors[key]?.[0];
        return (
          <div className="space-y-6">
            {outbound && !edit && <input type="hidden" name="kind" value="outbound" />}

            <div className="card">
              <div className="border-b border-slate-100 px-5 py-3">
                <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                  <DocumentTextIcon className="size-5 text-slate-400" /> {outbound ? "Informasi Barang Keluar" : "Informasi Pesanan"}
                </h2>
                <p className="mt-0.5 text-sm text-slate-500">
                  {r.number ? (
                    <>
                      Nomor <span className="font-mono font-medium text-slate-700">{r.number}</span>
                    </>
                  ) : (
                    `Nomor dibuat otomatis saat disimpan, cth. ${data.number_example}.`
                  )}
                </p>
              </div>
              <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-3">
                <Input
                  name="order_date"
                  type="date"
                  label={outbound ? "Tanggal" : "Tanggal Pesanan"}
                  tip={outbound ? "Tanggal permintaan barang keluar." : "Tanggal pesanan diterima dari pembeli."}
                  defaultValue={r.order_date ?? data.today}
                  required
                  inputProps={{ max: data.today }}
                />
                <Select
                  name="warehouse_id"
                  label="Gudang Pengirim"
                  tip="Gudang yang menyiapkan dan mengirim pesanan. Stok gudang ini yang dicadangkan saat pesanan dikonfirmasi."
                  required
                  defaultValue={r.warehouse_id ?? ""}
                >
                  <option value="">Pilih gudang</option>
                  {options.warehouses.map((w) => (
                    <option key={w.id} value={w.id}>
                      {w.label}
                    </option>
                  ))}
                </Select>
                {outbound ? (
                  <Select
                    name="outbound_purpose"
                    label="Tujuan Barang Keluar"
                    tip="Alasan barang keluar tanpa penjualan. Dipakai untuk filter dan laporan."
                    required
                    defaultValue={r.outbound_purpose ?? ""}
                  >
                    <option value="">Pilih tujuan</option>
                    {options.outbound_purposes.map((o) => (
                      <option key={o.value} value={o.value}>
                        {o.label}
                      </option>
                    ))}
                  </Select>
                ) : (
                  <Field
                    name="channel_name"
                    label="Saluran Penjualan"
                    tip="Asal pesanan, misalnya WhatsApp atau Toko Offline. Dipakai untuk filter dan laporan penjualan."
                    hint="cth. WhatsApp, Toko Offline. Pesanan Shopee masuk otomatis dari API."
                  >
                    {({ id, invalid }) => (
                      <>
                        <input
                          id={id}
                          name="channel_name"
                          list={`${id}-list`}
                          defaultValue={r.channel_name ?? ""}
                          placeholder="Pilih atau ketik baru"
                          maxLength={100}
                          className={clsx("form-input", invalid && "form-input-error")}
                          autoComplete="off"
                        />
                        <datalist id={`${id}-list`}>
                          {options.channels.map((name) => (
                            <option key={name} value={name} />
                          ))}
                        </datalist>
                      </>
                    )}
                  </Field>
                )}
                <Input
                  name="customer_name"
                  label={outbound ? "Penerima" : "Nama Pembeli"}
                  defaultValue={r.customer_name}
                  required
                  placeholder={outbound ? "cth. Kantor Pusat, nama influencer" : undefined}
                  inputProps={{ maxLength: 150 }}
                />
                <Input name="customer_phone" label="Telepon / WhatsApp" defaultValue={r.customer_phone} placeholder="08xx" inputProps={{ maxLength: 30 }} />
                <Input
                  name="external_number"
                  label="No. Referensi"
                  tip={
                    outbound
                      ? "Nomor memo / permintaan dari luar Optima, bila ada."
                      : "Nomor nota / invoice dari luar Optima. Sistem menolak nomor yang sama di saluran penjualan yang sama, jadi pesanan tidak tercatat dua kali."
                  }
                  defaultValue={r.external_number}
                  placeholder="cth. INV-0012"
                  hint="Opsional: no. nota, invoice atau pesanan marketplace. Mencegah input ganda."
                  inputProps={{ maxLength: 100 }}
                />
                <Textarea name="notes" label="Catatan" defaultValue={r.notes} rows={2} className="sm:col-span-3" />
              </div>
            </div>

            <div className="card">
              <div className="border-b border-slate-100 px-5 py-3">
                <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                  <TruckIcon className="size-5 text-slate-400" /> Pengiriman
                </h2>
                <p className="mt-0.5 text-sm text-slate-500">Pilih Diambil Pembeli untuk penjualan di tempat; tidak perlu kurir, resi maupun serah terima.</p>
              </div>
              <div className="space-y-4 p-5">
                <div className="grid gap-3 sm:grid-cols-2">
                  {options.delivery_types.map((type) => {
                    const Icon = type.value === "self_pickup" ? HandRaisedIcon : TruckIcon;
                    const active = delivery === type.value;
                    return (
                      <label
                        key={type.value}
                        className={clsx(
                          "flex cursor-pointer items-start gap-3 rounded-lg border px-4 py-3 transition",
                          active ? "border-brand-500 bg-brand-50/60 ring-1 ring-brand-500" : "border-slate-200 hover:border-slate-300",
                        )}
                      >
                        <input type="radio" name="delivery_type" value={type.value} checked={active} onChange={() => setDelivery(type.value)} className="mt-1 text-brand-600 focus:ring-brand-500" />
                        <span>
                          <span className="flex items-center gap-1.5 text-sm font-medium text-slate-900">
                            <Icon className="size-4 text-slate-400" /> {type.label}
                          </span>
                          <span className="block text-xs text-slate-500">{type.description}</span>
                        </span>
                      </label>
                    );
                  })}
                </div>
                {err("delivery_type") && <p className="text-xs text-rose-600">{err("delivery_type")}</p>}
                {delivery === "courier" && (
                  <div className="grid gap-x-6 gap-y-4 sm:grid-cols-3" data-testid="courier-fields">
                    <Textarea name="shipping_address" label="Alamat Kirim" defaultValue={r.shipping_address} rows={2} className="sm:col-span-3" />
                    <Select name="courier_id" label="Kurir" tip="Jasa kirim yang membawa paket. Daftar kurir diatur di Master Data → Kurir." defaultValue={r.courier_id ?? ""}>
                      <option value="">Belum ditentukan</option>
                      {options.couriers.map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.name}
                        </option>
                      ))}
                    </Select>
                    <Input
                      name="courier_service"
                      label="Layanan"
                      tip="Jenis layanan kurir, misalnya REG atau YES."
                      defaultValue={r.courier_service}
                      placeholder="cth. REG"
                      inputProps={{ maxLength: 50 }}
                    />
                    <Input
                      name="shipping_fee"
                      type="number"
                      label="Ongkir"
                      tip="Ongkos kirim yang dibayar pembeli. Ikut dihitung di total pesanan."
                      placeholder="0"
                      inputProps={{ min: 0, step: "any", value: shippingFee, onChange: (e) => setShippingFee(e.target.value), className: "form-input text-right" }}
                    />
                  </div>
                )}
              </div>
            </div>

            {!outbound && (
              <div className="card">
                <div className="border-b border-slate-100 px-5 py-3">
                  <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                    <BanknotesIcon className="size-5 text-slate-400" /> Pembayaran
                  </h2>
                  <p className="mt-0.5 text-sm text-slate-500">Catatan pembayaran dari pembeli. Tidak memengaruhi stok.</p>
                </div>
                <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-3">
                  <Select name="payment_method" label="Metode Bayar" defaultValue={r.payment_method ?? ""}>
                    <option value="">Belum ditentukan</option>
                    {options.payment_methods.map((o) => (
                      <option key={o.value} value={o.value}>
                        {o.label}
                      </option>
                    ))}
                  </Select>
                  <Select name="payment_status" label="Status Bayar" tip="Catatan apakah pembeli sudah lunas. Hanya informasi, tidak memengaruhi stok." defaultValue={r.payment_status ?? ""}>
                    <option value="">Belum dicatat</option>
                    {options.payment_statuses.map((o) => (
                      <option key={o.value} value={o.value}>
                        {o.label}
                      </option>
                    ))}
                  </Select>
                  <Input
                    name="discount"
                    type="number"
                    label="Diskon (Rp)"
                    tip="Potongan harga untuk seluruh pesanan, mengurangi total."
                    placeholder="0"
                    inputProps={{ min: 0, step: "any", value: discount, onChange: (e) => setDiscount(e.target.value), className: "form-input text-right" }}
                  />
                </div>
              </div>
            )}

            <div className="card">
              <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                    <CubeIcon className="size-5 text-slate-400" /> {outbound ? "Barang Keluar" : "Barang Dipesan"}
                  </h2>
                  <p className="mt-0.5 text-sm text-slate-500">
                    Scan SKU / barcode: barang baru menambah baris, barang yang sama menambah jumlah. Produk paket otomatis dipecah jadi isinya saat disimpan.
                  </p>
                </div>
                <ScanBox onScan={onScan} error={scanError} className="sm:w-72" />
              </div>

              <ItemsError message={err("items")} />

              <div className="overflow-x-auto p-5 pt-4">
                <table className="min-w-full text-sm" data-testid="items-table">
                  <thead className="text-left text-[13px] text-slate-500">
                    <tr>
                      <th className="py-2 pr-2 font-normal">Barang *</th>
                      <th className="px-2 py-2 text-right font-normal">
                        Jumlah{" "}
                        <span className="whitespace-nowrap">
                          * <Hint text="Jumlah yang dipesan. Stok dicadangkan sejumlah ini saat pesanan dikonfirmasi." />
                        </span>
                      </th>
                      {!outbound && (
                        <>
                          <th className="px-2 py-2 text-right font-normal">
                            Harga{" "}
                            <span className="whitespace-nowrap">
                              Satuan <Hint text="Harga jual per pcs / paket. Untuk produk paket terisi otomatis dari Harga Jual paket." />
                            </span>
                          </th>
                          <th className="px-2 py-2 text-right font-normal">Subtotal</th>
                        </>
                      )}
                      <th className="px-2 py-2 font-normal">Keterangan</th>
                      <th className="py-2 pl-2"></th>
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((row, index) => {
                      const refError = err(`items.${index}.product_variant_id`) ?? err(`items.${index}.bundle_id`);
                      return (
                        <tr key={row.key} className="align-top" data-testid="item-row">
                          <td className="py-1.5 pr-2">
                            <LocalSelect
                              value={row.ref}
                              options={variantOptions}
                              onChange={(ref) => choose(row, ref)}
                              placeholder="Cari SKU / nama barang / paket"
                              className="min-w-72"
                              invalid={!!refError}
                              aria-label="Barang"
                            />
                            <input type="hidden" name={`items[${index}][product_variant_id]`} value={idOf(row.ref, "v")} />
                            <input type="hidden" name={`items[${index}][bundle_id]`} value={idOf(row.ref, "b")} />
                            <RowError message={refError} />
                          </td>
                          <td className="px-2 py-1.5">
                            <input
                              type="number"
                              min={1}
                              step={1}
                              className={clsx("form-input w-24 text-right", err(`items.${index}.qty`) && "form-input-error")}
                              name={`items[${index}][qty]`}
                              value={row.qty}
                              onChange={(e) => update(row.key, { qty: e.target.value })}
                              aria-label="Jumlah"
                            />
                            <RowError message={err(`items.${index}.qty`)} />
                          </td>
                          {!outbound && (
                            <>
                              <td className="px-2 py-1.5">
                                <input
                                  type="number"
                                  min={0}
                                  step="any"
                                  className={clsx("form-input w-32 text-right", err(`items.${index}.price`) && "form-input-error")}
                                  name={`items[${index}][price]`}
                                  value={row.price}
                                  onChange={(e) => update(row.key, { price: e.target.value })}
                                  placeholder="0"
                                  aria-label="Harga satuan"
                                />
                                <RowError message={err(`items.${index}.price`)} />
                              </td>
                              <td className="px-2 py-1.5 text-right">
                                <span className="inline-block pt-1.5 text-slate-700 tabular-nums">{fmt.format(lineTotal(row))}</span>
                              </td>
                            </>
                          )}
                          <td className="px-2 py-1.5">
                            <input
                              type="text"
                              className="form-input min-w-40"
                              maxLength={255}
                              name={`items[${index}][notes]`}
                              value={row.notes}
                              onChange={(e) => update(row.key, { notes: e.target.value })}
                              aria-label="Keterangan"
                            />
                          </td>
                          <td className="py-1.5 pl-2">
                            {items.length > 1 && (
                              <button
                                type="button"
                                className="btn-icon hover:bg-rose-50 hover:text-rose-600"
                                title="Hapus baris"
                                onClick={() => setItems((list) => list.filter((x) => x.key !== row.key))}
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
                    {outbound ? (
                      <tr>
                        <td className="py-2 pr-2 text-right">Total qty</td>
                        <td className="px-2 py-2 text-right font-medium text-slate-700 tabular-nums" data-testid="total-qty">
                          {totals.qty}
                        </td>
                        <td colSpan={2}></td>
                      </tr>
                    ) : (
                      <>
                        <tr>
                          <td className="py-2 pr-2 text-right">Total qty</td>
                          <td className="px-2 py-2 text-right font-medium text-slate-700 tabular-nums" data-testid="total-qty">
                            {totals.qty}
                          </td>
                          <td className="px-2 py-2 text-right">Subtotal</td>
                          <td className="px-2 py-2 text-right font-medium text-slate-700 tabular-nums">{fmt.format(totals.subtotal)}</td>
                          <td colSpan={2}></td>
                        </tr>
                        {totals.discount > 0 && (
                          <tr>
                            <td colSpan={3} className="px-2 py-1 text-right">
                              Diskon
                            </td>
                            <td className="px-2 py-1 text-right text-rose-600 tabular-nums">-{fmt.format(totals.discount)}</td>
                            <td colSpan={2}></td>
                          </tr>
                        )}
                        {totals.shipping > 0 && (
                          <tr>
                            <td colSpan={3} className="px-2 py-1 text-right">
                              Ongkir
                            </td>
                            <td className="px-2 py-1 text-right text-slate-700 tabular-nums">{fmt.format(totals.shipping)}</td>
                            <td colSpan={2}></td>
                          </tr>
                        )}
                        <tr>
                          <td colSpan={3} className="px-2 py-1 text-right">
                            Total
                          </td>
                          <td className="px-2 py-1 text-right font-semibold text-slate-900 tabular-nums" data-testid="grand-total">
                            {fmt.format(grand)}
                          </td>
                          <td colSpan={2}></td>
                        </tr>
                      </>
                    )}
                  </tfoot>
                </table>
                <button type="button" className="btn-secondary mt-3" onClick={() => setItems((list) => [...list, makeRow()])} data-testid="add-row">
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
