"use client";

import { useMemo, useState } from "react";
import clsx from "clsx";
import {
  ArrowPathIcon,
  CameraIcon,
  CheckCircleIcon,
  CheckIcon,
  ClipboardDocumentCheckIcon,
  CubeIcon,
  DocumentIcon,
  DocumentTextIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  MagnifyingGlassIcon,
  PlusIcon,
  QrCodeIcon,
  ShoppingCartIcon,
  TrashIcon,
  UserIcon,
  XMarkIcon,
} from "@heroicons/react/24/outline";
import type { ReturnForm, ReturnItemInput, ReturnLookup, ReturnOrder, ReturnOrderLine } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { normalizeScanCode } from "@/lib/scan";
import { fixedBinsFor } from "@/lib/fixed-bins";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { ResourceForm, Input, Select, Textarea } from "@/components/forms/resource-form";
import { ConfirmSubmit, ItemsError, reportScanMiss, RowError, ScanBox } from "@/components/inventory/doc-shared";
import { SelectInput } from "@/components/ui/select-input";

type Row = ReturnItemInput & { key: number; preview: string; fileKey: number; line?: ReturnOrderLine };

const BLANK: ReturnItemInput = {
  sales_order_item_id: "",
  product_variant_id: "",
  qty_received: "",
  qty_good: "",
  qty_packaging_damaged: "",
  qty_damaged: "",
  qty_missing: "",
  warehouse_location_id: "",
  reason: "",
  photo_path: "",
  photo_url: "",
  notes: "",
};
const int = (v: string | number) => parseInt(String(v), 10) || 0;
// Kunci baris React; penghitung modul (bukan ref) supaya boleh dipakai saat inisialisasi state.
let seq = 0;
const takeKey = () => ++seq;
/** Jumlah yang sudah diberi kondisi saat inspeksi (harus = jumlah datang). */
const checkedOf = (row: Row) => int(row.qty_good) + int(row.qty_packaging_damaged) + int(row.qty_damaged);

/**
 * Form Retur Penjualan dua tahap:
 * - Tahap 1 "Barang Datang" (stage arrival): sumber retur, cari pesanan lewat resi / no. SO / no. pesanan,
 *   scan barang yang ada di paket → jumlah datang. Belum ada kondisi; barang ke meja retur.
 * - Tahap 2 "Inspeksi" (stage inspection): baris terkunci, isi layak jual / kemasan rusak / rusak / hilang,
 *   bin dan alasan per barang. Simpan Inspeksi → rak retur; Simpan & Finalisasi → stok berubah (izin returns.finalize).
 */
