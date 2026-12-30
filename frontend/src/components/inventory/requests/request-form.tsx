"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { CheckIcon, CubeIcon, DocumentTextIcon, ExclamationTriangleIcon, InformationCircleIcon, LightBulbIcon, PlusIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { StockRequestForm, StockRequestItemInput, StockRequestStockInfo, StockRequestSuggestion } from "@/lib/types";
import { clientApi } from "@/lib/client-api";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { useToast } from "@/components/ui/toast";
import { LocalSelect } from "@/components/ui/local-select";
import { ResourceForm, Input, Select, Textarea } from "@/components/forms/resource-form";
import { findVariant, ItemsError, reportScanMiss, RowError, ScanBox } from "../doc-shared";

type Row = StockRequestItemInput & { key: number };

const BLANK: StockRequestItemInput = { product_variant_id: "", qty_requested: "", notes: "" };
const int = (v: string | number) => parseInt(String(v)) || 0;

/** Form Permintaan Barang (buat / ubah): gudang peminta, gudang pemasok, baris SKU + jumlah. Tanpa lokasi: bin dipilih saat dikirim / diterima. */
export function StockRequestFormView({ data }: { data: StockRequestForm }) {
  const { record: r, options } = data;
  const edit = r.id !== null;
  const [to, setTo] = useState(r.to_warehouse_id ? String(r.to_warehouse_id) : "");
  const [from, setFrom] = useState(r.from_warehouse_id ? String(r.from_warehouse_id) : "");
  const [items, setItems] = useState<Row[]>(() => (r.items.length ? r.items : [BLANK]).map((it, i) => ({ ...BLANK, ...it, key: i })));
  const keyRef = useRef(r.items.length || 1);
  const takeKey = () => keyRef.current++;
  const [scanError, setScanError] = useState("");
  const toast = useToast();
  const [suggesting, setSuggesting] = useState(false);
  // Info stok per SKU (stok peminta, tersedia pemasok, dalam perjalanan, min/maks) dimuat ulang saat gudang / barang berubah.
  const [info, setInfo] = useState<Record<string, StockRequestStockInfo>>({});
  const variantKey = items
    .map((it) => it.product_variant_id)
    .filter(Boolean)
    .sort()
    .join(",");
  useEffect(() => {
    if (!to || !variantKey) return;
    const timer = setTimeout(() => {
      clientApi<{ rows: Record<string, StockRequestStockInfo> }>(`/api/inventory/requests/stock?to=${to}&from=${from}&variants=${variantKey}`)
        .then((res) => setInfo(res.rows))
        .catch(() => null);
    }, 300);
    return () => clearTimeout(timer);
  }, [to, from, variantKey]);
  const codeOf = (id: string) => (options.requesters.find((w) => String(w.id) === id) ?? options.suppliers.find((w) => String(w.id) === id))?.label.split(" · ")[0] ?? "";
  const supplyOfTo = to ? options.supply_of[to] : undefined;

  /** Isi baris dari Saran Isi Ulang gudang peminta (SKU di bawah min / kurang untuk pesanan); barang yang sudah ada di form tidak diubah. */
  const fillFromSuggestion = async () => {
    if (!to || suggesting) return;
    setSuggesting(true);
    try {
      const res = await clientApi<StockRequestSuggestion>(`/api/inventory/requests/suggest?to=${to}`);
      if (!res.rows.length) {
        toast.push("info", "Tidak ada saran isi ulang: semua SKU gudang ini masih di atas stok minimum dan tidak ada pesanan yang kurang.");
        return;
      }
      if (res.supply && !from) setFrom(String(res.supply.id));
      let added = 0;
      setItems((rows) => {
        const next = rows.map((row) => ({ ...row }));
        res.rows.forEach((sug) => {
          const id = String(sug.variant_id);
          if (next.some((row) => row.product_variant_id === id)) return;
          const fresh = { product_variant_id: id, qty_requested: String(sug.qty), notes: sug.urgent ? "Ada pesanan menunggu" : "" };
          const blank = next.findIndex((row) => !row.product_variant_id);
          if (blank >= 0) next[blank] = { ...next[blank], ...fresh };
          else next.push({ ...fresh, key: takeKey() });
          added++;
        });
        return next;
      });
      toast.push("success", added ? `${added} SKU dari saran isi ulang ditambahkan${res.supply ? ` (dari gudang cadangan ${res.supply.code})` : ""}.` : "Semua SKU yang disarankan sudah ada di form.");
    } catch (err) {
      toast.push("error", err instanceof Error ? err.message : "Gagal memuat saran isi ulang.");
    } finally {
      setSuggesting(false);
    }
  };

  const variantOptions = useMemo(() => options.variants.map((v) => ({ value: String(v.id), text: v.label, search: `${v.sku} ${v.barcode ?? ""}` })), [options.variants]);
  const perOf = (variantId: string) => options.variants.find((v) => String(v.id) === variantId)?.per || null;

  const update = (key: number, patch: Partial<StockRequestItemInput>) => setItems((rows) => rows.map((row) => (row.key === key ? { ...row, ...patch } : row)));

  /** Gudang peminta dipilih: gudang pemasok bawaan = gudang cadangannya (bila belum dipilih). */
  const pickRequester = (value: string) => {
    setTo(value);
    const supply = options.supply_of[value];
    if (supply && (!from || from === value)) setFrom(String(supply));
  };

  const addCarton = (item: Row, n: number) => {
    const per = perOf(item.product_variant_id);
    if (!per) return;
    const qty = Math.max(0, int(item.qty_requested) + n * per);
    update(item.key, { qty_requested: qty ? String(qty) : "" });
  };

  const cartonText = (item: Row) => {
    const per = perOf(item.product_variant_id);
    const qty = int(item.qty_requested);
    if (!per || !qty) return "";
    const koli = Math.floor(qty / per);
    const pcs = qty % per;
    return [koli ? `${koli} koli` : "", pcs ? `${pcs} pcs` : ""].filter(Boolean).join(" + ") + ` (isi ${per}/koli)`;
  };

  /** Scan: barang yang sudah ada +1; barang baru mengisi baris kosong atau baris baru. */
  const onScan = (code: string) => {
    const variant = findVariant(options.variants, code);
    if (!variant) {
      reportScanMiss(code, "request");
      setScanError(`SKU / barcode ${code} tidak ditemukan.`);
      return;
    }
    setScanError("");
    setItems((rows) => {
      const id = String(variant.id);
      const next = rows.map((row) => ({ ...row }));
      const existing = next.findIndex((row) => row.product_variant_id === id);
      if (existing >= 0) {
        next[existing].qty_requested = String(int(next[existing].qty_requested) + 1);
        return next;
      }
      let index = next.findIndex((row) => !row.product_variant_id);
      if (index < 0) {
        next.push({ ...BLANK, key: takeKey() });
        index = next.length - 1;
      }
      next[index] = { ...next[index], product_variant_id: id, qty_requested: "1" };
      return next;
    });
  };

  const total = items.reduce((t, row) => t + int(row.qty_requested), 0);

  return (
    <ResourceForm
      action={edit ? `/api/inventory/requests/${r.id}` : "/api/inventory/requests"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel={edit ? "Simpan Perubahan" : "Simpan Permintaan"}
      title={edit ? `Ubah ${r.number}` : "Buat permintaan"}
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <InformationCircleIcon className="size-4" /> Stok belum berubah. Gudang pemasok mengirim lewat Transfer Antar Gudang, boleh bertahap.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" className="btn-primary" disabled={busy}>
              <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : edit ? "Simpan Perubahan" : "Simpan Permintaan"}
            </button>
          </div>
        </div>
      )}
    >
      {({ errors }) => {
        const err = (key: string) => errors[key]?.[0];
        return (
          <div className="space-y-6">
            <div className="card">
              <div className="border-b border-slate-100 px-5 py-3">
                <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                  <DocumentTextIcon className="size-5 text-slate-400" /> Informasi Permintaan
                </h2>
                <p className="mt-0.5 text-sm text-slate-500">Nomor permintaan (PB) dibuat otomatis saat disimpan.</p>
              </div>
              <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                <Select
                  name="to_warehouse_id"
                  label="Gudang Peminta"
                  tip="Gudang yang membutuhkan barang dan nanti menerimanya. Hanya gudang yang bisa Anda akses."
                  required
                  selectProps={{ value: to, onChange: (e) => pickRequester(e.target.value) }}
                >
                  <option value="">Pilih gudang peminta</option>
                  {options.requesters.map((w) => (
                    <option key={w.id} value={w.id}>
                      {w.label}
                    </option>
                  ))}
                </Select>
                <Select
                  name="from_warehouse_id"
                  label="Gudang Pemasok"
                  tip="Gudang yang diminta mengirim barang. Bawaan: gudang cadangan dari gudang peminta."
                  required
                  selectProps={{ value: from, onChange: (e) => setFrom(e.target.value) }}
                >
                  <option value="">Pilih gudang pemasok</option>
                  {options.suppliers
                    .filter((w) => String(w.id) !== to)
                    .map((w) => (
                      <option key={w.id} value={w.id}>
                        {w.label}
                      </option>
                    ))}
                </Select>
                <Input name="request_date" type="date" label="Tanggal Permintaan" defaultValue={r.request_date} required />
                <Input name="needed_by" type="date" label="Dibutuhkan Sebelum" tip="Opsional. Permintaan yang lewat tanggal ini ditandai merah di daftar." defaultValue={r.needed_by ?? ""} />
                <Input name="reference" label="Referensi" tip="Nomor PO toko / permintaan sistem lama, supaya mudah dilacak." defaultValue={r.reference ?? ""} placeholder="cth. PO-JKT-0912" className="sm:col-span-2" />
                <Textarea name="notes" label="Catatan" rows={2} defaultValue={r.notes ?? ""} className="sm:col-span-2" />
              </div>
            </div>

            <div className="card">
              <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                    <CubeIcon className="size-5 text-slate-400" /> Barang Diminta
                  </h2>
                  <p className="mt-0.5 text-sm text-slate-500">Jumlah dalam pcs. Bin asal dan tujuan dipilih nanti saat dikirim dan diterima.</p>
                </div>
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                  {supplyOfTo && (
                    <button type="button" className="btn-secondary shrink-0" onClick={fillFromSuggestion} disabled={suggesting} data-testid="fill-suggestion" title={`SKU gudang ${codeOf(to)} yang di bawah stok minimum atau kurang untuk pesanan, dengan jumlah saran kirim dari gudang cadangan ${codeOf(String(supplyOfTo))}`}>
                      <LightBulbIcon className="size-5 text-amber-500" /> {suggesting ? "Memuat..." : "Isi dari Saran Isi Ulang"}
                    </button>
                  )}
                  <ScanBox onScan={onScan} error={scanError} placeholder="Scan SKU / barcode lalu Enter" className="sm:w-72" />
                </div>
              </div>
              <ItemsError message={err("items")} />
              <div className="overflow-x-auto p-5 pt-4">
                <table className="min-w-full text-sm">
                  <thead className="text-left text-[13px] text-slate-500">
                    <tr>
                      <th className="py-2 pr-2 font-normal">Barang *</th>
                      <th className="px-2 py-2 font-normal">
                        Jumlah (pcs){" "}
                        <span className="whitespace-nowrap">
                          * <Hint text="Jumlah pcs yang diminta. Tombol + koli / − koli memakai Isi per Koli produk." />
                        </span>
                      </th>
                      <th className="px-2 py-2 font-normal">Keterangan</th>
                      <th className="py-2 pl-2" />
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((item, index) => {
                      const per = perOf(item.product_variant_id);
                      const carton = cartonText(item);
                      const stock = item.product_variant_id ? info[item.product_variant_id] : undefined;
                      const over = stock && from && int(item.qty_requested) > stock.supplier_available;
                      return (
                        <tr key={item.key} className="align-top" data-testid="item-row">
                          <td className="py-1.5 pr-2">
                            <LocalSelect
                              name={`items[${index}][product_variant_id]`}
                              value={item.product_variant_id}
                              options={variantOptions}
                              placeholder="Cari SKU / nama barang"
                              className="min-w-72"
                              invalid={!!err(`items.${index}.product_variant_id`)}
                              aria-label="Barang"
                              onChange={(value) => update(item.key, { product_variant_id: value })}
                            />
                            <RowError message={err(`items.${index}.product_variant_id`)} />
                            {stock && (
                              <p className="mt-1 text-xs text-slate-500" data-testid="stock-info" title="Stok di gudang peminta (tersedia = stok dikurangi pesanan), stok tersedia di gudang pemasok, pcs yang sedang dalam perjalanan ke peminta, dan batas min / maks dari SKU per Gudang.">
                                Stok {codeOf(to)} <b className={clsx(stock.min !== null && stock.available + stock.transit <= stock.min ? "text-rose-600" : "text-slate-700")}>{num(stock.on_hand)}</b>
                                {stock.available !== stock.on_hand && <> (tersedia {num(stock.available)})</>}
                                {from && (
                                  <>
                                    {" "}
                                    · tersedia {codeOf(from)} <b className={clsx(stock.supplier_available <= 0 ? "text-rose-600" : "text-slate-700")}>{num(stock.supplier_available)}</b>
                                  </>
                                )}
                                {stock.transit > 0 && <> · dalam perjalanan {num(stock.transit)}</>}
                                {(stock.min !== null || stock.max !== null) && (
                                  <>
                                    {" "}
                                    · min {stock.min === null ? "—" : num(stock.min)} / maks {stock.max === null ? "—" : num(stock.max)}
                                  </>
                                )}
                              </p>
                            )}
                          </td>
                          <td className="px-2 py-1.5">
                            <div className="flex items-start gap-1">
                              <input
                                type="number"
                                min={1}
                                step={1}
                                className={clsx("form-input w-28 text-right", err(`items.${index}.qty_requested`) && "form-input-error")}
                                name={`items[${index}][qty_requested]`}
                                value={item.qty_requested}
                                aria-label="Jumlah"
                                onChange={(e) => update(item.key, { qty_requested: e.target.value })}
                              />
                              {per && (
                                <div className="flex flex-col gap-1">
                                  <button type="button" className="btn-secondary px-2 py-0.5 text-xs" onClick={() => addCarton(item, 1)} title="Tambah 1 koli">
                                    + koli
                                  </button>
                                  <button type="button" className="btn-secondary px-2 py-0.5 text-xs" onClick={() => addCarton(item, -1)} title="Kurangi 1 koli">
                                    − koli
                                  </button>
                                </div>
                              )}
                            </div>
                            {carton && <p className="mt-1 text-xs text-slate-500">{carton}</p>}
                            {over && (
                              <p className="mt-1 flex items-center gap-1 text-xs text-amber-700" data-testid="over-supplier">
                                <ExclamationTriangleIcon className="size-3.5" /> Melebihi stok tersedia {codeOf(from)} ({num(stock.supplier_available)}); sisanya baru bisa dikirim setelah stok pemasok bertambah.
                              </p>
                            )}
                            <RowError message={err(`items.${index}.qty_requested`)} />
                          </td>
                          <td className="px-2 py-1.5">
                            <input type="text" className="form-input min-w-48" maxLength={255} name={`items[${index}][notes]`} value={item.notes} aria-label="Keterangan" onChange={(e) => update(item.key, { notes: e.target.value })} />
                          </td>
                          <td className="py-1.5 pl-2">
                            {items.length > 1 && (
                              <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus baris" onClick={() => setItems((rows) => rows.filter((row) => row.key !== item.key))}>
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
                      <td className="px-2 py-2 text-right font-medium tabular-nums text-slate-700" data-testid="total-qty">
                        {total}
                      </td>
                      <td colSpan={2} />
                    </tr>
                  </tfoot>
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
