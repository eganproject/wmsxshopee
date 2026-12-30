"use client";

import { useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowUpIcon, BuildingOffice2Icon, CheckIcon, CubeIcon, ExclamationTriangleIcon, FunnelIcon, MagnifyingGlassIcon, PlusIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { MasterResult, SkuSettingBin, SkuSettingRow, SkuSettingsPage } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { LocalSelect } from "@/components/ui/local-select";
import { useToast } from "@/components/ui/toast";
import { ListFooter } from "@/components/master/list-tools";
import { SelectInput } from "@/components/ui/select-input";

export const SKU_SETTINGS_PATH = "/inventori/sku-gudang";
type Setting = { bins: SkuSettingBin[]; min_qty: string; max_qty: string };

function settingOf(r: SkuSettingRow): Setting {
  return {
    bins: r.fixed.map((b) => ({ location_id: String(b.location_id ?? ""), capacity: String(b.capacity ?? "") })),
    min_qty: r.min_qty === null ? "" : String(r.min_qty),
    max_qty: r.max_qty === null ? "" : String(r.max_qty),
  };
}

/** Halaman SKU per Gudang (padanan sku-settings/index.blade.php): lokasi tetap berurutan + min/maks, disimpan per halaman. */
export function SkuSettingsView({ data }: { data: SkuSettingsPage }) {
  const { query, warehouse, rows, can } = data;
  const router = useRouter();
  const toast = useToast();
  const [, startTransition] = useTransition();
  const [settings, setSettings] = useState<Record<number, Setting>>(() => Object.fromEntries(rows.map((r) => [r.id, settingOf(r)])));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  /**
   * Filter dipindahkan lewat router Next (bukan submit GET asli): aplikasi berjalan di basePath /app,
   * sehingga form GET biasa ke "/inventori/sku-gudang" jatuh ke Laravel dan berujung 404.
   */
  const applyFilters = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    const qs = params.toString();
    router.push(`${SKU_SETTINGS_PATH}${qs ? `?${qs}` : ""}`);
  };
  const submitOnChange = (e: React.ChangeEvent<HTMLSelectElement>) => {
    if (e.currentTarget.form) applyFilters(e.currentTarget.form);
  };

  const patch = (id: number, fn: (s: Setting) => Setting) => setSettings((all) => ({ ...all, [id]: fn(all[id] ?? settingOf(rows.find((r) => r.id === id)!)) }));
  const patchBins = (id: number, fn: (bins: SkuSettingBin[]) => SkuSettingBin[]) => patch(id, (s) => ({ ...s, bins: fn(s.bins) }));
  const err = (id: number, field: string) => errors[`settings.${id}.${field}`]?.[0];

  const save = async () => {
    if (!warehouse) return;
    setBusy(true);
    setErrors({});
    try {
      const result = await clientApi<MasterResult>("/api/inventory/sku-settings", { method: "PUT", json: { warehouse_id: warehouse.id, settings } });
      toast.push(result.type, result.message);
      startTransition(() => router.refresh());
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 422) {
        setErrors(e.errors);
        toast.push("error", Object.values(e.errors).flat()[0] ?? "Periksa isian.");
      } else toast.push("error", e instanceof Error ? e.message : "Gagal menyimpan.");
    } finally {
      setBusy(false);
    }
  };

  const summary = [...new Set(Object.values(errors).flat())];

  return (
    <div className="card">
      <form
        onSubmit={(e) => {
          e.preventDefault();
          applyFilters(e.currentTarget);
        }}
        className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center"
        data-testid="sku-settings-filters"
      >
        <SelectInput name="warehouse" defaultValue={warehouse ? String(warehouse.id) : ""} className="form-input lg:w-56" aria-label="Gudang" onChange={submitOnChange}>
          {data.options.warehouses.map((w) => (
            <option key={w.id} value={w.id}>
              {w.label}
            </option>
          ))}
        </SelectInput>
        <div className="relative flex-1">
          <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400" />
          <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari SKU, barcode atau nama produk..." className="form-input pl-11" />
        </div>
        <SelectInput name="filter" defaultValue={query.filter ?? ""} className="form-input lg:w-52" aria-label="Saring" onChange={submitOnChange}>
          {data.options.filters.map((f) => (
            <option key={f.value} value={f.value}>
              {f.label}
            </option>
          ))}
        </SelectInput>
        <button type="submit" className="btn-secondary">
          <FunnelIcon className="size-5" /> Filter
        </button>
      </form>

      {!warehouse ? (
        <table className="min-w-full">
          <tbody>
            <EmptyState colSpan={1} icon={BuildingOffice2Icon} title="Belum ada gudang aktif" description="Tambahkan gudang di Master Gudang dulu." />
          </tbody>
        </table>
      ) : (
        <>
          {summary.length > 0 && (
            <div role="alert" className="mx-4 mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
              <p className="flex items-center gap-1.5 font-medium">
                <ExclamationTriangleIcon className="size-4" /> Periksa lagi isian berikut:
              </p>
              <ul className="mt-1 list-inside list-disc space-y-0.5">
                {summary.map((m) => (
                  <li key={m}>{m}</li>
                ))}
              </ul>
            </div>
          )}
          {warehouse.has_supply && (
            <p className="mx-4 mt-4 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-700">
              {warehouse.code} memakai gudang cadangan. Isi Min/Maks agar sistem menyarankan transfer saat stok di sini menipis.
            </p>
          )}

          <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
              <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
                <tr>
                  <th className="px-4 py-2.5 font-normal">SKU</th>
                  <th className="px-4 py-2.5 text-right font-normal">Stok di {warehouse.code}</th>
                  <th className="px-4 py-2.5 font-normal">
                    Ada di{" "}
                    <span className="whitespace-nowrap">
                      bin <Hint text="Bin yang saat ini benar-benar berisi stok SKU ini, belum tentu sama dengan lokasi tetapnya." />
                    </span>
                  </th>
                  <th className="px-4 py-2.5 font-normal">
                    Lokasi{" "}
                    <span className="whitespace-nowrap">
                      Tetap{" "}
                      <Hint text="Bin langganan SKU ini. Penerimaan & transfer menyarankan bin Utama sampai penuh (sesuai kapasitas), lalu bin Cadangan. Picking mengambil dari bin Utama dulu." />
                    </span>
                  </th>
                  <th className="px-4 py-2.5 font-normal">
                    <span className="whitespace-nowrap">
                      Min{" "}
                      <Hint text="Stok minimum di gudang ini. Bila stok tersedia sama atau di bawah angka ini, SKU muncul di notifikasi Stok menipis, laporan Stok Minimum dan Saran Pembelian gudang ini; untuk gudang yang punya gudang cadangan juga masuk saran isi ulang. Kosong = memakai stok minimum Master Produk (angka abu-abu), kecuali untuk saran isi ulang." />
                    </span>
                  </th>
                  <th className="px-4 py-2.5 font-normal">
                    <span className="whitespace-nowrap">
                      Maks <Hint text="Target stok saat isi ulang. Saran transfer mengisi sampai angka ini (dibulatkan per koli). Kosong = mengisi sampai Min." />
                    </span>
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {rows.map((r) => {
                  const s = settings[r.id] ?? settingOf(r);
                  return (
                    <tr key={r.id} className="align-top" data-testid="row">
                      <td className="px-4 py-2">
                        <p className="font-mono text-[13px] text-slate-900">{r.sku}</p>
                        <p className="text-xs text-slate-500">{r.label}</p>
                      </td>
                      <td className="px-4 py-2 text-right tabular-nums text-slate-700">
                        {num(r.qty)}
                        {r.carton_label && <p className="text-xs text-slate-500">{r.carton_label}</p>}
                      </td>
                      <td className="px-4 py-2 font-mono text-xs text-slate-500">{r.bins_now.length ? r.bins_now.join(", ") : "—"}</td>
                      <td className="px-4 py-2" data-testid="fixed-bins">
                        {s.bins.map((bin, i) => (
                          <div key={i} className="mb-1.5 flex items-center gap-1.5">
                            <span className={clsx("w-20 shrink-0 text-xs font-medium whitespace-nowrap", i === 0 ? "text-brand-600" : "text-slate-500")}>{i === 0 ? "Utama" : `Cadangan ${i}`}</span>
                            <LocalSelect
                              value={bin.location_id}
                              options={data.options.locations}
                              onChange={(value) => patchBins(r.id, (bins) => bins.map((b, j) => (j === i ? { ...b, location_id: value } : b)))}
                              placeholder="Pilih bin"
                              className="min-w-40"
                              disabled={!can.edit}
                              aria-label={`Bin ${i + 1}`}
                            />
                            <input
                              type="number"
                              min={1}
                              className="form-input w-24"
                              placeholder="Kapasitas"
                              title="Kapasitas bin (pcs). Kosong = tanpa batas."
                              value={bin.capacity}
                              disabled={!can.edit}
                              aria-label="Kapasitas bin"
                              onChange={(e) => patchBins(r.id, (bins) => bins.map((b, j) => (j === i ? { ...b, capacity: e.target.value } : b)))}
                            />
                            {can.edit && i > 0 && (
                              <button
                                type="button"
                                className="btn-icon"
                                title="Naikkan prioritas"
                                onClick={() => patchBins(r.id, (bins) => bins.map((b, j) => (j === i - 1 ? bins[i] : j === i ? bins[i - 1] : b)))}
                              >
                                <ArrowUpIcon className="size-4" />
                              </button>
                            )}
                            {can.edit && (
                              <button
                                type="button"
                                className="btn-icon hover:bg-rose-50 hover:text-rose-600"
                                title="Hapus bin"
                                onClick={() => patchBins(r.id, (bins) => bins.filter((_, j) => j !== i))}
                              >
                                <XMarkIcon className="size-4" />
                              </button>
                            )}
                          </div>
                        ))}
                        {can.edit && s.bins.length < 10 && (
                          <button
                            type="button"
                            className="inline-flex items-center gap-1 text-xs font-medium text-brand-600 hover:underline"
                            onClick={() => patchBins(r.id, (bins) => [...bins, { location_id: "", capacity: "" }])}
                          >
                            <PlusIcon className="size-3.5" /> {s.bins.length ? "Tambah bin cadangan" : "Atur lokasi tetap"}
                          </button>
                        )}
                        {err(r.id, "bins") && <p className="mt-1 text-xs text-rose-600">{err(r.id, "bins")}</p>}
                      </td>
                      <td className="px-4 py-2">
                        <input
                          type="number"
                          min={0}
                          className={clsx("form-input w-24", err(r.id, "min_qty") && "form-input-error")}
                          value={s.min_qty}
                          placeholder={r.min_default === null ? undefined : String(r.min_default)}
                          title={r.min_default === null ? undefined : `Kosong = memakai stok minimum Master Produk (${num(r.min_default)})`}
                          disabled={!can.edit}
                          aria-label="Stok minimum"
                          onChange={(e) => patch(r.id, (st) => ({ ...st, min_qty: e.target.value }))}
                        />
                      </td>
                      <td className="px-4 py-2">
                        <input
                          type="number"
                          min={0}
                          className={clsx("form-input w-24", err(r.id, "max_qty") && "form-input-error")}
                          value={s.max_qty}
                          disabled={!can.edit}
                          aria-label="Stok maksimum"
                          onChange={(e) => patch(r.id, (st) => ({ ...st, max_qty: e.target.value }))}
                        />
                        {err(r.id, "max_qty") && <p className="mt-1 max-w-32 text-xs text-rose-600">{err(r.id, "max_qty")}</p>}
                      </td>
                    </tr>
                  );
                })}
                {rows.length === 0 && <EmptyState colSpan={6} icon={CubeIcon} title="Tidak ada SKU" description="Tambahkan produk di Master Produk." />}
              </tbody>
            </table>
          </div>

          {rows.length > 0 && can.edit && (
            <div className="sticky bottom-0 flex items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/90 px-4 py-3 backdrop-blur">
              <p className="text-xs text-slate-500">
                Hanya SKU di halaman ini yang disimpan. Min/maks & kapasitas dalam pcs. Penerimaan & transfer mengisi bin utama sampai penuh lalu bin cadangan; picking mengambil dari bin utama dulu.
              </p>
              <button type="button" className="btn-primary" disabled={busy} onClick={save}>
                <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Simpan"}
              </button>
            </div>
          )}

          {data.pagination.last_page > 1 && (
            <ListFooter>
              <Pagination
                {...data.pagination}
                current={data.pagination.current_page}
                last={data.pagination.last_page}
                href={(page) => `${SKU_SETTINGS_PATH}${withQuery(query, { page: String(page) })}`}
              />
            </ListFooter>
          )}
        </>
      )}
    </div>
  );
}
