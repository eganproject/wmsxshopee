"use client";

import { useRef, useState } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import clsx from "clsx";
import { FunnelIcon, InformationCircleIcon, MagnifyingGlassIcon, QueueListIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { OrderList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { useOrdersScope } from "./scope";
import { num } from "@/lib/format";
import { pill, pillOff, pillOn } from "./chip";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const KEEP = ["kind", "purpose", "status", "mp", "shopee", "platform", "channel", "courier", "speed", "dates"];

/** Kotak cari (satu / banyak nomor), gudang, pengiriman, cetak resi, tanggal, per halaman dan urutan. */
export function SearchForm({ data }: { data: OrderList }) {
  const { base } = useOrdersScope();
  const router = useRouter();
  const { query, options } = data;
  const [multi, setMulti] = useState(data.search_terms > 1 && /[\r\n]/.test(query.search ?? ""));
  const formRef = useRef<HTMLFormElement>(null);
  const singleRef = useRef<HTMLInputElement>(null);
  const multiRef = useRef<HTMLTextAreaElement>(null);
  // Tanggal dikendalikan state supaya tombol rentang cepat ikut mengubah tampilan pemilih tanggal.
  const [dates, setDates] = useState({ from: query.from ?? "", to: query.to ?? "" });

  const submit = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    for (const key of KEEP) if (query[key]) params.set(key, query[key]);
    const fd = new FormData(form);
    for (const [key, value] of fd.entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    const qs = params.toString();
    router.push(`${base}${qs ? `?${qs}` : ""}`);
  };

  const onSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    submit(e.currentTarget);
  };
  const autoSubmit = () => formRef.current && submit(formRef.current);

  const toggleMulti = () => {
    if (multi) {
      if (singleRef.current && multiRef.current) {
        singleRef.current.value = multiRef.current.value
          .split(/[\r\n]+/)
          .filter(Boolean)
          .join(", ");
      }
    } else if (singleRef.current && multiRef.current) {
      multiRef.current.value = singleRef.current.value
        .split(/\s*[,;]\s*/)
        .filter(Boolean)
        .join("\n");
    }
    setMulti(!multi);
    setTimeout(() => (multi ? singleRef.current : multiRef.current)?.focus(), 0);
  };

  const from = query.from ?? "";
  const to = query.to ?? "";
  const resetVisible = ["search", "search_by", "warehouse", "shipment", "label", "date_by", "dates", "sort"].some((k) => query[k]) || !data.default_dates;
  const resetQuery: Record<string, string> = {};
  for (const key of ["kind", "status", "mp", "shopee", "platform", "channel", "courier", "speed", "per_page"]) if (query[key]) resetQuery[key] = query[key];

  return (
    <form ref={formRef} onSubmit={onSubmit} className="space-y-3 border-b border-slate-100 p-4" data-testid="search-form">
      <div className="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-start">
        <div className="flex flex-1 items-start lg:min-w-96">
          <SelectInput name="search_by" defaultValue={query.search_by ?? ""} className="form-input w-36 shrink-0 rounded-r-none" aria-label="Cari berdasarkan">
            {options.search_fields.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </SelectInput>
          <div className="relative -ml-px flex-1">
            {!multi && <MagnifyingGlassIcon className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-slate-400" />}
            <input
              ref={singleRef}
              type="search"
              name="search"
              defaultValue={multi ? "" : (query.search ?? "")}
              disabled={multi}
              className={clsx("form-input rounded-l-none pr-9 pl-8", multi && "hidden")}
              placeholder="Cari no. SO, no. marketplace, pembeli, resi atau SKU..."
              onPaste={(e) => {
                const text = e.clipboardData.getData("text");
                if (/[\r\n]/.test(text.trim())) {
                  e.preventDefault();
                  setMulti(true);
                  setTimeout(() => {
                    if (multiRef.current) {
                      multiRef.current.value = text.trim();
                      multiRef.current.focus();
                    }
                  }, 0);
                }
              }}
            />
            <textarea
              ref={multiRef}
              name="search"
              rows={4}
              defaultValue={multi ? (query.search ?? "") : ""}
              disabled={!multi}
              className={clsx("form-input rounded-l-none pr-9 font-mono text-xs", !multi && "hidden")}
              placeholder="Tempel banyak nomor pesanan / resi / SKU, satu per baris. Ctrl+Enter untuk cari."
              onKeyDown={(e) => {
                if ((e.ctrlKey || e.metaKey) && e.key === "Enter") {
                  e.preventDefault();
                  e.currentTarget.form?.requestSubmit();
                }
              }}
            />
            <button
              type="button"
              className="absolute top-1.5 right-1.5 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
              title={multi ? "Kembali ke cari satu" : "Cari banyak sekaligus (satu per baris)"}
              onClick={toggleMulti}
            >
              <QueueListIcon className="size-4" />
            </button>
          </div>
        </div>
        <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input lg:w-40" onChange={autoSubmit} aria-label="Gudang">
          <option value="">Semua gudang</option>
          {options.warehouses.map((w) => (
            <option key={w.id} value={w.id}>
              {w.code}
            </option>
          ))}
        </SelectInput>
        <SelectInput name="shipment" defaultValue={query.shipment ?? ""} className="form-input lg:w-44" onChange={autoSubmit} aria-label="Pengiriman">
          <option value="">Semua pengiriman</option>
          <option value="unarranged">Belum diatur</option>
          {options.shipping_methods.map((m) => (
            <option key={m.value} value={m.value}>
              {m.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput
          name="label"
          defaultValue={query.label ?? ""}
          className="form-input lg:w-44"
          onChange={autoSubmit}
          aria-label="Cetak resi"
          title="Belum cetak resi: pengiriman sudah diatur dan label resi sudah bisa dicetak, tapi belum pernah dicetak dari Optima. Sudah cetak resi: label resi pernah dicetak dari Optima."
        >
          <option value="">Semua cetak resi</option>
          <option value="unprinted">Belum cetak resi</option>
          <option value="printed">Sudah cetak resi</option>
        </SelectInput>
      </div>
      <div className="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-center">
        <div className="flex flex-wrap items-center gap-2">
          <SelectInput name="date_by" defaultValue={query.date_by ?? ""} className="form-input w-40" aria-label="Jenis waktu">
            {options.date_fields.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </SelectInput>
          <DateInput
            type="date"
            name="from"
            value={dates.from}
            onChange={(e) => setDates((d) => ({ ...d, from: e.target.value }))}
            className="form-input w-40"
            title="Dari tanggal"
            aria-label="Dari tanggal"
          />
          <span className="text-sm text-slate-500">s/d</span>
          <DateInput
            type="date"
            name="to"
            value={dates.to}
            onChange={(e) => setDates((d) => ({ ...d, to: e.target.value }))}
            className="form-input w-40"
            title="Sampai tanggal"
            aria-label="Sampai tanggal"
          />
          {options.quick_dates.map((q) => {
            const active = from === q.from && to === q.to;

            return (
              <button
                key={q.label}
                type="button"
                className={clsx(pill, "py-1.5", active ? pillOn : pillOff)}
                onClick={() => {
                  setDates({ from: q.from, to: q.to });
                  // Nilai baru masuk ke input hidden setelah render, jadi kirim form pada tick berikutnya.
                  setTimeout(() => formRef.current?.requestSubmit(), 0);
                }}
              >
                {q.label}
              </button>
            );
          })}
          <Link
            href={`${base}${withQuery(query, { from: null, to: null, dates: "all" })}`}
            title="Bawaan daftar pesanan adalah 30 hari terakhir. Pilih ini untuk melihat pesanan dari semua tanggal."
            className={clsx(pill, "py-1.5", !from && !to ? pillOn : pillOff)}
          >
            Semua
          </Link>
        </div>
        <div className="flex flex-wrap items-center gap-2 lg:ml-auto">
          <label htmlFor="order-per-page" className="text-xs whitespace-nowrap text-slate-500">
            Tampilkan
          </label>
          <SelectInput
            id="order-per-page"
            name="per_page"
            defaultValue={String(data.pagination.per_page) === String(options.per_page[0]) ? "" : String(data.pagination.per_page)}
            className="form-input w-36"
            onChange={autoSubmit}
            title={`Banyaknya pesanan yang ditampilkan dalam satu halaman. Total ${num(data.pagination.total)} pesanan sesuai filter.`}
          >
            {options.per_page.map((size, i) => (
              <option key={size} value={i === 0 ? "" : size}>
                {size} / halaman
              </option>
            ))}
          </SelectInput>
          <label htmlFor="order-sort" className="text-xs whitespace-nowrap text-slate-500">
            Urutkan
          </label>
          <SelectInput id="order-sort" name="sort" defaultValue={query.sort ?? ""} className="form-input lg:w-48" onChange={autoSubmit}>
            {options.sorts.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </SelectInput>
          <button type="submit" className="btn-primary">
            <FunnelIcon className="size-5" /> Cari
          </button>
          {resetVisible && (
            <Link href={`${base}${withQuery({}, resetQuery)}`} className="btn-icon" title="Reset filter">
              <XMarkIcon className="size-5" />
            </Link>
          )}
        </div>
      </div>
      {data.search_terms > 1 && (
        <p className="flex items-center gap-1 text-xs text-slate-500">
          <InformationCircleIcon className="size-4" /> Mencari {data.search_terms} nomor sekaligus (cocok persis). Ditemukan {num(data.pagination.total)} pesanan.
        </p>
      )}
    </form>
  );
}
