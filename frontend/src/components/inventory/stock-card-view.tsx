"use client";

import { useRef, useState } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import clsx from "clsx";
import { DocumentChartBarIcon, FunnelIcon, MagnifyingGlassIcon, QrCodeIcon } from "@heroicons/react/24/outline";
import type { StockCard } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { RemoteSelect, type RemoteOption } from "@/components/ui/remote-select";
import { TypeBadge } from "./type-badge";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const PATH = "/inventori/kartu-stok";

/** Kartu Stok: pilih / scan varian, filter gudang, bin dan periode; saldo awal, mutasi, saldo berjalan. */
export function StockCardView({ data }: { data: StockCard }) {
  const router = useRouter();
  const formRef = useRef<HTMLFormElement>(null);
  const [variant, setVariant] = useState<RemoteOption | null>(data.variant ? { value: data.variant.id, text: data.variant.label } : null);
  const { query } = data;

  const submit = (form: HTMLFormElement, overrides: Record<string, string | null> = {}) => {
    const params = new URLSearchParams();
    if (variant && !("code" in overrides)) params.set("variant", String(variant.value));
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "" && key !== "code") params.set(key, value);
    }
    for (const [key, value] of Object.entries(overrides)) {
      if (value === null) params.delete(key);
      else params.set(key, value);
    }
    router.push(`${PATH}?${params}`);
  };

  return (
    <>
      <form
        ref={formRef}
        onSubmit={(e) => {
          e.preventDefault();
          const code = (new FormData(e.currentTarget).get("code") as string | null)?.trim();
          // Scan kode: kode yang menang, pilihan varian diabaikan (sama dengan Blade).
          submit(e.currentTarget, code ? { code, variant: null } : {});
        }}
        className="card mb-6 grid gap-4 p-4 md:grid-cols-6"
        data-testid="stock-card-form"
      >
        <div className="md:col-span-3">
          <label htmlFor="variant" className="form-label">
            Varian
          </label>
          <RemoteSelect
            id="variant"
            url={data.urls.variants}
            value={variant}
            onChange={(option) => {
              setVariant(option);
              if (option && formRef.current) {
                const params = new URLSearchParams();
                for (const [key, value] of new FormData(formRef.current).entries()) if (typeof value === "string" && value.trim() !== "" && key !== "code") params.set(key, value);
                params.set("variant", String(option.value));
                router.push(`${PATH}?${params}`);
              }
            }}
            placeholder="Ketik SKU, barcode atau nama varian"
          />
        </div>
        <div className="md:col-span-3">
          <label htmlFor="code" className="form-label">
            atau scan SKU /{" "}
            <span className="whitespace-nowrap">
              barcode <Hint text="Scan atau ketik SKU / barcode lalu tekan Enter untuk langsung membuka kartu stok varian tersebut." />
            </span>
          </label>
          <div className="relative">
            <QrCodeIcon className="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400" />
            <input id="code" type="search" name="code" className="form-input pl-11" placeholder="Scan lalu Enter" autoComplete="off" />
          </div>
        </div>
        <div className="md:col-span-2">
          <label htmlFor="warehouse" className="form-label">
            Gudang
          </label>
          <SelectInput
            id="warehouse"
            name="warehouse"
            defaultValue={query.warehouse ?? ""}
            className="form-input"
            onChange={(e) => {
              // Lokasi dikosongkan lewat query; SelectInput lokasi di-key per gudang agar ikut ter-reset.
              submit(e.currentTarget.form!, { location: null });
            }}
          >
            <option value="">Semua gudang</option>
            {data.options.warehouses.map((w) => (
              <option key={w.id} value={w.id}>
                {w.code} · {w.name}
              </option>
            ))}
          </SelectInput>
        </div>
        <div className="md:col-span-2">
          <label htmlFor="location" className="form-label">
            <span className="whitespace-nowrap">
              Lokasi <Hint text="Pilih bin untuk melihat pergerakan di satu lokasi saja. Kosongkan untuk semua lokasi di gudang." />
            </span>
          </label>
          <SelectInput key={query.warehouse ?? ""} id="location" name="location" defaultValue={query.location ?? ""} className="form-input" onChange={(e) => submit(e.currentTarget.form!)}>
            <option value="">Semua lokasi</option>
            <option value="none">Tanpa bin</option>
            {data.options.locations.map((l) => (
              <option key={l.id} value={l.id}>
                {l.code}
              </option>
            ))}
          </SelectInput>
        </div>
        <div>
          <label htmlFor="from" className="form-label">
            Dari
          </label>
          <DateInput id="from" type="date" name="from" defaultValue={data.from} className="form-input" />
        </div>
        <div>
          <label htmlFor="to" className="form-label">
            Sampai
          </label>
          <DateInput id="to" type="date" name="to" defaultValue={data.to} className="form-input" />
        </div>
        <div className="flex justify-end gap-2 md:col-span-6">
          <Link href={PATH} className="btn-secondary">
            Reset
          </Link>
          <button type="submit" className="btn-primary">
            <FunnelIcon className="size-5" /> Tampilkan
          </button>
        </div>
      </form>

      {!data.variant || !data.summary ? (
        <div className="card px-4 py-12 text-center">
          {data.missing_code ? (
            <>
              <MagnifyingGlassIcon className="mx-auto size-10 text-slate-300" />
              <p className="mt-3 text-sm font-medium text-slate-700">SKU atau barcode “{data.missing_code}” tidak ditemukan</p>
              <p className="mt-1 text-sm text-slate-500">Periksa lagi kodenya, atau cari lewat nama varian.</p>
            </>
          ) : (
            <>
              <DocumentChartBarIcon className="mx-auto size-10 text-slate-300" />
              <p className="mt-3 text-sm font-medium text-slate-700">Pilih varian</p>
              <p className="mt-1 text-sm text-slate-500">Pilih atau scan varian untuk melihat kartu stoknya.</p>
            </>
          )}
        </div>
      ) : (
        <CardBody data={data} />
      )}
    </>
  );
}

