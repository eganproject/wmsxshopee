"use client";

import { useState } from "react";
import { useRouter } from "@/lib/use-router";
import clsx from "clsx";
import { ArrowLeftIcon, CheckIcon, ExclamationTriangleIcon, HandRaisedIcon, InformationCircleIcon, PrinterIcon, TrashIcon, TruckIcon } from "@heroicons/react/24/outline";
import type { MasterResult, PickingData, PickingItem, PickingRow } from "@/lib/types";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useToast } from "@/components/ui/toast";
import { AppLink, appHref } from "@/components/ui/app-link";
import { Hint } from "@/components/ui/hint";
import { LocalSelect } from "@/components/ui/local-select";
import { SalesPageHead } from "@/components/sales/sales-page";

type Row = PickingRow & { key: number };

const int = (v: string | number) => parseInt(String(v), 10) || 0;
// Kunci baris React; penghitung modul (bukan ref) supaya boleh dipakai saat inisialisasi state.
let seq = 0;
const makeRow = (row: PickingRow): Row => ({ ...row, key: ++seq });

/**
 * Halaman Picking (port sales/orders/picking.blade.php): per barang, baris bin + jumlah diambil yang
 * sudah terisi usulan otomatis; bisa ditambah "Ambil dari bin lain". Stok belum keluar di tahap ini.
 */