export function ReturnFormView({ data }: { data: ReturnForm }) {
  const { record: r, options, stage } = data;
  const inspection = stage === "inspection";
  const edit = r.id !== null;
  // Tahap 1: satu baris dihitung dari jumlah datang; tahap 2: dari kondisi + hilang.
  const qtyOf = (row: Row) => (inspection ? checkedOf(row) + int(row.qty_missing) : int(row.qty_received));
  const makeRow = (patch: Partial<Row> = {}): Row => ({ ...BLANK, key: takeKey(), preview: "", fileKey: 0, ...patch });

  const [source, setSource] = useState<"order" | "manual">(r.source);
  const [warehouse, setWarehouse] = useState(r.warehouse_id ? String(r.warehouse_id) : "");
  const [tracking, setTracking] = useState(r.tracking_number ?? "");
  const [order, setOrder] = useState<ReturnOrder | null>(data.order);
  const [choices, setChoices] = useState<ReturnOrder[]>([]);
  const [code, setCode] = useState("");
  const [lookupError, setLookupError] = useState("");
  const [looking, setLooking] = useState(false);
  const [scanError, setScanError] = useState("");

  /** Bin utama lokasi tetap SKU di gudang itu (Inventori > SKU per Gudang); kosong bila belum diatur. */
  const binFor = (warehouseId: string | number | null | undefined, variantId: string | number) => fixedBinsFor(options.defaults, warehouseId, variantId)[0]?.id ?? "";

  const buildOrderRows = (o: ReturnOrder, saved: ReturnItemInput[] = []) =>
    o.items.map((line) => {
      const prev: Partial<ReturnItemInput> = saved.find((row) => String(row.sales_order_item_id) === String(line.id)) ?? {};
      return makeRow({
        ...prev,
        sales_order_item_id: String(line.id),
        product_variant_id: String(line.product_variant_id),
        warehouse_location_id: prev.warehouse_location_id || binFor(o.warehouse_id, line.product_variant_id),
        line,
      });
    });

  const [orderRows, setOrderRows] = useState<Row[]>(() => (r.source === "order" && data.order ? buildOrderRows(data.order, r.items) : []));
  // Baris tanpa baris pesanan = barang di luar pesanan (kelebihan / barang lain di paket).
  const [extraRows, setExtraRows] = useState<Row[]>(() => (r.source === "order" && data.order ? r.items.filter((row) => !row.sales_order_item_id).map((row) => makeRow(row)) : []));
  const [manualRows, setManualRows] = useState<Row[]>(() => (r.source === "manual" && r.items.length ? r.items.map((row) => makeRow(row)) : [makeRow()]));

  const rows = source === "order" ? [...orderRows, ...extraRows] : manualRows;
  const variantOptions = useMemo(() => options.variants.map((v) => ({ value: String(v.id), text: v.label, search: `${v.sku} ${v.barcode ?? ""}` })), [options.variants]);
  const locations = useMemo(() => options.locations.filter((l) => String(l.warehouse_id) === warehouse), [options.locations, warehouse]);
  const totals = {
    received: rows.reduce((t, row) => t + int(row.qty_received), 0),
    good: rows.reduce((t, row) => t + int(row.qty_good), 0),
    packaging: rows.reduce((t, row) => t + int(row.qty_packaging_damaged), 0),
    damaged: rows.reduce((t, row) => t + int(row.qty_damaged), 0),
    missing: rows.reduce((t, row) => t + int(row.qty_missing), 0),
  };
  // Baris inspeksi yang jumlah kondisinya belum sama dengan jumlah datang.
  const unbalanced = inspection ? rows.filter((row) => checkedOf(row) !== int(row.qty_received)).length : 0;
  const variantLabel = (id: string | number) => options.variants.find((v) => String(v.id) === String(id))?.label ?? `#${id}`;

  /** Baris baru ikut lokasi bin & alasan baris terakhir supaya tidak perlu pilih ulang. */
  const inherit = (from: Row | undefined, patch: Partial<Row> = {}) => makeRow({ warehouse_location_id: from?.warehouse_location_id ?? "", reason: from?.reason ?? "", ...patch });

  const update = (key: number, patch: Partial<Row>) => {
    const apply = (list: Row[]) => list.map((row) => (row.key === key ? { ...row, ...patch } : row));
    setOrderRows(apply);
    setExtraRows(apply);
    setManualRows(apply);
  };

  const matches = (v: { sku: string; barcode: string | null; aliases?: string[] }, c: string) =>
    v.sku.toUpperCase() === c || (v.barcode && v.barcode.toUpperCase() === c) || (v.aliases ?? []).includes(c);

  const addExtra = (variantId: string | number = "", qty: string | number = "") => {
    const last = extraRows[extraRows.length - 1] ?? orderRows[0];
    const fixed = variantId ? binFor(warehouse, variantId) : "";
    setExtraRows((list) => [...list, inherit(last, { product_variant_id: String(variantId), qty_received: qty, ...(fixed ? { warehouse_location_id: fixed } : {}) })]);
  };

  /** Ganti gudang penerima: bin tiap baris diisi ulang dari lokasi tetap SKU di gudang baru (bin gudang lama tidak berlaku). */
  const changeWarehouse = (next: string) => {
    setWarehouse(next);
    const refill = (list: Row[]) => list.map((row) => ({ ...row, warehouse_location_id: row.product_variant_id ? binFor(next, row.product_variant_id) : "" }));
    setOrderRows(refill);
    setExtraRows(refill);
    setManualRows(refill);
  };

  /** Pilih barang di baris: bin otomatis dari lokasi tetap SKU bila ada, kalau tidak bin baris dibiarkan. */
  const pickVariant = (row: Row, value: string) => {
    const fixed = value ? binFor(warehouse, value) : "";
    update(row.key, { product_variant_id: value, ...(fixed ? { warehouse_location_id: fixed } : {}) });
  };

  const onScan = (raw: string) => {
    const c = normalizeScanCode(raw).toUpperCase();
    if (!c) return;
    setScanError("");
    if (inspection) {
      // Inspeksi: scan barang = 1 layak jual pada baris yang kondisinya belum lengkap.
      const byLine = rows.filter((row) => (row.line ? matches(row.line, c) : options.variants.some((v) => String(v.id) === String(row.product_variant_id) && matches(v, c))));
      const row = byLine.find((row) => checkedOf(row) < int(row.qty_received));
      if (row) update(row.key, { qty_good: int(row.qty_good) + 1 });
      else setScanError(byLine.length ? `Semua ${c} yang datang sudah diberi kondisi.` : `${c} tidak ada di retur ini. Tambah barang lewat Edit (tahap Barang Datang).`);
      return;
    }
    if (source === "order") {
      // Scan barang dari paket: jumlah datang baris itu +1, maksimal sisa yang bisa diretur.
      // Barang yang tidak ada di pesanan, atau sudah melebihi jumlah kirim, masuk ke baris "di luar pesanan".
      const lines = orderRows.filter((row) => row.line && matches(row.line, c));
      const row = lines.find((row) => row.line && int(row.qty_received) < row.line.remaining);
      if (row) {
        update(row.key, { qty_received: int(row.qty_received) + 1 });
        return;
      }
      const variant = options.variants.find((v) => matches(v, c));
      if (!variant) {
        reportScanMiss(c, "return");
        setScanError(`SKU / barcode ${c} tidak ditemukan.`);
        return;
      }
      const extra = extraRows.find((row) => String(row.product_variant_id) === String(variant.id));
      if (extra) update(extra.key, { qty_received: int(extra.qty_received) + 1 });
      else addExtra(variant.id, 1);
      setScanError(
        lines.length
          ? `${c} sudah melebihi jumlah yang dikirim; kelebihannya dicatat sebagai barang di luar pesanan.`
          : `${c} tidak ada di pesanan ${order?.number}; dicatat sebagai barang di luar pesanan.`,
      );
      return;
    }
    const variant = options.variants.find((v) => matches(v, c));
    if (!variant) {
      reportScanMiss(c, "return");
      setScanError(`SKU / barcode ${c} tidak ditemukan.`);
      return;
    }
    const existing = manualRows.find((row) => String(row.product_variant_id) === String(variant.id));
    if (existing) return update(existing.key, { qty_received: int(existing.qty_received) + 1 });
    const fixed = binFor(warehouse, variant.id);
    const empty = manualRows.find((row) => !row.product_variant_id);
    if (empty) return update(empty.key, { product_variant_id: String(variant.id), qty_received: empty.qty_received || 1, ...(fixed ? { warehouse_location_id: fixed } : {}) });
    setManualRows((list) => [...list, inherit(list[list.length - 1], { product_variant_id: String(variant.id), qty_received: 1, ...(fixed ? { warehouse_location_id: fixed } : {}) })]);
  };

  const pick = (o: ReturnOrder) => {
    setOrder(o);
    setChoices([]);
    setOrderRows(buildOrderRows(o));
    setExtraRows([]);
    setWarehouse(String(o.warehouse_id));
  };

  const lookup = async () => {
    const c = code.trim();
    if (!c || looking) return;
    setLooking(true);
    setLookupError("");
    setChoices([]);
    try {
      const params = new URLSearchParams({ code: c, except: r.id ? String(r.id) : "" });
      const result = await clientApi<ReturnLookup>(`/api/sales/returns/lookup?${params}`);
      if (result.matched_tracking && !tracking) setTracking(c);
      if (result.orders.length === 1) pick(result.orders[0]);
      else setChoices(result.orders);
      setCode("");
    } catch (e) {
      setLookupError(e instanceof ClientApiError ? e.message : "Gagal mencari pesanan. Coba lagi.");
    } finally {
      setLooking(false);
    }
  };

  const removeRow = (row: Row) => {
    if (source === "manual") setManualRows((list) => list.filter((x) => x.key !== row.key));
    else setExtraRows((list) => list.filter((x) => x.key !== row.key));
  };

  return (
    <ResourceForm
      action={inspection ? `/api/sales/returns/${r.id}/inspect` : edit ? `/api/sales/returns/${r.id}` : "/api/sales/returns"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan"
      title={inspection ? "Simpan inspeksi" : "Simpan retur"}
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <InformationCircleIcon className="size-4" />{" "}
            {inspection
              ? unbalanced
                ? `${unbalanced} baris jumlah kondisinya belum sama dengan jumlah datang.`
                : "Stok berubah saat finalisasi."
              : "Tahap 1 dari 3: catat yang datang, kondisi diisi saat inspeksi."}
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            {inspection ? (
              <>
                <button type="submit" name="action" value="inspect" className={data.can.finalize ? "btn-secondary" : "btn-primary"} disabled={busy} data-testid="submit-inspect">
                  <ClipboardDocumentCheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan Inspeksi"}
                </button>
                {data.can.finalize && (
                  <ConfirmSubmit
                    name="action"
                    value="finalize"
                    disabled={busy}
                    testId="submit-finalize"
                    confirm={{
                      title: "Simpan & finalisasi retur?",
                      message: `Barang layak jual (${totals.good} pcs) masuk stok, kemasan rusak (${totals.packaging} pcs) dan rusak (${totals.damaged} pcs) masuk Stok Rusak. Dokumen terkunci setelah finalisasi.`,
                      confirmText: "Simpan & Finalisasi",
                      variant: "primary",
                    }}
                  >
                    <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan & Finalisasi"}
                  </ConfirmSubmit>
                )}
              </>
            ) : (
              <button type="submit" name="action" value="draft" className="btn-primary" disabled={busy} data-testid="submit-arrival">
                <DocumentIcon className="size-5" /> {busy ? "Menyimpan..." : edit ? "Simpan" : "Simpan Barang Datang"}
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
            <input type="hidden" name="source" value={source} />
            <input type="hidden" name="stage" value={stage} />
            <div className="card">
              <div className="border-b border-slate-100 px-5 py-3">
                <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                  <DocumentTextIcon className="size-5 text-slate-400" /> Informasi Retur
                </h2>
                <p className="mt-0.5 text-sm text-slate-500">
                  {r.number ? (
                    <>
                      Nomor <span className="font-mono font-medium text-slate-700">{r.number}</span>
                    </>
                  ) : (
                    `Nomor dibuat otomatis saat disimpan, cth. ${options.number_example}.`
                  )}
                </p>
              </div>

              <div className="flex flex-col gap-5 p-5">
                {inspection && (
                  <p className="flex items-start gap-2 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-800" data-testid="inspection-banner">
                    <ClipboardDocumentCheckIcon className="mt-0.5 size-4 shrink-0" />
                    <span>
                      Tahap 2 dari 3: inspeksi. Isi kondisi tiap barang yang datang (layak jual, kemasan rusak, rusak) dan alasannya. Untuk menambah / mengurangi barang yang datang, kembali ke tahap
                      Barang Datang lewat tombol Edit di detail.
                    </span>
                  </p>
                )}
                <div className={clsx(inspection && "hidden")}>
                  <p className="form-label">
                    Sumber{" "}
                    <span className="whitespace-nowrap">
                      Retur{" "}
                      <Hint text="Dari pesanan: paket kembali dari pesanan yang tercatat di Optima, jumlahnya dibatasi yang dikirim. Tanpa pesanan: barang kembali dari reseller / toko offline yang tidak punya pesanan di sini." />
                    </span>
                  </p>
                  <div className="inline-flex rounded-lg border border-slate-200 p-0.5">
                    {(["order", "manual"] as const).map((value) => (
                      <button
                        key={value}
                        type="button"
                        className={clsx(
                          "flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium",
                          source === value ? "bg-slate-900 text-white shadow-sm" : "text-slate-600 hover:text-slate-900",
                        )}
                        onClick={() => setSource(value)}
                        data-testid={`source-${value}`}
                      >
                        {value === "order" ? <ShoppingCartIcon className="size-4" /> : <UserIcon className="size-4" />} {value === "order" ? "Dari pesanan" : "Tanpa pesanan"}
                      </button>
                    ))}
                  </div>
                  {source === "manual" && <p className="mt-1 text-xs text-slate-500">Untuk paket yang tidak punya pesanan di Optima, cth. dari reseller atau toko offline.</p>}
                </div>

                {source === "order" && (
                  <div>
                    <input type="hidden" name="sales_order_id" value={order ? order.id : ""} />
                    {!order ? (
                      <div>
                        <label className="form-label" htmlFor="order-scan">
                          Scan Resi / No. SO / No. Pesanan <span className="text-rose-500">*</span>{" "}
                          <Hint text="Scan resi pengiriman asal, nomor SO Optima, atau nomor pesanan marketplace untuk mengambil daftar barang pesanan tersebut." />
                        </label>
                        <div className="flex max-w-xl gap-2">
                          <div className="relative flex-1">
                            <QrCodeIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                            <input
                              id="order-scan"
                              type="text"
                              className="form-input pl-8"
                              placeholder="cth. JX1234567890 atau SO2610-001"
                              value={code}
                              autoFocus
                              onChange={(e) => setCode(e.target.value)}
                              onKeyDown={(e) => {
                                if (e.key === "Enter") {
                                  e.preventDefault();
                                  lookup();
                                }
                              }}
                            />
                          </div>
                          <button type="button" className="btn-secondary" onClick={lookup} disabled={looking} data-testid="lookup">
                            <MagnifyingGlassIcon className="size-5" /> {looking ? "Mencari..." : "Cari"}
                          </button>
                        </div>
                        {lookupError || err("sales_order_id") ? (
                          <p className="mt-1 flex items-center gap-1 text-xs text-rose-600" data-testid="lookup-error">
                            <ExclamationTriangleIcon className="size-4 shrink-0" /> {lookupError || err("sales_order_id")}
                          </p>
                        ) : (
                          <p className="mt-1 text-xs text-slate-400">Kalau resi retur berbeda dari resi kirim, cari lewat no. SO atau no. pesanan channel.</p>
                        )}
                        {choices.length > 0 && (
                          <div className="mt-3 max-w-xl space-y-2">
                            <p className="text-sm text-slate-600">Ditemukan beberapa pesanan, pilih salah satu:</p>
                            {choices.map((choice) => (
                              <button
                                key={choice.id}
                                type="button"
                                className="flex w-full items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-left text-sm hover:border-brand-500"
                                onClick={() => pick(choice)}
                              >
                                <span>
                                  <span className="font-mono font-medium">{choice.number}</span> · {choice.customer_name}
                                </span>
                                <span className="text-xs text-slate-500">{[choice.channel_name, choice.external_number].filter(Boolean).join(" #")}</span>
                              </button>
                            ))}
                          </div>
                        )}
                      </div>
                    ) : (
                      <div className="rounded-lg border border-emerald-200 bg-emerald-50/60 p-4" data-testid="order-card">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                          <div className="flex items-start gap-3">
                            <CheckCircleIcon className="mt-0.5 size-5 shrink-0 text-emerald-600" />
                            <div>
                              <p className="text-sm font-semibold text-slate-900">
                                <AppLink href={order.url} className="font-mono hover:text-brand-600">
                                  {order.number}
                                </AppLink>{" "}
                                · {order.customer_name}
                              </p>
                              <p className="mt-0.5 text-xs text-slate-600">
                                {order.channel_name && <span>{order.channel_name + (order.external_number ? ` #${order.external_number}` : "")}</span>}
                                {order.tracking_number && (
                                  <span>
                                    {" "}
                                    · Resi kirim <span className="font-mono">{order.tracking_number}</span>
                                  </span>
                                )}
                                {order.shipped_at && <span> · Dikirim {order.shipped_at}</span>}
                              </p>
                              {order.returns.length > 0 && (
                                <p className="mt-1 text-xs text-amber-700">
                                  Pesanan ini sudah punya retur <span className="font-mono">{order.returns.join(", ")}</span>. Jumlah yang sudah diretur tidak bisa diretur lagi.
                                </p>
                              )}
                            </div>
                          </div>
                          {!inspection && (
                            <button
                              type="button"
                              className="btn-secondary"
                              onClick={() => {
                                setOrder(null);
                                setOrderRows([]);
                                setExtraRows([]);
                              }}
                            >
                              <ArrowPathIcon className="size-5" /> Ganti Pesanan
                            </button>
                          )}
                        </div>
                      </div>
                    )}
                  </div>
                )}

                {source === "manual" && inspection && (
                  <p className="text-sm text-slate-600">
                    Pengirim <span className="font-medium text-slate-900">{r.sender_name}</span>
                    {r.sender_phone && <span> · {r.sender_phone}</span>}
                    {r.channel_name && <span> · {r.channel_name}</span>}
                    {r.external_number && <span> · No. {r.external_number}</span>}
                  </p>
                )}
                {source === "manual" && !inspection && (
                  <div className="grid gap-x-6 gap-y-4 sm:grid-cols-3">
                    <Input name="sender_name" label="Nama Pengirim" defaultValue={r.sender_name} placeholder="cth. Reseller Budi" required />
                    <Input name="sender_phone" label="Telepon" defaultValue={r.sender_phone} placeholder="cth. 0812..." />
                    <Input
                      name="channel_name"
                      label="Channel / Sumber"
                      tip="Asal barang retur, misalnya Toko Offline atau Reseller. Untuk filter dan laporan."
                      defaultValue={r.channel_name}
                      placeholder="cth. Toko Offline"
                    />
                    <Input name="external_number" label="No. Nota / Referensi" defaultValue={r.external_number} placeholder="opsional" />
                  </div>
                )}

                <div className="grid gap-x-6 gap-y-4 sm:grid-cols-3">
                  <Input name="return_date" type="date" label="Tanggal Retur" defaultValue={r.return_date} required inputProps={{ max: options.today }} />
                  <Select
                    name="warehouse_id"
                    label="Gudang Penerima"
                    tip="Gudang yang menerima paket retur. Barang layak jual masuk ke stok gudang ini."
                    required
                    selectProps={{ value: warehouse, onChange: (e) => changeWarehouse(e.target.value) }}
                  >
                    <option value="">Pilih gudang</option>
                    {options.warehouses.map((w) => (
                      <option key={w.id} value={w.id}>
                        {w.label}
                      </option>
                    ))}
                  </Select>
                  <Input
                    name="tracking_number"
                    label="No. Resi Retur"
                    tip="Nomor resi paket retur dari pembeli ke gudang (bukan resi pengiriman awal)."
                    placeholder={source === "order" ? "kosong = resi kirim pesanan" : "opsional"}
                    inputProps={{ value: tracking, onChange: (e) => setTracking(e.target.value), maxLength: 100 }}
                  />
                  <Textarea name="notes" label="Catatan" defaultValue={r.notes} rows={2} className="sm:col-span-3" />
                </div>
              </div>
            </div>

            {(source === "manual" || order) && (
              <div className="card">
                <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                      <CubeIcon className="size-5 text-slate-400" /> {inspection ? "Inspeksi Barang Retur" : "Barang yang Datang"}
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-500">
                      {inspection
                        ? "Isi kondisi tiap barang sampai jumlahnya sama dengan yang datang. Scan SKU / barcode menambah 1 layak jual."
                        : source === "order"
                          ? "Isi jumlah yang ada di paket per barang. Scan SKU / barcode menambah 1. Barang yang dikosongkan tidak ikut retur."
                          : "Scan SKU / barcode satu per satu: barang baru menambah baris, barang yang sama menambah jumlah."}
                    </p>
                  </div>
                  <ScanBox onScan={onScan} error={scanError} className="sm:w-72" />
                </div>

                <ItemsError message={err("items") ?? err("return")} />
                {!warehouse && inspection && (
                  <p className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">Pilih gudang penerima dulu agar daftar lokasi bin muncul. Lokasi bin boleh dikosongkan.</p>
                )}

                <div className="overflow-x-auto p-5 pt-4">
                  <table className="min-w-full text-sm">
                    <thead className="text-left text-[13px] text-slate-500">
                      <tr>
                        <th className="py-2 pr-2 font-normal">Barang *</th>
                        {source === "order" && (
                          <th className="px-2 py-2 text-right font-normal">
                            <span className="whitespace-nowrap">
                              Dikirim <Hint text="Jumlah yang dulu dikirim di pesanan asal, dikurangi yang sudah pernah diretur." />
                            </span>
                          </th>
                        )}
                        <th className="px-2 py-2 text-right font-normal">
                          <span className="whitespace-nowrap">
                            Datang <Hint text="Jumlah barang yang ada di paket retur, dihitung saat barang datang (tahap 1)." />
                          </span>
                        </th>
                        {inspection && (
                          <>
                            <th className="px-2 py-2 text-right font-normal whitespace-nowrap">
                              Layak{" "}
                              <span className="whitespace-nowrap">
                                Jual <Hint text="Barang dalam kondisi baik yang masuk lagi ke stok jual di lokasi bin." />
                              </span>
                            </th>
                            <th className="px-2 py-2 text-right font-normal whitespace-nowrap">
                              Kemasan{" "}
                              <span className="whitespace-nowrap">
                                Rusak <Hint text="Barang baik tapi kemasannya rusak. Masuk ke Stok Rusak gudang agar bisa dikemas ulang / diputuskan terpisah." />
                              </span>
                            </th>
                            <th className="px-2 py-2 text-right font-normal">
                              <span className="whitespace-nowrap">
                                Rusak <Hint text="Barang rusak / cacat. Masuk ke Stok Rusak gudang dan tidak ikut dijual." />
                              </span>
                            </th>
                            <th className="px-2 py-2 text-right font-normal">
                              <span className="whitespace-nowrap">
                                Hilang <Hint text="Barang yang seharusnya ikut kembali tapi tidak ada di paket. Dicatat di laporan Barang Hilang." />
                              </span>
                            </th>
                            <th className="px-2 py-2 font-normal">
                              Lokasi{" "}
                              <span className="whitespace-nowrap">
                                Bin{" "}
                                <Hint text="Bin tempat barang layak jual ditaruh. Otomatis terisi bin utama lokasi tetap SKU (Inventori > SKU per Gudang); kosong = masuk sebagai stok Tanpa bin." />
                              </span>
                            </th>
                            <th className="px-2 py-2 font-normal">
                              Alasan{" "}
                              <span className="whitespace-nowrap">
                                * <Hint text="Alasan pembeli mengembalikan barang. Dipakai untuk analisis retur." />
                              </span>
                            </th>
                          </>
                        )}
                        <th className="px-2 py-2 font-normal">
                          <span className="whitespace-nowrap">
                            Foto <Hint text="Foto kondisi barang sebagai bukti, misalnya untuk klaim ke marketplace atau supplier." />
                          </span>
                        </th>
                        <th className="px-2 py-2 font-normal">Keterangan</th>
                        <th className="py-2 pl-2" />
                      </tr>
                    </thead>
                    <tbody>
                      {rows.map((item, index) => {
                        const showLocation = int(item.qty_good) > 0 || !item.line;
                        const photo = item.preview || item.photo_url;
                        const balanced = checkedOf(item) === int(item.qty_received);
                        return (
                          <tr key={item.key} className={clsx("align-top", source === "order" && !inspection && !qtyOf(item) && "opacity-60")} data-testid="item-row">
                            <td className="py-1.5 pr-2">
                              {item.line ? (
                                <div className="min-w-56 pt-1">
                                  <input type="hidden" name={`items[${index}][sales_order_item_id]`} value={item.sales_order_item_id} />
                                  {inspection && <input type="hidden" name={`items[${index}][product_variant_id]`} value={item.product_variant_id} />}
                                  <p className="font-mono font-medium text-slate-900">{item.line.sku}</p>
                                  <p className="text-xs text-slate-500">{item.line.label.split(" · ").slice(1).join(" · ")}</p>
                                  {item.line.bundle && <p className="text-xs text-violet-600">Isi paket {item.line.bundle}</p>}
                                </div>
                              ) : inspection ? (
                                <div className="min-w-56 pt-1">
                                  <input type="hidden" name={`items[${index}][product_variant_id]`} value={item.product_variant_id} />
                                  {source === "order" && (
                                    <p className="mb-1 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-700">
                                      <ExclamationTriangleIcon className="size-3.5" /> Di luar pesanan
                                    </p>
                                  )}
                                  <p className="font-medium text-slate-900">{variantLabel(item.product_variant_id)}</p>
                                </div>
                              ) : (
                                <div>
                                  {source === "order" && (
                                    <p className="mb-1 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-700">
                                      <ExclamationTriangleIcon className="size-3.5" /> Di luar pesanan
                                    </p>
                                  )}
                                  <LocalSelect
                                    name={`items[${index}][product_variant_id]`}
                                    value={item.product_variant_id}
                                    options={variantOptions}
                                    placeholder="Cari SKU / nama barang"
                                    className="min-w-64"
                                    invalid={!!err(`items.${index}.product_variant_id`)}
                                    aria-label="Barang"
                                    onChange={(value) => pickVariant(item, value)}
                                  />
                                  <RowError message={err(`items.${index}.product_variant_id`)} />
                                </div>
                              )}
                            </td>
                            {source === "order" && (
                              <td className="px-2 py-1.5 text-right">
                                <span className="inline-block pt-1.5 tabular-nums text-slate-600">{item.line ? item.line.shipped : "—"}</span>
                              </td>
                            )}
                            <td className="px-2 py-1.5">
                              {inspection ? (
                                <>
                                  <input type="hidden" name={`items[${index}][qty_received]`} value={item.qty_received} />
                                  <span className={clsx("inline-block w-16 pt-1.5 text-right font-medium tabular-nums", balanced ? "text-slate-900" : "text-amber-600")} data-testid="qty-received">
                                    {int(item.qty_received)}
                                  </span>
                                  {!balanced && (
                                    <p className="mt-0.5 text-[11px] whitespace-nowrap text-amber-600">
                                      kondisi {checkedOf(item)} / {int(item.qty_received)}
                                    </p>
                                  )}
                                </>
                              ) : (
                                <>
                                  <input
                                    type="number"
                                    min={0}
                                    step={1}
                                    className={clsx("form-input w-16 text-right", err(`items.${index}.qty_received`) && "form-input-error")}
                                    name={`items[${index}][qty_received]`}
                                    value={item.qty_received}
                                    placeholder="0"
                                    aria-label="Datang"
                                    onChange={(e) => update(item.key, { qty_received: e.target.value })}
                                  />
                                  <RowError message={err(`items.${index}.qty_received`)} />
                                </>
                              )}
                            </td>
                            {inspection &&
                              (["qty_good", "qty_packaging_damaged", "qty_damaged", "qty_missing"] as const).map((field) => {
                                const disabled = field === "qty_missing" && !item.line && source === "order";
                                const label = { qty_good: "Layak jual", qty_packaging_damaged: "Kemasan rusak", qty_damaged: "Rusak", qty_missing: "Hilang" }[field];
                                return (
                                  <td key={field} className="px-2 py-1.5">
                                    <input
                                      type="number"
                                      min={0}
                                      step={1}
                                      className={clsx("form-input w-16 text-right", err(`items.${index}.${field}`) && "form-input-error")}
                                      name={`items[${index}][${field}]`}
                                      value={item[field]}
                                      placeholder="0"
                                      disabled={disabled}
                                      title={disabled ? "Barang di luar pesanan tidak bisa hilang" : undefined}
                                      aria-label={label}
                                      onChange={(e) => update(item.key, { [field]: e.target.value })}
                                    />
                                    <RowError message={err(`items.${index}.${field}`)} />
                                  </td>
                                );
                              })}
                            {inspection && (
                              <td className="px-2 py-1.5">
                                {showLocation ? (
                                  <SelectInput
                                    className={clsx("form-input min-w-32", err(`items.${index}.warehouse_location_id`) && "form-input-error")}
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
                                ) : (
                                  <span className="inline-block pt-1.5 text-xs text-slate-400">—</span>
                                )}
                                <RowError message={err(`items.${index}.warehouse_location_id`)} />
                              </td>
                            )}
                            {inspection && (
                              <td className="px-2 py-1.5">
                                <SelectInput
                                  className={clsx("form-input w-44", err(`items.${index}.reason`) && "form-input-error")}
                                  name={`items[${index}][reason]`}
                                  value={item.reason}
                                  aria-label="Alasan"
                                  onChange={(e) => update(item.key, { reason: e.target.value })}
                                >
                                  <option value="">Pilih alasan</option>
                                  {options.reasons.map((o) => (
                                    <option key={o.value} value={o.value}>
                                      {o.label}
                                    </option>
                                  ))}
                                </SelectInput>
                                <RowError message={err(`items.${index}.reason`)} />
                              </td>
                            )}
                            <td className="px-2 py-1.5">
                              <input type="hidden" name={`items[${index}][photo_path]`} value={item.photo_path} />
                              {!inspection && <input type="hidden" name={`items[${index}][reason]`} value={item.reason} />}
                              {!inspection && <input type="hidden" name={`items[${index}][warehouse_location_id]`} value={item.warehouse_location_id} />}
                              <div className="flex items-center gap-2">
                                {photo && (
                                  <a href={photo} target="_blank" rel="noreferrer" className="block size-9 shrink-0 overflow-hidden rounded-md border border-slate-200">
                                    {/* eslint-disable-next-line @next/next/no-img-element */}
                                    <img src={photo} alt="" className="size-full object-cover" />
                                  </a>
                                )}
                                <label className="btn-icon cursor-pointer" title={photo ? "Ganti foto" : "Ambil / pilih foto"}>
                                  <CameraIcon className="size-5" />
                                  <input
                                    key={item.fileKey}
                                    type="file"
                                    className="sr-only"
                                    accept="image/jpeg,image/png,image/webp"
                                    capture="environment"
                                    name={`items[${index}][photo]`}
                                    data-testid="photo-input"
                                    onChange={(e) => {
                                      const file = e.target.files?.[0];
                                      update(item.key, { preview: file ? URL.createObjectURL(file) : "" });
                                    }}
                                  />
                                </label>
                                {photo && (
                                  <button
                                    type="button"
                                    className="btn-icon hover:text-rose-600"
                                    title="Hapus foto"
                                    onClick={() => update(item.key, { photo_path: "", photo_url: "", preview: "", fileKey: item.fileKey + 1 })}
                                  >
                                    <XMarkIcon className="size-4" />
                                  </button>
                                )}
                              </div>
                              <RowError message={err(`items.${index}.photo`)} />
                            </td>
                            <td className="px-2 py-1.5">
                              <input
                                type="text"
                                className="form-input min-w-32"
                                maxLength={255}
                                name={`items[${index}][notes]`}
                                value={item.notes}
                                placeholder="cth. segel terbuka"
                                aria-label="Keterangan"
                                onChange={(e) => update(item.key, { notes: e.target.value })}
                              />
                            </td>
                            <td className="py-1.5 pl-2">
                              {!inspection && (source === "manual" ? manualRows.length > 1 : !item.line) && (
                                <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus baris" onClick={() => removeRow(item)}>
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
                        <td className="py-2 pr-2 text-right" colSpan={source === "order" ? 2 : 1}>
                          Total
                        </td>
                        <td className="px-2 py-2 text-right font-medium tabular-nums text-slate-900" data-testid="total-received">
                          {totals.received}
                        </td>
                        {inspection && (
                          <>
                            <td className="px-2 py-2 text-right font-medium tabular-nums text-emerald-700" data-testid="total-good">
                              {totals.good}
                            </td>
                            <td className="px-2 py-2 text-right font-medium tabular-nums text-orange-600">{totals.packaging}</td>
                            <td className="px-2 py-2 text-right font-medium tabular-nums text-rose-600">{totals.damaged}</td>
                            <td className="px-2 py-2 text-right font-medium tabular-nums text-amber-600">{totals.missing}</td>
                            <td colSpan={2} />
                          </>
                        )}
                        <td colSpan={3} />
                      </tr>
                    </tfoot>
                  </table>
                  {inspection ? null : source === "manual" ? (
                    <button type="button" className="btn-secondary mt-3" onClick={() => setManualRows((list) => [...list, inherit(list[list.length - 1])])}>
                      <PlusIcon className="size-5" /> Tambah Baris
                    </button>
                  ) : (
                    <div className="mt-3 flex flex-wrap items-center gap-3">
                      <button type="button" className="btn-secondary" onClick={() => addExtra()} data-testid="add-extra">
                        <PlusIcon className="size-5" /> Tambah Barang di Luar Pesanan
                      </button>
                      <p className="text-xs text-slate-500">
                        Untuk kelebihan kiriman atau barang lain yang ikut di paket retur. Scan barang yang tidak ada di pesanan juga otomatis masuk ke sini. Tidak mengurangi sisa retur pesanan, tetap
                        masuk stok saat difinalisasi.
                      </p>
                    </div>
                  )}
                  {inspection ? (
                    <p className="mt-3 text-xs text-slate-500">
                      Hanya jumlah <span className="font-medium">Layak Jual</span> yang masuk lagi ke stok. <span className="font-medium">Kemasan Rusak</span> dan{" "}
                      <span className="font-medium">Rusak</span> masuk ke Stok Rusak gudang (tidak ikut dijual), lalu bisa dikemas ulang, diretur, dimusnahkan, diperbaiki atau dirakit.{" "}
                      <span className="font-medium">Hilang</span> untuk barang yang seharusnya ikut kembali tapi tidak ada di paket (bahan klaim ke Shopee / kurir); alasannya otomatis &quot;Tidak ada
                      di paket&quot;. Tanpa lokasi bin, barang masuk sebagai stok &quot;Tanpa bin&quot;.
                    </p>
                  ) : (
                    <p className="mt-3 text-xs text-slate-500">
                      Tahap ini hanya menghitung barang yang ada di paket, lalu paket ditaruh di meja retur. Kondisi (layak jual / kemasan rusak / rusak / hilang), bin dan alasan diisi di tahap{" "}
                      <span className="font-medium">Inspeksi</span>. Stok baru berubah saat <span className="font-medium">Finalisasi</span>.
                    </p>
                  )}
                </div>
              </div>
            )}
          </div>
        );
      }}
    </ResourceForm>
  );
}
