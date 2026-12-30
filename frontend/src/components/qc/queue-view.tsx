"use client";

import { useEffect, useRef, useState, useTransition } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import clsx from "clsx";
import { CheckCircleIcon, ChevronDownIcon, FunnelIcon, InformationCircleIcon, MagnifyingGlassIcon, PauseCircleIcon, QrCodeIcon, ViewfinderCircleIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { QcQueue } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { clientApi, ClientApiError } from "@/lib/client-api";
import { useAutoScan } from "@/lib/scan";
import { useStored } from "@/lib/use-stored";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { SelectInput } from "@/components/ui/select-input";

/** Halaman Antrean QC: kolom scan resi yang membuka halaman QC pesanan, lalu daftar pesanan yang menunggu dicek. */
export function QueueView({ data, notice }: { data: QcQueue; notice: { text: string; type: string } | null }) {
  const router = useRouter();
  const [error, setError] = useState<string | null>(null);
  const [looking, setLooking] = useState(false);
  const [, startTransition] = useTransition();
  const [storedOpen, setStoredOpen] = useStored("qc-queue", "open");
  const codeRef = useRef<HTMLInputElement>(null);
  const open = data.filtered || storedOpen !== "closed";

  const lookup = async (code: string) => {
    if (looking || !code) return;
    setLooking(true);
    setError(null);
    try {
      const result = await clientApi<{ redirect: string }>(data.urls.lookup, { method: "POST", json: { code } });
      window.location.href = result.redirect;
    } catch (err) {
      setError(err instanceof ClientApiError ? err.message : "Gagal membuka pesanan.");
      if (codeRef.current) codeRef.current.value = "";
      setLooking(false);
    }
  };
  useAutoScan(codeRef, lookup);

  // Kolom dinonaktifkan selama permintaan; begitu aktif lagi, fokus kembali supaya scan berikutnya langsung masuk.
  useEffect(() => {
    if (!looking) codeRef.current?.focus();
  }, [looking]);

  return (
    <>
      {notice && (
        <p
          role="status"
          data-testid="qc-notice"
          className={clsx(
            "mb-4 flex items-center gap-2 rounded-lg border px-4 py-3 text-sm",
            notice.type === "success"
              ? "border-emerald-200 bg-emerald-50 text-emerald-800"
              : notice.type === "error"
                ? "border-rose-200 bg-rose-50 text-rose-800"
                : "border-sky-200 bg-sky-50 text-sky-800",
          )}
        >
          {notice.type === "success" ? <CheckCircleIcon className="size-5 shrink-0" /> : <InformationCircleIcon className="size-5 shrink-0" />} {notice.text}
        </p>
      )}
      <form
        className="card mb-6 p-5"
        onSubmit={(e) => {
          e.preventDefault();
          lookup((codeRef.current?.value ?? "").trim());
        }}
      >
        <label htmlFor="code" className="form-label">
          Scan Resi / No. SO / No.{" "}
          <span className="whitespace-nowrap">
            Pesanan <Hint text="Scan resi di label, nomor SO Optima, atau nomor pesanan marketplace untuk membuka halaman QC pesanan tersebut." />
          </span>
        </label>
        <div className="flex gap-2">
          <div className="relative flex-1">
            <QrCodeIcon className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-slate-400" />
            <input
              id="code"
              ref={codeRef}
              name="code"
              autoFocus
              autoComplete="off"
              required
              maxLength={100}
              disabled={looking}
              className="form-input h-12 pl-10 font-mono text-lg"
              placeholder="Arahkan scanner ke resi..."
            />
          </div>
          <button type="submit" className="btn-primary h-12 px-5" disabled={looking}>
            {looking ? "Membuka..." : "Buka"}
          </button>
        </div>
        {error && (
          <p role="alert" className="mt-3 rounded-lg bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
            {error}
          </p>
        )}
      </form>

      <div className="card">
        <button
          type="button"
          className="flex w-full items-start justify-between gap-3 px-5 py-3 text-left"
          aria-expanded={open}
          onClick={() => {
            setStoredOpen(open ? "closed" : "open");
            codeRef.current?.focus();
          }}
        >
          <span>
            <span className="block text-base font-semibold text-slate-900">
              Antrean QC <span className="ml-1 text-sm font-normal text-slate-400">{num(data.pagination.total)}</span>
            </span>
            <span className="mt-0.5 block text-sm text-slate-500">Pesanan yang picking-nya sudah selesai dan menunggu dicek.</span>
          </span>
          <ChevronDownIcon className={clsx("mt-1 size-5 shrink-0 text-slate-400 transition-transform", !open && "-rotate-90")} />
        </button>

        {open && (
          <>
            <QueueFilters data={data} onNavigate={(href) => startTransition(() => router.push(href))} />
            <QueueTable data={data} />
            {data.pagination.last_page > 1 && (
              <div className="border-t border-slate-100 px-5 py-4">
                <Pagination
                  current={data.pagination.current_page}
                  last={data.pagination.last_page}
                  total={data.pagination.total}
                  from={data.pagination.from}
                  to={data.pagination.to}
                  href={(page) => `/qc${withQuery(data.query, { page: String(page) })}`}
                />
              </div>
            )}
          </>
        )}
      </div>
    </>
  );
}

function QueueFilters({ data, onNavigate }: { data: QcQueue; onNavigate: (href: string) => void }) {
  const formRef = useRef<HTMLFormElement>(null);
  const { query, options } = data;

  const submit = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    // Gudang dikirim walau kosong supaya pilihan "Semua gudang" menimpa gudang yang diingat di session.
    if (!params.has("warehouse")) params.set("warehouse", "");
    onNavigate(`/qc?${params}`);
  };
  const autoSubmit = () => formRef.current && submit(formRef.current);

  return (
    <form
      ref={formRef}
      onSubmit={(e) => {
        e.preventDefault();
        submit(e.currentTarget);
      }}
      className="flex flex-col gap-3 border-t border-slate-100 p-4 md:flex-row md:items-center"
    >
      <div className="relative flex-1">
        <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
        <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari no. SO, no. pesanan, resi, pembeli..." className="form-input pl-8" />
      </div>
      <SelectInput name="warehouse" defaultValue={data.warehouse_id ? String(data.warehouse_id) : ""} className="form-input md:w-52" onChange={autoSubmit} aria-label="Gudang">
        {options.warehouses.length > 1 && <option value="">Semua gudang</option>}
        {options.warehouses.map((w) => (
          <option key={w.id} value={w.id}>
            {w.code} · {w.name}
          </option>
        ))}
      </SelectInput>
      <SelectInput name="courier" defaultValue={query.courier ?? ""} className="form-input md:w-52" onChange={autoSubmit} aria-label="Kurir">
        <option value="">Semua kurir</option>
        {options.couriers.map((c) => (
          <option key={c.id} value={c.id}>
            {c.name}
          </option>
        ))}
        <option value="none">Tanpa kurir</option>
      </SelectInput>
      <label className="flex items-center gap-2 text-sm whitespace-nowrap text-slate-600">
        <input type="checkbox" name="hold" value="1" defaultChecked={data.held} className="form-checkbox" onChange={autoSubmit} />
        Hanya yang ditahan {data.held_count > 0 && <span className="rounded-full bg-amber-100 px-1.5 text-xs font-medium text-amber-800">{num(data.held_count)}</span>}
      </label>
      <SelectInput name="shipment" defaultValue={query.shipment ?? ""} className="form-input md:w-48" onChange={autoSubmit} aria-label="Pengiriman">
        <option value="">Semua pengiriman</option>
        {options.shipping_methods.map((m) => (
          <option key={m.value} value={m.value}>
            {m.label}
          </option>
        ))}
        <option value="none">Belum diatur</option>
      </SelectInput>
      <div className="flex gap-2">
        <button type="submit" className="btn-secondary">
          <FunnelIcon className="size-5" /> Filter
        </button>
        {data.filtered && (
          <Link href={`/qc?warehouse=${data.warehouse_id || ""}`} className="btn-icon" title="Reset filter">
            <XMarkIcon className="size-5" />
          </Link>
        )}
      </div>
    </form>
  );
}

