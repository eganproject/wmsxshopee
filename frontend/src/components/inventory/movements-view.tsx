"use client";

import { useRef } from "react";
import { useRouter } from "@/lib/use-router";
import Link from "next/link";
import { ArrowsRightLeftIcon, EyeIcon, FunnelIcon, MagnifyingGlassIcon, XMarkIcon } from "@heroicons/react/24/outline";
import type { MovementList } from "@/lib/types";
import { withQuery } from "@/lib/query";
import { num } from "@/lib/format";
import { Hint } from "@/components/ui/hint";
import { Pagination } from "@/components/ui/pagination";
import { EmptyState } from "@/components/ui/empty-state";
import { TypeBadge } from "./type-badge";
import { SelectInput } from "@/components/ui/select-input";
import { DateInput } from "@/components/ui/date-input";

const PATH = "/inventori/mutasi";

/** Daftar dokumen Mutasi Stok dengan filter jenis, gudang, tanggal dan pencarian. */
export function MovementsView({ data }: { data: MovementList }) {
  const router = useRouter();
  const formRef = useRef<HTMLFormElement>(null);
  const { query } = data;

  const submit = (form: HTMLFormElement) => {
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(form).entries()) {
      if (typeof value === "string" && value.trim() !== "") params.set(key, value);
    }
    const qs = params.toString();
    router.push(`${PATH}${qs ? `?${qs}` : ""}`);
  };
  const autoSubmit = () => formRef.current && submit(formRef.current);

  return (
    <div className="card">
      <form
        ref={formRef}
        onSubmit={(e) => {
          e.preventDefault();
          submit(e.currentTarget);
        }}
        className="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center"
        data-testid="movements-filters"
      >
        <div className="relative flex-1">
          <MagnifyingGlassIcon className="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-slate-400" />
          <input type="search" name="search" defaultValue={query.search ?? ""} placeholder="Cari no. dokumen atau referensi..." className="form-input pl-11" />
        </div>
        <SelectInput name="type" defaultValue={query.type ?? ""} className="form-input lg:w-44" onChange={autoSubmit} aria-label="Jenis">
          <option value="">Semua jenis</option>
          {data.options.types.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </SelectInput>
        <SelectInput name="warehouse" defaultValue={query.warehouse ?? ""} className="form-input lg:w-48" onChange={autoSubmit} aria-label="Gudang">
          <option value="">Semua gudang</option>
          {data.options.warehouses.map((w) => (
            <option key={w.id} value={w.id}>
              {w.code} · {w.name}
            </option>
          ))}
        </SelectInput>
        <DateInput type="date" name="from" defaultValue={query.from ?? ""} className="form-input lg:w-40" title="Dari tanggal" aria-label="Dari tanggal" />
        <DateInput type="date" name="to" defaultValue={query.to ?? ""} className="form-input lg:w-40" title="Sampai tanggal" aria-label="Sampai tanggal" />
        <div className="flex gap-2">
          <button type="submit" className="btn-secondary">
            <FunnelIcon className="size-5" /> Filter
          </button>
          {data.filtered && (
            <Link href={PATH} className="btn-icon" title="Reset filter">
              <XMarkIcon className="size-5" />
            </Link>
          )}
        </div>
      </form>

      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50 text-left text-[13px] text-slate-500">
            <tr>
              <th className="px-5 py-3">No. Dokumen</th>
              <th className="px-5 py-3">Tanggal</th>
              <th className="px-5 py-3">
                <span className="whitespace-nowrap">
                  Jenis <Hint text="Jenis pergerakan stok. Arahkan kursor ke label jenis untuk penjelasannya." />
                </span>
              </th>
              <th className="px-5 py-3">Gudang</th>
              <th className="px-5 py-3">
                <span className="whitespace-nowrap">
                  Referensi <Hint text="Nomor acuan, misalnya nomor PO, nomor pesanan, atau nomor transfer." />
                </span>
              </th>
              <th className="px-5 py-3 text-right">
                <span className="whitespace-nowrap">
                  Baris <Hint text="Jumlah SKU / baris barang di dokumen ini." />
                </span>
              </th>
              <th className="px-5 py-3">Dibuat oleh</th>
              <th className="px-5 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {data.rows.map((m) => (
              <tr key={m.id} className="hover:bg-slate-50/60" data-testid="movement-row">
                <td className="px-5 py-3.5 font-mono font-medium text-slate-900">
                  <a href={m.url} className="hover:text-brand-600">
                    {m.number}
                  </a>
                </td>
                <td className="px-5 py-3.5 whitespace-nowrap text-slate-600">{m.date}</td>
                <td className="px-5 py-3.5">
                  <TypeBadge type={m.type} />
                </td>
                <td className="px-5 py-3.5 text-slate-600">{m.warehouse}</td>
                <td className="px-5 py-3.5 text-slate-600">{m.reference ?? "—"}</td>
                <td className="px-5 py-3.5 text-right tabular-nums text-slate-700">{num(m.items_count)}</td>
                <td className="px-5 py-3.5 text-slate-600">{m.creator ?? "—"}</td>
                <td className="px-5 py-3.5">
                  <div className="flex justify-end">
                    <a href={m.url} className="btn-icon" title="Lihat detail">
                      <EyeIcon className="size-5" />
                    </a>
                  </div>
                </td>
              </tr>
            ))}
            {data.rows.length === 0 &&
              (data.filtered ? (
                <EmptyState colSpan={8} icon={FunnelIcon} title="Tidak ada dokumen yang cocok" description="Coba ubah atau reset filter." />
              ) : (
                <EmptyState
                  colSpan={8}
                  icon={ArrowsRightLeftIcon}
                  title="Belum ada mutasi stok"
                  description="Dokumen muncul saat penerimaan dikonfirmasi, pesanan dikirim, atau transfer / penyesuaian dicatat."
                />
              ))}
          </tbody>
        </table>
      </div>
      {data.pagination.last_page > 1 && (
        <div className="border-t border-slate-100 px-5 py-4">
          <Pagination
            current={data.pagination.current_page}
            last={data.pagination.last_page}
            total={data.pagination.total}
            from={data.pagination.from}
            to={data.pagination.to}
            href={(page) => `${PATH}${withQuery(query, { page: String(page) })}`}
          />
        </div>
      )}
    </div>
  );
}