export function PickingView({ data }: { data: PickingData }) {
  const router = useRouter();
  const toast = useToast();
  const [picks, setPicks] = useState<Record<number, Row[]>>(() =>
    Object.fromEntries(data.items.map((item) => [item.id, item.rows.length ? item.rows.map(makeRow) : [makeRow({ warehouse_location_id: "", qty: "" })]])),
  );
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);

  const total = (id: number) => (picks[id] ?? []).reduce((sum, row) => sum + int(row.qty), 0);
  const setRows = (id: number, fn: (rows: Row[]) => Row[]) => setPicks((all) => ({ ...all, [id]: fn(all[id] ?? []) }));
  const addRow = (item: PickingItem) => setRows(item.id, (rows) => [...rows, makeRow({ warehouse_location_id: "", qty: Math.max(item.qty - total(item.id), 0) || "" })]);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const body = Object.fromEntries(
        Object.entries(picks).map(([id, rows]) => [id, rows.map(({ warehouse_location_id, qty }) => ({ warehouse_location_id: warehouse_location_id || null, qty: int(qty) }))]),
      );
      const result = await clientApi<MasterResult>(data.urls.pick, { method: "POST", json: { picks: body } });
      toast.push(result.type, result.message);
      if (result.redirect) router.push(appHref(result.redirect) ?? result.redirect);
    } catch (err) {
      if (err instanceof ClientApiError && err.status === 422) {
        setErrors(err.errors);
        toast.push("error", Object.values(err.errors).flat()[0] ?? err.message);
      } else toast.push("error", err instanceof Error ? err.message : "Gagal menyimpan picking.");
    } finally {
      setBusy(false);
    }
  };

  // Error service memakai kunci picks.{itemId} atau stock.{variantId}; yang kedua ditampilkan di atas.
  const general = Object.entries(errors)
    .filter(([key]) => !key.startsWith("picks."))
    .flatMap(([, m]) => m);

  return (
    <>
      <SalesPageHead
        title={`Picking ${data.order.number}`}
        description={`Catat dari bin mana barang diambil di gudang ${data.order.warehouse}. Bin sudah diisi otomatis, ubah bila perlu.`}
        icon={HandRaisedIcon}
        crumbs={[
          { label: "Pesanan", href: "/pesanan" },
          { label: data.order.number, href: data.order.url },
        ]}
        current="Picking"
      >
        <a href={data.urls.pick_list} target="_blank" rel="noreferrer" className="btn-secondary">
          <PrinterIcon className="size-5" /> Picking List
        </a>
        <AppLink href={data.order.url} className="btn-secondary">
          <ArrowLeftIcon className="size-5" /> Kembali
        </AppLink>
      </SalesPageHead>

      {data.shortage.length > 0 && (
        <div className="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" data-testid="shortage-banner">
          <p className="flex items-center gap-1.5 font-medium">
            <TruckIcon className="size-4" /> Menunggu stok dari gudang cadangan
          </p>
          <p className="mt-1">
            Pesanan diterima memakai stok gudang cadangan. Picking bisa dilakukan setelah transfer antar gudang diterima di {data.order.warehouse}:{" "}
            {data.shortage.map((row) => `${row.sku} kurang ${row.short}`).join(", ")}.
          </p>
          {data.urls.transfers && (
            <AppLink href={data.urls.transfers} className="mt-1.5 inline-flex items-center gap-1 font-medium text-amber-900 underline">
              Lihat transfer & saran isi ulang
            </AppLink>
          )}
        </div>
      )}

      {general.length > 0 && (
        <div role="alert" className="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" data-testid="picking-errors">
          {general.map((m) => (
            <p key={m} className="flex items-center gap-1.5">
              <ExclamationTriangleIcon className="size-4 shrink-0" /> {m}
            </p>
          ))}
        </div>
      )}

      <form onSubmit={submit} data-testid="picking-form">
        <div className="card divide-y divide-slate-100">
          {data.items.map((item) => {
            const done = total(item.id) === item.qty;
            const rows = picks[item.id] ?? [];
            return (
              <div key={item.id} className="grid gap-4 p-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]" data-testid="pick-item">
                <div>
                  <p className="font-mono text-sm font-medium text-slate-900">{item.sku}</p>
                  <p className="text-sm text-slate-700">{item.name}</p>
                  {item.bundle_sku && <p className="text-xs text-violet-600">Isi paket {item.bundle_sku}</p>}
                  <p className="mt-1 text-sm">
                    Diambil{" "}
                    <span className={clsx("font-semibold tabular-nums", done ? "text-emerald-600" : "text-rose-600")} data-testid="picked-total">
                      {total(item.id)}
                    </span>{" "}
                    dari <span className="font-semibold text-slate-900 tabular-nums">{item.qty}</span> {item.unit}
                  </p>
                  {item.unbinned > 0 && (
                    <p className="mt-1 text-xs text-slate-500">
                      Stok tanpa bin bebas: {item.unbinned}{" "}
                      <Hint text="Stok yang tercatat di gudang tapi belum ditaruh di bin, dan belum diambil untuk pesanan lain. Bisa dipakai dengan memilih Tanpa bin." />
                    </p>
                  )}
                  {errors[`picks.${item.id}`] && (
                    <p className="mt-1 flex items-center gap-1 text-xs text-rose-600" data-testid="pick-error">
                      <ExclamationTriangleIcon className="size-4 shrink-0" /> {errors[`picks.${item.id}`][0]}
                    </p>
                  )}
                </div>
                <div>
                  {rows.map((row) => (
                    <div key={row.key} className="mb-2 flex items-start gap-2" data-testid="pick-row">
                      <LocalSelect
                        value={row.warehouse_location_id}
                        options={item.options}
                        onChange={(v) => setRows(item.id, (list) => list.map((x) => (x.key === row.key ? { ...x, warehouse_location_id: v } : x)))}
                        placeholder="Tanpa bin"
                        emptyText="Tanpa bin"
                        className="flex-1"
                        aria-label="Lokasi bin"
                      />
                      <input
                        type="number"
                        min={0}
                        step={1}
                        className="form-input w-24 text-right"
                        value={row.qty}
                        onChange={(e) => setRows(item.id, (list) => list.map((x) => (x.key === row.key ? { ...x, qty: e.target.value } : x)))}
                        aria-label="Jumlah diambil"
                      />
                      {rows.length > 1 && (
                        <button
                          type="button"
                          className="btn-icon hover:bg-rose-50 hover:text-rose-600"
                          title="Hapus baris"
                          onClick={() => setRows(item.id, (list) => list.filter((x) => x.key !== row.key))}
                        >
                          <TrashIcon className="size-5" />
                        </button>
                      )}
                    </div>
                  ))}
                  <button type="button" className="text-sm text-brand-600 hover:underline" onClick={() => addRow(item)}>
                    + Ambil dari bin lain
                  </button>
                </div>
              </div>
            );
          })}
        </div>

        <div className="sticky bottom-0 mt-6 flex items-center justify-between gap-3 border-t border-slate-200 bg-white/90 py-3 backdrop-blur">
          <p className="hidden items-center gap-1.5 text-xs text-slate-500 sm:flex">
            <InformationCircleIcon className="size-4" /> Stok belum keluar di tahap ini; bin yang dipilih dipakai saat pesanan dikirim.
          </p>
          <div className="flex gap-2">
            <AppLink href={data.order.url} className="btn-secondary">
              Batal
            </AppLink>
            <button type="submit" className="btn-primary" disabled={busy}>
              <CheckIcon className="size-5" /> {busy ? "Menyimpan..." : "Selesai Picking"}
            </button>
          </div>
        </div>
      </form>
    </>
  );
}
