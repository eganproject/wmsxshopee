"use client";

import { useMemo, useRef, useState } from "react";
import clsx from "clsx";
import { ArchiveBoxXMarkIcon, CheckIcon, CubeIcon, DocumentIcon, DocumentTextIcon, LockClosedIcon, PlusIcon, SparklesIcon, TrashIcon } from "@heroicons/react/24/outline";
import type { DamagedDocumentForm, DamagedItemInput } from "@/lib/types";
import { num } from "@/lib/format";
import { AppLink } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { ResourceForm, Input, Select, Textarea } from "@/components/forms/resource-form";
import { ConfirmSubmit, findVariant, ItemsError, reportScanMiss, RowError, ScanBox } from "../doc-shared";
import { SelectInput } from "@/components/ui/select-input";

type Row = DamagedItemInput & { key: number };

const blank = (role: Row["role"], source: Row["source"]): DamagedItemInput => ({ role, source, product_variant_id: "", from_location_id: "", to_location_id: "", qty: "", notes: "" });

/** Form dokumen barang rusak; kolom tabel mengikuti jenis dokumen (padanan damaged/documents/create.blade.php). */
export function DamagedDocumentFormView({ data }: { data: DamagedDocumentForm }) {
  const { record: r, options, type } = data;
  const edit = r.id !== null;
  const assembly = type === "assembly";
  const inputSource: Row["source"] = type === "intake" ? "good" : "damaged";
  const [warehouse, setWarehouse] = useState(r.warehouse_id ? String(r.warehouse_id) : "");
  const [supplier, setSupplier] = useState(r.supplier_id ? String(r.supplier_id) : "");
  const [items, setItems] = useState<Row[]>(() => {
    const initial = r.items.length ? r.items : [{ ...blank("input", inputSource), product_variant_id: r.prefill_variant ?? "" }, ...(assembly ? [blank("output", "good")] : [])];
    return initial.map((it, i) => ({ ...it, key: i }));
  });
  const keyRef = useRef(items.length);
  const takeKey = () => keyRef.current++;
  const [scanError, setScanError] = useState("");

  const damagedMap: Record<string, number> = useMemo(() => (Array.isArray(options.damaged) ? {} : (options.damaged[warehouse] ?? {})), [options.damaged, warehouse]);
  const allVariants = useMemo(() => options.variants.map((v) => ({ value: String(v.id), text: v.label, search: `${v.sku} ${v.barcode ?? ""}` })), [options.variants]);
  const damagedVariants = useMemo(
    () =>
      options.variants
        .filter((v) => (damagedMap[String(v.id)] ?? 0) > 0)
        .map((v) => ({ value: String(v.id), text: `${v.label} · rusak ${num(damagedMap[String(v.id)])}`, search: `${v.sku} ${v.barcode ?? ""}` })),
    [options.variants, damagedMap],
  );
  const locations = useMemo(() => options.locations.filter((l) => String(l.warehouse_id) === warehouse), [options.locations, warehouse]);
  /** Sisa bahan hanya boleh SKU yang dibongkar dari stok rusak di dokumen ini. */
  const leftoverVariants = useMemo(() => {
    const ids = new Set(items.filter((row) => row.role === "input" && row.source === "damaged" && row.product_variant_id).map((row) => row.product_variant_id));
    return allVariants.filter((v) => ids.has(v.value));
  }, [items, allVariants]);

  const update = (key: number, patch: Partial<DamagedItemInput>) => setItems((rows) => rows.map((row) => (row.key === key ? { ...row, ...patch } : row)));
  const remove = (key: number) => setItems((rows) => rows.filter((row) => row.key !== key));
  const add = (role: Row["role"]) => setItems((rows) => [...rows, { ...blank(role, role === "output" ? "good" : role === "leftover" ? "damaged" : inputSource), key: takeKey() }]);

  const onScan = (code: string) => {
    const variant = findVariant(options.variants, code);
    if (!variant) {
      reportScanMiss(code, `damaged-${type}`);
      setScanError(`SKU / barcode ${code} tidak ditemukan.`);
      return;
    }
    setScanError("");
    setItems((rows) => {
      const empty = rows.find((row) => row.role === "input" && !row.product_variant_id);
      if (empty) return rows.map((row) => (row === empty ? { ...row, product_variant_id: String(variant.id) } : row));
      const outputAt = rows.findIndex((row) => row.role === "output");
      const added: Row = { ...blank("input", inputSource), product_variant_id: String(variant.id), key: takeKey() };
      return outputAt < 0 ? [...rows, added] : [...rows.slice(0, outputAt), added, ...rows.slice(outputAt)];
    });
  };

  const usesDamaged = (row: Row) => row.role === "input" && row.source === "damaged";
  const showFrom = (row: Row) => row.role === "input" && row.source === "good";
  const inputRows = items.filter((row) => row.role === "input");
  const outputRows = items.filter((row) => row.role === "output");
  const leftoverRows = items.filter((row) => row.role === "leftover");

  /** Kolom ditentukan per tabel (bukan per baris) supaya sel tetap sejajar saat sumber baris berbeda. */
  const inputCols = { damaged: inputRows.some(usesDamaged), from: inputRows.some(showFrom), to: type === "repair" };
  const outputCols = { damaged: false, from: false, to: true };

  const renderLeftoverRow = (err: (key: string) => string | undefined, item: Row) => {
    const index = items.indexOf(item);
    const field = (name: string) => `items[${index}][${name}]`;
    const e = (name: string) => err(`items.${index}.${name}`);

    return (
      <tr key={item.key} className="align-top" data-testid="leftover-row">
        <input type="hidden" name={field("role")} value="leftover" />
        <td className="py-1.5 pr-2">
          <LocalSelect
            name={field("product_variant_id")}
            value={item.product_variant_id}
            options={leftoverVariants}
            placeholder={leftoverVariants.length ? "Pilih SKU bahan rusak" : "Isi bahan dari stok rusak dulu"}
            className="min-w-64"
            invalid={!!e("product_variant_id")}
            aria-label="Varian sisa"
            onChange={(value) => update(item.key, { product_variant_id: value })}
          />
          <RowError message={e("product_variant_id")} />
        </td>
        <td className="px-2 py-1.5">
          <SelectInput
            className={clsx("form-input w-52", e("source") && "form-input-error")}
            name={field("source")}
            value={item.source}
            aria-label="Perlakuan sisa"
            onChange={(ev) => update(item.key, { source: ev.target.value as Row["source"] })}
          >
            <option value="damaged">Kembali ke stok rusak</option>
            <option value="scrap">Dibuang</option>
          </SelectInput>
          <RowError message={e("source")} />
        </td>
        <td className="px-2 py-1.5">
          <input
            type="number"
            min={1}
            step={1}
            className={clsx("form-input w-24", e("qty") && "form-input-error")}
            name={field("qty")}
            value={item.qty}
            aria-label="Jumlah sisa"
            onChange={(ev) => update(item.key, { qty: ev.target.value })}
          />
          <RowError message={e("qty")} />
        </td>
        <td className="px-2 py-1.5">
          <input
            type="text"
            className="form-input min-w-40"
            maxLength={255}
            name={field("notes")}
            value={item.notes}
            placeholder="cth. kancing, resleting"
            aria-label="Keterangan sisa"
            onChange={(ev) => update(item.key, { notes: ev.target.value })}
          />
        </td>
        <td className="py-1.5 pl-2">
          <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus baris" onClick={() => remove(item.key)}>
            <TrashIcon className="size-5" />
          </button>
        </td>
      </tr>
    );
  };

  const renderRow = (err: (key: string) => string | undefined, item: Row) => {
    const cols = item.role === "output" ? outputCols : inputCols;
    const index = items.indexOf(item);
    const field = (name: string) => `items[${index}][${name}]`;
    const e = (name: string) => err(`items.${index}.${name}`);
    const damaged = usesDamaged(item);
    const available = damaged && item.product_variant_id ? (damagedMap[item.product_variant_id] ?? 0) : null;
    const qty = parseInt(String(item.qty), 10);
    const short = available !== null && !Number.isNaN(qty) && qty > available;

    return (
      <tr key={item.key} className="align-top" data-testid={`${item.role}-row`}>
        {assembly && <input type="hidden" name={field("role")} value={item.role} />}
        {assembly && item.role === "input" && (
          <td className="py-1.5 pr-2">
            <SelectInput
              className="form-input w-32"
              name={field("source")}
              value={item.source}
              aria-label="Sumber"
              onChange={(ev) => update(item.key, { source: ev.target.value as Row["source"], product_variant_id: "", from_location_id: "" })}
            >
              <option value="damaged">Stok rusak</option>
              <option value="good">Stok baik</option>
            </SelectInput>
          </td>
        )}
        <td className="py-1.5 pr-2">
          <LocalSelect
            name={field("product_variant_id")}
            value={item.product_variant_id}
            options={damaged ? damagedVariants : allVariants}
            placeholder={damaged ? (warehouse ? (damagedVariants.length ? "Pilih barang rusak" : "Tidak ada stok rusak di gudang ini") : "Pilih gudang dulu") : "Cari SKU / nama varian"}
            className="min-w-64"
            invalid={!!e("product_variant_id")}
            aria-label="Varian"
            onChange={(value) => update(item.key, { product_variant_id: value })}
          />
          <RowError message={e("product_variant_id")} />
        </td>
        {cols.damaged && (
          <td className="px-2 py-1.5 pt-3.5 text-right tabular-nums text-slate-600" data-testid={damaged ? "damaged-qty" : undefined}>
            {available === null ? "—" : num(available)}
          </td>
        )}
        {cols.from && (
          <td className="px-2 py-1.5">
            {showFrom(item) && (
              <>
                <SelectInput
                  className={clsx("form-input min-w-40", e("from_location_id") && "form-input-error")}
                  name={field("from_location_id")}
                  value={item.from_location_id}
                  aria-label="Dari lokasi"
                  onChange={(ev) => update(item.key, { from_location_id: ev.target.value })}
                >
                  <option value="">Tanpa bin</option>
                  {locations.map((l) => (
                    <option key={l.id} value={l.id}>
                      {l.active === false ? `${l.code} (nonaktif)` : l.code}
                    </option>
                  ))}
                </SelectInput>
                <RowError message={e("from_location_id")} />
              </>
            )}
          </td>
        )}
        {cols.to && (
          <td className="px-2 py-1.5">
            <SelectInput
              className={clsx("form-input min-w-40", e("to_location_id") && "form-input-error")}
              name={field("to_location_id")}
              value={item.to_location_id}
              aria-label="Ke lokasi"
              onChange={(ev) => update(item.key, { to_location_id: ev.target.value })}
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
            <RowError message={e("to_location_id")} />
          </td>
        )}
        <td className="px-2 py-1.5">
          <input
            type="number"
            min={1}
            step={1}
            className={clsx("form-input w-24", (e("qty") || short) && "form-input-error")}
            name={field("qty")}
            value={item.qty}
            aria-label="Jumlah"
            onChange={(ev) => update(item.key, { qty: ev.target.value })}
          />
          <RowError message={e("qty") ?? (short ? "Melebihi stok rusak" : undefined)} />
        </td>
        <td className="px-2 py-1.5">
          <input
            type="text"
            className="form-input min-w-40"
            maxLength={255}
            name={field("notes")}
            value={item.notes}
            aria-label="Keterangan"
            onChange={(ev) => update(item.key, { notes: ev.target.value })}
          />
        </td>
        <td className="py-1.5 pl-2">
          {(item.role === "output" ? outputRows : inputRows).length > 1 && (
            <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus baris" onClick={() => remove(item.key)}>
              <TrashIcon className="size-5" />
            </button>
          )}
        </td>
      </tr>
    );
  };

  const thc = "py-2 font-normal";
  const inputHead = (
    <tr>
      {assembly && <th className={`${thc} pr-2`}>Sumber</th>}
      <th className={`${thc} pr-2`}>Varian *</th>
      {inputRows.some(usesDamaged) && (
        <th className={`${thc} px-2 text-right`}>
          <span className="whitespace-nowrap">
            Stok Rusak <Hint text="Saldo rusak saat ini di gudang terpilih. Jumlah tidak boleh melebihi angka ini saat disetujui." />
          </span>
        </th>
      )}
      {inputRows.some(showFrom) && (
        <th className={`${thc} px-2`}>
          <span className="whitespace-nowrap">
            Dari Lokasi <Hint text="Bin stok baik yang barangnya diambil. Kosong berarti stok baik tanpa bin." />
          </span>
        </th>
      )}
      {type === "repair" && (
        <th className={`${thc} px-2`}>
          <span className="whitespace-nowrap">
            Ke Lokasi <Hint text="Bin tempat barang hasil perbaikan masuk ke stok baik." />
          </span>
        </th>
      )}
      <th className={`${thc} px-2`}>Jumlah *</th>
      <th className={`${thc} px-2`}>Keterangan</th>
      <th className="py-2 pl-2" />
    </tr>
  );

  return (
    <ResourceForm
      action={edit ? `/api/inventory/damaged/documents/${r.id}` : "/api/inventory/damaged/documents"}
      method={edit ? "PUT" : "POST"}
      back={data.urls.back}
      submitLabel="Simpan"
      title={`Simpan ${data.meta.label}`}
      width="max-w-none"
      footer={({ busy }) => (
        <div className="flex w-full items-center justify-between gap-3">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <LockClosedIcon className="size-4" /> Stok belum berubah sampai dokumen disetujui.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.urls.back} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" name="action" value="draft" className={data.can.approve ? "btn-secondary" : "btn-primary"} disabled={busy}>
              <DocumentIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan Draft"}
            </button>
            {data.can.approve && (
              <ConfirmSubmit
                name="action"
                value="approve"
                disabled={busy}
                title="Simpan lalu langsung setujui: stok berubah sekarang"
                testId="submit-approve"
                confirm={{
                  title: `Simpan & setujui ${data.meta.label.toLowerCase()}?`,
                  message: "Dokumen langsung disetujui dan stok berubah sekarang (tidak bisa diubah lagi). Pastikan barang, jumlah dan lokasinya sudah benar.",
                  confirmText: "Simpan & Setujui",
                  variant: "primary",
                }}
              >
                <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan & Setujui"}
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
              <input type="hidden" name="type" value={type} />
              <div className="card">
                <div className="border-b border-slate-100 px-5 py-3">
                  <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                    <DocumentTextIcon className="size-5 text-slate-400" /> Informasi Dokumen
                  </h2>
                  <p className="mt-0.5 text-sm text-slate-500">{r.number ? `Nomor dokumen: ${r.number}` : "Nomor dokumen dibuat otomatis saat disimpan."}</p>
                </div>
                <div className="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                  <Select name="warehouse_id" label="Gudang" tip="Gudang tempat stok rusak dicatat." required selectProps={{ value: warehouse, onChange: (e) => setWarehouse(e.target.value) }}>
                    <option value="">Pilih gudang</option>
                    {options.warehouses.map((w) => (
                      <option key={w.id} value={w.id}>
                        {w.label}
                      </option>
                    ))}
                  </Select>
                  <Input name="document_date" type="date" label="Tanggal" defaultValue={r.document_date} required inputProps={{ max: options.today }} />
                  {type === "supplier_return" && (
                    <>
                      <Select
                        name="supplier_id"
                        label="Supplier"
                        tip="Kosongkan bila dikirim ke pihak lain, lalu isi nama penerima."
                        selectProps={{ value: supplier, onChange: (e) => setSupplier(e.target.value) }}
                      >
                        <option value="">Pihak lain</option>
                        {options.suppliers.map((s) => (
                          <option key={s.id} value={s.id}>
                            {s.label}
                          </option>
                        ))}
                      </Select>
                      <Input
                        name="recipient"
                        label="Penerima"
                        tip="Nama penerima barang bila bukan supplier (distributor, service center)."
                        placeholder={supplier ? "opsional" : "wajib bila supplier kosong"}
                        required={!supplier}
                        defaultValue={r.recipient}
                      />
                    </>
                  )}
                  <Input name="reference" label="Referensi" tip="Nomor acuan bebas, misalnya nomor surat jalan retur." placeholder="opsional" defaultValue={r.reference} />
                  <Textarea name="notes" label="Catatan" rows={2} className="sm:col-span-2 lg:col-span-4" placeholder="Keterangan tambahan untuk penyetuju." defaultValue={r.notes} />
                </div>
              </div>

              <div className="card">
                <div className="flex flex-col gap-3 border-b border-slate-100 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                      <CubeIcon className="size-5 text-slate-400" /> {assembly ? "Bahan" : "Barang"}
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-500">{data.meta.hint}</p>
                  </div>
                  <ScanBox onScan={onScan} error={scanError} className="sm:w-72" />
                </div>

                <ItemsError message={err("items") ?? err("document") ?? err("items.0")} />
                {!warehouse && <p className="mx-5 mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">Pilih gudang dulu agar daftar lokasi bin dan saldo rusak muncul.</p>}

                <div className="overflow-x-auto p-5 pt-4">
                  <table className="min-w-full text-sm">
                    <thead className="text-left text-[13px] text-slate-500">{inputHead}</thead>
                    <tbody>{inputRows.map((item) => renderRow(err, item))}</tbody>
                  </table>
                  <button type="button" className="btn-secondary mt-3" onClick={() => add("input")}>
                    <PlusIcon className="size-5" /> Tambah Baris
                  </button>
                </div>
              </div>

              {assembly && (
                <div className="card">
                  <div className="border-b border-slate-100 px-5 py-3">
                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                      <SparklesIcon className="size-5 text-slate-400" /> Hasil
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-500">Barang bagus hasil rework / rakit, SKU sama atau SKU lain. Masuk ke stok baik di lokasi yang dipilih.</p>
                  </div>
                  <div className="overflow-x-auto p-5 pt-4">
                    <table className="min-w-full text-sm">
                      <thead className="text-left text-[13px] text-slate-500">
                        <tr>
                          <th className={`${thc} pr-2`}>Varian *</th>
                          <th className={`${thc} px-2`}>Ke Lokasi</th>
                          <th className={`${thc} px-2`}>Jumlah *</th>
                          <th className={`${thc} px-2`}>Keterangan</th>
                          <th className="py-2 pl-2" />
                        </tr>
                      </thead>
                      <tbody>{outputRows.map((item) => renderRow(err, item))}</tbody>
                    </table>
                    <button type="button" className="btn-secondary mt-3" onClick={() => add("output")}>
                      <PlusIcon className="size-5" /> Tambah Hasil
                    </button>
                  </div>
                </div>
              )}

              {assembly && (
                <div className="card" data-testid="leftover-card">
                  <div className="border-b border-slate-100 px-5 py-3">
                    <h2 className="flex items-center gap-2 text-base font-semibold text-slate-900">
                      <ArchiveBoxXMarkIcon className="size-5 text-slate-400" /> Sisa Bahan <span className="text-sm font-normal text-slate-400">(opsional)</span>
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-500">
                      Bagian bahan rusak yang tidak jadi hasil: simpan lagi ke stok rusak sebagai part, atau catat sebagai dibuang. Yang tidak dicatat dianggap habis terpakai.
                    </p>
                  </div>
                  <div className="overflow-x-auto p-5 pt-4">
                    {leftoverRows.length > 0 && (
                      <table className="min-w-full text-sm">
                        <thead className="text-left text-[13px] text-slate-500">
                          <tr>
                            <th className={`${thc} pr-2`}>
                              <span className="whitespace-nowrap">
                                Varian * <Hint text="Hanya SKU yang dibongkar dari stok rusak di dokumen ini." />
                              </span>
                            </th>
                            <th className={`${thc} px-2`}>
                              <span className="whitespace-nowrap">
                                Perlakuan * <Hint text="Kembali ke stok rusak: saldo rusak bertambah lagi (part). Dibuang: hanya catatan, stok tidak berubah." />
                              </span>
                            </th>
                            <th className={`${thc} px-2`}>Jumlah *</th>
                            <th className={`${thc} px-2`}>Keterangan</th>
                            <th className="py-2 pl-2" />
                          </tr>
                        </thead>
                        <tbody>{leftoverRows.map((item) => renderLeftoverRow(err, item))}</tbody>
                      </table>
                    )}
                    <button type="button" className={clsx("btn-secondary", leftoverRows.length > 0 && "mt-3")} onClick={() => add("leftover")}>
                      <PlusIcon className="size-5" /> Tambah Sisa
                    </button>
                  </div>
                </div>
              )}
            </div>
          </>
        );
      }}
    </ResourceForm>
  );
}