function QueueTable({ data }: { data: QcQueue }) {
  const showWarehouse = !data.warehouse_id;
  const cols = showWarehouse ? 8 : 7;
  const hours = data.waiting_hours;

  return (
    <div className="overflow-x-auto">
      <table className="min-w-full text-sm">
        <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
          <tr>
            <th className="h-8 px-4 py-0 font-normal">No.</th>
            <th className="h-8 px-4 py-0 font-normal">Pembeli</th>
            {showWarehouse && <th className="h-8 px-4 py-0 font-normal">Gudang</th>}
            <th className="h-8 px-4 py-0 font-normal">Kurir / Resi</th>
            <th className="h-8 px-4 py-0 font-normal">
              <span className="whitespace-nowrap">
                Pengiriman <Hint text="Cara serah paket ke kurir (pickup / drop off)." />
              </span>
            </th>
            <th className="h-8 px-4 py-0 font-normal">
              <span className="whitespace-nowrap">
                Diambil Sejak <Hint text={`Waktu pesanan ditandai Sedang Diambil. Kuning bila sudah lebih dari ${hours / 2} jam, merah bila lebih dari ${hours} jam belum di-QC.`} />
              </span>
            </th>
            <th className="h-8 px-4 py-0 text-right font-normal">
              <span className="whitespace-nowrap">
                Qty <Hint text="Total barang yang harus di-scan di paket ini." />
              </span>
            </th>
            <th className="h-8 px-4 py-0 text-right font-normal">Aksi</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {data.rows.map((order) => (
            <tr key={order.id} className="hover:bg-slate-50/60" data-testid="qc-row">
              <td className="px-4 py-2.5 font-mono font-medium text-slate-900">
                {order.number}
                {order.external_number && <p className="text-xs font-normal text-slate-500">{order.external_number}</p>}
              </td>
              <td className="cell-wrap px-4 py-2.5 text-slate-700">
                {order.customer_name}
                {order.hold && (
                  <p
                    className="mt-1 inline-flex items-start gap-1 rounded-md bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800"
                    title={`Ditahan ${order.hold.by ?? ""} ${order.hold.at ?? ""}`}
                  >
                    <PauseCircleIcon className="size-4 shrink-0" /> Ditahan: {order.hold.reason}
                  </p>
                )}
              </td>
              {showWarehouse && <td className="px-4 py-2.5 whitespace-nowrap text-slate-600">{order.warehouse ?? "—"}</td>}
              <td className="px-4 py-2.5">
                <p className="text-slate-700">{order.courier ?? "—"}</p>
                <p className="font-mono text-xs text-slate-500">{order.tracking_number ?? "Belum ada resi"}</p>
              </td>
              <td className="px-4 py-2.5 text-slate-600">{order.shipment ?? "—"}</td>
              <td className="px-4 py-2.5 whitespace-nowrap">
                {order.age === null ? (
                  <span className="text-slate-400">—</span>
                ) : (
                  <>
                    <p data-age={order.age} className={clsx("font-medium", order.age === "late" && "text-rose-600", order.age === "warn" && "text-amber-700", order.age === "ok" && "text-slate-700")}>
                      {order.picking_since}
                    </p>
                    <p className="text-xs text-slate-500">{order.picking_at}</p>
                  </>
                )}
              </td>
              <td className="px-4 py-2.5 text-right tabular-nums text-slate-700">{num(order.qty)}</td>
              <td className="px-4 py-2.5 text-right">
                <a href={order.url} className="btn-secondary">
                  <ViewfinderCircleIcon className="size-5" /> QC
                </a>
              </td>
            </tr>
          ))}
          {data.rows.length === 0 &&
            (data.filtered ? (
              <EmptyState colSpan={cols} icon={FunnelIcon} title="Tidak ada pesanan yang cocok" description="Coba ubah atau reset filter." />
            ) : (
              <EmptyState colSpan={cols} icon={ViewfinderCircleIcon} title="Tidak ada antrean QC" description="Pesanan muncul di sini setelah picking selesai." />
            ))}
        </tbody>
      </table>
    </div>
  );
}