function CardBody({ data }: { data: StockCard }) {
  const v = data.variant!;
  const s = data.summary!;
  const cards: [string, number, string, string][] = [
    ["Saldo Awal", s.opening, "text-slate-900", `per ${data.from_label}`],
    ["Masuk", s.in, "text-emerald-600", "dalam periode"],
    ["Keluar", s.out, "text-rose-600", "dalam periode"],
    ["Saldo Akhir", s.closing, "text-slate-900", `per ${data.to_label}`],
  ];

  return (
    <>
      <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-testid="stock-card-summary">
        {cards.map(([label, value, color, caption]) => (
          <div key={label} className="card p-5">
            <p className="text-sm text-slate-500">{label}</p>
            <p className={clsx("mt-1 text-2xl font-semibold tabular-nums", color)}>
              {num(value)} <span className="text-sm font-normal text-slate-500">{v.unit}</span>
            </p>
            <p className="mt-0.5 text-xs text-slate-400">{caption}</p>
          </div>
        ))}
      </div>

      <div className="card">
        <div className="border-b border-slate-100 px-5 py-4">
          <h2 className="font-semibold text-slate-900">
            {v.product}
            {v.name ? ` / ${v.name}` : ""}
          </h2>
          <p className="mt-0.5 font-mono text-sm text-slate-500">
            {v.sku}
            {v.barcode ? ` · ${v.barcode}` : ""}
          </p>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full text-sm">
            <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
              <tr>
                <th className="px-5 py-3">Tanggal</th>
                <th className="px-5 py-3">
                  No.{" "}
                  <span className="whitespace-nowrap">
                    Dokumen <Hint text="Nomor dokumen yang mengubah stok, misalnya penerimaan, pesanan, transfer atau penyesuaian. Klik untuk membuka dokumennya." />
                  </span>
                </th>
                <th className="px-5 py-3">
                  <span className="whitespace-nowrap">
                    Jenis <Hint text="Jenis pergerakan stok, misalnya Barang Masuk, Barang Keluar, Transfer Lokasi atau Penyesuaian." />
                  </span>
                </th>
                <th className="px-5 py-3">Lokasi</th>
                <th className="px-5 py-3">
                  <span className="whitespace-nowrap">
                    Referensi <Hint text="Nomor acuan dari luar, misalnya nomor PO supplier, nomor pesanan marketplace atau nomor retur." />
                  </span>
                </th>
                <th className="px-5 py-3 text-right">Masuk</th>
                <th className="px-5 py-3 text-right">Keluar</th>
                <th className="px-5 py-3 text-right">
                  <span className="whitespace-nowrap">
                    Saldo <Hint text="Saldo berjalan: stok setelah pergerakan di baris ini, dihitung dari saldo awal." />
                  </span>
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              <tr className="bg-slate-50/50">
                <td colSpan={7} className="px-5 py-3 font-medium text-slate-600">
                  {s.first_page ? "Saldo awal" : "Saldo dari halaman sebelumnya"}
                </td>
                <td className="px-5 py-3 text-right font-semibold tabular-nums text-slate-900">{num(s.carried)}</td>
              </tr>
              {data.rows.map((row) => (
                <tr key={row.id} className="hover:bg-slate-50/60" data-testid="ledger-row">
                  <td className="px-5 py-3.5 whitespace-nowrap text-slate-600">{row.date}</td>
                  <td className="px-5 py-3.5 font-mono">
                    <a href={row.movement_url} className="font-medium text-brand-600 hover:underline">
                      {row.number}
                    </a>
                  </td>
                  <td className="px-5 py-3.5">
                    <TypeBadge type={{ key: row.type, label: row.type_label, color: row.type_color, hint: row.type_hint }} />
                  </td>
                  <td className="px-5 py-3.5 font-mono text-slate-700">{row.location}</td>
                  <td className="px-5 py-3.5 text-slate-600">{row.reference ?? "—"}</td>
                  <td className="px-5 py-3.5 text-right tabular-nums text-emerald-600">{row.in ? num(row.in) : ""}</td>
                  <td className="px-5 py-3.5 text-right tabular-nums text-rose-600">{row.out ? num(row.out) : ""}</td>
                  <td className="px-5 py-3.5 text-right font-semibold tabular-nums text-slate-900">{num(row.balance)}</td>
                </tr>
              ))}
              {data.rows.length === 0 && (
                <tr>
                  <td colSpan={8} className="px-5 py-10 text-center text-sm text-slate-500">
                    Tidak ada pergerakan stok pada periode ini.
                  </td>
                </tr>
              )}
            </tbody>
            {data.rows.length > 0 && (
              <tfoot className="border-t border-slate-200 bg-slate-50 font-semibold">
                <tr>
                  <td colSpan={5} className="px-5 py-3 text-slate-600">
                    Total periode
                  </td>
                  <td className="px-5 py-3 text-right tabular-nums text-emerald-600">{num(s.in)}</td>
                  <td className="px-5 py-3 text-right tabular-nums text-rose-600">{num(s.out)}</td>
                  <td className="px-5 py-3 text-right tabular-nums text-slate-900">{num(s.closing)}</td>
                </tr>
              </tfoot>
            )}
          </table>
        </div>
        {data.pagination && data.pagination.last_page > 1 && (
          <div className="border-t border-slate-100 px-5 py-4">
            <Pagination
              current={data.pagination.current_page}
              last={data.pagination.last_page}
              total={data.pagination.total}
              from={data.pagination.from}
              to={data.pagination.to}
              href={(page) => `${PATH}${withQuery(data.query, { page: String(page) })}`}
            />
          </div>
        )}
      </div>
    </>
  );
}
