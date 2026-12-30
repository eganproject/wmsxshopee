"use client";

import { useEffect, useMemo, useRef, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import {
  CheckBadgeIcon,
  ClipboardDocumentListIcon,
  DocumentCheckIcon,
  DocumentDuplicateIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  MagnifyingGlassIcon,
  PlusIcon,
  QrCodeIcon,
  TrashIcon,
} from "@heroicons/react/24/outline";
import type { CountDetail, CountLine, MasterResult } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { normalizeScanCode } from "@/lib/scan";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { useToast } from "@/components/ui/toast";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { DocAction, DocStatusBadge, InfoCell, reportScanMiss, RowError } from "../doc-shared";
import { CountHeader } from "./count-detail";

type Line = CountLine & { key: number };
type Only = "" | "uncounted" | "variance";

const qtyOf = (value: CountLine["counted_qty"]) => (value === "" || value === null || value === undefined ? null : parseInt(String(value), 10));
const signed = (v: number) => (v > 0 ? `+${num(v)}` : v < 0 ? `−${num(-v)}` : "0");

/** Lembar hitung opname draft (padanan counts/edit.blade.php): scan +1, baris baru, simpan, posting. */
export function CountSheet({ data }: { data: CountDetail }) {
  const { count: c, can } = data;
  const sheet = data.sheet!;
  const router = useRouter();
  const toast = useToast();
  const [, startTransition] = useTransition();
  const [lines, setLines] = useState<Line[]>(() => sheet.lines.map((l, i) => ({ ...l, counted_qty: l.counted_qty ?? "", notes: l.notes ?? "", key: i })));
  const keyRef = useRef(sheet.lines.length);
  const takeKey = () => keyRef.current++;
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [search, setSearch] = useState("");
  const [only, setOnly] = useState<Only>("");
  const [scan, setScan] = useState("");
  const [scanLocation, setScanLocation] = useState("");
  const [scanMessage, setScanMessage] = useState("");
  const [lastScanned, setLastScanned] = useState<number | null>(null);
  const [dirty, setDirty] = useState(false);
  const [busy, setBusy] = useState(false);
  const [confirmPost, setConfirmPost] = useState(false);
  const scanRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    const onUnload = (e: BeforeUnloadEvent) => {
      if (dirty) e.preventDefault();
    };
    window.addEventListener("beforeunload", onUnload);
    return () => window.removeEventListener("beforeunload", onUnload);
  }, [dirty]);

  const variantOptions = useMemo(() => sheet.variants.map((v) => ({ value: String(v.id), text: `${v.sku} · ${v.label}`, search: v.barcode ?? "" })), [sheet.variants]);
  const locationOptions = useMemo(() => sheet.scope_locations.map((l) => ({ value: String(l.id), text: l.code })), [sheet.scope_locations]);
  const binOptions = useMemo(() => sheet.bins.map((l) => ({ value: String(l.id), text: l.code })), [sheet.bins]);
  const scanLocationOptions = useMemo(() => [...(sheet.allow_unbinned ? [{ value: "none", text: "Tanpa bin" }] : []), ...locationOptions], [sheet.allow_unbinned, locationOptions]);

  const variantOf = (line: Line) => sheet.variants.find((v) => String(v.id) === String(line.product_variant_id));
  const sku = (line: Line) => line.sku ?? variantOf(line)?.sku ?? "";
  const label = (line: Line) => line.label ?? variantOf(line)?.label ?? "";
  const unit = (line: Line) => line.unit ?? variantOf(line)?.unit ?? "";
  const locationCode = (line: Line) => (line.location_code !== undefined ? line.location_code : (sheet.scope_locations.find((l) => String(l.id) === String(line.warehouse_location_id))?.code ?? null));
  const variance = (line: Line) => {
    const counted = qtyOf(line.counted_qty);
    return counted === null || line.id === null ? null : counted - (line.current_qty ?? 0);
  };
  const visible = (line: Line) => {
    const term = search.trim().toLowerCase();
    if (term && !`${sku(line)} ${line.barcode ?? ""} ${label(line)} ${locationCode(line) ?? "tanpa bin"}`.toLowerCase().includes(term)) return false;
    if (only === "uncounted") return qtyOf(line.counted_qty) === null;
    if (only === "variance") return (variance(line) ?? 0) !== 0;
    return true;
  };

  const summary = useMemo(() => {
    const counted = lines.filter((l) => qtyOf(l.counted_qty) !== null).length;
    const variances = lines.map((l) => variance(l) ?? 0);
    return {
      total: lines.length,
      counted,
      uncounted: lines.length - counted,
      withVariance: variances.filter((v) => v !== 0).length,
      plus: variances.filter((v) => v > 0).reduce((a, b) => a + b, 0),
      minus: variances.filter((v) => v < 0).reduce((a, b) => a + b, 0),
    };
  }, [lines]);

  const touch = (updater: (rows: Line[]) => Line[]) => {
    setLines(updater);
    setDirty(true);
  };
  const update = (key: number, patch: Partial<CountLine>) => touch((rows) => rows.map((row) => (row.key === key ? { ...row, ...patch } : row)));
  const blank = (locationId: string | null): Line => ({ id: null, product_variant_id: "", warehouse_location_id: locationId, counted_qty: "", target_location_id: null, notes: "", key: takeKey() });
  const addLine = () => touch((rows) => [...rows, blank(scanLocation && scanLocation !== "none" ? scanLocation : sheet.allow_unbinned ? null : "")]);
  const removeLine = (key: number) => {
    touch((rows) => rows.filter((row) => row.key !== key));
    setErrors({});
  };
  const fillSystem = () => touch((rows) => rows.map((l) => (l.id !== null && qtyOf(l.counted_qty) === null ? { ...l, counted_qty: Math.max(l.current_qty ?? 0, 0) } : l)));

  const scanned = () => {
    const code = normalizeScanCode(scan).toUpperCase();
    setScan("");
    if (!code) return;
    const variant = sheet.variants.find((v) => v.sku.toUpperCase() === code || (v.barcode && v.barcode.toUpperCase() === code) || (v.aliases || []).includes(code));
    const fromSheet = lines.find((l) => (l.sku && l.sku.toUpperCase() === code) || (l.barcode && l.barcode.toUpperCase() === code));
    const variantId = variant ? String(variant.id) : fromSheet ? String(fromSheet.product_variant_id) : null;
    if (!variantId) {
      reportScanMiss(code, "opname");
      setScanMessage(`SKU / barcode ${code} tidak ditemukan.`);
      return;
    }
    const matches = lines.filter((line) => String(line.product_variant_id) === variantId).filter((line) => scanLocation === "" || String(line.warehouse_location_id ?? "none") === scanLocation);

    if (matches.length > 1) {
      setScanMessage(`${code} ada di beberapa lokasi (${matches.map((m) => locationCode(m) ?? "Tanpa bin").join(", ")}). Pilih lokasi yang sedang dihitung.`);
      return;
    }
    let key: number;
    if (matches.length === 1) {
      key = matches[0].key;
      update(key, { counted_qty: (qtyOf(matches[0].counted_qty) ?? 0) + 1 });
    } else if (scanLocation === "" && !(sheet.allow_unbinned && sheet.scope_locations.length === 0)) {
      setScanMessage(`${code} belum ada di lembar ini. Pilih lokasi yang sedang dihitung untuk menambahkannya.`);
      return;
    } else {
      const added = { ...blank(scanLocation === "" || scanLocation === "none" ? null : scanLocation), product_variant_id: variantId, counted_qty: 1 };
      key = added.key;
      touch((rows) => [...rows, added]);
    }
    setScanMessage("");
    setLastScanned(key);
    setTimeout(() => document.getElementById(`line-${key}`)?.scrollIntoView({ block: "center", behavior: "smooth" }), 0);
  };

  const payload = () =>
    lines.map((l) => ({
      id: l.id,
      product_variant_id: l.product_variant_id === "" ? null : l.product_variant_id,
      warehouse_location_id: l.warehouse_location_id === "" ? null : l.warehouse_location_id,
      counted_qty: qtyOf(l.counted_qty),
      target_location_id: l.target_location_id === "" ? null : l.target_location_id,
      notes: l.notes || null,
    }));

  const submit = async (action: "save" | "post") => {
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<MasterResult>(`/api/inventory/counts/${c.id}`, { method: "PUT", json: { action, lines: payload() } });
      toast.push(result.type, result.message);
      setConfirmPost(false);
      if (result.type === "error") return;
      setDirty(false);
      startTransition(() => router.refresh());
    } catch (err) {
      setConfirmPost(false);
      if (err instanceof ClientApiError && err.status === 422) {
        setErrors(err.errors);
        toast.push("error", `Ada ${Object.keys(err.errors).length} isian yang perlu diperbaiki, lihat baris bertanda merah.`);
      } else toast.push("error", err instanceof Error ? err.message : "Gagal menyimpan.");
    } finally {
      setBusy(false);
    }
  };

  const openPost = () => {
    if (summary.counted === 0) {
      setScanMessage("Belum ada baris yang dihitung.");
      return;
    }
    setConfirmPost(true);
  };

  const err = (index: number, field: string) => errors[`lines.${index}.${field}`]?.[0];
  const otherErrors = Object.entries(errors)
    .filter(([k]) => !k.startsWith("lines."))
    .flatMap(([, v]) => v);

  return (
    <>
      <CountHeader data={data}>
        {can.delete && (
          <DocAction
            url={`/api/inventory/counts/${c.id}`}
            method="DELETE"
            className="btn-secondary hover:text-rose-600"
            confirm={{ title: "Hapus lembar opname?", message: `Lembar ${c.number} dan semua hasil hitungnya dihapus. Stok tidak berubah.`, confirmText: "Hapus" }}
            label={
              <>
                <TrashIcon className="size-5" /> Hapus
              </>
            }
          />
        )}
      </CountHeader>

      {otherErrors.length > 0 && (
        <div className="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">
          {otherErrors.map((m) => (
            <p key={m} className="flex items-center gap-1.5">
              <ExclamationTriangleIcon className="size-4 shrink-0" /> {m}
            </p>
          ))}
        </div>
      )}

      <div className="card mb-6 grid gap-5 p-5 sm:grid-cols-3 lg:grid-cols-6" data-testid="summary">
        <InfoCell label="Status">
          <DocStatusBadge status={c.status} />
        </InfoCell>
        <InfoCell
          label={
            <span className="whitespace-nowrap">
              Dihitung <Hint text="Jumlah baris yang sudah diisi hasil hitung dibanding total baris." />
            </span>
          }
        >
          <span className="tabular-nums" data-testid="summary-counted">
            {summary.counted} / {summary.total} baris
          </span>
        </InfoCell>
        <InfoCell
          label={
            <>
              Belum{" "}
              <span className="whitespace-nowrap">
                Dihitung <Hint text="Baris yang belum diisi. Saat posting baris kosong dianggap tidak berubah." />
              </span>
            </>
          }
        >
          <span className={clsx("tabular-nums", summary.uncounted ? "text-amber-600" : "text-slate-900")}>{summary.uncounted}</span>
        </InfoCell>
        <InfoCell
          label={
            <>
              Baris{" "}
              <span className="whitespace-nowrap">
                Selisih <Hint text="Jumlah baris yang hasil hitungnya berbeda dari sistem." />
              </span>
            </>
          }
        >
          <span className="tabular-nums">{summary.withVariance}</span>
        </InfoCell>
        <InfoCell
          label={
            <>
              Selisih Lebih /{" "}
              <span className="whitespace-nowrap">
                Kurang <Hint text="Total pcs lebih (hasil hitung di atas sistem) dan kurang (di bawah sistem)." />
              </span>
            </>
          }
        >
          <span className="tabular-nums" data-testid="summary-variance">
            <span className="text-emerald-600">+{summary.plus}</span> / <span className="text-rose-600">{summary.minus}</span>
          </span>
        </InfoCell>
        <InfoCell label="Dibuat oleh" muted>
          {c.creator ?? "—"}
        </InfoCell>
        {c.notes && (
          <InfoCell label="Catatan" className="sm:col-span-3 lg:col-span-6" muted>
            <span className="whitespace-pre-line">{c.notes}</span>
          </InfoCell>
        )}
      </div>

      <div className="card">
        <div className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-start">
          <div className="flex flex-1 flex-col gap-2 sm:flex-row">
            <div className="sm:w-48">
              <LocalSelect value={scanLocation} options={scanLocationOptions} onChange={setScanLocation} placeholder="Semua lokasi" emptyText="Semua lokasi" aria-label="Lokasi yang sedang dihitung" />
            </div>
            <div className="flex-1">
              <div className="relative">
                <QrCodeIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                <input
                  ref={scanRef}
                  type="text"
                  className="form-input pl-8"
                  placeholder="Scan SKU / barcode lalu Enter (tiap scan +1)"
                  value={scan}
                  onChange={(e) => setScan(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === "Enter") {
                      e.preventDefault();
                      scanned();
                    }
                  }}
                  data-testid="scan-input"
                />
              </div>
              {scanMessage && (
                <p className="mt-1 text-xs text-rose-600" data-testid="scan-message">
                  {scanMessage}
                </p>
              )}
            </div>
          </div>
          <div className="flex flex-col gap-2 sm:flex-row">
            <div className="relative sm:w-56">
              <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
              <input type="search" className="form-input pl-8" placeholder="Saring SKU, nama, lokasi..." value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Saring baris" />
            </div>
            <div className="inline-flex shrink-0 rounded-lg border border-slate-200 p-0.5 text-sm">
              {(
                [
                  ["", "Semua"],
                  ["uncounted", "Belum dihitung"],
                  ["variance", "Ada selisih"],
                ] as [Only, string][]
              ).map(([value, text]) => (
                <button
                  key={value}
                  type="button"
                  className={clsx("rounded-md px-2.5 py-1 font-medium whitespace-nowrap transition", only === value ? "bg-brand-50 text-brand-700" : "text-slate-600 hover:text-slate-900")}
                  onClick={() => setOnly(value)}
                >
                  {text}
                </button>
              ))}
            </div>
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="h-8 px-3 py-0 font-normal">#</th>
                <th className="h-8 px-3 py-0 font-normal">Lokasi</th>
                <th className="h-8 px-3 py-0 font-normal">Barang</th>
                <th className="h-8 px-3 py-0 text-right font-normal">
                  <span className="whitespace-nowrap">
                    Sistem <Hint text="Saldo stok menurut sistem di lokasi ini. Bila ada transaksi selama opname, posting memakai saldo terbaru." />
                  </span>
                </th>
                <th className="h-8 px-3 py-0 text-right font-normal">
                  Hasil{" "}
                  <span className="whitespace-nowrap">
                    Hitung <Hint text="Jumlah fisik yang benar-benar dihitung di lokasi ini. Baris kosong tidak mengubah stok." />
                  </span>
                </th>
                <th className="h-8 px-3 py-0 text-right font-normal">
                  <span className="whitespace-nowrap">
                    Selisih <Hint text="Hasil Hitung dikurangi Sistem. Plus berarti barang lebih, minus berarti barang kurang. Selisih dicatat sebagai Penyesuaian saat posting." />
                  </span>
                </th>
                <th className="h-8 px-3 py-0 font-normal">
                  Taruh ke{" "}
                  <span className="whitespace-nowrap">
                    Bin <Hint text="Khusus stok tanpa bin: hasil hitung langsung dipindah ke bin ini saat posting, jadi tidak perlu transfer lokasi terpisah." />
                  </span>
                </th>
                <th className="h-8 px-3 py-0 font-normal">Catatan</th>
                <th className="h-8 px-3 py-0" />
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {lines.map((line, index) => {
                const v = variance(line);
                const isNew = line.id === null;
                return (
                  <tr
                    key={line.key}
                    id={`line-${line.key}`}
                    className={clsx("align-top transition-colors", !visible(line) && "hidden", lastScanned === line.key ? "bg-brand-50/60" : isNew ? "bg-sky-50/40" : "")}
                    data-testid="line"
                  >
                    <td className="px-3 py-2 pt-3.5 text-slate-400">{index + 1}</td>
                    <td className="px-3 py-2">
                      {isNew ? (
                        <div>
                          <LocalSelect
                            value={line.warehouse_location_id === null ? "" : String(line.warehouse_location_id)}
                            options={locationOptions}
                            onChange={(value) => update(line.key, { warehouse_location_id: value === "" ? null : value })}
                            placeholder={sheet.allow_unbinned ? "Tanpa bin" : "Pilih lokasi"}
                            emptyText={sheet.allow_unbinned ? "Tanpa bin" : undefined}
                            className="min-w-32"
                            invalid={!!err(index, "warehouse_location_id")}
                            aria-label="Lokasi baris baru"
                          />
                          <RowError message={err(index, "warehouse_location_id")} />
                        </div>
                      ) : (
                        <span className={clsx("inline-block pt-1.5", line.warehouse_location_id ? "font-mono text-slate-700" : "text-slate-400")}>{locationCode(line) ?? "Tanpa bin"}</span>
                      )}
                    </td>
                    <td className="px-3 py-2">
                      {isNew ? (
                        <div>
                          <LocalSelect
                            value={String(line.product_variant_id)}
                            options={variantOptions}
                            onChange={(value) => update(line.key, { product_variant_id: value })}
                            placeholder="Cari SKU / nama barang"
                            className="min-w-64"
                            invalid={!!err(index, "product_variant_id")}
                            aria-label="Barang baris baru"
                          />
                          <p className="mt-1 text-xs text-sky-700">Barang ditemukan, belum ada di lembar.</p>
                        </div>
                      ) : (
                        <div className="pt-1">
                          <p className="font-mono font-medium text-slate-900">{sku(line)}</p>
                          <p className="text-xs text-slate-500">{label(line)}</p>
                        </div>
                      )}
                      <RowError message={err(index, "product_variant_id") ?? err(index, "id")} />
                    </td>
                    <td className="px-3 py-2 pt-3.5 text-right tabular-nums text-slate-600" data-testid="system-qty">
                      {isNew ? (
                        <span className="text-slate-400">—</span>
                      ) : (
                        <div>
                          {num(line.current_qty ?? 0)} <span className="text-xs text-slate-400">{unit(line)}</span>
                          {line.current_qty !== line.system_qty && (
                            <p className="text-xs text-amber-600" title="Saldo berubah sejak lembar dibuat karena ada transaksi selama opname. Posting memakai saldo terbaru.">
                              awal {num(line.system_qty ?? 0)}
                            </p>
                          )}
                        </div>
                      )}
                    </td>
                    <td className="px-3 py-2 text-right">
                      <input
                        type="number"
                        min={0}
                        step={1}
                        className={clsx("form-input ml-auto w-24 text-right", err(index, "counted_qty") && "form-input-error")}
                        placeholder="—"
                        value={line.counted_qty ?? ""}
                        onChange={(e) => update(line.key, { counted_qty: e.target.value })}
                        onKeyDown={(e) => {
                          if (e.key === "Enter") {
                            e.preventDefault();
                            const inputs = [...document.querySelectorAll<HTMLInputElement>("[data-count-input]")];
                            inputs[inputs.indexOf(e.currentTarget) + 1]?.focus();
                          }
                        }}
                        data-count-input
                        aria-label="Hasil hitung"
                      />
                      <RowError message={err(index, "counted_qty")} />
                    </td>
                    <td
                      className={clsx("px-3 py-2 pt-3.5 text-right font-medium tabular-nums", v === null ? "text-slate-400" : v < 0 ? "text-rose-600" : v > 0 ? "text-emerald-600" : "text-slate-500")}
                      data-testid="variance"
                    >
                      {v === null ? "—" : signed(v)}
                    </td>
                    <td className="px-3 py-2">
                      {!line.warehouse_location_id ? (
                        <div>
                          <LocalSelect
                            value={line.target_location_id === null ? "" : String(line.target_location_id)}
                            options={binOptions}
                            onChange={(value) => update(line.key, { target_location_id: value === "" ? null : value })}
                            placeholder="Tetap tanpa bin"
                            emptyText="Tetap tanpa bin"
                            className="min-w-36"
                            invalid={!!err(index, "target_location_id")}
                            aria-label="Taruh ke bin"
                          />
                          <RowError message={err(index, "target_location_id")} />
                        </div>
                      ) : (
                        <span className="inline-block pt-1.5 text-slate-300">—</span>
                      )}
                    </td>
                    <td className="px-3 py-2">
                      <input
                        type="text"
                        className="form-input min-w-36"
                        maxLength={255}
                        value={line.notes ?? ""}
                        onChange={(e) => update(line.key, { notes: e.target.value })}
                        onKeyDown={(e) => e.key === "Enter" && e.preventDefault()}
                        aria-label="Catatan"
                      />
                    </td>
                    <td className="px-3 py-2">
                      <button type="button" className="btn-icon hover:bg-rose-50 hover:text-rose-600" title="Hapus baris dari lembar" onClick={() => removeLine(line.key)}>
                        <TrashIcon className="size-5" />
                      </button>
                    </td>
                  </tr>
                );
              })}
              {lines.length === 0 && (
                <tr>
                  <td colSpan={9} className="px-5 py-12 text-center">
                    <span className="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                      <ClipboardDocumentListIcon className="size-6" />
                    </span>
                    <p className="mt-4 font-medium text-slate-800">Tidak ada stok di cakupan ini</p>
                    <p className="text-sm text-slate-500">Scan atau tambah baris untuk barang yang ditemukan saat dihitung.</p>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        <div className="flex flex-wrap items-center gap-2 border-t border-slate-100 p-4">
          <button type="button" className="btn-secondary" onClick={addLine}>
            <PlusIcon className="size-5" /> Tambah Baris
          </button>
          {summary.uncounted > 0 && (
            <button type="button" className="btn-secondary" title="Baris yang belum diisi dianggap sama dengan saldo sistem" onClick={fillSystem}>
              <DocumentDuplicateIcon className="size-5" /> Isi yang kosong = sistem
            </button>
          )}
          <p className="text-xs text-slate-500 sm:ml-auto">
            Baris kosong tidak mengubah stok. Stok tanpa bin bisa langsung ditaruh ke bin lewat kolom <span className="font-medium">Taruh ke Bin</span>. Kelebihan hitung di
            sebuah bin diambil dulu dari stok Tanpa bin SKU yang sama, jadi stoknya pindah dan tidak dobel.
          </p>
        </div>
      </div>

      <div className="sticky bottom-0 mt-6 flex items-center justify-between gap-3 border-t border-slate-200 bg-white/90 py-3 backdrop-blur">
        <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
          <InformationCircleIcon className="size-4" /> Posting menyetel stok ke hasil hitung terhadap saldo terbaru, lewat satu mutasi Penyesuaian.
        </p>
        <div className="flex gap-2">
          <button type="button" className="btn-secondary" disabled={busy} onClick={() => submit("save")}>
            <DocumentCheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan"}
          </button>
          {can.post && (
            <button type="button" className="btn-primary" disabled={busy} onClick={openPost}>
              <CheckBadgeIcon className="size-5" /> Posting
            </button>
          )}
        </div>
      </div>

      <ConfirmDialog
        options={
          confirmPost
            ? {
                title: `Posting opname ${c.number}?`,
                message: `Stok ${summary.counted} baris disetel ke hasil hitung (selisih +${summary.plus} / ${summary.minus}).${summary.uncounted ? ` ${summary.uncounted} baris belum dihitung dan tidak mengubah stok.` : ""} Lembar terkunci setelah diposting.`,
                confirmText: "Posting",
                variant: "primary",
              }
            : null
        }
        onConfirm={() => submit("post")}
        onCancel={() => !busy && setConfirmPost(false)}
        busy={busy}
      />
    </>
  );
}
